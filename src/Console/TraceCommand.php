<?php

namespace Xsamratx\ElementFlow\Console;

use Illuminate\Console\Command;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Xsamratx\ElementFlow\Report\TerminalRenderer;
use Xsamratx\ElementFlow\Report\TraceReport;
use Xsamratx\ElementFlow\Storage\TraceStore;
use Xsamratx\ElementFlow\Support\Guard;

/**
 * Trace a URL without a browser:
 *
 *   php artisan element-flow:trace /cvs/1/pdf --user=1
 *   php artisan element-flow:trace /cvs --method=POST --data=title=Test --user=1
 */
class TraceCommand extends Command
{
    protected $signature = 'element-flow:trace
        {url : The URL path, for example /cvs/1/pdf}
        {--method=GET : HTTP method}
        {--user= : Log in as this user id first (for pages behind login)}
        {--data=* : Form fields as key=value (repeatable)}
        {--json : Send as a JSON/API request}
        {--code : Also print the code lines of each step}
        {--yes : Do not ask before running POST/PUT/PATCH/DELETE}';

    protected $description = 'Run one request through your app and show its full flow';

    public function handle(TraceStore $store): int
    {
        if (! Guard::enabled($this->laravel)) {
            $this->error('Element Flow is off. It only runs with APP_ENV=local and APP_DEBUG=true (or ELEMENT_FLOW_ENABLED=true outside production).');

            return self::FAILURE;
        }

        $method = strtoupper((string) $this->option('method'));
        $url = '/'.ltrim((string) $this->argument('url'), '/');

        if ($method !== 'GET' && ! $this->option('yes') && ! $this->confirm("{$method} {$url} really runs your code (it may change data). Continue?")) {
            return self::FAILURE;
        }

        $data = [];

        foreach ((array) $this->option('data') as $pair) {
            [$key, $value] = array_pad(explode('=', $pair, 2), 2, '');
            $data[$key] = $value;
        }

        $id = TraceStore::newId();
        $server = ['HTTP_X_ELEMENT_FLOW' => $id];

        if ($this->option('json')) {
            $server += ['HTTP_ACCEPT' => 'application/json', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest'];
        }

        if ($method !== 'GET' && method_exists(ValidateCsrfToken::class, 'except')) {
            // There is no browser session here, so skip the CSRF check for this one URL.
            ValidateCsrfToken::except([ltrim(parse_url($url, PHP_URL_PATH) ?: '/', '/')]);
        }

        if ($userId = $this->option('user')) {
            $model = config('auth.providers.users.model');
            $user = $model ? $model::find($userId) : null;

            if (! $user) {
                $this->error("User {$userId} not found.");

                return self::FAILURE;
            }

            Auth::guard()->setUser($user);
        }

        $kernel = $this->laravel->make(HttpKernel::class);
        $request = Request::create($url, $method, $data, [], [], $server);
        $response = $kernel->handle($request);
        $kernel->terminate($request, $response);

        $trace = $store->find($id);

        if (! $trace || ! $trace['requests']) {
            $this->error('Nothing was recorded. Is the URL right?');

            return self::FAILURE;
        }

        foreach ((new TerminalRenderer((bool) $this->option('code')))->render(TraceReport::make($trace)) as $line) {
            $this->line($line);
        }

        $this->newLine();
        $this->line('Saved. Open in the browser: '.url(trim((string) config('element-flow.path', 'element-flow'), '/').'/'.$id));

        return self::SUCCESS;
    }
}
