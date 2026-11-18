<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * The latest stories from Vatican News, read from its public RSS feed.
 *
 * Nothing is written to the database. The parsed feed is held in the cache for
 * a day, so one visitor a day waits on the Vatican's server and the rest are
 * answered from memory. The stories are theirs: the page shows the headline,
 * their summary and their picture, and links out for the article itself.
 */
#[Singleton]
class VaticanNewsService
{
    public const FEED_URL = 'https://www.vaticannews.va/en.rss.xml';

    protected const CACHE_KEY = 'vatican-news.latest';

    /**
     * The newest stories, newest first, each an array of title, summary, link,
     * image and published_at.
     *
     * A failed fetch is cached too, but only for half an hour: while their
     * server is down every visit would otherwise wait out the timeout, and a
     * day-long blank would outlast the outage.
     *
     * @return Collection<int, array{title: string, summary: string, link: string, image: ?string, published_at: ?string}>
     */
    public function latest(int $limit = 24): Collection
    {
        $items = Cache::get(self::CACHE_KEY);

        if (! \is_array($items)) {
            $items = $this->fetch();
            Cache::put(self::CACHE_KEY, $items ?? [], $items ? now()->addDay() : now()->addMinutes(30));
        }

        return collect($items ?? [])->take($limit);
    }

    /**
     * Read and parse the feed. Null when it cannot be reached or read.
     */
    protected function fetch(): ?array
    {
        try {
            $response = Http::timeout(10)->get(self::FEED_URL);
        } catch (ConnectionException) {
            return null;
        }

        if (! $response->successful()) {
            return null;
        }

        $xml = @simplexml_load_string($response->body(), options: LIBXML_NOCDATA | LIBXML_NONET);

        if (! $xml || ! isset($xml->channel->item)) {
            return null;
        }

        $items = [];

        foreach ($xml->channel->item as $item) {
            $link = trim((string) $item->link);

            // Only ever link to their own site: the href is printed on our page.
            if (! str_starts_with($link, 'https://www.vaticannews.va/')) {
                continue;
            }

            $image = (string) ($item->children('media', true)->content?->attributes()?->url ?? '');

            $items[] = [
                'title' => html_entity_decode(trim((string) $item->title), ENT_QUOTES | ENT_HTML5),
                'summary' => $this->summary((string) $item->description),
                'link' => $link,
                'image' => str_starts_with($image, 'https://') ? $image : null,
                'published_at' => $this->date((string) $item->pubDate),
            ];
        }

        return $items ?: null;
    }

    /**
     * The description as plain text. Each one ends in a "Read all" link back
     * to the article, which the card already is.
     */
    protected function summary(string $html): string
    {
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5);
        $text = preg_replace('/\s*Read all\s*$/u', '', trim(preg_replace('/\s+/u', ' ', $text)));

        return (string) str($text)->limit(220);
    }

    protected function date(string $value): ?string
    {
        try {
            return filled($value) ? CarbonImmutable::parse($value)->toIso8601String() : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
