<?php

namespace Xsamratx\ElementFlow\Tests\Unit;

use Xsamratx\ElementFlow\Support\BladeAnnotator;
use Xsamratx\ElementFlow\Tests\TestCase;

class BladeAnnotatorTest extends TestCase
{
    public function test_it_adds_the_exact_line_to_html_tags_only(): void
    {
        $template = "<div class=\"a\">\n  <button>Save</button>\n</div>\n<script>\n  let x = '<div>';\n</script>\n<x-alert />";

        $out = BladeAnnotator::annotate($template, base_path('resources/views/cv.blade.php'));

        $this->assertStringContainsString('<div data-ef-src="resources/views/cv.blade.php:1" class="a">', $out);
        $this->assertStringContainsString('<button data-ef-src="resources/views/cv.blade.php:2">', $out);
        $this->assertStringContainsString("let x = '<div>';", $out);
        $this->assertStringContainsString('<x-alert />', $out);
    }

    public function test_vendor_views_are_left_alone(): void
    {
        $this->assertSame('<div></div>', BladeAnnotator::annotate('<div></div>', base_path('vendor/foo/view.blade.php')));
    }
}
