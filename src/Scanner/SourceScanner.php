<?php

namespace Xsamratx\ElementFlow\Scanner;

use Symfony\Component\Finder\Finder;
use Throwable;
use Xsamratx\ElementFlow\Support\Paths;

/**
 * Searches your source files for the element you clicked.
 *
 * This is "found by scanning": smart text search, not a guarantee.
 * It answers four questions:
 *   1. Where is this element written?        (Blade / Vue / React / HTML)
 *   2. Which CSS rules style it?              (#id and .class selectors)
 *   3. Which JavaScript uses it?              (getElementById, querySelector, jQuery, @click, onClick...)
 *   4. What does the click handler do?        (its code, the functions it calls, the server calls it makes)
 */
class SourceScanner
{
    private const TEMPLATE_EXT = ['blade.php', 'html', 'vue', 'jsx', 'tsx', 'svelte'];

    private const SCRIPT_EXT = ['js', 'mjs', 'ts', 'jsx', 'tsx'];

    private const STYLE_EXT = ['css', 'scss', 'sass', 'less'];

    /** Words that look like function calls but are not your functions. */
    private const NOT_FUNCTIONS = ['if', 'for', 'while', 'switch', 'catch', 'function', 'return', 'typeof', 'new', 'await', 'async',
        'console', 'alert', 'confirm', 'fetch', 'axios', 'require', 'import', 'setTimeout', 'setInterval', 'clearTimeout', 'parseInt',
        'parseFloat', 'Number', 'String', 'Boolean', 'Array', 'Object', 'JSON', 'Promise', 'Date', 'Math', 'then', 'catch', 'finally',
        'push', 'map', 'filter', 'forEach', 'reduce', 'find', 'includes', 'join', 'split', 'trim', 'toString', 'preventDefault',
        'stopPropagation', 'querySelector', 'querySelectorAll', 'getElementById', 'addEventListener', 'route', 'emit', '$emit',
        'get', 'post', 'put', 'patch', 'delete', 'log', 'error', 'warn', 'ref', 'reactive', 'computed', 'watch', 'nextTick',
        'useState', 'useEffect', 'useRef', 'useMemo', 'useCallback', 'append', 'set', 'has', 'replace', 'test', 'match', 'slice',
        'keys', 'values', 'entries', 'assign', 'stringify', 'parse', 'resolve', 'reject', 'focus', 'blur', 'click', 'submit',
        'remove', 'add', 'toggle', 'contains', 'show', 'hide', 'val', 'text', 'html', 'attr', 'data', 'css', 'on', 'off', 'each',
        'ajax', 'getJSON', 'visit', 'url', 'encodeURIComponent', 'FormData', 'URLSearchParams', 'Error', 'isNaN', 'toFixed', 'sort',
        'some', 'every', 'indexOf', 'concat', 'charAt', 'padStart', 'toLowerCase', 'toUpperCase', 'startsWith', 'endsWith', 'super', 'catch'];

    /** @var array<string, array<int, string>>|null file path => lines */
    private ?array $files = null;

    private array $seenFunctions = [];

    public function __construct(
        private array $paths,
        private array $ignoreDirs = ['node_modules', 'vendor'],
        private array $extensions = ['php', 'html', 'vue', 'js', 'ts', 'jsx', 'tsx', 'css', 'scss'],
        private int $maxKb = 500,
    ) {
    }

    public static function fromConfig(): self
    {
        $scan = (array) config('element-flow.scan', []);
        $paths = array_merge((array) ($scan['paths'] ?? ['resources']), (array) ($scan['extra_paths'] ?? []));

        return new self(
            array_map(fn ($p) => Paths::isAbsolute(Paths::normalize(trim($p))) ? trim($p) : base_path(trim($p)), array_filter($paths)),
            (array) ($scan['ignore_dirs'] ?? ['node_modules', 'vendor']),
            (array) ($scan['extensions'] ?? ['php', 'html', 'vue', 'js', 'ts', 'jsx', 'tsx', 'css', 'scss']),
            (int) ($scan['max_file_kb'] ?? 500),
        );
    }

    /**
     * @param  array{tag?: string, id?: string, classes?: array, text?: string, name?: string, href?: string, action?: string, src?: string}  $element
     */
    public function scan(array $element): array
    {
        $this->seenFunctions = [];

        try {
            $templates = $this->findTemplates($element);
            $jsUsage = $this->findJsUsage($element);
            $handlers = $this->findHandlers($templates, $jsUsage);
            [$css, $unstyled] = $this->findCss($element);

            return [
                'template' => $templates,
                'css' => $css,
                'classes_without_rules' => $unstyled,
                'js_usage' => $jsUsage,
                'handlers' => $handlers,
                'files_scanned' => count($this->files()),
            ];
        } catch (Throwable $e) {
            return ['error' => 'Scan failed: '.$e->getMessage()];
        }
    }

    // ------------------------------------------------------------------
    // 1. Where is the element written?
    // ------------------------------------------------------------------

    private function findTemplates(array $element): array
    {
        $results = [];

        // Best case: the element carries its own exact location (Blade annotation or the Vite plugin).
        if (! empty($element['src']) && preg_match('~^(.+):(\d+)$~', $element['src'], $m)) {
            $results[] = ['file' => Paths::relative($m[1]), 'line' => (int) $m[2], 'score' => 100, 'why' => ['exact location from data-ef-src'],
                'exact' => true, 'code' => $this->line($m[1], (int) $m[2])];
        }

        $id = trim((string) ($element['id'] ?? ''));
        $text = $this->cleanText($element['text'] ?? '');
        $classes = $this->staticClasses($element['classes'] ?? []);
        $tag = strtolower((string) ($element['tag'] ?? ''));
        $name = trim((string) ($element['name'] ?? ''));

        foreach ($this->files() as $file => $lines) {
            if (! $this->hasExtension($file, self::TEMPLATE_EXT)) {
                continue;
            }

            foreach ($lines as $i => $line) {
                $score = 0;
                $why = [];

                if ($id !== '' && preg_match('~\bid\s*=\s*["\']'.preg_quote($id, '~').'["\']~', $line)) {
                    $score += 10;
                    $why[] = 'id="'.$id.'"';
                }

                // Whole words only, so "PDF" does not match "PDFs" or "Generate PDF" as strongly.
                if ($text !== '' && preg_match('~(?<![\w])'.preg_quote($text, '~').'(?![\w])~u', $line)) {
                    $score += 6;
                    $why[] = 'text "'.$text.'"';

                    // The text is the whole content of a tag: >PDF<
                    if (preg_match('~>\s*'.preg_quote($text, '~').'\s*(<|$)~u', $line)) {
                        $score += 3;
                    }
                }

                if ($name !== '' && preg_match('~\bname\s*=\s*["\']'.preg_quote($name, '~').'["\']~', $line)) {
                    $score += 4;
                    $why[] = 'name="'.$name.'"';
                }

                if ($classes && preg_match('~class(Name)?\s*=~', $line) && $this->containsAllWords($line, $classes)) {
                    $score += 3;
                    $why[] = 'classes';
                }

                if ($score > 0 && $tag !== '' && preg_match('~<'.preg_quote($tag, '~').'[\s>/]~i', $line)) {
                    $score += 1;
                }

                if ($score < 4) {
                    continue;
                }

                // Text often sits on its own line: point at the opening tag a few lines above.
                $lineNo = $this->openingTagLine($lines, $i, $tag) + 1;
                $results[] = ['file' => Paths::relative($file), 'line' => $lineNo, 'score' => $score, 'why' => $why,
                    'exact' => false, 'code' => trim($lines[$lineNo - 1] ?? '')];
            }
        }

        usort($results, fn ($a, $b) => $b['score'] <=> $a['score']);

        return array_slice($this->unique($results), 0, 5);
    }

    // ------------------------------------------------------------------
    // 2. Which JavaScript uses the id / classes?
    // ------------------------------------------------------------------

    private function findJsUsage(array $element): array
    {
        $patterns = [];
        $id = trim((string) ($element['id'] ?? ''));

        if ($id !== '') {
            $q = preg_quote($id, '~');
            $patterns[] = ['~getElementById\(\s*[\'"`]'.$q.'[\'"`]~', '#'.$id];
            $patterns[] = ['~[\'"`][^\'"`\n]*#'.$q.'(?![\w-])[^\'"`\n]*[\'"`]~', '#'.$id];
            $patterns[] = ['~\bref\s*=\s*["\']'.$q.'["\']~', 'ref '.$id];
        }

        foreach (array_slice($this->staticClasses($element['classes'] ?? []), 0, 6) as $class) {
            $q = preg_quote($class, '~');
            $patterns[] = ['~getElementsByClassName\(\s*[\'"`][^\'"`]*\b'.$q.'\b~', '.'.$class];
            $patterns[] = ['~[\'"`][^\'"`\n]*\.'.$q.'(?![\w-])[^\'"`\n]*[\'"`]~', '.'.$class];
        }

        $results = [];
        $perMatch = [];

        foreach ($this->files() as $file => $lines) {
            $isScript = $this->hasExtension($file, self::SCRIPT_EXT);
            $scriptLines = $isScript ? null : $this->blockLines($lines, 'script');

            foreach ($lines as $i => $line) {
                if (! $isScript && ! isset($scriptLines[$i]) && ! preg_match('~querySelector|getElementById|\$\(|jQuery|addEventListener~', $line)) {
                    continue;
                }

                foreach ($patterns as [$pattern, $matched]) {
                    if (($perMatch[$matched] ?? 0) >= 5 || ! preg_match($pattern, $line)) {
                        continue;
                    }

                    $perMatch[$matched] = ($perMatch[$matched] ?? 0) + 1;
                    $results[] = ['file' => Paths::relative($file), 'line' => $i + 1, 'matched' => $matched, 'code' => trim($line),
                        'listener' => $this->listenerNear($lines, $i)];
                    break;
                }
            }
        }

        return array_slice($results, 0, 15);
    }

    /**
     * Looks at the usage line and the next few lines for "when clicked, call X".
     */
    private function listenerNear(array $lines, int $i): ?array
    {
        $chunk = implode("\n", array_slice($lines, $i, 5));

        $named = [
            '~addEventListener\(\s*[\'"](\w+)[\'"]\s*,\s*([A-Za-z_$][\w$.]*)\s*[,)]~',
            '~\.on\(\s*[\'"](\w+)[\'"]\s*(?:,\s*[\'"][^\'"]+[\'"])?\s*,\s*([A-Za-z_$][\w$.]*)\s*[,)]~',
            '~\.(click|submit|change|keyup|input)\(\s*([A-Za-z_$][\w$.]*)\s*\)~',
            '~\.on(click|submit|change)\s*=\s*([A-Za-z_$][\w$.]*)~',
        ];

        foreach ($named as $pattern) {
            if (preg_match($pattern, $chunk, $m) && ! in_array($m[2], ['function', 'async'], true)) {
                return ['event' => $m[1], 'handler' => $this->lastPart($m[2])];
            }
        }

        if (preg_match('~(addEventListener\(\s*[\'"](\w+)[\'"]|\.on\(\s*[\'"](\w+)[\'"]|\.(click|submit|change)\(\s*(function|\())~', $chunk, $m)) {
            return ['event' => $m[2] ?: ($m[3] ?: ($m[4] ?: 'click')), 'handler' => null, 'inline' => true];
        }

        return null;
    }

    // ------------------------------------------------------------------
    // 3. What does the click handler do?
    // ------------------------------------------------------------------

    private function findHandlers(array $templates, array $jsUsage): array
    {
        $handlers = [];

        // From the template: @click="save", v-on:click, onClick={save}, onclick="save()", x-on:click, wire:click.
        foreach (array_slice($templates, 0, 2) as $template) {
            $lines = $this->linesOf($template['file']);

            if (! $lines) {
                continue;
            }

            $start = $template['line'] - 1;
            $chunk = implode("\n", array_slice($lines, $start, 6));
            $chunk = substr($chunk, 0, (int) (strpos($chunk, '>') !== false ? $this->endOfOpeningTag($chunk) : strlen($chunk)));

            $found = $this->handlerFromAttributes($chunk);

            if ($found) {
                $handlers[] = $this->describeHandler($found['name'], $found['expression'], $found['attribute'].' in '.$template['file'].':'.$template['line'], $found['livewire'], 0, $template['file']);
            }
        }

        // From JavaScript: addEventListener('click', save), $('#x').on('click', save)...
        foreach ($jsUsage as $usage) {
            if (! ($usage['listener'] ?? null)) {
                continue;
            }

            $from = $usage['listener']['event'].' listener at '.$usage['file'].':'.$usage['line'];

            if (! empty($usage['listener']['inline'])) {
                $handlers[] = $this->describeInline($usage['file'], $usage['line'], $from);
            } else {
                $handlers[] = $this->describeHandler($usage['listener']['handler'], $usage['listener']['handler'], $from, false, 0, $usage['file']);
            }
        }

        return array_values(array_filter($handlers));
    }

    private function handlerFromAttributes(string $chunk): ?array
    {
        $attributes = [
            '~(?:@|v-on:|x-on:)(click|submit)(?:\.[\w.]+)?\s*=\s*"([^"]+)"~' => false,
            '~onClick\s*=\s*\{([^}]+)\}~' => false,
            '~onclick\s*=\s*"([^"]+)"~i' => false,
            '~wire:(click|submit)(?:\.[\w.]+)?\s*=\s*"([^"]+)"~' => true,
        ];

        foreach ($attributes as $pattern => $livewire) {
            if (preg_match($pattern, $chunk, $m)) {
                $expression = trim(end($m));
                $attribute = trim(strtok($m[0], '='));

                return ['name' => $this->functionFromExpression($expression), 'expression' => $expression, 'attribute' => $attribute, 'livewire' => $livewire];
            }
        }

        return null;
    }

    private function describeHandler(?string $name, string $expression, string $from, bool $livewire, int $depth = 0, ?string $inFile = null): ?array
    {
        if (! $name) {
            return ['name' => null, 'expression' => $expression, 'from' => $from, 'note' => 'Inline code, no separate function.'];
        }

        if (isset($this->seenFunctions[$name]) || count($this->seenFunctions) >= 12) {
            return null;
        }

        $this->seenFunctions[$name] = true;
        $definition = $livewire ? $this->findPhpMethod($name) : $this->findFunction($name, $inFile);

        if (! $definition) {
            return ['name' => $name, 'expression' => $expression, 'from' => $from, 'note' => 'Definition not found in the scanned folders.'];
        }

        $body = $this->body($definition['lines'], $definition['index']);
        $calls = [];

        if ($depth < 2 && ! $livewire) {
            foreach ($this->calledFunctions($body, $name) as $called) {
                if ($nested = $this->describeHandler($called, $called, 'called by '.$name, false, $depth + 1, Paths::relative($definition['file']))) {
                    if (! isset($nested['note'])) {
                        $calls[] = $nested;
                    }
                }
            }
        }

        return [
            'name' => $name,
            'expression' => $expression,
            'from' => $from,
            'file' => Paths::relative($definition['file']),
            'line' => $definition['index'] + 1,
            'livewire' => $livewire,
            'code' => $this->numbered($body, $definition['index'] + 1, 25),
            'server_calls' => $livewire ? [] : $this->serverCalls($body, $definition['file'], $definition['index'] + 1),
            'calls' => $calls,
        ];
    }

    private function describeInline(string $file, int $line, string $from): array
    {
        $lines = $this->linesOf($file);
        $body = $this->body($lines, $line - 1);
        $calls = [];

        foreach ($this->calledFunctions($body, '') as $called) {
            if (($nested = $this->describeHandler($called, $called, 'called by the inline handler', false, 1, Paths::relative($file))) && ! isset($nested['note'])) {
                $calls[] = $nested;
            }
        }

        return [
            'name' => 'inline function',
            'expression' => trim($lines[$line - 1] ?? ''),
            'from' => $from,
            'file' => $file,
            'line' => $line,
            'code' => $this->numbered($body, $line, 25),
            'server_calls' => $this->serverCalls($body, $file, $line),
            'calls' => $calls,
        ];
    }

    /**
     * Where is function $name defined? The file that uses it is searched first,
     * because a local function (like a React component's handler) wins over one with the same name elsewhere.
     */
    private function findFunction(string $name, ?string $preferFile = null): ?array
    {
        $q = preg_quote($name, '~');
        $patterns = [
            '~\bfunction\s+'.$q.'\s*\(~',
            '~\b(const|let|var)\s+'.$q.'\s*=\s*(async\s*)?(function\b|\(|[A-Za-z_$][\w$]*\s*=>)~',
            '~^\s*(async\s+)?'.$q.'\s*\([^)]*\)\s*(:\s*[\w<>\[\]|, ]+)?\s*\{~',
            '~\b'.$q.'\s*:\s*(async\s*)?(function\b|\([^)]*\)\s*=>)~',
            '~^\s*(public |private |protected )?(async\s+)?'.$q.'\s*=\s*(async\s*)?\([^)]*\)\s*=>~',
        ];

        $files = $this->files();

        if ($preferFile !== null) {
            uksort($files, fn ($a, $b) => (Paths::relative($b) === $preferFile) <=> (Paths::relative($a) === $preferFile));
        }

        foreach ($files as $file => $lines) {
            if ($this->hasExtension($file, self::STYLE_EXT)) {
                continue;
            }

            foreach ($lines as $i => $line) {
                foreach ($patterns as $pattern) {
                    if (preg_match($pattern, $line)) {
                        return ['file' => $file, 'index' => $i, 'lines' => $lines];
                    }
                }
            }
        }

        return null;
    }

    private function findPhpMethod(string $name): ?array
    {
        foreach ([base_path('app/Livewire'), base_path('app/Http/Livewire')] as $dir) {
            if (! is_dir($dir)) {
                continue;
            }

            foreach ((new Finder)->files()->in($dir)->name('*.php') as $file) {
                $lines = @file($file->getRealPath(), FILE_IGNORE_NEW_LINES) ?: [];

                foreach ($lines as $i => $line) {
                    if (preg_match('~function\s+'.preg_quote($name, '~').'\s*\(~', $line)) {
                        return ['file' => $file->getRealPath(), 'index' => $i, 'lines' => $lines];
                    }
                }
            }
        }

        return null;
    }

    /**
     * Finds fetch / axios / jQuery / Inertia / Nuxt calls: the moment the browser talks to Laravel.
     */
    private function serverCalls(array $body, string $file, int $firstLine): array
    {
        $calls = [];
        $pattern = '~(fetch|axios(?:\.(?:get|post|put|patch|delete|request))?|this\.\$axios\.\$?(?:get|post|put|patch|delete)|\$axios\.\$?(?:get|post|put|patch|delete)'
            .'|\$\.(?:ajax|get|post|getJSON)|\$fetch|useFetch|router\.(?:get|post|put|patch|delete|visit|reload)|form\.(?:get|post|put|patch|delete|submit)'
            .'|Inertia\.(?:get|post|put|patch|delete|visit)|\$wire\.\w+|(?:http|api|client)\.(?:get|post|put|patch|delete))\s*\(~';

        foreach (array_values($body) as $offset => $line) {
            if (preg_match($pattern, $line, $m)) {
                // The first argument as written, e.g. '/api/cvs/' + cvId + '/export'
                $url = preg_match('~\(\s*([^,)]{1,80})~', substr($line, strpos($line, $m[0])), $u) ? trim($u[1]) : null;

                if ($url !== null && preg_match('~^([\'"`])([^\'"`]*)\1$~', $url, $plain)) {
                    $url = $plain[2]; // a plain string: show it without quotes
                }
                $routeName = preg_match('~route\(\s*[\'"]([\w.\-]+)[\'"]~', $line, $r) ? $r[1] : null;

                $calls[] = ['file' => Paths::relative($file), 'line' => $firstLine + $offset, 'call' => $m[1], 'url' => $url, 'route_name' => $routeName, 'code' => trim($line)];
            }
        }

        return $calls;
    }

    private function calledFunctions(array $body, string $self): array
    {
        $names = [];
        $code = implode("\n", array_slice($body, 1));

        preg_match_all('~(?<![\w$.])(?:this\.)?([A-Za-z_$][\w$]*)\s*\(~', $code, $matches);

        foreach ($matches[1] as $name) {
            if ($name !== $self && ! in_array($name, self::NOT_FUNCTIONS, true) && ! isset($names[$name])) {
                $names[$name] = true;
            }
        }

        return array_slice(array_keys($names), 0, 6);
    }

    // ------------------------------------------------------------------
    // 4. Which CSS rules style it?
    // ------------------------------------------------------------------

    private function findCss(array $element): array
    {
        $selectors = [];
        $id = trim((string) ($element['id'] ?? ''));

        if ($id !== '') {
            $selectors['#'.$id] = '~#'.preg_quote($id, '~').'(?![\w-])~';
        }

        foreach (array_slice($this->staticClasses($element['classes'] ?? []), 0, 8) as $class) {
            $selectors['.'.$class] = '~\.'.preg_quote($class, '~').'(?![\w-])~';
        }

        $rules = [];
        $found = [];

        foreach ($this->files() as $file => $lines) {
            $isStyle = $this->hasExtension($file, self::STYLE_EXT);
            $styleLines = $isStyle ? null : $this->blockLines($lines, 'style');

            if (! $isStyle && ! $styleLines) {
                continue;
            }

            foreach ($lines as $i => $line) {
                if ((! $isStyle && ! isset($styleLines[$i])) || ! preg_match('~\{\s*$|,\s*$|\{~', $line) || preg_match('~^\s*(//|/\*|\*)~', $line)) {
                    continue;
                }

                foreach ($selectors as $selector => $pattern) {
                    if (($found[$selector] ?? 0) >= 4 || ! preg_match($pattern, strtok($line, '{'))) {
                        continue;
                    }

                    $found[$selector] = ($found[$selector] ?? 0) + 1;
                    $rules[] = ['file' => Paths::relative($file), 'line' => $i + 1, 'matched' => $selector,
                        'selector' => trim(rtrim(strtok($line, '{'), ', ')), 'code' => $this->numbered($this->body($lines, $i, 10), $i + 1, 10)];
                    break;
                }
            }
        }

        $unstyled = array_values(array_filter(array_keys($selectors), fn ($s) => $s[0] === '.' && ! isset($found[$s])));

        return [array_slice($rules, 0, 15), array_map(fn ($s) => substr($s, 1), $unstyled)];
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    /**
     * All scannable files, read once per scan: path => lines.
     */
    private function files(): array
    {
        if ($this->files !== null) {
            return $this->files;
        }

        $this->files = [];
        $dirs = array_values(array_filter($this->paths, 'is_dir'));

        if (! $dirs) {
            return $this->files;
        }

        $ignore = implode('|', array_map(fn ($d) => preg_quote($d, '#'), $this->ignoreDirs));
        $finder = (new Finder)->files()->in($dirs)->ignoreVCS(true)->size('<= '.$this->maxKb.'K')
            ->notPath('#(^|/)('.$ignore.')(/|$)#');

        foreach ($finder as $file) {
            $path = Paths::normalize($file->getRealPath() ?: $file->getPathname());
            $extension = strtolower($file->getExtension());

            if (! in_array($extension, $this->extensions, true) || ($extension === 'php' && ! str_ends_with($path, '.blade.php'))) {
                continue;
            }

            if (str_contains($path, '.min.')) {
                continue;
            }

            $lines = @file($path, FILE_IGNORE_NEW_LINES) ?: [];

            // Skip built/minified bundles: one giant line.
            if (count($lines) < 5 && strlen(implode('', $lines)) > 5000) {
                continue;
            }

            $this->files[$path] = $lines;
        }

        return $this->files;
    }

    private function linesOf(string $file): array
    {
        $path = Paths::isAbsolute(Paths::normalize($file)) ? Paths::normalize($file) : Paths::normalize(base_path($file));

        return $this->files()[$path] ?? (@file($path, FILE_IGNORE_NEW_LINES) ?: []);
    }

    private function line(string $file, int $line): string
    {
        return trim($this->linesOf($file)[$line - 1] ?? '');
    }

    /**
     * The lines of a function or CSS rule, from its first line to the matching closing brace.
     */
    private function body(array $lines, int $start, int $max = 80): array
    {
        $out = [];
        $depth = 0;
        $opened = false;

        for ($i = $start; $i < min(count($lines), $start + $max); $i++) {
            $out[] = $lines[$i];
            $clean = preg_replace('~([\'"`])(?:\\\\.|(?!\1).)*\1~', '""', $lines[$i]);
            $depth += substr_count($clean, '{') - substr_count($clean, '}');
            $opened = $opened || str_contains($clean, '{');

            if (($opened && $depth <= 0) || (! $opened && $i > $start && preg_match('~;\s*$~', $lines[$i]))) {
                break;
            }
        }

        return $out;
    }

    private function numbered(array $lines, int $first, int $max): array
    {
        $out = [];

        foreach (array_slice($lines, 0, $max) as $offset => $line) {
            $out[$first + $offset] = rtrim($line);
        }

        return $out;
    }

    /** Line numbers (0-based) that are inside <script> or <style> blocks. */
    private function blockLines(array $lines, string $tag): array
    {
        $inside = false;
        $result = [];

        foreach ($lines as $i => $line) {
            if (preg_match('~<'.$tag.'\b~i', $line)) {
                $inside = true;
            }

            if ($inside) {
                $result[$i] = true;
            }

            if (preg_match('~</'.$tag.'>~i', $line)) {
                $inside = false;
            }
        }

        return $result;
    }

    private function openingTagLine(array $lines, int $i, string $tag): int
    {
        if ($tag === '' || preg_match('~<'.preg_quote($tag, '~').'[\s>/]~i', $lines[$i])) {
            return $i;
        }

        for ($j = $i - 1; $j >= max(0, $i - 4); $j--) {
            if (preg_match('~<'.preg_quote($tag, '~').'[\s>/]~i', $lines[$j])) {
                return $j;
            }
        }

        return $i;
    }

    private function endOfOpeningTag(string $chunk): int
    {
        // Ignore ">" inside quoted attribute values such as @click="a > b".
        $inQuote = null;

        for ($i = 0, $n = strlen($chunk); $i < $n; $i++) {
            $c = $chunk[$i];

            if ($inQuote) {
                $inQuote = $c === $inQuote ? null : $inQuote;
            } elseif ($c === '"' || $c === "'") {
                $inQuote = $c;
            } elseif ($c === '{') {
                $depth = 1;

                while (++$i < $n && $depth > 0) {
                    $depth += ($chunk[$i] === '{') - ($chunk[$i] === '}');
                }
            } elseif ($c === '>') {
                return $i + 1;
            }
        }

        return $n;
    }

    private function functionFromExpression(string $expression): ?string
    {
        $expression = trim(preg_replace('~^\(?\s*\w*\s*\)?\s*=>~', '', $expression));

        if (preg_match('~^[A-Za-z_$][\w$.]*$~', $expression)) {
            return $this->lastPart($expression);
        }

        if (preg_match_all('~(?<![\w$])(?:this\.|\$wire\.)?([A-Za-z_$][\w$]*)\s*\(~', $expression, $m)) {
            foreach ($m[1] as $name) {
                if (! in_array($name, self::NOT_FUNCTIONS, true)) {
                    return $name;
                }
            }
        }

        return null;
    }

    private function lastPart(string $name): string
    {
        $parts = explode('.', $name);

        return end($parts);
    }

    private function cleanText(string $text): string
    {
        $text = trim(preg_replace('~\s+~u', ' ', strtok(trim($text), "\n") ?: ''));

        return mb_strlen($text) >= 2 ? mb_substr($text, 0, 60) : '';
    }

    /** Classes without dynamic parts, ignoring state classes added by JS (active, show, hover...). */
    private function staticClasses(array $classes): array
    {
        return array_values(array_filter(array_map('strval', $classes), fn ($c) => preg_match('~^[A-Za-z_-][\w-]*$~', $c)
            && ! in_array($c, ['active', 'show', 'open', 'hover', 'focus', 'disabled', 'collapsed', 'selected'], true)));
    }

    private function containsAllWords(string $line, array $words): bool
    {
        foreach (array_slice($words, 0, 4) as $word) {
            if (! preg_match('~(?<![\w-])'.preg_quote($word, '~').'(?![\w-])~', $line)) {
                return false;
            }
        }

        return true;
    }

    private function hasExtension(string $file, array $extensions): bool
    {
        foreach ($extensions as $extension) {
            if (str_ends_with(strtolower($file), '.'.$extension)) {
                return true;
            }
        }

        return false;
    }

    private function unique(array $results): array
    {
        $seen = [];

        return array_values(array_filter($results, function ($r) use (&$seen) {
            $key = $r['file'].':'.$r['line'];

            if (isset($seen[$key])) {
                return false;
            }

            return $seen[$key] = true;
        }));
    }
}
