<?php

namespace Xsamratx\ElementFlow\Support;

/**
 * Small helpers for showing file paths and building editor links.
 */
class Paths
{
    /**
     * "D:\app\app\Http\X.php" -> "app/Http/X.php" (relative to the project when possible).
     */
    public static function relative(?string $file): ?string
    {
        if ($file === null || $file === '') {
            return $file;
        }

        $file = self::normalize($file);
        $base = rtrim(self::normalize(base_path()), '/').'/';

        return str_starts_with($file, $base) ? substr($file, strlen($base)) : $file;
    }

    /**
     * Full path on the developer's computer (handles Docker/WSL path mapping).
     */
    public static function local(string $file): string
    {
        $file = self::normalize($file);
        $base = rtrim(self::normalize(base_path()), '/');

        if (! self::isAbsolute($file)) {
            $file = $base.'/'.$file;
        }

        $localBase = config('element-flow.local_path');

        if ($localBase && str_starts_with($file, $base.'/')) {
            $file = rtrim(self::normalize($localBase), '/').substr($file, strlen($base));
        }

        return $file;
    }

    /**
     * A link that opens the file at the line in the configured editor.
     *
     *   Windows: vscode://file/D:/SAMRAT/PROJECTS/app/routes/web.php:12
     *   Linux:   vscode://file/home/samrat/www/app/routes/web.php:12
     */
    public static function editorLink(?string $file, ?int $line = null): ?string
    {
        if (! $file) {
            return null;
        }

        $path = self::local($file);
        $line = max(1, (int) $line);

        // "/home/x" and "D:/x" both become "/home/x" and "/D:/x", so every link has one slash after "file".
        $slashed = str_starts_with($path, '/') ? $path : '/'.$path;

        return match (config('element-flow.editor', 'vscode')) {
            'cursor' => 'cursor://file'.self::encodePath($slashed).':'.$line,
            'phpstorm' => 'phpstorm://open?file='.self::encodePath($path).'&line='.$line,
            'idea' => 'idea://open?file='.self::encodePath($path).'&line='.$line,
            'sublime' => 'subl://open?url=file://'.self::encodePath($slashed).'&line='.$line,
            default => 'vscode://file'.self::encodePath($slashed).':'.$line,
        };
    }

    /**
     * Encode only what would break a link (spaces, #, ?, %, non-English letters...).
     * Slashes and the ":" after a Windows drive letter stay readable.
     */
    public static function encodePath(string $path): string
    {
        return str_replace(['%2F', '%3A'], ['/', ':'], rawurlencode($path));
    }

    public static function normalize(string $path): string
    {
        return str_replace('\\', '/', $path);
    }

    public static function isAbsolute(string $path): bool
    {
        return str_starts_with($path, '/') || preg_match('~^[A-Za-z]:/~', $path) === 1;
    }

    /**
     * Compiled Blade files live in storage/framework/views. Laravel writes the
     * original path at the end of each compiled file, so we can point the user
     * at the real .blade.php file instead.
     */
    public static function originalViewPath(string $file): string
    {
        $normalized = self::normalize($file);
        $compiledDir = self::normalize((string) config('view.compiled', storage_path('framework/views')));

        if (! str_starts_with($normalized, rtrim($compiledDir, '/').'/') || ! is_file($file)) {
            return $file;
        }

        $tail = (string) @file_get_contents($file, false, null, max(0, filesize($file) - 600));

        return preg_match('~/\*\*PATH (.+?) ENDPATH\*\*/~', $tail, $m) ? $m[1] : $file;
    }

    /**
     * An error inside a Blade view points at the compiled PHP file in storage/framework/views.
     * This finds the real .blade.php file, and the line by looking for the same variable
     * in the original file (good enough to land on the right line in most cases).
     *
     * @return array{0: string, 1: int|null}
     */
    public static function originalViewLocation(string $file, ?int $line): array
    {
        $original = self::originalViewPath($file);

        if ($original === $file || ! $line) {
            return [$file, $line];
        }

        $compiledLine = (string) (file($file)[$line - 1] ?? '');

        // Best case: our Blade annotation left the exact source line on this tag.
        if (preg_match('~data-ef-src="[^"]+:(\d+)"~', $compiledLine, $m)) {
            return [$original, (int) $m[1]];
        }

        if (preg_match('~\$(?!__)[A-Za-z_][\w]*(?:(?:->|\?->)\w+|\[[^\]]+\])*~', $compiledLine, $m)) {
            foreach (file($original) ?: [] as $index => $text) {
                if (str_contains($text, $m[0])) {
                    return [$original, $index + 1];
                }
            }
        }

        return [$original, null];
    }
}
