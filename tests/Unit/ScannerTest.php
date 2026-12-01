<?php

namespace Xsamratx\ElementFlow\Tests\Unit;

use Xsamratx\ElementFlow\Scanner\SourceScanner;
use Xsamratx\ElementFlow\Tests\TestCase;

class ScannerTest extends TestCase
{
    public function test_it_finds_template_css_js_and_the_handler_chain(): void
    {
        $scan = SourceScanner::fromConfig()->scan(['tag' => 'button', 'id' => 'generate-pdf', 'classes' => ['btn', 'btn-primary'], 'text' => 'Generate PDF']);

        $this->assertStringEndsWith('edit.blade.php', $scan['template'][0]['file']);
        $this->assertSame(2, $scan['template'][0]['line']);

        $selectors = array_column($scan['css'], 'selector');
        $this->assertContains('.btn-primary', $selectors);
        $this->assertContains('#generate-pdf:hover', $selectors);

        $handler = collect($scan['handlers'])->firstWhere('name', 'generatePdf');
        $this->assertNotNull($handler);
        $this->assertStringEndsWith('app.js', $handler['file']);
        $this->assertSame(1, $handler['line']);
        $this->assertContains('/cvs/5/pdf', array_column($handler['server_calls'], 'url'));

        $this->assertNotEmpty(array_filter($scan['js_usage'], fn ($u) => str_ends_with($u['file'], 'app.js')));
    }

    public function test_it_finds_vue_click_handlers(): void
    {
        $scan = SourceScanner::fromConfig()->scan(['tag' => 'button', 'classes' => ['btn-save'], 'text' => 'Save CV']);

        $this->assertStringEndsWith('CvCard.vue', $scan['template'][0]['file']);
        $this->assertNotNull(collect($scan['handlers'])->firstWhere('name', 'saveCv'));
    }
}
