<?php

namespace Database\Seeders;

use App\Services\BlogService;
use Illuminate\Database\Seeder;

/**
 * A seeder that writes rich-text bodies - the prayer book, the teachings -
 * from a plain format that stays readable in the seeder file:
 *
 * - a blank line starts a paragraph, and a single line break stays one;
 * - a line opening with "## " is a heading, and the lines under it in the
 *   same block are the paragraph that follows;
 * - "**bold**" for responses and "_italic_" for rubrics, as in a missalette.
 *
 * The result goes through the same sanitiser as anything an editor types,
 * so a seeded body and an edited one are the same kind of HTML.
 */
abstract class RichTextSeeder extends Seeder
{
    protected function html(string $text): string
    {
        $blocks = preg_split('/\n\s*\n/', trim(str_replace("\r\n", "\n", $text)));

        $html = collect($blocks)
            ->map(function (string $block) {
                $lines = explode("\n", trim($block));
                $heading = '';

                if (str_starts_with($lines[0], '## ')) {
                    $heading = '<h3>'.e(trim(substr(array_shift($lines), 3))).'</h3>';
                }

                if (! $lines) {
                    return $heading;
                }

                return $heading.'<p>'.implode('<br>', array_map(fn (string $line) => $this->inline(trim($line)), $lines)).'</p>';
            })
            ->implode('');

        return app(BlogService::class)->sanitize($html);
    }

    /**
     * Escape a line, then let "**bold**" and "_italic_" through.
     */
    protected function inline(string $line): string
    {
        $line = e($line);
        $line = preg_replace('/\*\*(.+?)\*\*/', '<strong>$1</strong>', $line);

        return preg_replace('/(?<![\w])_(.+?)_(?![\w])/', '<em>$1</em>', $line);
    }
}
