<?php

namespace Xsamratx\ElementFlow\Storage;

use Illuminate\Filesystem\Filesystem;

/**
 * Saves traces as plain JSON files. No database, no migrations.
 *
 * storage/element-flow/
 *   20261201-112530-ab12/        <- one folder per Alt+click
 *     element.json              <- what you clicked + what the source scan found
 *     request-....json          <- one file per server request that click caused
 *     pinned                    <- exists = keep this trace forever
 */
class TraceStore
{
    public function __construct(private Filesystem $files, private string $path, private int $keep = 50)
    {
    }

    public static function newId(): string
    {
        return date('Ymd-His').'-'.substr(bin2hex(random_bytes(3)), 0, 4);
    }

    public static function validId(mixed $id): bool
    {
        return is_string($id) && preg_match('~^[A-Za-z0-9_-]{6,40}$~', $id) === 1;
    }

    public function saveElement(string $id, array $element): void
    {
        $this->write($id, 'element.json', $element);
        $this->prune(); // clicks that never reach Laravel still count towards the limit
    }

    public function saveRequest(string $id, array $request): void
    {
        // Time in microseconds + a counter, so files sort in the order the requests finished.
        static $sequence = 0;
        $name = sprintf('request-%s-%04d-%s.json', str_replace('.', '', sprintf('%.6F', microtime(true))), ++$sequence % 10000, bin2hex(random_bytes(2)));
        $this->write($id, $name, $request);
        $this->prune();
    }

    public function exists(string $id): bool
    {
        return self::validId($id) && is_dir($this->dir($id));
    }

    /**
     * One full trace: the element (if recorded from a browser click) and all its requests.
     */
    public function find(string $id): ?array
    {
        if (! $this->exists($id)) {
            return null;
        }

        $dir = $this->dir($id);
        $requests = [];

        foreach (glob($dir.'/request-*.json') ?: [] as $file) {
            $requests[] = $this->read($file);
        }

        return [
            'id' => $id,
            'pinned' => is_file($dir.'/pinned'),
            'created_at' => date('c', (int) @filemtime($dir)),
            'element' => is_file($dir.'/element.json') ? $this->read($dir.'/element.json') : null,
            'requests' => array_values(array_filter($requests)),
        ];
    }

    /**
     * All traces, newest first.
     */
    public function all(): array
    {
        $ids = array_map('basename', $this->traceDirs());
        rsort($ids);

        return array_values(array_filter(array_map(fn ($id) => $this->find($id), $ids)));
    }

    /**
     * Only real trace folders. Anything else that happens to sit in the
     * storage folder is never listed, pruned or cleared: a wrong
     * ELEMENT_FLOW_STORAGE path must not delete somebody else's folders.
     *
     * @return string[]
     */
    private function traceDirs(): array
    {
        return array_values(array_filter(
            glob($this->path.'/*', GLOB_ONLYDIR) ?: [],
            fn ($dir) => self::validId(basename($dir))
                && (is_file($dir.'/element.json') || (glob($dir.'/request-*.json') ?: []) !== []),
        ));
    }

    public function latest(): ?array
    {
        return $this->all()[0] ?? null;
    }

    public function pin(string $id, bool $pinned = true): void
    {
        if (! $this->exists($id)) {
            return;
        }

        $pinned ? $this->files->put($this->dir($id).'/pinned', date('c')) : $this->files->delete($this->dir($id).'/pinned');
    }

    public function delete(string $id): void
    {
        if ($this->exists($id)) {
            $this->files->deleteDirectory($this->dir($id));
        }
    }

    /**
     * Remove all traces. Pinned ones stay unless $includePinned is true.
     */
    public function clear(bool $includePinned = false): int
    {
        $count = 0;

        foreach ($this->traceDirs() as $dir) {
            if ($includePinned || ! is_file($dir.'/pinned')) {
                $this->files->deleteDirectory($dir);
                $count++;
            }
        }

        return $count;
    }

    /**
     * Keep only the newest N unpinned traces.
     */
    public function prune(): void
    {
        $unpinned = array_filter($this->traceDirs(), fn ($dir) => ! is_file($dir.'/pinned'));
        rsort($unpinned);

        foreach (array_slice($unpinned, max(1, $this->keep)) as $dir) {
            $this->files->deleteDirectory($dir);
        }
    }

    private function write(string $id, string $file, array $data): void
    {
        if (! self::validId($id)) {
            return;
        }

        $this->ensureStorage();
        $this->files->ensureDirectoryExists($this->dir($id));
        $this->files->put($this->dir($id).'/'.$file, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
    }

    private function read(string $file): ?array
    {
        $data = json_decode((string) @file_get_contents($file), true);

        return is_array($data) ? $data : null;
    }

    private function dir(string $id): string
    {
        return $this->path.'/'.$id;
    }

    /**
     * Traces can contain request data, so they must never end up in git.
     */
    private function ensureStorage(): void
    {
        if (! is_file($this->path.'/.gitignore')) {
            $this->files->ensureDirectoryExists($this->path);
            $this->files->put($this->path.'/.gitignore', "*\n!.gitignore\n");
        }
    }
}
