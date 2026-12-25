<?php

namespace Xsamratx\ElementFlow\Recorder;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\Facades\Gate;
use Throwable;
use Xsamratx\ElementFlow\Support\Code;
use Xsamratx\ElementFlow\Support\Paths;

/**
 * Connects the Recorder to Laravel's events.
 *
 * Every listener first checks "is a trace running?". If not, it returns
 * immediately, so normal requests are not slowed down.
 */
class Listeners
{
    public function __construct(
        private Application $app,
        private Recorder $recorder,
        private RouteInspector $routes,
    ) {
    }

    public function register(): void
    {
        $events = $this->app['events'];

        $events->listen(RouteMatched::class, fn (RouteMatched $e) => $this->routeMatched($e));
        $events->listen(QueryExecuted::class, fn (QueryExecuted $e) => $this->query($e));

        // Framework events we explain one by one.
        $simple = [
            'Illuminate\Queue\Events\JobQueued' => fn ($e) => $this->job('queued', $e->job ?? null, $e->connectionName ?? null),
            'Illuminate\Queue\Events\JobProcessing' => fn ($e) => $this->job('started (sync)', null, $e->connectionName ?? null, $e->job->resolveName()),
            'Illuminate\Mail\Events\MessageSending' => fn ($e) => $this->mail($e),
            'Illuminate\Notifications\Events\NotificationSending' => fn ($e) => $this->add('notification', [
                'class' => get_class($e->notification), 'channel' => $e->channel, 'to' => is_object($e->notifiable) ? get_class($e->notifiable) : null,
            ]),
            'Illuminate\Cache\Events\CacheHit' => fn ($e) => $this->add('cache', ['action' => 'hit', 'key' => $e->key]),
            'Illuminate\Cache\Events\CacheMissed' => fn ($e) => $this->add('cache', ['action' => 'miss', 'key' => $e->key]),
            'Illuminate\Cache\Events\KeyWritten' => fn ($e) => $this->add('cache', ['action' => 'write', 'key' => $e->key]),
            'Illuminate\Cache\Events\KeyForgotten' => fn ($e) => $this->add('cache', ['action' => 'forget', 'key' => $e->key]),
            'Illuminate\Http\Client\Events\ResponseReceived' => fn ($e) => $this->add('http', [
                'method' => $e->request->method(), 'url' => Recorder::maskUrl($e->request->url()), 'status' => $e->response->status(),
            ]),
            'Illuminate\Log\Events\MessageLogged' => fn ($e) => $this->add('log', ['level' => $e->level, 'message' => mb_substr((string) $e->message, 0, 300)]),
        ];

        foreach ($simple as $event => $handler) {
            $events->listen($event, fn ($e) => $this->recorder->active() ? $this->safely(fn () => $handler($e)) : null);
        }

        // Your own events (App\Events\...) and model changes (created, updated, deleted).
        $events->listen('*', fn ($name, $payload) => $this->anyEvent($name, $payload));

        // Every view that is rendered.
        $this->app['view']->composer('*', fn ($view) => $this->recorder->active() && $this->add('view', [
            'name' => $view->getName(),
            'file' => Paths::relative($view->getPath()),
            'data' => array_slice(array_keys(array_filter($view->getData(), fn ($k) => ! str_starts_with($k, '__') && ! in_array($k, ['app', 'errors', 'loop'], true), ARRAY_FILTER_USE_KEY)), 0, 20),
        ]));

        // Every permission check (Gate / Policy).
        if ($this->app->bound('Illuminate\Contracts\Auth\Access\Gate')) {
            Gate::after(function ($user, $ability, $result, $arguments = []) {
                $this->gate($ability, $result, $arguments);
            });
        }

        // FormRequest validation: record the class and its rules.
        $this->app->resolving(FormRequest::class, function (FormRequest $form) {
            if ($this->recorder->active() && $this->recorder->get('form_request') === null) {
                $this->safely(fn () => $this->recorder->set('form_request', $this->routes->describeFormRequest($form)));
            }
        });
    }

    private function routeMatched(RouteMatched $event): void
    {
        if (! $this->recorder->active()) {
            return;
        }

        $this->safely(function () use ($event) {
            $this->recorder->set('route', $this->routes->route($event->route));
            $this->recorder->set('middleware', $this->routes->middleware($event->route));
            $this->recorder->set('global_middleware', $this->routes->globalMiddleware());
            $this->recorder->set('controller', $this->routes->controller($event->route));
            $this->recorder->add('route', ['uri' => '/'.ltrim($event->route->uri(), '/'), 'name' => $event->route->getName()], false);
        });
    }

    private function query(QueryExecuted $query): void
    {
        if (! $this->recorder->active()) {
            return;
        }

        $this->add('query', [
            'sql' => $query->sql,
            'bindings' => array_map(fn ($b) => is_object($b) ? (method_exists($b, '__toString') ? (string) $b : get_class($b)) : $b, array_slice($query->bindings, 0, 20)),
            'time_ms' => round((float) $query->time, 2),
            'connection' => $query->connectionName,
        ]);
    }

    private function job(string $action, ?object $job, ?string $connection, ?string $name = null): void
    {
        $class = $name ?? ($job ? get_class($job) : null);
        $this->add('job', ['action' => $action, 'class' => $class, 'connection' => $connection, 'handle_at' => Code::method($class, 'handle')]);
    }

    private function mail(object $event): void
    {
        $message = $event->message;
        $to = method_exists($message, 'getTo') ? array_map(fn ($a) => method_exists($a, 'getAddress') ? $a->getAddress() : (string) $a, $message->getTo()) : [];

        $this->add('mail', [
            'subject' => method_exists($message, 'getSubject') ? $message->getSubject() : null,
            'to_count' => count($to),
            'mailable' => $event->data['__laravel_mailable'] ?? null,
        ]);
    }

    private function gate(string $ability, mixed $result, array $arguments): void
    {
        if (! $this->recorder->active()) {
            return;
        }

        $this->safely(function () use ($ability, $result, $arguments) {
            $target = $arguments[0] ?? null;
            $policy = $target ? Gate::getPolicyFor($target) : null;

            $this->add('gate', [
                'ability' => $ability,
                'allowed' => (bool) ($result instanceof \Illuminate\Auth\Access\Response ? $result->allowed() : $result),
                'target' => is_object($target) ? get_class($target) : (is_string($target) ? $target : null),
                'policy' => $policy ? get_class($policy) : null,
                'policy_at' => $policy ? Code::method(get_class($policy), $ability) : null,
            ]);
        });
    }

    private function anyEvent(string $name, array $payload): void
    {
        if (! $this->recorder->active()) {
            return;
        }

        // Model changes, for example "eloquent.updated: App\Models\Cv".
        if (preg_match('~^eloquent\.(created|updated|deleted|restored): (.+)$~', $name, $m)) {
            $model = $payload[0] ?? null;
            $this->add('model', ['action' => $m[1], 'model' => $m[2], 'key' => is_object($model) && method_exists($model, 'getKey') ? $model->getKey() : null]);

            return;
        }

        // Only your own events; framework events are either explained elsewhere or noise.
        if (str_contains($name, '\\') && ! str_contains($name, ':') && ! preg_match('~^(Illuminate|Laravel|Symfony|Xsamratx|Livewire|Inertia|Barryvdh|Spatie|Composer)\\\\~', $name)) {
            $listeners = [];

            foreach ($this->app['events']->getRawListeners()[$name] ?? [] as $listener) {
                $listeners[] = is_string($listener) ? $listener : (is_array($listener) && is_string($listener[0] ?? null) ? implode('@', $listener) : 'closure');
            }

            $this->add('event', ['class' => $name, 'listeners' => $listeners, 'defined_at' => Code::method($name, '__construct')]);
        }
    }

    private function add(string $type, array $details): bool
    {
        if ($this->recorder->active()) {
            $this->recorder->add($type, $details);
        }

        return true;
    }

    /**
     * A debugging tool must never break the app it is debugging.
     */
    private function safely(callable $callback): void
    {
        try {
            $callback();
        } catch (Throwable) {
        }
    }
}
