<?php

namespace Xsamratx\ElementFlow\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;
use Xsamratx\ElementFlow\Recorder\Recorder;
use Xsamratx\ElementFlow\Storage\TraceStore;

/**
 * Runs around every request (global middleware) and does two jobs:
 *
 *  1. If the request belongs to an Alt+click (header X-Element-Flow or the
 *     _element_flow field), record everything Laravel does and save it.
 *  2. Add the small Alt+click script to HTML pages.
 */
class TraceRequests
{
    public function __construct(private Recorder $recorder, private TraceStore $store)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        // Never trace the Element Flow screens themselves (/element-flow and /element-flow/...).
        $screens = trim((string) config('element-flow.path', 'element-flow'), '/');

        if ($request->is($screens, $screens.'/*')) {
            return $next($request);
        }

        $traceId = $this->traceId($request);

        if ($traceId === null) {
            return $this->injectScript($request, $next($request));
        }

        $this->recorder->start($traceId, $request);

        // The field is only for us, so your validation never sees it.
        $request->query->remove('_element_flow');
        $request->request->remove('_element_flow');

        try {
            $response = $next($request);
        } catch (Throwable $e) {
            // The request blew up: still save the trace (that is the one you
            // clicked to see), close the recorder, then let Laravel render
            // the error exactly as it would without us.
            $failed = new Response('', 500);
            $failed->exception = $e;
            $this->save($traceId, $request, $failed);

            throw $e;
        }

        $this->save($traceId, $request, $response);

        return $this->injectScript($request, $response);
    }

    private function save(string $traceId, Request $request, Response $response): void
    {
        try {
            $user = $request->user();
            $this->store->saveRequest($traceId, $this->recorder->finish($response, $user ? get_class($user).' #'.$user->getAuthIdentifier() : null));
        } catch (Throwable) {
            // Saving a trace must never break your app.
        }
    }

    private function traceId(Request $request): ?string
    {
        $id = $request->headers->get('X-Element-Flow') ?? $request->input('_element_flow');

        return TraceStore::validId($id) ? $id : null;
    }

    private function injectScript(Request $request, Response $response): Response
    {
        if (! config('element-flow.inject_script', true) || $request->expectsJson()) {
            return $response;
        }

        $type = (string) $response->headers->get('Content-Type');
        $content = $response->getContent();

        $src = url(trim((string) config('element-flow.path', 'element-flow'), '/').'/client.js');

        if (! str_contains($type, 'text/html') || ! is_string($content) || stripos($content, '</body>') === false || str_contains($content, $src)) {
            return $response;
        }

        $tag = '<script src="'.e($src).'" defer></script>';
        $position = strripos($content, '</body>');

        $response->setContent(substr($content, 0, $position).$tag.substr($content, $position));
        $response->headers->remove('Content-Length');

        return $response;
    }
}
