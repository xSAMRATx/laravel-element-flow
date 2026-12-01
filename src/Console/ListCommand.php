<?php

namespace Xsamratx\ElementFlow\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Xsamratx\ElementFlow\Report\TraceReport;
use Xsamratx\ElementFlow\Storage\TraceStore;

/**
 * php artisan element-flow:list
 */
class ListCommand extends Command
{
    protected $signature = 'element-flow:list';

    protected $description = 'List saved traces, newest first';

    public function handle(TraceStore $store): int
    {
        $rows = [];

        foreach ($store->all() as $trace) {
            $report = TraceReport::make($trace);
            $requests = $trace['requests'];
            $first = $requests[0] ?? null;

            $rows[] = [
                $trace['id'].($trace['pinned'] ? ' 📌' : ''),
                Str::limit($report['title'], 40),
                $first ? $first['request']['method'].' '.Str::limit($first['request']['path'], 40) : '-',
                count($requests),
                $first['response']['status'] ?? '-',
                count($report['warnings']),
            ];
        }

        if (! $rows) {
            $this->info('No traces yet. Alt+click a button in your app, or run: php artisan element-flow:trace /some-url');

            return self::SUCCESS;
        }

        $this->table(['ID', 'Clicked / traced', 'First request', 'Requests', 'Status', 'Warnings'], $rows);
        $this->line('Open one: php artisan element-flow:show <ID>   ·   In the browser: '.url(config('element-flow.path', 'element-flow')));

        return self::SUCCESS;
    }
}
