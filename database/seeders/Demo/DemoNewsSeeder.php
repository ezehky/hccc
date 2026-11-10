<?php

namespace Database\Seeders\Demo;

use App\Enums\CategoryGroupEnum;
use App\Enums\StatusDefault;
use App\Enums\StatusNotice;
use App\Enums\StatusPost;
use App\Enums\StatusYes;
use App\Models\Category;
use App\Models\Notice;
use App\Models\Post;
use App\Services\BlogService;
use App\Services\NoticeService;

/**
 * The Announcements page and the News blog.
 *
 * Announcements are seeded approved, as if the parish office had reviewed
 * them, and windowed from today so they stay live. One comes from the CYON, the
 * way a society officer submits one. News posts are published, never set to
 * send the subscriber email, and dated in the recent past.
 */
class DemoNewsSeeder extends DemoContentSeeder
{
    public function run(): void
    {
        $this->seedNotices();
        $this->seedPosts();
    }

    protected function seedNotices(): void
    {
        $admin = $this->admin();
        $service = app(NoticeService::class);
        $blog = app(BlogService::class);

        foreach ($this->notices() as $notice) {
            $submitter = isset($notice['submitted_by']) ? $this->member($notice['submitted_by']) : $admin;
            $society = isset($notice['society']) ? $this->society($notice['society']) : null;
            unset($notice['submitted_by'], $notice['society']);

            $model = Notice::query()->firstOrNew(['title' => $notice['title'], 'revision_of' => null]);
            $model->fill([
                ...$notice,
                'body' => $blog->sanitize($notice['body']),
                'slug' => $model->slug ?: $service->uniqueSlug($notice['title']),
                'society_id' => $society?->id,
                'status' => StatusNotice::APPROVED,
                'submitted_by' => $submitter?->id,
                'reviewed_by' => $admin?->id,
                'reviewed_at' => $notice['publish_at'],
            ]);
            $model->save();
        }
    }

    protected function seedPosts(): void
    {
        $admin = $this->admin();
        $blog = app(BlogService::class);

        foreach ($this->posts() as $post) {
            $categories = $post['categories'];
            unset($post['categories']);

            $content = $blog->sanitize($post['content']);

            $model = Post::query()->updateOrCreate(
                ['slug' => $post['slug']],
                [
                    ...$post,
                    'content' => $content,
                    'read_minutes' => Post::estimateReadMinutes($content),
                    'user_id' => $admin?->id,
                    'send_email' => StatusYes::NO,
                    'status' => StatusPost::PUBLISHED,
                ],
            );

            $ids = collect($categories)->map(fn (string $name, int $order) => Category::query()->firstOrCreate(
                ['category_group' => CategoryGroupEnum::BLOG, 'slug' => kSlug($name)],
                ['name' => $name, 'flow_order' => $order + 1, 'status' => StatusDefault::ACTIVE],
            )->id);

            $model->categories()->syncWithoutDetaching($ids->all());
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function notices(): array
    {
        $now = now();
        $parish = $this->parishName();

        return [
            [
                'title' => 'Harvest levies are due',
                'excerpt' => 'Societies and zones should settle their harvest levies before the final day.',
                'body' => '<p>The harvest committee thanks every society and zone that has already paid. Levies can be paid on the Give page under <strong>Harvest levy</strong> or at the parish office. Please bring your receipt to the financial secretary.</p>',
                'is_pinned' => true,
                'publish_at' => $now->copy()->subDays(6),
                'expires_at' => $now->copy()->addWeeks(4),
            ],
            [
                'title' => 'Mass times during the retreat',
                'excerpt' => 'The evening Mass moves to 5pm on the retreat days.',
                'body' => '<p>On the three days of the parish retreat the weekday evening Mass holds at 5pm in the church, before the first talk. Morning Masses are unchanged.</p>',
                'publish_at' => $now->copy()->subDays(2),
                'expires_at' => $now->copy()->addWeeks(3),
            ],
            [
                'title' => 'Registration for First Holy Communion',
                'excerpt' => 'Classes for next year\'s candidates begin in January.',
                'body' => '<p>Parents should register children aged eight and above at the parish office, bringing a copy of the baptismal certificate. Classes hold on Saturdays after the morning Mass.</p>',
                'publish_at' => $now->copy()->subDays(10),
                'expires_at' => $now->copy()->addWeeks(8),
            ],
            [
                'title' => 'CYON general meeting',
                'excerpt' => 'Every youth of the parish is invited to plan Youth Week.',
                'body' => '<p>The CYON holds its general meeting on Sunday after the second Mass in the parish hall. Youth Week committees will be formed.</p>',
                'publish_at' => $now->copy()->subDays(3),
                'expires_at' => $now->copy()->addWeeks(2),
                'society' => 'cyon',
                'submitted_by' => 'tobi.fashola',
            ],
            [
                'title' => 'Welcome to new parishioners',
                'excerpt' => 'Newly arrived? Register with the parish office.',
                'body' => "<p>{$parish} warmly welcomes everyone who has recently moved into the area. Registration puts you in your zone and lets you join a society. Forms are at the parish office and on this site.</p>",
                'publish_at' => $now->copy()->subDays(20),
                'expires_at' => null,
            ],
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function posts(): array
    {
        $now = now();
        $parish = $this->parishName();

        return [
            [
                'title' => 'Harvest season opens with a call to gratitude',
                'slug' => 'harvest-season-opens',
                'excerpt' => 'The Parish Priest inaugurated this year\'s harvest committee and invited every family to give thanks.',
                'content' => '<p>The harvest season opened on Sunday with the blessing of the harvest committee after the second Mass. In his homily the Parish Priest reminded the parish that harvest is first of all thanksgiving: an offering for what God has already given.</p><p>Each Sunday until the final day a society or a zone leads the thanksgiving procession. The bazaar holds on the Saturday before the final day, with stalls from every society.</p><h2>How to take part</h2><ul><li>Join your society or zone on its Sunday</li><li>Bring produce or items for the bazaar</li><li>Pay your levy before the final day</li></ul>',
                'is_featured' => StatusYes::YES,
                'published_at' => $now->copy()->subWeeks(5),
                'categories' => ['Parish news', 'Harvest'],
            ],
            [
                'title' => 'Youth retreat draws sixty young people',
                'slug' => 'youth-retreat-draws-sixty',
                'excerpt' => 'A weekend of prayer, talks and sport organised by the CYON.',
                'content' => '<p>Sixty young people of the parish spent the weekend on retreat, with talks on vocation, friendship and prayer, a night of adoration and a football tournament.</p><p>The retreat closed with a youth Mass at which several young people were enrolled as altar servers and lectors.</p>',
                'is_featured' => StatusYes::NO,
                'published_at' => $now->copy()->subWeeks(7),
                'categories' => ['Youth'],
            ],
            [
                'title' => 'St. Vincent de Paul reaches forty families',
                'slug' => 'svdp-reaches-forty-families',
                'excerpt' => 'Food, school fees and hospital bills for families across the zones.',
                'content' => "<p>The Society of St. Vincent de Paul reports that the generosity of {$parish} has supported forty families this year with food parcels, school fees and help with hospital bills.</p><p>Donations can be dropped at the parish office or given on the Give page under Charity.</p>",
                'is_featured' => StatusYes::NO,
                'published_at' => $now->copy()->subWeeks(3),
                'categories' => ['Parish news', 'Charity'],
            ],
            [
                'title' => 'Preparing for Advent',
                'slug' => 'preparing-for-advent',
                'excerpt' => 'Confessions, a recollection and carol night in the weeks before Christmas.',
                'content' => '<p>Advent begins soon. The parish recollection holds on the Saturday before the third Sunday of Advent, with extended confessions in the week before Christmas.</p><p>The parish choir invites every society to take part in carol night.</p>',
                'is_featured' => StatusYes::NO,
                'published_at' => $now->copy()->subDays(4),
                'categories' => ['Parish news'],
            ],
            [
                'title' => 'Homily: the widow\'s mite',
                'slug' => 'homily-the-widows-mite',
                'excerpt' => 'God does not measure what we give, but what we keep back.',
                'content' => '<p>The widow put in two small coins, and Jesus said she gave more than all the rest. She did not give from what was left over; she gave from what she needed.</p><p>As our harvest season goes on, the question is not how much, but how freely. A gift held back out of fear is smaller than the smallest gift given in trust.</p>',
                'is_featured' => StatusYes::NO,
                'published_at' => $now->copy()->subDays(2),
                'categories' => ['Reflections'],
            ],
            [
                'title' => 'Reflection: keeping watch',
                'slug' => 'reflection-keeping-watch',
                'excerpt' => 'Stay awake, for you do not know the day or the hour.',
                'content' => '<p>To keep watch is not to be anxious. It is to live each day as if the Lord might come into it, because He does: in the Eucharist, in the poor, in the neighbour who needs us.</p><p>Let us use these last weeks of the Church\'s year to put our house in order: a good confession, a reconciliation we have delayed, a prayer we have neglected.</p>',
                'is_featured' => StatusYes::NO,
                'published_at' => $now->copy()->subDays(9),
                'categories' => ['Reflections'],
            ],
            [
                'title' => 'Homily: Christ the King',
                'slug' => 'homily-christ-the-king',
                'excerpt' => 'A king whose throne is a cross and whose crown is thorns.',
                'content' => '<p>The kingship of Christ is unlike any other. He rules by serving, conquers by forgiving, and reigns from the cross.</p><p>To call Him King is to let Him rule our homes, our work and our money - not only our Sundays.</p>',
                'is_featured' => StatusYes::NO,
                'published_at' => $now->copy()->subDays(16),
                'categories' => ['Reflections'],
            ],
        ];
    }
}
