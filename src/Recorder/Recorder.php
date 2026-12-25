<?php

namespace Xsamratx\ElementFlow\Recorder;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;
use Xsamratx\ElementFlow\Support\Paths;

/**
 * Collects everything that happens during ONE traced request.
 *
 * It is a simple notebook: start() opens it, add() writes one line per thing
 * that happened (a query, an event, a view...), finish() closes it and
 * returns everything as an array that is saved as JSON.
 */
class Recorder
{
    private ?array $data = null;

    private float $startedAt = 0;

    public function start(string $traceId, Request $request): void
    {
        $this->startedAt = microtime(true);

        $this->data = [
            'trace_id' => $traceId,
            'recorded_at' => date('c'),
            'request' => [
                'method' => $request->method(),
                'url' => self::maskUrl($request->fullUrl()),
                'path' => '/'.ltrim($request->path(), '/'),
                'ajax' => $request->ajax() || $request->expectsJson(),
                'content_type' => $request->headers->get('Content-Type'),
                'input' => self::maskValues($request->except(['_element_flow'])),
                'files' => $this->files($request),
            ],
            'route' => null,
            'controller' => null,
            'middleware' => [],
            'form_request' => null,
            'timeline' => [],
            'response' => null,
            'exception' => null,
            'user' => null,
        ];
    }

    public function active(): bool
    {
        return $this->data !== null;
    }

    /**
     * Store a named section, for example "route" or "controller".
     */
    public function set(string $key, mixed $value): void
    {
        if ($this->data !== null) {
            $this->data[$key] = $value;
        }
    }

    public function get(string $key): mixed
    {
        return $this->data[$key] ?? null;
    }

    /**
     * Add one thing that happened, in the order it happened.
     * We also store WHERE in your code it was triggered (file:line).
     */
    public function add(string $type, array $details, bool $withCaller = true): void
    {
        if ($this->data === null || count($this->data['timeline']) >= 500) {
            return;
        }

        $this->data['timeline'][] = [
            'type' => $type,
            'at_ms' => round((microtime(true) - $this->startedAt) * 1000, 1),
            'details' => $details,
            'caller' => $withCaller ? Backtrace::appFrames() : [],
        ];
    }

    /**
     * Close the notebook and return what was recorded.
     */
    public function finish(Response $response, ?string $user = null): array
    {
        $data = $this->data ?? [];
        $this->data = null;

        $data['user'] = $user;
        $data['response'] = $this->describeResponse($response);
        $data['response']['duration_ms'] = round((microtime(true) - $this->startedAt) * 1000, 1);
        $data['response']['memory_mb'] = round(memory_get_peak_usage(true) / 1048576, 1);

        $exception = $response->exception ?? null;

        if ($exception instanceof Throwable) {
            $data['exception'] = $this->describeException($exception);
        }

        return $data;
    }

    private function describeResponse(Response $response): array
    {
        $type = (string) $response->headers->get('Content-Type');

        $size = match (true) {
            $response instanceof BinaryFileResponse => @filesize($response->getFile()->getPathname()) ?: null,
            $response instanceof StreamedResponse => null,
            default => strlen((string) $response->getContent()),
        };

        return [
            'status' => $response->getStatusCode(),
            'status_text' => Response::$statusTexts[$response->getStatusCode()] ?? '',
            'content_type' => $type ?: null,
            'size_bytes' => $size,
            'redirect_to' => $response instanceof RedirectResponse ? $response->getTargetUrl() : null,
            'download' => str_contains((string) $response->headers->get('Content-Disposition'), 'attachment'),
        ];
    }

    private function describeException(Throwable $e): array
    {
        // A Blade error is wrapped in a ViewException: the inner error is the real one.
        $inner = $e;

        while ($inner instanceof \Illuminate\View\ViewException && $inner->getPrevious()) {
            $inner = $inner->getPrevious();
        }

        [$file, $line] = Paths::originalViewLocation($e->getFile(), $e->getLine());

        $info = [
            'class' => get_class($inner),
            'message' => trim(preg_replace('~\s*\(View: [^)]*\)~', '', $inner->getMessage())),
            'file' => Paths::relative($file),
            'line' => $line,
            'app_frames' => [],
        ];

        // Validation errors are the most common "exception" a beginner sees.
        if (method_exists($e, 'errors')) {
            try {
                $info['validation_errors'] = $e->errors();
            } catch (Throwable) {
            }
        }

        foreach ($e->getTrace() as $frame) {
            if (! empty($frame['file']) && Backtrace::isAppFile($frame['file'])) {
                $info['app_frames'][] = ['file' => Paths::relative($frame['file']), 'line' => $frame['line'] ?? null];
            }

            if (count($info['app_frames']) >= 5) {
                break;
            }
        }

        return $info;
    }

    /**
     * Hide secret values in a URL query string, for example ?api_token=...
     * The path and harmless parameters stay, so the trace is still readable.
     */
    public static function maskUrl(string $url): string
    {
        $parts = parse_url($url);

        if (! isset($parts['query'])) {
            return $url;
        }

        parse_str($parts['query'], $query);
        $parts['query'] = str_replace(urlencode('••••••'), '••••••', http_build_query(self::maskValues($query)));

        return (isset($parts['scheme']) ? $parts['scheme'].'://' : '')
            .($parts['user'] ?? '').(isset($parts['pass']) ? ':••••••' : '').(isset($parts['user']) ? '@' : '')
            .($parts['host'] ?? '').(isset($parts['port']) ? ':'.$parts['port'] : '')
            .($parts['path'] ?? '').'?'.$parts['query']
            .(isset($parts['fragment']) ? '#'.$parts['fragment'] : '');
    }

    /**
     * A field is secret when the config lists it, or its name simply looks
     * secret: new_password, access_token, otp_code and friends. Masking one
     * harmless field too much is fine; leaking a real secret is not.
     */
    private static function isSecret(string $key): bool
    {
        $key = strtolower($key);
        $hidden = array_map('strtolower', (array) config('element-flow.hide_fields', []));

        return in_array($key, $hidden, true)
            || preg_match('~password|passwd|token|secret|api_?key|otp|cvv|card|authorization|cookie|session~', $key) === 1;
    }

    private static function maskValues(array $input, int $depth = 0): array
    {
        $out = [];

        foreach (array_slice($input, 0, 50, true) as $key => $value) {
            if (self::isSecret((string) $key)) {
                $out[$key] = '••••••';
            } elseif (is_array($value)) {
                $out[$key] = $depth < 3 ? self::maskValues($value, $depth + 1) : '[…]';
            } elseif (is_scalar($value) || $value === null) {
                $out[$key] = is_string($value) && mb_strlen($value) > 120 ? mb_substr($value, 0, 120).'…' : $value;
            } else {
                $out[$key] = '['.get_debug_type($value).']';
            }
        }

        return $out;
    }

    private function files(Request $request): array
    {
        $files = [];

        foreach ($request->allFiles() as $key => $file) {
            foreach ((array) $file as $one) {
                if (is_object($one) && method_exists($one, 'getClientOriginalName')) {
                    $files[] = ['field' => $key, 'name' => $one->getClientOriginalName(), 'size_bytes' => $one->getSize()];
                }
            }
        }

        return $files;
    }
}
