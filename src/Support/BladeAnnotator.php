<?php

namespace Xsamratx\ElementFlow\Support;

/**
 * Adds data-ef-src="file:line" to HTML tags in Blade views (local development only).
 *
 *   <button class="btn">Save</button>
 * becomes
 *   <button data-ef-src="resources/views/cv/edit.blade.php:42" class="btn">Save</button>
 *
 * With this, Alt+click knows the EXACT line of the element instead of guessing.
 * It only touches normal body tags at the start of a line or right after
 * another tag, and never touches <script>, <style>, @verbatim or components.
 */
class BladeAnnotator
{
    private const TAGS = 'a|button|input|select|textarea|form|label|img|div|span|p|li|ul|ol|tr|td|th|table|section|article|nav|header|footer|main|aside|h[1-6]|option|summary|details|i|svg';

    public static function annotate(string $template, ?string $path): string
    {
        if (! $path || str_contains($template, '@verbatim')) {
            return $template;
        }

        $relative = Paths::relative($path);
        $ownViews = str_replace('\\', '/', dirname(__DIR__, 2).'/resources/views');

        // Only your own views: not vendor packages, not Element Flow's own screens.
        if (str_starts_with($relative, 'vendor/') || str_starts_with(str_replace('\\', '/', $path), $ownViews)) {
            return $template;
        }

        $masked = self::maskBlocks($template);

        // Collect positions first, then insert from the end so earlier positions stay valid.
        preg_match_all('~(?:^[ \t]*|(?<=>))<('.self::TAGS.')(?=[\s>/])~mi', $masked, $matches, PREG_OFFSET_CAPTURE);

        foreach (array_reverse($matches[1]) as [$tag, $offset]) {
            $insertAt = $offset + strlen($tag);
            $line = substr_count($template, "\n", 0, $offset) + 1;
            $template = substr($template, 0, $insertAt).' data-ef-src="'.htmlspecialchars($relative.':'.$line, ENT_QUOTES, 'UTF-8').'"'.substr($template, $insertAt);
        }

        return $template;
    }

    /**
     * Replace script/style/comment/php blocks with spaces of the same length,
     * so we never annotate inside them but offsets and line numbers stay the same.
     */
    private static function maskBlocks(string $template): string
    {
        return preg_replace_callback('~<script\b.*?</script>|<style\b.*?</style>|\{\{--.*?--\}\}|@php.*?@endphp|<\?php.*?\?>|<!--.*?-->~si',
            fn ($m) => preg_replace('~[^\n]~', ' ', $m[0]),
            $template
        );
    }
}
