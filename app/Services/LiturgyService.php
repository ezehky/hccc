<?php

namespace App\Services;

use App\Enums\LiturgicalColourEnum;
use App\Enums\LiturgicalRankEnum;
use App\Enums\LiturgySourceEnum;
use App\Models\LiturgicalDay;
use App\Traits\WithRichTextSanitizer;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

/**
 * Liturgical days as the parish writes them.
 *
 * The admin list and the editor page share one form; what it holds, what it
 * accepts and how its rich-text fields are cleaned is answered here. The
 * readings feed will write through here too, so a fetched day and an entered
 * one are the same row in the same shape.
 */
#[Singleton]
class LiturgyService
{
    use WithRichTextSanitizer;

    /**
     * The columns written in the rich-text editor. Sanitised on save, which is
     * what makes printing them unescaped on the public pages safe.
     */
    public const RICH_COLUMNS = [
        'first_reading_text', 'psalm_text', 'second_reading_text', 'gospel_text',
        'saint_summary', 'saint_prayer', 'reflection',
    ];

    /**
     * @return array<string, mixed>
     */
    public function formDefaults(): array
    {
        return [
            'liturgical_date' => kParishNow()->toDateString(), 'title' => '',
            'day_rank' => LiturgicalRankEnum::WEEKDAY->value, 'liturgical_colour' => LiturgicalColourEnum::GREEN->value,
            'first_reading' => '', 'first_reading_text' => '', 'psalm' => '', 'psalm_text' => '',
            'second_reading' => '', 'second_reading_text' => '', 'gospel' => '', 'gospel_text' => '',
            'gospel_theme' => '',
            'saint_name' => '', 'saint_summary' => '', 'saint_image' => null, 'saint_prayer' => '',
            'reflection' => '', 'reflection_author' => '',
            'status' => false,
        ];
    }

    /**
     * Rules for the form. The date is compared by day: a date column comes back
     * from SQLite with a midnight time attached, which a plain unique rule never
     * matches.
     *
     * Past dates are allowed here on purpose. The ordo is entered ahead, but a
     * missed day is filled in afterwards so the archive has no holes.
     */
    public function formRules(?int $ignoreId = null): array
    {
        return [
            'liturgical_date' => ['required', 'date', function (string $attribute, mixed $value, \Closure $fail) use ($ignoreId) {
                if (LiturgicalDay::query()->onDate($value)->when($ignoreId, fn ($query) => $query->whereKeyNot($ignoreId))->exists()) {
                    $fail(__('This date has already been entered.'));
                }
            }],
            'title' => ['required', 'string', 'max:190'],
            'day_rank' => ['required', Rule::enum(LiturgicalRankEnum::class)],
            'liturgical_colour' => ['required', Rule::enum(LiturgicalColourEnum::class)],
            'first_reading' => ['nullable', 'string', 'max:120'],
            'first_reading_text' => ['nullable', 'string', 'max:20000'],
            'psalm' => ['nullable', 'string', 'max:120'],
            'psalm_text' => ['nullable', 'string', 'max:20000'],
            'second_reading' => ['nullable', 'string', 'max:120'],
            'second_reading_text' => ['nullable', 'string', 'max:20000'],
            'gospel' => ['nullable', 'string', 'max:120'],
            'gospel_text' => ['nullable', 'string', 'max:20000'],
            'saint_name' => ['nullable', 'string', 'max:190'],
            // As long as a reading: a fetched saint's story runs to several
            // thousand characters, and the day must still save once edited.
            'saint_summary' => ['nullable', 'string', 'max:20000'],
            'saint_image' => ['nullable', 'string', 'max:500'],
            'saint_prayer' => ['nullable', 'string', 'max:5000'],
            'reflection' => ['nullable', 'string', 'max:20000'],
            'reflection_author' => ['nullable', 'string', 'max:190'],
            'gospel_theme' => ['nullable', 'string', 'max:255'],
            'status' => ['boolean'],
        ];
    }

    /**
     * Clean the rich-text columns of a filled, unsaved day, and mark it the
     * parish's own: whatever a feed put there, a person has now saved it.
     */
    public function prepare(LiturgicalDay $day): void
    {
        foreach (self::RICH_COLUMNS as $column) {
            $day->{$column} = filled($day->{$column}) ? $this->sanitize($day->{$column}) : null;
        }

        $day->content_source = LiturgySourceEnum::MANUAL;
    }

    /**
     * Delete fetched days whose date is more than $days days past.
     *
     * Only what the feed wrote goes: it can always be fetched again. A day the
     * parish entered, or saved by hand after a fetch, is its own work and stays.
     * Answers how many were deleted, or would be on a dry run.
     */
    public function pruneFetched(int $days, bool $dryRun = false): int
    {
        $query = LiturgicalDay::query()
            ->where('content_source', '!=', LiturgySourceEnum::MANUAL)
            ->whereDate('liturgical_date', '<', kParishNow()->subDays($days)->toDateString());

        return $dryRun ? $query->count() : $query->delete();
    }

    // ||||||||||||||||||||||||||||||||||||||||||||||||
    // THE READINGS FEED

    /**
     * The feed's pieces for one day: the column each fills, and the reader's
     * type and content codes. Evangelizo answers each piece on its own request.
     */
    private const FEED_PARTS = [
        'title' => ['liturgic_t', null],
        'saint_name' => ['saint', null],
        'reflection' => ['comment', null],
        'reflection_author' => ['comment_a', null],
        'first_reading' => ['reading_st', 'FR'],
        'first_reading_text' => ['reading', 'FR'],
        'psalm' => ['reading_st', 'PS'],
        'psalm_text' => ['reading', 'PS'],
        'second_reading' => ['reading_st', 'SR'],
        'second_reading_text' => ['reading', 'SR'],
        'gospel' => ['reading_st', 'GSP'],
        'gospel_text' => ['reading', 'GSP'],
        'gospel_theme' => ['comment_t', null],
    ];

    /**
     * Fill one date from the Evangelizo feed.
     *
     * A day the parish entered, or saved by hand after a fetch, is never touched:
     * the feed only ever writes a missing day, or - with $refresh - a day it wrote
     * itself. Nothing is saved unless every piece came back, so a timeout halfway
     * through cannot leave a day with a Gospel and no title.
     *
     * Answers what happened, for the command to report: fetched, refreshed, kept
     * (the day was already there), empty (the feed has nothing for the date) or
     * failed.
     */
    public function fetchFromFeed(string $date, bool $refresh = false): string
    {
        $existing = LiturgicalDay::query()->onDate($date)->first();

        if ($existing && (! $existing->content_source->isFetched() || ! $refresh)) {
            return 'kept';
        }

        $pieces = $this->requestFeed($date);

        if ($pieces === null) {
            return 'failed';
        }

        if (blank($pieces['title'])) {
            return 'empty';
        }

        $day = $existing ?? new LiturgicalDay([
            'liturgical_date' => $date,
            'status' => (bool) config('parish.liturgy_feed.publish', true),
        ]);

        $day->fill([
            'title' => mb_substr($this->feedText($pieces['title']), 0, 190),
            // The feed names the celebration but carries neither its rank nor its
            // colour. Both are read off the title and the season, which is right
            // for the ordinary run of days; a feast in a different colour is
            // corrected by saving the day by hand, which makes it the parish's own.
            'day_rank' => $this->rankFromTitle($pieces['title']),
            'liturgical_colour' => $this->colourFromTitle($pieces['title']),
            'saint_name' => $this->saintsFrom($pieces['saint_name']),
            'reflection' => $this->feedHtml($pieces['reflection']),
            'reflection_author' => mb_substr($this->feedText($pieces['reflection_author']), 0, 190) ?: null,
            'gospel_theme' => mb_substr($this->feedText($pieces['gospel_theme']), 0, 255) ?: null,
            'content_source' => LiturgySourceEnum::EVANGELIZO,
        ]);

        foreach (['first_reading', 'psalm', 'second_reading', 'gospel'] as $reading) {
            $day->{$reading} = mb_substr($this->feedText($pieces[$reading]), 0, 120) ?: null;
            $day->{$reading.'_text'} = $this->feedHtml($pieces[$reading.'_text']);
        }

        // The story and picture of the day's first saint. Optional: a day whose
        // saint page will not load is still saved, just without them.
        $saint = $this->saintDetails($pieces['saint_name']);
        $day->saint_summary = $saint['summary'];
        $day->saint_image = $saint['image'];

        $day->save();

        return $existing ? 'refreshed' : 'fetched';
    }

    /**
     * Every piece of one day, keyed by the column it fills, or null when any
     * request failed.
     *
     * The pieces go out one after another, not together: thirteen requests at
     * once for each of seven days is what the feed answers with 429 Too Many
     * Requests.
     *
     * @return array<string, string>|null
     */
    private function requestFeed(string $date): ?array
    {
        $url = (string) config('parish.liturgy_feed.url');
        $lang = (string) config('parish.liturgy_feed.lang', 'AM');
        $feedDate = str_replace('-', '', $date);
        $pieces = [];

        foreach (self::FEED_PARTS as $column => $part) {
            $response = $this->feedGet($url, array_filter([
                'date' => $feedDate,
                'type' => $part[0],
                'lang' => $lang,
                'content' => $part[1],
            ]));

            if (! $response?->successful()) {
                Log::channel('ezeh')->warning('Readings feed request failed', [
                    'date' => $date,
                    'piece' => $column,
                    'error' => $response?->status() ?? 'connection',
                ]);

                return null;
            }

            $pieces[$column] = trim($response->body());
        }

        return $pieces;
    }

    /**
     * One request to the feed, paced and patient: a short pause before each,
     * and a 429 or a dropped connection is tried again with a growing wait.
     * Null only when the connection never came up.
     *
     * @param  array<string, mixed>  $query
     */
    private function feedGet(string $url, array $query = []): ?Response
    {
        usleep(250_000);

        try {
            return Http::timeout(15)
                ->retry(3, fn (int $attempt) => $attempt * 3000, fn (\Throwable $e) => $e instanceof ConnectionException
                    || ($e instanceof RequestException && $e->response->status() === 429), throw: false)
                ->get($url, $query);
        } catch (ConnectionException) {
            return null;
        }
    }

    /**
     * The story and picture of the first saint the feed names for the day.
     *
     * The saint piece links each name to the feed's own page for that saint;
     * the first is the day's principal one. That page is an old table layout
     * with the picture first, then the story, then a copyright line, so only
     * the story's paragraphs are kept, stripped of every attribute and inline
     * style, and run through the same sanitiser as anything an editor types.
     * The credit is given on the saint page instead.
     *
     * @return array{summary: ?string, image: ?string}
     */
    private function saintDetails(string $piece): array
    {
        $none = ['summary' => null, 'image' => null];

        if (! preg_match('/<a\b[^>]*\bhref\s*=\s*"([^"]*display_saint[^"]*)"/i', $piece, $link)) {
            return $none;
        }

        $feed = parse_url((string) config('parish.liturgy_feed.url'));
        $href = html_entity_decode($link[1], ENT_QUOTES | ENT_HTML5);
        $url = str_starts_with($href, 'http') ? $href : ($feed['scheme'] ?? 'https').'://'.($feed['host'] ?? '').'/'.ltrim($href, '/');

        // The query goes in as an array: an explicit query option, even an
        // empty one, replaces whatever query string the URL itself carries.
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $response = $this->feedGet(strtok($url, '?'), $query);

        if (! $response?->successful()) {
            Log::channel('ezeh')->warning('Saint page request failed', ['url' => $url, 'error' => $response?->status() ?? 'connection']);

            return $none;
        }

        // Everything after the saint's name, up to the copyright line.
        $page = $response->body();
        $start = stripos($page, '</h3>');
        if ($start === false) {
            return $none;
        }

        $body = substr($page, $start + 5);
        $end = stripos($body, '©Evangelizo') ?: stripos($body, '&copy;Evangelizo');
        $body = $end === false ? $body : substr($body, 0, $end);

        preg_match('/<img\b[^>]*\bsrc\s*=\s*"(https:\/\/[^"]+)"/i', $body, $image);

        $html = strip_tags($body, '<p><br><strong><b><em><i><ul><ol><li><blockquote>');
        $html = preg_replace('/<(\w+)\s[^>]*>/', '<$1>', $html);
        $html = preg_replace('/(&nbsp;|\x{00A0})+/u', ' ', $html);
        $html = preg_replace('/<p>\s+/', '<p>', $html);
        $html = preg_replace('/<(strong|b|em|i)>\s*<\/\1>\s*/i', '', $html);
        $html = preg_replace('/<p>\s*(<br\s*\/?>\s*)*<\/p>/i', '', $html);
        $html = preg_replace('/^(<br\s*\/?>\s*)+|(<br\s*\/?>\s*)+$/i', '', trim($html));

        $words = trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5));

        return [
            'summary' => $words === '' ? null : $this->sanitize($html),
            'image' => isset($image[1]) && mb_strlen($image[1]) <= 255 ? $image[1] : null,
        ];
    }

    /**
     * A one-line piece - a title, a citation, an author - as plain text.
     */
    private function feedText(string $piece): string
    {
        return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($piece), ENT_QUOTES | ENT_HTML5)));
    }

    /**
     * A reading or the commentary, as stored rich text. The feed sends plain text
     * with line breaks, sometimes with a link or a <br> of its own; either way it
     * goes through the same sanitiser as anything an editor types. The copyright
     * line the feed appends to each reading is kept: it is the attribution. The
     * "subscribe here" line after it is the feed's advert, not ours, and goes.
     */
    private function feedHtml(string $piece): ?string
    {
        $piece = preg_replace('/(<br\s*\/?>\s*)*To receive the Gospel every morning.*$/is', '', $piece);
        $piece = preg_replace('/(<br\s*\/?>\s*){2,}(Copyright)/i', '<br />$2', $piece);

        // A reading the day does not have - the second reading on a weekday -
        // still comes back carrying the copyright line, and nothing else.
        $words = trim(html_entity_decode(strip_tags(preg_replace('/Copyright\s*©.*$/is', '', $piece)), ENT_QUOTES | ENT_HTML5));

        if ($words === '') {
            return null;
        }

        $html = preg_match('/<(br|p)\b/i', $piece)
            ? $piece
            : '<p>'.nl2br(trim($piece)).'</p>';

        return $this->sanitize($html);
    }

    /**
     * The saints of the day. The feed sends each as a link to its own page, with
     * any saint it has no page for as bare text after them; the names are kept and
     * the links are not.
     */
    private function saintsFrom(string $piece): ?string
    {
        preg_match_all('/<a\b[^>]*>(.*?)<\/a>/is', $piece, $links);

        $names = collect($links[1])
            ->push(preg_replace('/<a\b[^>]*>.*?<\/a>/is', '', $piece))
            ->map(fn (string $name) => $this->feedText($name))
            ->filter()
            ->implode('; ');

        return $names === '' ? null : mb_substr($names, 0, 190);
    }

    /**
     * Whole words only: "Lent" must not match a St Valentine.
     */
    private function titleSays(string $title, string $words): bool
    {
        return (bool) preg_match('/\b('.$words.')\b/iu', $title);
    }

    private function rankFromTitle(string $title): LiturgicalRankEnum
    {
        return match (true) {
            $this->titleSays($title, 'solemnity') => LiturgicalRankEnum::SOLEMNITY,
            $this->titleSays($title, 'sunday') => LiturgicalRankEnum::SUNDAY,
            $this->titleSays($title, 'feast') => LiturgicalRankEnum::FEAST,
            $this->titleSays($title, 'optional memorial') => LiturgicalRankEnum::OPTIONAL_MEMORIAL,
            $this->titleSays($title, 'memorial') => LiturgicalRankEnum::MEMORIAL,
            default => LiturgicalRankEnum::WEEKDAY,
        };
    }

    private function colourFromTitle(string $title): LiturgicalColourEnum
    {
        return match (true) {
            $this->titleSays($title, 'palm sunday|good friday|pentecost') => LiturgicalColourEnum::RED,
            $this->titleSays($title, 'gaudete|laetare') => LiturgicalColourEnum::ROSE,
            $this->titleSays($title, 'advent|lent|ash wednesday') => LiturgicalColourEnum::VIOLET,
            $this->titleSays($title, 'easter|christmas|octave') => LiturgicalColourEnum::WHITE,
            default => LiturgicalColourEnum::GREEN,
        };
    }
}
