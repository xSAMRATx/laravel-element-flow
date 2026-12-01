<?php

namespace Xsamratx\ElementFlow\Console;

use Illuminate\Console\Command;
use Xsamratx\ElementFlow\Storage\TraceStore;

/**
 * php artisan element-flow:clear          (keeps pinned traces)
 * php artisan element-flow:clear --all    (removes pinned ones too)
 */
class ClearCommand extends Command
{
    protected $signature = 'element-flow:clear {--all : Also remove pinned traces}';

    protected $description = 'Delete saved traces';

    public function handle(TraceStore $store): int
    {
        $count = $store->clear((bool) $this->option('all'));
        $this->info("Removed {$count} trace(s).".($this->option('all') ? '' : ' Pinned traces were kept.'));

        return self::SUCCESS;
    }
}
