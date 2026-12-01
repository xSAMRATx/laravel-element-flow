<?php

namespace Xsamratx\ElementFlow\Recorder;

use Closure;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Routing\Route;
use ReflectionMethod;
use ReflectionNamedType;
use Symfony\Component\Finder\Finder;
use Throwable;
use Xsamratx\ElementFlow\Support\Code;
use Xsamratx\ElementFlow\Support\Paths;

/**
 * Describes the matched route: where it is defined, its middleware,
 * the controller method and any FormRequest it uses.
 */
class RouteInspector
{
    public function route(Route $route): array
    {
        return [
            'uri' => '/'.ltrim($route->uri(), '/'),
            'name' => $route->getName(),
            'methods' => array_values(array_diff($route->methods(), ['HEAD'])),
            'action' => $route->getActionName(),
            'parameters' => $this->parameters($route),
            'defined_at' => $this->findDefinition($route),
        ];
    }

    /**
     * Route middleware in the order Laravel runs them.
     */
    public function middleware(Route $route): array
    {
        $list = [];

        try {
            $gathered = app('router')->gatherRouteMiddleware($route);
        } catch (Throwable) {
            $gathered = [];
        }

        foreach ($gathered as $middleware) {
            $list[] = $this->describeMiddleware($middleware);
        }

        return $list;
    }

    /**
     * Middleware that runs for every request (configured in bootstrap/app.php).
     */
    public function globalMiddleware(): array
    {
        try {
            $kernel = app(HttpKernel::class);
            $global = method_exists($kernel, 'getGlobalMiddleware') ? $kernel->getGlobalMiddleware() : [];
        } catch (Throwable) {
            $global = [];
        }

        return array_values(array_map(fn ($m) => $this->describeMiddleware($m), array_filter(
            $global,
            fn ($m) => ! (is_string($m) && str_starts_with($m, 'Xsamratx\\ElementFlow\\'))
        )));
    }

    public function controller(Route $route): ?array
    {
        $uses = $route->getAction('uses');

        if ($uses instanceof Closure) {
            $location = Code::closure($uses);

            return $location ? ['class' => null, 'method' => 'closure'] + $location + [
                'code' => Code::snippet($location['file'], $location['line'], $location['end']),
            ] : null;
        }

        if (! is_string($uses)) {
            return null;
        }

        [$class, $method] = array_pad(explode('@', $uses, 2), 2, '__invoke');
        $location = Code::method($class, $method);

        return ['class' => $class, 'method' => $method] + ($location ?? []) + [
            'code' => $location ? Code::snippet($location['file'], $location['line'], $location['end']) : [],
        ];
    }

    /**
     * A FormRequest type-hinted in the controller method (it validates before the method runs).
     */
    public function formRequestClass(Route $route): ?string
    {
        $uses = $route->getAction('uses');

        if (! is_string($uses)) {
            return null;
        }

        [$class, $method] = array_pad(explode('@', $uses, 2), 2, '__invoke');

        try {
            foreach ((new ReflectionMethod($class, $method))->getParameters() as $parameter) {
                $type = $parameter->getType();

                if ($type instanceof ReflectionNamedType && ! $type->isBuiltin() && is_subclass_of($type->getName(), FormRequest::class)) {
                    return $type->getName();
                }
            }
        } catch (Throwable) {
        }

        return null;
    }

    public function describeFormRequest(FormRequest $form): array
    {
        $class = get_class($form);
        $location = Code::method($class, 'rules');
        $rules = [];

        try {
            if (method_exists($form, 'rules')) {
                foreach ((array) app()->call([$form, 'rules']) as $field => $rule) {
                    $rules[$field] = $this->ruleToString($rule);
                }
            }
        } catch (Throwable) {
            // Some rules() methods need things we cannot provide here; the code snippet still shows them.
        }

        return [
            'class' => $class,
            'rules' => $rules,
            'authorize_at' => Code::method($class, 'authorize'),
        ] + ($location ?? []) + [
            'code' => $location ? Code::snippet($location['file'], $location['line'], $location['end'], 30) : [],
        ];
    }

    private function describeMiddleware(mixed $middleware): array
    {
        if ($middleware instanceof Closure) {
            return ['name' => 'closure', 'class' => null, 'parameters' => null] + (Code::closure($middleware) ?? []);
        }

        $middleware = (string) $middleware;
        [$class, $parameters] = array_pad(explode(':', $middleware, 2), 2, null);

        return ['name' => class_basename($class), 'class' => $class, 'parameters' => $parameters] + (Code::method($class, 'handle') ?? []);
    }

    private function parameters(Route $route): array
    {
        $out = [];

        foreach ($route->parameters() as $name => $value) {
            $out[$name] = match (true) {
                $value instanceof Model => get_class($value).' #'.$value->getKey(),
                is_object($value) => get_class($value),
                default => $value,
            };
        }

        return $out;
    }

    private function ruleToString(mixed $rule): string
    {
        if (is_string($rule)) {
            return $rule;
        }

        if (is_array($rule)) {
            return implode('|', array_map(fn ($r) => is_string($r) ? $r : (is_object($r) ? class_basename($r) : gettype($r)), $rule));
        }

        return is_object($rule) ? class_basename($rule) : gettype($rule);
    }

    /**
     * Laravel does not remember which line a route was written on, so we
     * search the routes/ folder. Returns the best match and how it was found.
     */
    public function findDefinition(Route $route): ?array
    {
        $dir = base_path('routes');

        $uses = $route->getAction('uses');

        // A closure route knows its own file and line: that is exact, no search needed.
        if ($uses instanceof Closure && ($location = Code::closure($uses))) {
            return ['file' => $location['file'], 'line' => $location['line'], 'found_by' => 'exact'];
        }

        if (! is_dir($dir)) {
            return null;
        }

        $files = [];

        foreach ((new Finder)->files()->in($dir)->name('*.php') as $file) {
            $files[$file->getRealPath()] = @file($file->getRealPath(), FILE_IGNORE_NEW_LINES) ?: [];
        }

        foreach ($this->searchPatterns($route) as [$pattern, $how]) {
            foreach ($files as $path => $lines) {
                foreach ($lines as $i => $line) {
                    if (preg_match($pattern, $line)) {
                        return ['file' => Paths::relative($path), 'line' => $i + 1, 'found_by' => $how];
                    }
                }
            }
        }

        return null;
    }

    private function searchPatterns(Route $route): array
    {
        $patterns = [];
        $uses = $route->getAction('uses');

        if (is_string($uses) && str_contains($uses, '@')) {
            [$class, $method] = explode('@', $uses, 2);
            $short = preg_quote(class_basename($class), '~');
            $method = preg_quote($method, '~');
            $patterns[] = ["~{$short}::class\s*,\s*['\"]{$method}['\"]~", 'controller and method'];
            $patterns[] = ["~{$short}@{$method}['\"]~", 'controller and method'];
        }

        if ($name = $route->getName()) {
            $patterns[] = ["~(name\(|'as'\s*=>\s*)['\"]".preg_quote($name, '~')."['\"]~", 'route name'];
        }

        $uri = trim($route->uri(), '/');
        $segments = explode('/', $uri);

        // Try the full URI, then shorter tails (route groups add prefixes).
        while ($segments) {
            $tail = implode('/', $segments);

            if (preg_match('~[a-z]~i', preg_replace('~\{[^}]*\}~', '', $tail))) {
                $patterns[] = ["~['\"]/?".preg_quote($tail, '~')."['\"]~", 'URI'];
            }

            array_shift($segments);
        }

        if (is_string($uses) && str_contains($uses, '@')) {
            $patterns[] = ['~'.preg_quote(class_basename(explode('@', $uses)[0]), '~').'::class~', 'controller name'];
        }

        return $patterns;
    }
}
