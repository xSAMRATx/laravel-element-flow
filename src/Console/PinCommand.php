<?php

namespace Xsamratx\ElementFlow\Console;

use Illuminate\Console\Command;
use Xsamratx\ElementFlow\Storage\TraceStore;

/**
 * php artisan element-flow:pin 20261201-112530-ab12           (keep forever)
 * php artisan element-flow:pin 20261201-112530-ab12 --unpin
 */
class PinCommand extends Command
{
    protected $signature = 'element-flow:pin {id} {--unpin}';

    protected $description = 'Pin a trace so it is never removed automatically';

    public function handle(TraceStore $store): int
    {
        if (! $store->exists($this->argument('id'))) {
            $this->error('No trace with that id.');

            return self::FAILURE;
        }

        $store->pin($this->argument('id'), ! $this->option('unpin'));
        $this->info($this->option('unpin') ? 'Unpinned.' : 'Pinned. It will not be removed automatically.');

        return self::SUCCESS;
    }
}
