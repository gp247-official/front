<?php

namespace GP247\Front\Tests\Feature\FrontAdmin;

use GP247\Front\Models\FrontPage;
use GP247\Front\Tests\TestCase;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;

/**
 * The cached page title list of the admin is read in one step: it is an array on every read,
 * even when the cached key expires between "is it cached?" and "read it".
 *
 * @aidlc-unit front-admin
 * @aidlc-story US-AUI-cache-config-hardening
 * @aidlc-adr admin-shell_cache-config-hardening
 */
class PageTitleCacheTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * @return void
     */
    public function test_the_cached_page_title_list_is_an_array_on_the_first_and_on_later_reads(): void
    {
        // An in-memory cache driver turns the lookup-list cache on (gp247_cache_lookup_enabled).
        config(['cache.default' => 'zz_memory', 'cache.stores.zz_memory' => ['driver' => 'redis']]);
        // The key is reported present, then gone when read: the old two-step read returned null.
        Cache::shouldReceive('has')->andReturn(true);
        Cache::shouldReceive('get')->andReturnNull();
        Cache::shouldReceive('put')->andReturnTrue();
        // WHY times(): with a core that decides by driver the list goes through the cache; an older
        // core has no such helper and the list is read directly.
        Cache::shouldReceive('remember')->times(function_exists('gp247_cache_lookup_enabled') ? 2 : 0)
            ->andReturnUsing(fn ($key, $ttl, $build) => $build());

        $this->assertIsArray(FrontPage::getListTitleAdmin('zz-page-title-store'));
        $this->assertIsArray(FrontPage::getListTitleAdmin('zz-page-title-store'));
    }
}
