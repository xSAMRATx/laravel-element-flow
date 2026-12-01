<?php

namespace Xsamratx\ElementFlow\Tests\Unit;

use Xsamratx\ElementFlow\Support\Guard;
use Xsamratx\ElementFlow\Tests\TestCase;

class GuardTest extends TestCase
{
    public function test_never_runs_in_production_even_if_forced(): void
    {
        $this->app['env'] = 'production';
        config(['element-flow.enabled' => true, 'app.debug' => true]);

        $this->assertFalse(Guard::enabled($this->app));
    }

    public function test_auto_mode_needs_local_and_debug(): void
    {
        config(['element-flow.enabled' => null]);

        $this->app['env'] = 'local';
        config(['app.debug' => true]);
        $this->assertTrue(Guard::enabled($this->app));

        config(['app.debug' => false]);
        $this->assertFalse(Guard::enabled($this->app));

        $this->app['env'] = 'staging';
        config(['app.debug' => true]);
        $this->assertFalse(Guard::enabled($this->app));
    }

    public function test_it_can_be_switched_off(): void
    {
        $this->app['env'] = 'local';
        config(['element-flow.enabled' => false, 'app.debug' => true]);

        $this->assertFalse(Guard::enabled($this->app));
    }
}
