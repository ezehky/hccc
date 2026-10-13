<?php

namespace App\Services;

use App\Enums\ActivityActionEnum;
use App\Enums\StatusNotice;
use App\Models\Notice;
use App\Models\User;
use App\Traits\WithRichTextSanitizer;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Facades\DB;

/**
 * The announcement workflow: draft, submit, review, publish.
 *
 * The rule that matters is that live wording is never replaced without a
 * review. An edit to an approved notice is saved as a revision row; the
 * original keeps showing until a reviewer approves the revision, at which
 * point the revision's wording is copied onto the original and the revision is
 * archived. The public slug and URL never change.
 */
#[Singleton]
class NoticeService
{
    use WithRichTextSanitizer;

    /**
     * Save a society officer's notice. A new notice, or an edit to one that is
     * still a draft or was sent back, is edited in place; an edit to a live
     * notice becomes a revision.
     *
     * @param  array{title: string, excerpt?: ?string, body: string, image?: ?string, publish_at?: mixed, expires_at?: mixed}  $data
     */
    public function saveDraft(User $author, array $data, ?Notice $notice = null, ?int $societyId = null, bool $submit = false): Notice
    {
        if ($notice && $notice->status->isApproved()) {
            $notice = Notice::query()->firstOrNew([
                'revision_of' => $notice->id,
                'status' => StatusNotice::DRAFT,
            ], [
                'society_id' => $notice->society_id,
                'slug' => $notice->slug,
            ]);
        }

        $notice ??= new Notice(['society_id' => $societyId]);

        $notice->fill([
            'title' => $data['title'],
            'excerpt' => $data['excerpt'] ?? null,
            // Cleaned on the way in, the same as a blog post, which is what makes
            // rendering it unescaped on the public page safe.
            'body' => $this->sanitize($data['body']),
            'image' => $data['image'] ?? null,
            'publish_at' => $data['publish_at'] ?? null,
            'expires_at' => $data['expires_at'] ?? null,
        ]);

        $notice->slug = $notice->slug ?: $this->uniqueSlug($data['title']);
        $notice->submitted_by ??= $author->id;
        $notice->status = $submit ? StatusNotice::SUBMITTED : StatusNotice::DRAFT;
        $notice->save();

        return $notice;
    }

    /**
     * Approve a submitted notice or revision. A revision's wording is copied onto
     * the live notice in the same transaction, so the public never sees a half.
     */
    public function approve(Notice $notice, User $reviewer): Notice
    {
        return DB::transaction(function () use ($notice, $reviewer) {
            $notice->reviewed_by = $reviewer->id;
            $notice->reviewed_at = now();
            $notice->review_note = null;

            if ($notice->revision_of && $original = $notice->original) {
                $original->fill($notice->only(['title', 'excerpt', 'body', 'image', 'publish_at', 'expires_at']));
                $original->reviewed_by = $reviewer->id;
                $original->reviewed_at = now();
                $original->save();

                $notice->status = StatusNotice::ARCHIVED;
                $notice->save();

                $this->log(ActivityActionEnum::APPROVED, " revision of notice: {$original->title}", $original);

                return $original;
            }

            $notice->status = StatusNotice::APPROVED;
            $notice->save();

            $this->log(ActivityActionEnum::APPROVED, " notice: {$notice->title}", $notice);

            return $notice;
        });
    }

    public function reject(Notice $notice, User $reviewer, string $reason): void
    {
        $notice->status = StatusNotice::REJECTED;
        $notice->reviewed_by = $reviewer->id;
        $notice->reviewed_at = now();
        $notice->review_note = $reason;
        $notice->save();

        $this->log(ActivityActionEnum::REJECTED, " notice: {$notice->title} - {$reason}", $notice);
    }

    public function uniqueSlug(string $title): string
    {
        $base = kSlug($title) ?: 'notice';
        $slug = $base;
        $suffix = 2;

        while (Notice::query()->whereNull('revision_of')->where('slug', $slug)->exists()) {
            $slug = "{$base}-{$suffix}";
            $suffix++;
        }

        return $slug;
    }

    protected function log(ActivityActionEnum $action, string $description, Notice $notice): void
    {
        app(ActivityLogService::class)->logActivity($action, $description, model: $notice);
    }
}
