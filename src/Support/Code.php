<?php

namespace Xsamratx\ElementFlow\Support;

use Closure;
use ReflectionFunction;
use ReflectionMethod;
use Throwable;

/**
 * Finds where code lives (file:line) and reads short code snippets.
 */
class Code
{
    /**
     * Location of a class method: ['file' => ..., 'line' => ..., 'end' => ...].
     */
    public static function method(?string $class, ?string $method): ?array
    {
        if (! $class || ! $method) {
            return null;
        }

        try {
            $reflection = new ReflectionMethod($class, $method);

            return self::location($reflection->getFileName(), $reflection->getStartLine(), $reflection->getEndLine());
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Location of a closure (for example a route written as Route::get('/', function () {...})).
     */
    public static function closure(Closure $closure): ?array
    {
        try {
            $reflection = new ReflectionFunction($closure);

            return self::location($reflection->getFileName(), $reflection->getStartLine(), $reflection->getEndLine());
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Read lines $start..$end of a file (at most $max lines), keyed by line number.
     */
    public static function snippet(?string $file, ?int $start, ?int $end = null, int $max = 40): array
    {
        if (! $file || ! $start) {
            return [];
        }

        $path = Paths::isAbsolute(Paths::normalize($file)) ? $file : base_path($file);

        if (! is_file($path)) {
            return [];
        }

        $lines = @file($path, FILE_IGNORE_NEW_LINES) ?: [];
        $end = min($end ?? $start, $start + $max - 1, count($lines));
        $out = [];

        for ($n = $start; $n <= $end; $n++) {
            $out[$n] = rtrim($lines[$n - 1] ?? '');
        }

        return $out;
    }

    private static function location(string|false $file, int|false $start, int|false $end): ?array
    {
        if (! $file) {
            return null;
        }

        return ['file' => Paths::relative($file), 'line' => (int) $start, 'end' => (int) $end];
    }
}
