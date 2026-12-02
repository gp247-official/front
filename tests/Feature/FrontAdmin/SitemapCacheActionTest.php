<?php

namespace GP247\Front\Tests\Feature\FrontAdmin;

use GP247\Core\Models\AdminStore;
use GP247\Front\Controllers\SeoController;
use GP247\Front\Tests\TestCase;
use Illuminate\Foundation\Testing\DatabaseTransactions;

/**
 * gp247/front adds a "Clear sitemap cache" button to the core's Performance & cache screen:
 * the sitemap of every store is built again on its next visit.
 *
 * @aidlc-unit seo
 * @aidlc-story US-AUI-performance-cache-screen
 * @aidlc-adr admin-shell_performance-cache-screen
 */
class SitemapCacheActionTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * Whether the installed gp247/core has the cache-action contract (Performance & cache screen).
     *
     * @return bool
     */
    private function coreHasCacheActions(): bool
    {
        return interface_exists(\GP247\Core\Support\Cache\CacheAction::class);
    }

    public function test_front_registers_the_sitemap_button_only_on_a_core_with_cache_actions(): void
    {
        $entry = config('gp247-config.admin.cache_actions.sitemap');
        if (!$this->coreHasCacheActions()) {
            // An older core: front still boots and registers nothing.
            $this->assertNull($entry);

            return;
        }

        $this->assertIsArray($entry);
        $this->assertTrue(class_exists($entry['class'] ?? ''));
        $this->assertInstanceOf(\GP247\Core\Support\Cache\CacheAction::class, app($entry['class']));
    }

    public function test_the_sitemap_of_every_store_is_built_again_after_the_button(): void
    {
        if (!$this->coreHasCacheActions()) {
            $this->markTestSkipped('The installed gp247/core has no Performance & cache screen.');
        }
        $storeIds = AdminStore::pluck('id')->map(fn ($id) => (string) $id)->all();
        $this->assertNotEmpty($storeIds);
        $before = [];
        foreach ($storeIds as $id) {
            $before[$id] = SeoController::cacheVersion($id);
        }

        app(config('gp247-config.admin.cache_actions.sitemap.class'))->run();

        foreach ($storeIds as $id) {
            $this->assertSame($before[$id] + 1, SeoController::cacheVersion($id), 'store ' . $id);
        }
    }
}
