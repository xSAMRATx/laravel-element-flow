<?php

namespace Xsamratx\ElementFlow\Tests\Unit;

use Illuminate\Filesystem\Filesystem;
use PHPUnit\Framework\TestCase;
use Xsamratx\ElementFlow\Storage\TraceStore;

class TraceStoreTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/ef-store-'.uniqid();
    }

    protected function tearDown(): void
    {
        (new Filesystem)->deleteDirectory($this->dir);
    }

    public function test_it_keeps_only_the_newest_traces_but_never_removes_pinned_ones(): void
    {
        $store = new TraceStore(new Filesystem, $this->dir, 3);

        $store->saveElement('trace-01', ['tag' => 'a']);
        $store->pin('trace-01');

        foreach (['trace-02', 'trace-03', 'trace-04', 'trace-05'] as $id) {
            $store->saveRequest($id, ['response' => ['status' => 200]]);
        }

        $ids = array_column($store->all(), 'id');

        $this->assertSame(['trace-05', 'trace-04', 'trace-03', 'trace-01'], $ids);
        $this->assertTrue($store->find('trace-01')['pinned']);
    }

    public function test_clear_keeps_pinned_unless_asked(): void
    {
        $store = new TraceStore(new Filesystem, $this->dir, 50);
        $store->saveElement('trace-01', []);
        $store->saveElement('trace-02', []);
        $store->pin('trace-02');

        $this->assertSame(1, $store->clear());
        $this->assertSame(['trace-02'], array_column($store->all(), 'id'));

        $store->clear(true);
        $this->assertSame([], $store->all());
    }

    public function test_one_click_can_have_many_requests(): void
    {
        $store = new TraceStore(new Filesystem, $this->dir);
        $store->saveElement('trace-01', ['tag' => 'button']);
        $store->saveRequest('trace-01', ['n' => 1]);
        $store->saveRequest('trace-01', ['n' => 2]);

        $trace = $store->find('trace-01');
        $this->assertSame('button', $trace['element']['tag']);
        $this->assertSame([1, 2], array_column($trace['requests'], 'n'));
    }

    public function test_foreign_folders_are_never_listed_pruned_or_cleared(): void
    {
        // A wrong storage path must not delete somebody else's folders:
        // only folders that really hold a trace are ours to touch.
        $store = new TraceStore(new Filesystem, $this->dir, 1);
        (new Filesystem)->ensureDirectoryExists($this->dir.'/important-stuff');
        file_put_contents($this->dir.'/important-stuff/keep.txt', 'keep me');
        (new Filesystem)->ensureDirectoryExists($this->dir.'/empty-but-valid-id');

        $store->saveElement('trace-01', ['tag' => 'a']);
        $store->saveElement('trace-02', ['tag' => 'b']); // prunes trace-01 (keep = 1)

        $this->assertSame(['trace-02'], array_column($store->all(), 'id'));
        $this->assertSame(1, $store->clear(true));
        $this->assertFileExists($this->dir.'/important-stuff/keep.txt');
        $this->assertDirectoryExists($this->dir.'/empty-but-valid-id');
    }

    public function test_unsafe_ids_are_rejected(): void
    {
        $this->assertFalse(TraceStore::validId('../../etc'));
        $this->assertFalse(TraceStore::validId(['array']));
        $this->assertTrue(TraceStore::validId(TraceStore::newId()));
    }
}
