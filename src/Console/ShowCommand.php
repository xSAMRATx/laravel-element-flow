<?php

namespace Xsamratx\ElementFlow\Console;

use Illuminate\Console\Command;
use Xsamratx\ElementFlow\Report\TerminalRenderer;
use Xsamratx\ElementFlow\Report\TraceReport;
use Xsamratx\ElementFlow\Storage\TraceStore;

/**
 * php artisan element-flow:show 20261201-112530-ab12
 * php artisan element-flow:last            (the newest trace)
 * Add --code to also print the code of each step.
 */
class ShowCommand extends Command
{
    protected $signature = 'element-flow:show {id? : Trace id from element-flow:list (empty = newest)} {--code : Also print the code lines of each step}';

    protected $description = 'Show one trace as a step-by-step tree with file:line';

    protected $aliases = ['element-flow:last'];

    public function handle(TraceStore $store): int
    {
        $id = $this->argument('id');
        $trace = $id ? $store->find($id) : $store->latest();

        if (! $trace) {
            $this->warn($id ? "No trace with id {$id}. Run: php artisan element-flow:list" : 'No traces yet. Alt+click a button in your app, or run: php artisan element-flow:trace /some-url');

            return self::FAILURE;
        }

        foreach ((new TerminalRenderer((bool) $this->option('code')))->render(TraceReport::make($trace)) as $line) {
            $this->line($line);
        }

        return self::SUCCESS;
    }
}
