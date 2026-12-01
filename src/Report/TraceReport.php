<?php

namespace Xsamratx\ElementFlow\Report;

use Illuminate\Support\Str;
use Xsamratx\ElementFlow\Support\Paths;

/**
 * Turns a saved trace (raw data) into something a human can read:
 *
 *   - summary:  a few plain-English sentences ("When you clicked ... Laravel ran ...")
 *   - warnings: things worth fixing (N+1 queries, slow queries, errors)
 *   - sections: numbered steps in the order they happened, each with file:line
 *
 * The web page and the terminal both print this same structure, so they always agree.
 */
class TraceReport
{
    private array $sections = [];

    private array $warnings = [];

    public function __construct(private array $trace)
    {
    }

    public static function make(array $trace): array
    {
        return (new self($trace))->build();
    }

    public function build(): array
    {
        $element = $this->trace['element'] ?? null;
        $requests = $this->trace['requests'] ?? [];

        if ($element) {
            $this->elementSections($element);
        }

        foreach ($requests as $i => $request) {
            $this->requestSection($request, $i + 1, count($requests));
        }

        return [
            'id' => $this->trace['id'] ?? null,
            'title' => $this->title($element, $requests),
            'summary' => $this->summary($element, $requests),
            'warnings' => $this->warnings,
            'sections' => $this->sections,
            'waiting' => $element && ! $requests && $this->isRecent($element),
        ];
    }

    // ------------------------------------------------------------------
    // The browser part (from the Alt+click)
    // ------------------------------------------------------------------

    private function elementSections(array $element): void
    {
        $scan = $element['scan'] ?? [];

        $this->section('You clicked', [
            $this->step($this->elementLabel($element), null, null, null, $this->elementDetails($element)),
            $this->step('On the page '.($element['page'] ?? '?')),
        ]);

        $templates = array_map(fn ($t) => $this->step(
            ($t['exact'] ?? false) ? 'Written here (exact)' : 'Probably written here (matched '.implode(', ', $t['why'] ?? []).')',
            $t['file'], $t['line'], ($t['exact'] ?? false) ? 'exact' : 'scanned', [], $t['code'] ? [$t['line'] => $t['code']] : []
        ), $scan['template'] ?? []);

        if (! empty($element['inside']) && preg_match('~^(.+):(\d+)$~', $element['inside'], $m)) {
            $templates[] = $this->step('It sits inside this element', Paths::relative($m[1]), (int) $m[2], 'exact');
        }

        $this->section('Where this element is in your code', $templates ?: [
            $this->step('Not found in the scanned folders. If the element is built by JavaScript or lives in another project, add that folder to ELEMENT_FLOW_EXTRA_PATHS.'),
        ]);

        $css = array_map(fn ($r) => $this->step('CSS rule '.$r['selector'], $r['file'], $r['line'], 'scanned', [], $r['code'] ?? []), $scan['css'] ?? []);

        if (! empty($scan['classes_without_rules'])) {
            $css[] = $this->step('No rule in your files for: .'.implode(', .', $scan['classes_without_rules'])
                .' (these probably come from a CSS framework such as Bootstrap or Tailwind)');
        }

        if ($css) {
            $this->section('How it is styled (CSS)', $css);
        }

        $js = array_map(fn ($h) => $this->handlerStep($h), $scan['handlers'] ?? []);

        foreach ($scan['js_usage'] ?? [] as $usage) {
            $js[] = $this->step('JavaScript uses '.$usage['matched'], $usage['file'], $usage['line'], 'scanned', [], [$usage['line'] => $usage['code']]);
        }

        $this->section('JavaScript that runs on click', $js ?: [
            $this->step('No click handler found by scanning. A plain link or form submit goes straight to the server; otherwise the handler is in a folder that is not scanned (see ELEMENT_FLOW_EXTRA_PATHS).'),
        ]);
    }

    private function handlerStep(array $handler): array
    {
        if (empty($handler['file'])) {
            return $this->step(($handler['name'] ? $handler['name'].'()' : $handler['expression']).' ('.$handler['from'].')'
                .(isset($handler['note']) ? ' - '.$handler['note'] : ''), null, null, 'scanned');
        }

        $children = [];

        foreach ($handler['server_calls'] ?? [] as $call) {
            $target = $call['url'] ?? ($call['route_name'] ? "route('{$call['route_name']}')" : 'a URL built in code');
            $children[] = $this->step('Calls the server: '.$call['call'].'('.$target.')', $call['file'], $call['line'], 'scanned', [], [$call['line'] => $call['code']]);
        }

        foreach ($handler['calls'] ?? [] as $nested) {
            $children[] = $this->handlerStep($nested);
        }

        $title = match (true) {
            $handler['name'] === 'inline function' => 'Inline click function',
            (bool) ($handler['livewire'] ?? false) => 'Livewire method '.$handler['name'].'()',
            default => 'Function '.$handler['name'].'()',
        };

        return $this->step($title.' ('.$handler['from'].')', $handler['file'], $handler['line'], 'scanned', $children, $handler['code'] ?? []);
    }

    // ------------------------------------------------------------------
    // The Laravel part (recorded live, exact)
    // ------------------------------------------------------------------

    private function requestSection(array $r, int $number, int $total): void
    {
        $req = $r['request'] ?? [];
        $steps = [];

        $input = array_keys($req['input'] ?? []);
        $steps[] = $this->step('The browser sends '.($req['method'] ?? '?').' '.($req['url'] ?? '?')
            .(($req['ajax'] ?? false) ? ' (background request: fetch/axios)' : ' (page load or form submit)'), null, null, 'exact',
            $input ? [$this->step('Data sent: '.$this->inputPreview($req['input']))] : []);

        if ($route = $r['route'] ?? null) {
            $where = $route['defined_at'] ?? null;
            $params = $route['parameters'] ? ' with '.$this->inline($route['parameters']) : '';
            $steps[] = $this->step('Route matched: '.implode('|', $route['methods'] ?? []).' '.$route['uri'].($route['name'] ? ' (name: '.$route['name'].')' : '').$params,
                $where['file'] ?? null, $where['line'] ?? null, ($where['found_by'] ?? '') === 'exact' ? 'exact' : ($where ? 'scanned' : null),
                $where && ($where['found_by'] ?? '') !== 'exact' ? [$this->step('Found in your routes folder by '.$where['found_by'].'.')] : []);
        } else {
            $steps[] = $this->step('No route matched (404) or the request ended before routing.');
        }

        if ($global = $r['global_middleware'] ?? []) {
            $step = $this->step('Global middleware ('.count($global).') runs for every request', null, null, 'exact',
                array_map(fn ($m) => $this->middlewareStep($m), $global));
            $step['collapsed'] = true; // the same for every request, so hidden by default on the web page
            $steps[] = $step;
        }

        if ($middleware = $r['middleware'] ?? []) {
            $steps[] = $this->step('Route middleware ('.count($middleware).') runs, in this order', null, null, 'exact',
                array_map(fn ($m) => $this->middlewareStep($m), $middleware));
        }

        if ($form = $r['form_request'] ?? null) {
            $failed = ! empty($r['exception']['validation_errors']);
            $rules = array_map(fn ($field, $rule) => $this->step($field.': '.$rule), array_keys($form['rules']), $form['rules']);
            $steps[] = $this->step('Validation by '.class_basename($form['class']).' → '.($failed ? 'FAILED' : 'passed'),
                $form['file'] ?? null, $form['line'] ?? null, 'exact', $rules, $form['code'] ?? []);
        }

        if ($controller = $r['controller'] ?? null) {
            $name = $controller['class'] ? class_basename($controller['class']).'@'.$controller['method'] : 'Route closure';
            $steps[] = $this->step('Controller: '.$name.($controller['class'] ? ' ('.$controller['class'].')' : ''),
                $controller['file'] ?? null, $controller['line'] ?? null, 'exact', [], $controller['code'] ?? []);
        }

        $timeline = array_values(array_filter($r['timeline'] ?? [], fn ($t) => $t['type'] !== 'route'));

        if ($timeline) {
            $steps[] = $this->step('What happened inside, in order ('.count($timeline).' steps)', null, null, 'exact',
                array_map(fn ($t) => $this->timelineStep($t), $timeline));
        }

        if ($code = $this->appCode($r)) {
            $steps[] = $this->step('Your PHP code that took part (outer → inner)', null, null, 'exact', $code);
        }

        if ($exception = $r['exception'] ?? null) {
            $steps[] = $this->exceptionStep($exception);
        }

        $steps[] = $this->responseStep($r['response'] ?? []);

        $this->collectWarnings($r, $number);

        $title = $total > 1 ? "Request {$number} of {$total}: " : 'Request: ';
        $this->section($title.($req['method'] ?? '').' '.($req['path'] ?? ''), $steps, 'Recorded live by Laravel: exact');
    }

    private function middlewareStep(array $m): array
    {
        $label = $m['class'] ? $m['name'].($m['parameters'] ? ':'.$m['parameters'] : '').' ('.$m['class'].')' : 'Closure middleware';

        return $this->step($label, $m['file'] ?? null, $m['line'] ?? null, 'exact');
    }

    private function timelineStep(array $t): array
    {
        $d = $t['details'] ?? [];
        $first = $t['caller'][0] ?? null;
        $file = $first['file'] ?? null;
        $line = $first['line'] ?? null;
        $at = ' · at '.$t['at_ms'].' ms';

        $text = match ($t['type']) {
            'query' => 'Database query ('.$d['time_ms'].' ms): '.Str::limit($this->interpolate($d['sql'], $d['bindings'] ?? []), 220),
            'gate' => 'Permission check "'.$d['ability'].'"'.($d['target'] ? ' on '.class_basename($d['target']) : '').' → '
                .($d['allowed'] ? 'allowed' : 'DENIED').($d['policy'] ? ' by '.class_basename($d['policy']).'@'.$d['ability'] : ''),
            'view' => 'View rendered: '.$d['name'].($d['data'] ? ' (data: $'.implode(', $', $d['data']).')' : ''),
            'event' => 'Event fired: '.$d['class'].($d['listeners'] ? ' → listeners: '.implode(', ', array_map('class_basename', $d['listeners'])) : ' (no listeners)'),
            'model' => 'Model '.$d['action'].': '.class_basename($d['model']).($d['key'] !== null ? ' #'.$d['key'] : ''),
            'job' => 'Job '.$d['action'].': '.$d['class'].($d['connection'] ? ' (queue connection: '.$d['connection'].')' : ''),
            'mail' => 'Email sending: "'.($d['subject'] ?? '').'" to '.$d['to_count'].' recipient(s)'.($d['mailable'] ? ' ('.class_basename($d['mailable']).')' : ''),
            'notification' => 'Notification '.class_basename($d['class']).' via '.$d['channel'],
            'cache' => 'Cache '.$d['action'].': '.$d['key'],
            'http' => 'Outgoing HTTP call: '.$d['method'].' '.$d['url'].' → '.$d['status'],
            'log' => 'Log '.$d['level'].': '.$d['message'],
            default => ucfirst($t['type']).': '.json_encode($d),
        };

        // Point at the most useful file: the policy method, the job's handle(), the view file...
        if ($t['type'] === 'gate' && ! empty($d['policy_at'])) {
            [$file, $line] = [$d['policy_at']['file'], $d['policy_at']['line']];
        } elseif ($t['type'] === 'view') {
            [$file, $line] = [$d['file'], 1];
        } elseif ($t['type'] === 'job' && ! empty($d['handle_at'])) {
            [$file, $line] = [$d['handle_at']['file'], $d['handle_at']['line']];
        }

        $children = [];
        $chain = array_reverse($t['caller'] ?? []);

        if ($chain) {
            $children[] = $this->step('Triggered by: '.implode(' → ', array_map(fn ($f) => $this->frameLabel($f), $chain)), $first['file'] ?? null, $first['line'] ?? null);
        }

        return $this->step($text.$at, $file, $line, 'exact', $children);
    }

    private function appCode(array $r): array
    {
        $seen = [];
        $steps = [];

        foreach ($r['timeline'] ?? [] as $t) {
            foreach (array_reverse($t['caller'] ?? []) as $frame) {
                $key = $frame['in'] ?? $frame['file'];

                if (! $key || isset($seen[$key]) || $frame['in'] === 'view') {
                    continue;
                }

                $seen[$key] = true;
                $steps[] = $this->step($this->shortFunction($frame['in']).' ('.$frame['file'].')', $frame['file'], $frame['line'], 'exact');
            }
        }

        return $steps;
    }

    private function exceptionStep(array $e): array
    {
        if (! empty($e['validation_errors'])) {
            $children = [];

            foreach ($e['validation_errors'] as $field => $messages) {
                $children[] = $this->step($field.': '.implode(' ', (array) $messages));
            }

            return $this->step('Validation errors (Laravel sends the user back with these messages)', null, null, 'exact', $children);
        }

        $children = array_map(fn ($f) => $this->step('called from', $f['file'], $f['line'], 'exact'), $e['app_frames'] ?? []);

        return $this->step('Error: '.class_basename($e['class']).': '.$e['message'], $e['file'], $e['line'], 'exact', $children);
    }

    private function responseStep(array $res): array
    {
        $text = 'Laravel answers '.($res['status'] ?? '?').' '.($res['status_text'] ?? '').' with '.$this->responseKind($res)
            .(isset($res['size_bytes']) ? ', '.$this->size($res['size_bytes']) : '')
            .(isset($res['duration_ms']) ? ', in '.$res['duration_ms'].' ms' : '')
            .(isset($res['memory_mb']) ? ' (memory '.$res['memory_mb'].' MB)' : '');

        return $this->step($text, null, null, 'exact');
    }

    // ------------------------------------------------------------------
    // Warnings
    // ------------------------------------------------------------------

    private function collectWarnings(array $r, int $number): void
    {
        $queries = array_values(array_filter($r['timeline'] ?? [], fn ($t) => $t['type'] === 'query'));
        $threshold = max(2, (int) config('element-flow.n_plus_one_threshold', 3));
        $slow = (int) config('element-flow.slow_query_ms', 100);
        $groups = [];
        $exact = [];

        foreach ($queries as $q) {
            $where = ($q['caller'][0]['file'] ?? '?').':'.($q['caller'][0]['line'] ?? '?');
            $groups[$q['details']['sql'].'@'.$where][] = $q;
            $exact[$q['details']['sql'].json_encode($q['details']['bindings'] ?? [])][] = $q;

            if ($q['details']['time_ms'] >= $slow) {
                $this->warn('Slow query ('.$q['details']['time_ms'].' ms). Check for a missing index on the columns in WHERE / ORDER BY.',
                    $q['caller'][0] ?? null, $q['details']['sql']);
            }
        }

        $reported = [];

        foreach ($groups as $group) {
            if (count($group) < $threshold) {
                continue;
            }

            $sql = $group[0]['details']['sql'];
            $reported[$sql] = true;
            $relation = $this->guessRelation($sql);
            $this->warn('Possible N+1: the same query ran '.count($group).' times from one line. A relationship is probably loaded inside a loop. '
                .'Fix: load it once before the loop'.($relation ? ", for example ->with('{$relation}')" : ' with ->with(...)').'.', $group[0]['caller'][0] ?? null, $sql);
        }

        foreach ($exact as $group) {
            $sql = $group[0]['details']['sql'];

            if (count($group) > 1 && ! isset($reported[$sql])) {
                $reported[$sql] = true;
                $this->warn('Duplicate query: exactly the same query (same values) ran '.count($group).' times. Reuse the first result instead.', $group[0]['caller'][0] ?? null, $sql);
            }
        }

        if (($r['response']['status'] ?? 200) >= 500) {
            $this->warn('Server error '.$r['response']['status'].' in request '.$number.'. See the error step for the exact line.', null, null);
        }
    }

    private function warn(string $text, ?array $frame, ?string $sql): void
    {
        $this->warnings[] = ['text' => $text, 'file' => $frame['file'] ?? null, 'line' => $frame['line'] ?? null, 'sql' => $sql];
    }

    /**
     * select * from "experiences" where "experiences"."cv_id" = ?  ->  "experiences"
     * select * from "users" where "users"."id" = ?                 ->  "user"
     */
    private function guessRelation(string $sql): ?string
    {
        if (! preg_match('~from\s+[`"\[]?(\w+)[`"\]]?\s+where\s+(?:[`"\[]?\w+[`"\]]?\.)?[`"\[]?(\w+)[`"\]]?\s*(=|in)~i', $sql, $m)) {
            return null;
        }

        return $m[2] === 'id' ? Str::camel(Str::singular($m[1])) : Str::camel($m[1]);
    }

    // ------------------------------------------------------------------
    // Summary in plain English
    // ------------------------------------------------------------------

    private function summary(?array $element, array $requests): array
    {
        $lines = [];

        if ($element) {
            $lines[] = 'You clicked '.$this->elementLabel($element).' on '.($element['page'] ?? 'the page').'.';
            $handler = $element['scan']['handlers'][0] ?? null;

            if ($handler && ! empty($handler['file'])) {
                $call = $this->firstServerCall($handler);
                $name = $handler['name'] === 'inline function' ? 'an inline click function' : 'the JavaScript function '.$handler['name'].'()';
                $lines[] = 'The click is handled by '.$name.' in '.$handler['file'].':'.$handler['line']
                    .' (found by scanning)'.($call ? ', which calls the server with '.$call['call'].'('.($call['url'] ?? '…').').' : '.');
            }
        }

        foreach ($requests as $i => $r) {
            $lines = array_merge($lines, $this->requestSummary($r, $i + 1, count($requests)));
        }

        if ($element && ! $requests) {
            $lines[] = $this->isRecent($element)
                ? 'Waiting for the request… this page refreshes by itself.'
                : 'This click did not send a request to Laravel. It only ran code in the browser (or the request started after the '
                    .config('element-flow.capture_window_ms', 1500).' ms capture window).';
        }

        return $lines;
    }

    private function requestSummary(array $r, int $number, int $total): array
    {
        $req = $r['request'] ?? [];
        $lines = [];
        $prefix = $total > 1 ? "Request {$number}: the" : 'The';
        $route = $r['route'] ?? null;
        $controller = $r['controller'] ?? null;
        $who = $controller ? ($controller['class'] ? class_basename($controller['class']).'@'.$controller['method'].' ('.$controller['file'].':'.$controller['line'].')' : 'a route closure ('.$controller['file'].':'.$controller['line'].')') : null;

        $sentence = $prefix.' browser sent '.($req['method'] ?? '?').' '.($req['path'] ?? '?').'.';

        if ($route) {
            $middleware = count($r['middleware'] ?? []);
            $sentence .= ' Laravel matched the route '.($route['name'] ?: $route['uri']).($who ? ' and ran '.$who : '')
                .($middleware ? ' after '.$middleware.' middleware' : '').'.';
        }

        $lines[] = $sentence;
        $parts = [];
        $timeline = $r['timeline'] ?? [];
        $count = fn ($type) => count(array_filter($timeline, fn ($t) => $t['type'] === $type));

        if (! empty($r['form_request'])) {
            $parts[] = 'validated the input with '.class_basename($r['form_request']['class']);
        }

        if ($gates = array_filter($timeline, fn ($t) => $t['type'] === 'gate')) {
            $denied = count(array_filter($gates, fn ($g) => ! $g['details']['allowed']));
            $parts[] = 'checked '.count($gates).' permission(s) ('.($denied ? $denied.' denied' : 'all allowed').')';
        }

        if ($q = $count('query')) {
            $ms = array_sum(array_map(fn ($t) => $t['details']['time_ms'], array_filter($timeline, fn ($t) => $t['type'] === 'query')));
            $parts[] = 'ran '.$q.' database '.Str::plural('query', $q).' ('.round($ms, 1).' ms)';
        }

        if ($m = $count('model')) {
            $parts[] = 'changed '.$m.' '.Str::plural('record', $m);
        }

        if ($e = $count('event')) {
            $parts[] = 'fired '.$e.' '.Str::plural('event', $e);
        }

        if ($j = $count('job')) {
            $parts[] = 'dispatched '.$j.' '.Str::plural('job', $j);
        }

        if ($mails = $count('mail')) {
            $parts[] = 'sent '.$mails.' '.Str::plural('email', $mails);
        }

        if ($views = array_filter($timeline, fn ($t) => $t['type'] === 'view')) {
            $names = array_unique(array_map(fn ($t) => $t['details']['name'], $views));
            $parts[] = 'rendered the '.Str::plural('view', count($names)).' '.implode(', ', array_slice($names, 0, 4));
        }

        if ($parts) {
            $lines[] = 'On the way it '.$this->joinWords($parts).'.';
        }

        if (! empty($r['exception']['validation_errors'])) {
            $first = array_key_first($r['exception']['validation_errors']);
            $lines[] = 'Validation failed (for example "'.$first.'": '.implode(' ', (array) $r['exception']['validation_errors'][$first]).').';
        } elseif ($ex = $r['exception'] ?? null) {
            $lines[] = 'An error happened: '.class_basename($ex['class']).' "'.Str::limit($ex['message'], 120).'" at '.$ex['file'].':'.$ex['line'].'.';
        }

        $res = $r['response'] ?? [];
        $lines[] = 'It answered '.($res['status'] ?? '?').' '.($res['status_text'] ?? '').' with '.$this->responseKind($res)
            .(isset($res['size_bytes']) ? ' ('.$this->size($res['size_bytes']).')' : '').' in '.($res['duration_ms'] ?? '?').' ms.';

        return $lines;
    }

    // ------------------------------------------------------------------
    // Small helpers
    // ------------------------------------------------------------------

    private function section(string $title, array $steps, ?string $note = null): void
    {
        $number = count($this->sections) + 1;
        $this->sections[] = ['number' => $number, 'title' => $title, 'note' => $note, 'steps' => $this->numberSteps($steps, (string) $number)];
    }

    private function numberSteps(array $steps, string $prefix): array
    {
        foreach ($steps as $i => &$step) {
            $step['n'] = $prefix.'.'.($i + 1);
            $step['children'] = $this->numberSteps($step['children'], $step['n']);
        }

        return $steps;
    }

    private function step(string $text, ?string $file = null, ?int $line = null, ?string $tag = null, array $children = [], array $code = []): array
    {
        return ['text' => $text, 'file' => $file, 'line' => $line, 'tag' => $tag, 'children' => $children, 'code' => $code];
    }

    private function title(?array $element, array $requests): string
    {
        if ($element) {
            return $this->elementLabel($element);
        }

        $req = $requests[0]['request'] ?? [];

        return trim(($req['method'] ?? '').' '.($req['path'] ?? 'Trace'));
    }

    private function elementLabel(array $element): string
    {
        $tag = strtolower($element['tag'] ?? 'element');
        $kind = match (true) {
            $tag === 'a' => 'the link',
            $tag === 'button' || ($tag === 'input' && in_array($element['type'] ?? '', ['submit', 'button'], true)) => 'the button',
            in_array($tag, ['input', 'select', 'textarea'], true) => 'the form field',
            default => 'the <'.$tag.'> element',
        };

        $text = trim((string) ($element['text'] ?? ''));

        return $kind.($text !== '' ? ' "'.Str::limit($text, 60).'"' : (! empty($element['id']) ? ' #'.$element['id'] : ''));
    }

    private function elementDetails(array $element): array
    {
        $details = [];
        $html = '<'.strtolower($element['tag'] ?? 'element');

        foreach (['id', 'name', 'type', 'href', 'action'] as $attribute) {
            if (! empty($element[$attribute])) {
                $html .= ' '.$attribute.'="'.$element[$attribute].'"';
            }
        }

        if (! empty($element['classes'])) {
            $html .= ' class="'.implode(' ', $element['classes']).'"';
        }

        $details[] = $this->step('HTML: '.$html.'>');

        foreach ($element['data'] ?? [] as $key => $value) {
            $details[] = $this->step('data-'.$key.' = "'.Str::limit((string) $value, 80).'"');
        }

        return $details;
    }

    private function frameLabel(array $frame): string
    {
        return $frame['in'] === 'view' ? 'view '.$frame['file'] : $this->shortFunction($frame['in']).' (line '.$frame['line'].')';
    }

    private function shortFunction(?string $function): string
    {
        if (! $function) {
            return 'code';
        }

        return str_contains($function, '@') ? class_basename(strtok($function, '@')).'@'.substr($function, strpos($function, '@') + 1) : $function;
    }

    private function interpolate(string $sql, array $bindings): string
    {
        foreach ($bindings as $binding) {
            $value = is_numeric($binding) ? (string) $binding : (is_null($binding) ? 'null' : "'".Str::limit((string) $binding, 40)."'");
            $sql = preg_replace('~\?~', str_replace(['\\', '$'], ['\\\\', '\$'], $value), $sql, 1);
        }

        return $sql;
    }

    private function responseKind(array $res): string
    {
        $type = strtolower((string) ($res['content_type'] ?? ''));

        return match (true) {
            ! empty($res['redirect_to']) => 'a redirect to '.$res['redirect_to'],
            str_contains($type, 'json') => 'JSON data',
            str_contains($type, 'pdf') => ($res['download'] ?? false) ? 'a PDF file download' : 'a PDF file',
            str_contains($type, 'html') => 'an HTML page',
            str_contains($type, 'image') => 'an image',
            ($res['download'] ?? false) => 'a file download',
            $type !== '' => 'content of type '.$type,
            default => 'an empty response',
        };
    }

    private function size(?int $bytes): string
    {
        if ($bytes === null) {
            return 'unknown size';
        }

        return $bytes >= 1048576 ? round($bytes / 1048576, 1).' MB' : ($bytes >= 1024 ? round($bytes / 1024, 1).' KB' : $bytes.' bytes');
    }

    private function inputPreview(array $input): string
    {
        return Str::limit($this->inline($input), 300);
    }

    private function inline(array $values): string
    {
        $parts = [];

        foreach ($values as $key => $value) {
            $parts[] = $key.'='.(is_array($value) ? '[…]' : (is_bool($value) ? ($value ? 'true' : 'false') : Str::limit((string) $value, 40)));
        }

        return implode(', ', $parts);
    }

    private function joinWords(array $parts): string
    {
        return count($parts) > 1 ? implode(', ', array_slice($parts, 0, -1)).' and '.end($parts) : $parts[0];
    }

    private function firstServerCall(array $handler): ?array
    {
        if (! empty($handler['server_calls'])) {
            return $handler['server_calls'][0];
        }

        foreach ($handler['calls'] ?? [] as $nested) {
            if ($call = $this->firstServerCall($nested)) {
                return $call;
            }
        }

        return null;
    }

    private function isRecent(array $element): bool
    {
        $time = strtotime((string) ($element['clicked_at'] ?? '')) ?: 0;

        return time() - $time < 12;
    }
}
