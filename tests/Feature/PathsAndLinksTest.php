<?php

namespace Xsamratx\ElementFlow\Tests\Feature;

use Illuminate\Filesystem\Filesystem;
use Xsamratx\ElementFlow\Storage\TraceStore;
use Xsamratx\ElementFlow\Support\Paths;
use Xsamratx\ElementFlow\Tests\TestCase;

/**
 * Editor links must open on Windows and Linux, and the screens must stay safe.
 */
class PathsAndLinksTest extends TestCase
{
    public function test_windows_paths_give_clean_editor_links(): void
    {
        $file = 'D:\\SAMRAT\\PROJECTS\\bio-vault\\routes\\web.php';

        $this->assertSame('vscode://file/D:/SAMRAT/PROJECTS/bio-vault/routes/web.php:12', Paths::editorLink($file, 12));

        config(['element-flow.editor' => 'cursor']);
        $this->assertSame('cursor://file/D:/SAMRAT/PROJECTS/bio-vault/routes/web.php:12', Paths::editorLink($file, 12));

        config(['element-flow.editor' => 'phpstorm']);
        $this->assertSame('phpstorm://open?file=D:/SAMRAT/PROJECTS/bio-vault/routes/web.php&line=12', Paths::editorLink($file, 12));

        config(['element-flow.editor' => 'sublime']);
        $this->assertSame('subl://open?url=file:///D:/SAMRAT/PROJECTS/bio-vault/routes/web.php&line=12', Paths::editorLink($file, 12));
    }

    public function test_linux_paths_have_one_slash_after_file(): void
    {
        $file = '/home/samrat/www/laravel-vue-lab/routes/web.php';

        $this->assertSame('vscode://file/home/samrat/www/laravel-vue-lab/routes/web.php:1', Paths::editorLink($file, 1));

        config(['element-flow.editor' => 'idea']);
        $this->assertSame('idea://open?file=/home/samrat/www/laravel-vue-lab/routes/web.php&line=1', Paths::editorLink($file, 1));

        config(['element-flow.editor' => 'sublime']);
        $this->assertSame('subl://open?url=file:///home/samrat/www/laravel-vue-lab/routes/web.php&line=1', Paths::editorLink($file, 1));
    }

    public function test_spaces_and_special_characters_are_encoded(): void
    {
        $this->assertSame('vscode://file/D:/My%20Projects/app/%23old/X.php:3', Paths::editorLink('D:/My Projects/app/#old/X.php', 3));
        $this->assertSame('vscode://file/home/me/My%20App/a%26b.php:1', Paths::editorLink('/home/me/My App/a&b.php', 0));

        config(['element-flow.editor' => 'phpstorm']);
        $this->assertSame('phpstorm://open?file=/home/me/My%20App/a%26b.php&line=1', Paths::editorLink('/home/me/My App/a&b.php', 1));
    }

    public function test_docker_path_mapping_still_works(): void
    {
        config(['element-flow.local_path' => 'D:\\SAMRAT\\PROJECTS\\app']);

        $this->assertSame('vscode://file/D:/SAMRAT/PROJECTS/app/routes/web.php:5', Paths::editorLink(base_path('routes/web.php'), 5));
    }

    public function test_locate_only_answers_pages_on_this_computer(): void
    {
        $element = base64_encode(json_encode(['tag' => 'button', 'id' => 'generate-pdf']));

        $this->get('/element-flow/locate?e='.$element, ['Origin' => 'http://localhost:3000'])
            ->assertOk()
            ->assertHeader('Access-Control-Allow-Origin', 'http://localhost:3000');

        $this->get('/element-flow/locate?e='.$element, ['Origin' => 'https://evil.example.com'])
            ->assertOk()
            ->assertHeaderMissing('Access-Control-Allow-Origin');
    }

    public function test_routes_that_only_start_with_the_screen_name_are_still_traced(): void
    {
        $this->app['router']->get('/element-flowers', fn () => 'flowers');

        $this->get('/element-flowers', ['X-Element-Flow' => 'flowers-trace-1'])->assertOk();

        $this->assertNotNull(app(TraceStore::class)->find('flowers-trace-1'));
    }

    public function test_clicks_without_requests_also_count_towards_the_limit(): void
    {
        $store = new TraceStore(new Filesystem, $this->storage.'/limit', 2);

        foreach (['20260101-000001-aaaa', '20260101-000002-aaaa', '20260101-000003-aaaa'] as $id) {
            $store->saveElement($id, ['tag' => 'button']);
        }

        $this->assertNull($store->find('20260101-000001-aaaa'));
        $this->assertNotNull($store->find('20260101-000003-aaaa'));
    }
}
