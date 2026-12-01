<?php

namespace Xsamratx\ElementFlow\Tests\Feature;

use Illuminate\Support\Facades\Route;
use Xsamratx\ElementFlow\Storage\TraceStore;
use Xsamratx\ElementFlow\Tests\TestCase;

class CommandsTest extends TestCase
{
    protected function defineRoutes($router): void
    {
        Route::get('/ping', fn () => response()->json(['pong' => true]))->name('ping');
    }

    public function test_trace_list_show_last_pin_and_clear(): void
    {
        $this->artisan('element-flow:trace', ['url' => '/ping'])
            ->expectsOutputToContain('GET /ping')
            ->assertSuccessful();

        $id = app(TraceStore::class)->latest()['id'];

        $this->artisan('element-flow:list')->expectsOutputToContain($id)->assertSuccessful();
        $this->artisan('element-flow:show', ['id' => $id])->expectsOutputToContain('In short')->assertSuccessful();
        $this->artisan('element-flow:last')->expectsOutputToContain('In short')->assertSuccessful();
        $this->artisan('element-flow:pin', ['id' => $id])->assertSuccessful();
        $this->artisan('element-flow:clear')->expectsOutputToContain('Removed 0')->assertSuccessful();
        $this->artisan('element-flow:clear', ['--all' => true])->expectsOutputToContain('Removed 1')->assertSuccessful();
        $this->artisan('element-flow:show')->assertFailed();
    }
}
