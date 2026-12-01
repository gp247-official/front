<?php

namespace GP247\Front\Tests\Feature\FrontAdmin;

use GP247\Core\Models\AdminConfig;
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
        foreach (['cache_status', 'cache_page'] as $key) {
            AdminConfig::setConfigValue('global', $key, GP247_STORE_ID_GLOBAL, '1');
        }
        AdminConfig::forgetMemo();
        // The key is reported present, then gone when read: the old two-step read returned null.
        Cache::shouldReceive('has')->andReturn(true);
        Cache::shouldReceive('get')->andReturnNull();
        Cache::shouldReceive('put')->andReturnTrue();
        Cache::shouldReceive('remember')->andReturnUsing(fn ($key, $ttl, $build) => $build());

        $this->assertIsArray(FrontPage::getListTitleAdmin('zz-page-title-store'));
        $this->assertIsArray(FrontPage::getListTitleAdmin('zz-page-title-store'));
    }
}
