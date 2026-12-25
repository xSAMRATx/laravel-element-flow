<?php

namespace Xsamratx\ElementFlow\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Xsamratx\ElementFlow\Report\TraceReport;
use Xsamratx\ElementFlow\Storage\TraceStore;
use Xsamratx\ElementFlow\Tests\Fixtures\app\CvController;
use Xsamratx\ElementFlow\Tests\TestCase;

class RecorderTest extends TestCase
{
    protected function defineRoutes($router): void
    {
        Route::get('/cvs/{id}', [CvController::class, 'show'])->name('cvs.show');
        Route::post('/cvs', [CvController::class, 'store'])->name('cvs.store');
        Route::get('/hello', fn () => '<html><body><h1>Hello</h1></body></html>');
        Route::post('/secret', fn () => response()->json(['ok' => true]));
        Route::get('/boom', fn () => throw new \RuntimeException('kaboom'));        Route::get('/hello', fn () => '<html><body><h1>Hello</h1></body></html>');
    }

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('cvs', fn ($t) => [$t->id(), $t->string('title')]);
        Schema::create('experiences', fn ($t) => [$t->id(), $t->integer('cv_id')]);
        DB::table('cvs')->insert(['title' => 'My CV']);
    }

    public function test_requests_without_the_header_are_not_recorded(): void
    {
        $this->getJson('/cvs/1')->assertOk();

        $this->assertSame([], app(TraceStore::class)->all());
    }

    public function test_it_records_route_controller_and_queries_exactly(): void
    {
        $this->getJson('/cvs/1', ['X-Element-Flow' => 'test-trace-1'])->assertOk();

        $trace = app(TraceStore::class)->find('test-trace-1');
        $request = $trace['requests'][0];

        $this->assertSame('GET', $request['request']['method']);
        $this->assertSame('cvs.show', $request['route']['name']);
        $this->assertSame(CvController::class, $request['controller']['class']);
        $this->assertSame('show', $request['controller']['method']);
        $this->assertStringEndsWith('CvController.php', $request['controller']['file']);
        $this->assertSame(200, $request['response']['status']);

        $queries = array_values(array_filter($request['timeline'], fn ($t) => $t['type'] === 'query'));
        $this->assertCount(5, $queries);

        // Every query knows which line of YOUR code ran it.
        $this->assertStringEndsWith('CvController.php', $queries[0]['caller'][0]['file']);
        $this->assertSame(12, $queries[0]['caller'][0]['line']);
    }

    public function test_the_report_explains_the_flow_and_warns_about_n_plus_one(): void
    {
        $this->getJson('/cvs/1', ['X-Element-Flow' => 'test-trace-2']);

        $report = TraceReport::make(app(TraceStore::class)->find('test-trace-2'));
        $summary = implode(' ', $report['summary']);

        $this->assertStringContainsString('GET /cvs/1', $summary);
        $this->assertStringContainsString('CvController@show', $summary);

        $warnings = implode(' ', array_column($report['warnings'], 'text'));
        $this->assertStringContainsString('N+1', $warnings);
        $this->assertNotEmpty($report['sections']);
    }

    public function test_validation_errors_and_form_request_rules_are_recorded(): void
    {
        $this->postJson('/cvs', [], ['X-Element-Flow' => 'test-trace-3'])->assertStatus(422);

        $request = app(TraceStore::class)->find('test-trace-3')['requests'][0];

        $this->assertSame(422, $request['response']['status']);
        $this->assertArrayHasKey('title', $request['form_request']['rules']);
        $this->assertArrayHasKey('title', $request['exception']['validation_errors']);
    }

    public function test_the_trace_field_also_works_for_forms_and_links(): void
    {
        $this->get('/hello?_element_flow=test-trace-4')->assertOk();

        $this->assertNotNull(app(TraceStore::class)->find('test-trace-4'));
    }

    public function test_secret_looking_fields_and_url_values_are_never_saved(): void
    {
        // Not only the exact config names: new_password, access_token, otp
        // and a token in the URL query string must all stay out of the trace.
        $this->postJson('/secret?api_token=LEAKME&ok=1', [
            'new_password' => 'LEAK2',
            'otp' => '123456',
            'nested' => ['access_token' => 'LEAK3'],
            'title' => 'visible',
        ], ['X-Element-Flow' => 'test-trace-secret'])->assertOk();

        $request = app(TraceStore::class)->find('test-trace-secret')['requests'][0];
        $saved = json_encode($request);

        foreach (['LEAKME', 'LEAK2', 'LEAK3', '123456'] as $secret) {
            $this->assertStringNotContainsString($secret, $saved);
        }
        $this->assertSame('visible', $request['request']['input']['title']);
        $this->assertStringContainsString('ok=1', $request['request']['url']);
    }

    public function test_a_request_that_throws_is_still_traced(): void
    {
        // The 500 is the trace you most want to see. The error itself must
        // still reach Laravel's handler unchanged.
        $response = $this->getJson('/boom', ['X-Element-Flow' => 'test-trace-boom']);
        $this->assertSame(500, $response->getStatusCode());

        $request = app(TraceStore::class)->find('test-trace-boom')['requests'][0];
        $this->assertSame(500, $request['response']['status']);
        $this->assertSame('kaboom', $request['exception']['message']);
    }

    public function test_the_click_script_is_added_to_html_pages(): void
    {
        $this->get('/hello')->assertSee('element-flow/client.js', false);
        $this->get('/element-flow/client.js')->assertOk()->assertSee('window.__ELEMENT_FLOW__', false);
    }

    public function test_the_web_screens_work(): void
    {
        $this->getJson('/cvs/1', ['X-Element-Flow' => 'test-trace-5']);

        $this->get('/element-flow')->assertOk()->assertSee('test-trace-5');
        $this->get('/element-flow/test-trace-5')->assertOk()->assertSee('In short')->assertSee('CvController@show');
    }

    public function test_trace_page_has_the_plain_click_tip(): void
    {
        $this->getJson('/cvs/1', ['X-Element-Flow' => 'test-trace-7']);

        $this->get('/element-flow/test-trace-7')->assertOk()
            ->assertSee('a plain click opens your editor', false)
            ->assertSee('Click to open in your editor', false)
            ->assertSee("addEventListener('auxclick'", false);
    }

    public function test_pages_have_the_light_dark_system_switch(): void
    {
        $html = $this->get('/element-flow')->assertOk()->getContent();

        $this->assertStringContainsString('id="ef-theme"', $html);
        $this->assertStringContainsString('data-choice="dark"', $html);
        $this->assertStringContainsString('data-choice="system"', $html);
        $this->assertStringContainsString("localStorage.getItem('ef-theme')", $html);
        $this->assertStringContainsString('[data-theme=dark]', $html);
    }

    public function test_alt_click_open_saves_the_element_and_scans_the_source(): void
    {
        $element = base64_encode(json_encode(['tag' => 'button', 'id' => 'generate-pdf', 'classes' => ['btn', 'btn-primary'], 'text' => 'Generate PDF']));

        $this->get('/element-flow/open?id=test-trace-6&e='.$element)->assertRedirect('/element-flow/test-trace-6');

        $element = app(TraceStore::class)->find('test-trace-6')['element'];
        $this->assertSame('generate-pdf', $element['id']);
        $this->assertStringEndsWith('edit.blade.php', $element['scan']['template'][0]['file']);
    }
}
