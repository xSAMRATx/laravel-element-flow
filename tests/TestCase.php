<?php

namespace Xsamratx\ElementFlow\Tests;

use Illuminate\Filesystem\Filesystem;
use Orchestra\Testbench\TestCase as Orchestra;
use Xsamratx\ElementFlow\ElementFlowServiceProvider;

abstract class TestCase extends Orchestra
{
    protected string $storage;

    protected function getPackageProviders($app): array
    {
        return [ElementFlowServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $this->storage = sys_get_temp_dir().'/element-flow-tests-'.getmypid();

        $app['config']->set('element-flow.enabled', true);
        $app['config']->set('element-flow.storage_path', $this->storage);
        $app['config']->set('element-flow.scan.paths', [__DIR__.'/Fixtures/frontend']);
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('a', 32)));
        $app['config']->set('database.default', 'testing');
    }

    protected function tearDown(): void
    {
        (new Filesystem)->deleteDirectory($this->storage);
        parent::tearDown();
    }
}
