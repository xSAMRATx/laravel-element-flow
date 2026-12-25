<?php

namespace Xsamratx\ElementFlow\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Xsamratx\ElementFlow\Report\TraceReport;
use Xsamratx\ElementFlow\Scanner\SourceScanner;
use Xsamratx\ElementFlow\Storage\TraceStore;
use Xsamratx\ElementFlow\Support\Paths;

/**
 * The Element Flow screens: the history list and one trace.
 */
class TraceController extends Controller
{
    public function __construct(private TraceStore $store)
    {
    }

    public function index(): View
    {
        $traces = array_map(fn ($trace) => ['trace' => $trace, 'report' => TraceReport::make($trace)], $this->store->all());

        return view('element-flow::index', ['traces' => $traces]);
    }

    public function show(string $id): View
    {
        $trace = $this->store->find($id);
        abort_if($trace === null, 404, 'Trace not found. It may have been cleared.');

        return view('element-flow::show', ['trace' => $trace, 'report' => TraceReport::make($trace)]);
    }

    public function json(string $id): JsonResponse
    {
        $trace = $this->store->find($id);
        abort_if($trace === null, 404);

        return response()->json($trace, 200, [], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    }

    /**
     * Opened in a new tab by the Alt+click script. Saves what was clicked,
     * scans your source files for it, then shows the trace page.
     */
    public function open(Request $request): RedirectResponse
    {
        $id = (string) $request->query('id');
        abort_unless(TraceStore::validId($id), 422, 'Invalid trace id.');

        $element = $this->element($request);
        $element['scan'] = SourceScanner::fromConfig()->scan($element);
        $this->store->saveElement($id, $element);

        return redirect()->route('element-flow.show', $id);
    }

    /**
     * Alt+Shift+click: find where the element is written and send the editor link back.
     */
    public function locate(Request $request): JsonResponse
    {
        $element = $this->element($request);
        $found = SourceScanner::fromConfig()->scan($element)['template'][0] ?? null;

        return response()->json([
            'file' => $found['file'] ?? null,
            'line' => $found['line'] ?? null,
            'link' => $found ? Paths::editorLink($found['file'], $found['line']) : null,
        ], 200, $this->localCors($request));
    }

    /**
     * A separate frontend (for example Nuxt on localhost:3000) may ask /locate.
     * Only pages on this computer are allowed, so other websites can't read your file paths.
     */
    private function localCors(Request $request): array
    {
        $origin = (string) $request->headers->get('Origin');
        $host = trim((string) parse_url($origin, PHP_URL_HOST), '[]');

        $local = in_array($host, ['localhost', '127.0.0.1', '::1', $request->getHost()], true)
            || str_ends_with($host, '.localhost')
            || str_ends_with($host, '.test'); // Laravel Herd / Valet sites

        return $origin !== '' && $local ? ['Access-Control-Allow-Origin' => $origin, 'Vary' => 'Origin'] : [];
    }

    public function pin(string $id): RedirectResponse
    {
        $trace = $this->store->find($id);
        abort_if($trace === null, 404);
        $this->store->pin($id, ! $trace['pinned']);

        return back();
    }

    public function destroy(string $id): RedirectResponse
    {
        $this->store->delete($id);

        return redirect()->route('element-flow.index');
    }

    public function clear(): RedirectResponse
    {
        $this->store->clear();

        return redirect()->route('element-flow.index');
    }

    /**
     * The Alt+click browser script, with a few settings it needs.
     */
    public function client(): Response
    {
        $settings = [
            'base' => url(trim((string) config('element-flow.path', 'element-flow'), '/')),
            'windowMs' => (int) config('element-flow.capture_window_ms', 1500),
            'editor' => config('element-flow.editor', 'vscode'),
            'projectPath' => Paths::local(''),
        ];

        $script = 'window.__ELEMENT_FLOW__ = '.json_encode($settings, JSON_UNESCAPED_SLASHES).";\n"
            .file_get_contents(__DIR__.'/../../../resources/js/client.js');

        return response($script, 200, ['Content-Type' => 'application/javascript; charset=utf-8', 'Cache-Control' => 'no-store']);
    }

    /**
     * Element details sent by the browser, cleaned and size-limited.
     */
    private function element(Request $request): array
    {
        $raw = json_decode(base64_decode((string) $request->query('e'), true) ?: '{}', true) ?: [];
        $text = fn ($value, $max = 200) => is_scalar($value) ? mb_substr(trim((string) $value), 0, $max) : null;

        $data = [];

        foreach (array_slice((array) ($raw['data'] ?? []), 0, 10, true) as $key => $value) {
            if (is_string($key) && preg_match('~^[\w-]{1,40}$~', $key)) {
                $data[$key] = $text($value, 120);
            }
        }

        return [
            'tag' => $text($raw['tag'] ?? '', 20),
            'id' => $text($raw['id'] ?? '', 100),
            'classes' => array_values(array_filter(array_map(fn ($c) => $text($c, 60), array_slice((array) ($raw['classes'] ?? []), 0, 20)))),
            'text' => $text($raw['text'] ?? '', 120),
            'name' => $text($raw['name'] ?? '', 100),
            'type' => $text($raw['type'] ?? '', 30),
            'href' => $text($raw['href'] ?? '', 300),
            'action' => $text($raw['action'] ?? '', 300),
            'src' => $text($raw['src'] ?? '', 400),
            'inside' => $text($raw['inside'] ?? '', 400),
            'data' => $data,
            'page' => $text($raw['page'] ?? '', 300),
            'clicked_at' => date('c'),
        ];
    }
}
