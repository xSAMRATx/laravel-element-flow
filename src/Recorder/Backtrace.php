<?php

namespace Xsamratx\ElementFlow\Recorder;

use Xsamratx\ElementFlow\Support\Paths;

/**
 * Answers "which line of MY code caused this?".
 *
 * When a query runs, PHP's backtrace is full of framework files. We skip
 * everything in vendor/ (and this package) and keep only your own files,
 * closest first. That list is the exact path your code took.
 */
class Backtrace
{
    /**
     * @return array<int, array{file: string, line: int|null, in: string|null}>
     */
    public static function appFrames(int $limit = 6): array
    {
        $trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 80);
        $frames = [];

        foreach ($trace as $i => $frame) {
            if (empty($frame['file']) || ! self::isAppFile($frame['file'])) {
                continue;
            }

            $original = Paths::originalViewPath($frame['file']);
            $isView = $original !== $frame['file'];

            $frames[] = [
                'file' => Paths::relative($original),
                // Line numbers inside compiled Blade files don't match the .blade.php file.
                'line' => $isView ? null : (int) ($frame['line'] ?? 0),
                // The function this line belongs to is the NEXT frame's function.
                'in' => $isView ? 'view' : self::functionName($trace[$i + 1] ?? []),
            ];

            if (count($frames) >= $limit) {
                break;
            }
        }

        return $frames;
    }

    public static function isAppFile(string $file): bool
    {
        $file = Paths::normalize($file);

        if (str_contains($file, '/vendor/') || str_starts_with($file, Paths::normalize(dirname(__DIR__)).'/')) {
            return false;
        }

        // The front controller and artisan are at the bottom of every trace and say nothing useful.
        return ! in_array($file, [Paths::normalize(public_path('index.php')), Paths::normalize(base_path('artisan'))], true);
    }

    private static function functionName(array $frame): ?string
    {
        if (empty($frame['function'])) {
            return null;
        }

        $function = str_contains($frame['function'], '{closure') ? 'closure' : $frame['function'];

        return isset($frame['class']) ? $frame['class'].'@'.$function : $function;
    }
}
