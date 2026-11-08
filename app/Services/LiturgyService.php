<?php

namespace App\Services;

use App\Enums\LiturgicalColourEnum;
use App\Enums\LiturgicalRankEnum;
use App\Enums\LiturgySourceEnum;
use App\Models\LiturgicalDay;
use App\Traits\WithRichTextSanitizer;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Database\UniqueConstraintViolationException;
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
        'first_reading_text', 'psalm_text', 'second_reading_text', 'alleluia_text', 'gospel_text',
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
            'second_reading' => '', 'second_reading_text' => '', 'alleluia' => '', 'alleluia_text' => '',
            'gospel' => '', 'gospel_text' => '',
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
            'alleluia' => ['nullable', 'string', 'max:120'],
            'alleluia_text' => ['nullable', 'string', 'max:5000'],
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
    // THE CALENDAR

    /**
     * Set the title, rank and colour of every fetched day between two dates
     * from Cathople's liturgical calendar.
     *
     * Neither readings feed states a colour, and Evangelizo names a memorial
     * ahead as the plain weekday ("Tuesday of the Thirty-second week" for St
     * Leo). Cathople has the celebration's proper name and colour. One request
     * per month in the span. A day the parish saved is left as the parish
     * wrote it, and a date Cathople does not have keeps what the feed gave.
     *
     * Cathople keeps the US calendar, and a US civil day (Thanksgiving) is no
     * celebration here: it is skipped, so the weekday keeps its own.
     *
     * Answers how many days changed, or null with no key or no answer.
     */
    public function syncCalendar(string $from, string $until): ?int
    {
        $key = (string) config('services.cathople.key');

        if ($key === '') {
            return null;
        }

        $calendar = [];
        $month = CarbonImmutable::parse($from)->startOfMonth();
        $last = CarbonImmutable::parse($until)->startOfMonth();

        while ($month <= $last) {
            $response = $this->cathopleGet($key, '/calendar/month', ['year' => $month->year, 'month' => $month->month, 'lang' => 'en']);

            if (! $response?->successful()) {
                Log::channel('ezeh')->warning('Cathople calendar request failed', [
                    'month' => $month->format('Y-m'),
                    'error' => $response?->status() ?? 'connection',
                ]);

                return null;
            }

            foreach ((array) $response->json('data.days', []) as $entry) {
                $title = $this->feedText((string) ($entry['title'] ?? ''));

                if (blank($entry['mass_date'] ?? null) || $title === '' || str_contains(strtolower($title), 'thanksgiving')) {
                    continue;
                }

                $calendar[$entry['mass_date']] = [
                    'title' => mb_substr($title, 0, 190),
                    'colour' => LiturgicalColourEnum::tryFrom(strtolower((string) ($entry['color'] ?? ''))),
                ];
            }

            $month = $month->addMonth();
        }

        $changed = 0;

        LiturgicalDay::query()
            ->where('content_source', '!=', LiturgySourceEnum::MANUAL)
            ->between($from, $until)
            ->get()
            ->each(function (LiturgicalDay $day) use ($calendar, &$changed) {
                $entry = $calendar[$day->liturgical_date->toDateString()] ?? null;

                if ($entry === null) {
                    return;
                }

                // The rank is read before the title is replaced: USCCB's "Memorial
                // of Saint Charles" and Evangelizo's "- Feast" say it, Cathople's
                // plain "Saint Charles Borromeo, Bishop" does not.
                $day->day_rank = $this->rankFromCalendar($entry['title'], $day->day_rank);
                $day->title = $entry['title'];
                $day->liturgical_colour = $entry['colour'] ?? $day->liturgical_colour;

                if ($day->isDirty()) {
                    $day->save();
                    $changed++;
                }
            });

        return $changed;
    }

    /**
     * The rank of a day Cathople names. A rank the feed already gave stands.
     * Otherwise: Cathople lists nothing below an obligatory memorial - an
     * optional one shows as the plain weekday - so a day it names for a saint
     * or a mystery, and not a week, is a memorial at least; the solemnities and
     * feasts are picked out by name.
     */
    private function rankFromCalendar(string $title, LiturgicalRankEnum $current): LiturgicalRankEnum
    {
        if ($current !== LiturgicalRankEnum::WEEKDAY) {
            return $current;
        }

        return match (true) {
            $this->titleSays($title, 'all saints|faithful departed|king of the universe|immaculate conception|nativity of the lord|mother of god|epiphany|ascension|pentecost|most holy trinity|body and blood|sacred heart|annunciation|assumption|peter and paul|nativity of saint john|saint joseph, spouse|easter sunday') => LiturgicalRankEnum::SOLEMNITY,
            $this->titleSays($title, 'sunday') => LiturgicalRankEnum::SUNDAY,
            $this->titleSays($title, 'apostles?|evangelist|dedication|presentation of the lord|transfiguration|exaltation|holy family|baptism of the lord|archangels|holy innocents|first martyr|conversion of saint paul|chair of saint peter|visitation|nativity of the blessed virgin|holy cross') => LiturgicalRankEnum::FEAST,
            $this->titleSays($title, 'week|weekday|advent|lent|octave|after epiphany|before epiphany|ash wednesday|holy thursday|good friday|holy saturday|easter vigil|december') => LiturgicalRankEnum::WEEKDAY,
            default => LiturgicalRankEnum::MEMORIAL,
        };
    }

    /**
     * One request to Cathople. Its own client rather than feedGet(): it wants
     * the key, and a 429 here means the month's allowance is spent - retrying
     * would only spend more of nothing.
     *
     * @param  array<string, mixed>  $query
     */
    private function cathopleGet(string $key, string $path, array $query): ?Response
    {
        try {
            return Http::timeout(15)
                ->withToken($key)
                ->acceptJson()
                ->retry(2, 2000, fn (\Throwable $e) => $e instanceof ConnectionException, throw: false)
                ->get(rtrim((string) config('services.cathople.url'), '/').$path, $query);
        } catch (ConnectionException) {
            return null;
        }
    }

    // ||||||||||||||||||||||||||||||||||||||||||||||||
    // THE USCCB FEED

    /**
     * Lay the USCCB's readings over the days its RSS carries - the last ten.
     *
     * The feed is the lectionary as printed: the psalm with its refrain, the
     * stanzas where they fall, the Alleluia verse, citations in the American
     * form. Evangelizo fills days ahead, which this feed never has; once the
     * USCCB publishes a day, its readings replace Evangelizo's and the saint
     * and reflection stay. A day the parish entered or saved is left alone,
     * and a date the feed has but nobody has filled yet is created.
     *
     * Answers the outcome per date (written, created, kept, incomplete), or
     * null when the feed could not be read.
     *
     * @return array<string, string>|null
     */
    public function fetchFromUsccb(): ?array
    {
        $response = $this->feedGet((string) config('parish.liturgy_feed.usccb.url'));

        $rss = $response?->successful() ? @simplexml_load_string($response->body()) : false;

        if (! $rss instanceof \SimpleXMLElement || ! isset($rss->channel->item)) {
            Log::channel('ezeh')->warning('USCCB feed request failed', ['error' => $response?->status() ?? 'connection']);

            return null;
        }

        $outcomes = [];

        foreach ($rss->channel->item as $item) {
            // .../readings/110726.cfm; Christmas and the Vigil add a suffix
            // (122526-Night.cfm). The first item for a date is the one kept.
            if (! preg_match('/readings\/(\d{2})(\d{2})(\d{2})[^\/]*\.cfm/i', (string) $item->link, $m)) {
                continue;
            }

            $date = "20{$m[3]}-{$m[1]}-{$m[2]}";

            if (isset($outcomes[$date])) {
                continue;
            }

            $outcomes[$date] = $this->writeUsccbDay($date, (string) $item->title, (string) $item->description);
        }

        return $outcomes;
    }

    private function writeUsccbDay(string $date, string $title, string $html): string
    {
        $readings = $this->usccbReadings($html);

        if (blank($readings['first_reading'] ?? null) || blank($readings['gospel'] ?? null)) {
            return 'incomplete';
        }

        $existing = LiturgicalDay::query()->onDate($date)->first();

        if ($existing && ! $existing->content_source->isFetched()) {
            return 'kept';
        }

        $title = $this->feedText($title);
        $day = $existing ?? new LiturgicalDay([
            'liturgical_date' => $date,
            'title' => mb_substr($title, 0, 190),
            'day_rank' => $this->rankFromTitle($title),
            'liturgical_colour' => $this->colourFromTitle($title),
            'status' => (bool) config('parish.liturgy_feed.publish', true),
        ]);

        foreach (['first_reading', 'psalm', 'second_reading', 'alleluia', 'gospel'] as $reading) {
            $day->{$reading} = $readings[$reading] ?? null;
            $day->{$reading.'_text'} = $readings[$reading.'_text'] ?? null;
        }

        $day->content_source = LiturgySourceEnum::USCCB;

        if (! $this->saveFetched($day)) {
            return 'kept';
        }

        return $existing ? 'written' : 'created';
    }

    /**
     * One RSS item's readings, keyed by column. Each reading is an <h4> holding
     * its name and a linked citation, then its text, up to the next <h4>; the
     * lectionary's copyright notice closes the item after " - - -". Where a
     * reading is given twice - a choice of Gospels - the first is kept.
     *
     * @return array<string, string>
     */
    private function usccbReadings(string $html): array
    {
        $html = preg_split('/\s-\s-\s-/', $html)[0];
        $readings = [];

        foreach (preg_split('/(?=<h4\b)/i', $html) as $chunk) {
            if (! preg_match('/^<h4\b[^>]*>(.*?)<\/h4>(.*)$/is', trim($chunk), $parts)) {
                continue;
            }

            preg_match('/<a\b[^>]*>(.*?)<\/a>/is', $parts[1], $cite);
            $name = strtolower($this->feedText(preg_replace('/<a\b.*$/is', '', $parts[1])));

            $column = match (true) {
                (bool) preg_match('/^reading\s*(1|i)\b/', $name) => 'first_reading',
                (bool) preg_match('/^reading\s*(2|ii)\b/', $name) => 'second_reading',
                str_starts_with($name, 'responsorial psalm') => 'psalm',
                (bool) preg_match('/^(alleluia|verse before the gospel|gospel acclamation)/', $name) => 'alleluia',
                str_starts_with($name, 'gospel') => 'gospel',
                default => null,
            };

            if ($column === null || isset($readings[$column])) {
                continue;
            }

            $words = trim(html_entity_decode(strip_tags($parts[2]), ENT_QUOTES | ENT_HTML5));

            $readings[$column] = mb_substr($this->feedText($cite[1] ?? ''), 0, 120);
            $readings[$column.'_text'] = $words === '' ? null : $this->sanitize(trim($parts[2]));
        }

        return array_filter($readings, fn ($value) => filled($value));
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

        // A day the USCCB feed created before this one reached it has readings
        // and nothing else - no saint, no reflection. That is not a filled day,
        // and is filled now, whatever $refresh says; its readings stay.
        $usccbOnly = $existing?->content_source === LiturgySourceEnum::USCCB
            && blank($existing->saint_name) && blank($existing->reflection);

        if ($existing && ! $usccbOnly && (! $existing->content_source->isFetched() || ! $refresh)) {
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

        // Readings the USCCB feed has already laid over this day are the better
        // copy, and a refresh must not put Evangelizo's back.
        if ($existing?->content_source !== LiturgySourceEnum::USCCB) {
            foreach (['first_reading', 'psalm', 'second_reading', 'gospel'] as $reading) {
                $day->{$reading} = mb_substr($this->feedText($pieces[$reading]), 0, 120) ?: null;
                $day->{$reading.'_text'} = $this->feedHtml($pieces[$reading.'_text']);
            }
        } else {
            $day->content_source = LiturgySourceEnum::USCCB;
        }

        // The story and picture of the day's first saint. Optional: a day whose
        // saint page will not load is still saved, just without them.
        $saint = $this->saintDetails($pieces['saint_name']);
        $day->saint_summary = $saint['summary'];
        $day->saint_image = $saint['image'];

        if (! $this->saveFetched($day)) {
            return 'kept';
        }

        return $existing ? 'refreshed' : 'fetched';
    }

    /**
     * Save a day a feed filled. A new day can lose a race: fetching it takes
     * seconds, and in that time another run - the seeder beside the scheduler,
     * the two feeds side by side - may have saved the same date. The unique
     * date refuses the second insert; that day is then simply already there,
     * and false says so.
     */
    private function saveFetched(LiturgicalDay $day): bool
    {
        try {
            $day->save();

            return true;
        } catch (UniqueConstraintViolationException) {
            return false;
        }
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
                // null, not [], when there is none: an empty query option wipes the
                // query string the URL carries.
                ->get($url, $query ?: null);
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
     * line the feed appends to each reading goes: the readings page prints the
     * notice once, under all of them, rather than four times. The "subscribe
     * here" line after it is the feed's advert, not ours, and goes too.
     */
    private function feedHtml(string $piece): ?string
    {
        $piece = preg_replace('/(<br\s*\/?>\s*)*To receive the Gospel every morning.*$/is', '', $piece);
        $piece = trim(preg_replace('/(<br\s*\/?>\s*)*Copyright\s*©.*$/is', '', $piece));

        // A reading the day does not have - the second reading on a weekday -
        // still comes back carrying the copyright line, and nothing else.
        $words = trim(html_entity_decode(strip_tags($piece), ENT_QUOTES | ENT_HTML5));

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
            $this->titleSays($title, 'palm sunday|good friday|pentecost|martyrs?|apostles?|exaltation of the holy cross') => LiturgicalColourEnum::RED,
            $this->titleSays($title, 'gaudete|laetare') => LiturgicalColourEnum::ROSE,
            $this->titleSays($title, 'advent|lent|ash wednesday|faithful departed|all souls') => LiturgicalColourEnum::VIOLET,
            $this->titleSays($title, 'easter|christmas|octave|all saints|christ the king|epiphany|baptism of the lord|holy trinity|body and blood|immaculate|assumption|annunciation|holy family|transfiguration|blessed virgin mary|dedication') => LiturgicalColourEnum::WHITE,
            default => LiturgicalColourEnum::GREEN,
        };
    }
}
