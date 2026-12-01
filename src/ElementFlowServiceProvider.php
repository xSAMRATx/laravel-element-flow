<?php

namespace Xsamratx\ElementFlow;

use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Xsamratx\ElementFlow\Console\ClearCommand;
use Xsamratx\ElementFlow\Console\ListCommand;
use Xsamratx\ElementFlow\Console\PinCommand;
use Xsamratx\ElementFlow\Console\ShowCommand;
use Xsamratx\ElementFlow\Console\TraceCommand;
use Xsamratx\ElementFlow\Http\Middleware\TraceRequests;
use Xsamratx\ElementFlow\Recorder\Listeners;
use Xsamratx\ElementFlow\Recorder\Recorder;
use Xsamratx\ElementFlow\Support\BladeAnnotator;
use Xsamratx\ElementFlow\Support\Guard;
use Xsamratx\ElementFlow\Storage\TraceStore;

/**
 * Wires Element Flow into Laravel. Found automatically by Composer
 * (package discovery), so there is nothing to register by hand.
 */
class ElementFlowServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/element-flow.php', 'element-flow');

        $this->app->singleton(Recorder::class);

        $this->app->singleton(TraceStore::class, fn ($app) => new TraceStore(
            new Filesystem,
            (string) $app['config']->get('element-flow.storage_path', storage_path('element-flow')),
            (int) $app['config']->get('element-flow.keep', 50),
        ));
    }

    public function boot(): void
    {
        $this->publishes([__DIR__.'/../config/element-flow.php' => config_path('element-flow.php')], 'element-flow-config');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'element-flow');

        if ($this->app->runningInConsole()) {
            // Commands are always available, so you can read or clear old traces any time.
            $this->commands([ListCommand::class, ShowCommand::class, ClearCommand::class, PinCommand::class, TraceCommand::class]);
        }

        // Everything below only happens in local development.
        if (! Guard::enabled($this->app)) {
            return;
        }

        $this->registerRoutes();
        $this->app->make(Listeners::class)->register();

        // Global middleware: wraps every request so it can record traced ones.
        $kernel = $this->app->make(HttpKernel::class);

        if (method_exists($kernel, 'prependMiddleware')) {
            $kernel->prependMiddleware(TraceRequests::class);
        }

        if ($this->app['config']->get('element-flow.annotate_blade', true) && $this->app->bound('blade.compiler')) {
            $compiler = $this->app['blade.compiler'];
            $compiler->prepareStringsForCompilationUsing(fn (string $value) => BladeAnnotator::annotate($value, $compiler->getPath()));
        }
    }

    private function registerRoutes(): void
    {
        Route::middleware('web')
            ->prefix(trim((string) config('element-flow.path', 'element-flow'), '/'))
            ->name('element-flow.')
            ->group(__DIR__.'/../routes/web.php');
    }
}
