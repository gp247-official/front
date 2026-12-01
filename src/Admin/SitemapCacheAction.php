<?php

namespace GP247\Front\Admin;

use GP247\Core\Models\AdminStore;
use GP247\Front\Controllers\SeoController;

/**
 * "Clear sitemap cache" button of the core's Performance & cache screen: the sitemap of every
 * store is built again on its next visit. The Sitemap screen keeps its own per-store button.
 *
 * The provider registers it only when the core has the CacheAction contract, so front keeps
 * booting on an older core (this class is then never loaded).
 *
 * @aidlc-unit seo
 * @aidlc-story US-AUI-performance-cache-screen
 * @aidlc-adr admin-shell_performance-cache-screen
 */
class SitemapCacheAction implements \GP247\Core\Support\Cache\CacheAction
{
    /**
     * Move the sitemap cache version of every store on.
     *
     * @return void
     */
    public function run(): void
    {
        foreach (AdminStore::pluck('id') as $storeId) {
            SeoController::bumpCacheVersion($storeId);
        }
    }
}
