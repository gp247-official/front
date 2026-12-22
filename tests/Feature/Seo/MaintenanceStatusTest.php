<?php

namespace GP247\Front\Tests\Feature\Seo;

use GP247\Core\Models\AdminStore;
use GP247\Core\Models\AdminUser;
use GP247\Front\Testing\InteractsWithFrontStore;
use GP247\Front\Tests\TestCase;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\File;

/**
 * A store in maintenance mode tells crawlers "temporarily unavailable" (503) instead of
 * serving the maintenance page as if it were the content of every URL.
 *
 * @aidlc-unit seo
 * @aidlc-story US-SEO-maintenance-status
 * @aidlc-adr ADR-seo-indexing-signals
 */
class MaintenanceStatusTest extends TestCase
{
    use DatabaseTransactions;
    use InteractsWithFrontStore;

    private ?string $viewRoot = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpFrontStore();
    }

    protected function tearDown(): void
    {
        if ($this->viewRoot !== null) {
            File::deleteDirectory($this->viewRoot);
        }
        $this->tearDownFrontStore();
        self::clearAdminStoreCache();
        parent::tearDown();
    }

    public function test_visitors_get_the_maintenance_page_with_a_temporary_unavailable_status(): void
    {
        $this->closeStore();

        $response = $this->get('/');

        $response->assertStatus(503);
        $response->assertHeader('Retry-After', '3600');
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString((string) gp247_store_info('maintain_content'), (string) $response->getContent());
    }

    public function test_the_sitemap_is_unavailable_too_instead_of_a_web_page_answering_ok(): void
    {
        $this->closeStore();

        $this->get('/sitemap.xml')->assertStatus(503);
    }

    public function test_robots_txt_still_answers_normally_during_maintenance(): void
    {
        $this->closeStore();

        $response = $this->get('/robots.txt');

        $response->assertOk();
        $this->assertStringStartsWith('text/plain', (string) $response->headers->get('Content-Type'));
        $response->assertSee('Sitemap:', escape: false);
    }

    public function test_the_active_template_keeps_its_own_maintenance_page(): void
    {
        $this->viewRoot = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gp247-maintenance-' . uniqid();
        $layout = $this->viewRoot . '/' . gp247_store_info('template') . '/layout';
        File::makeDirectory($layout, recursive: true);
        File::put($layout . '/maintenance_content.blade.php', '<p>ZZ back at noon</p>');
        app('view')->getFinder()->prependNamespace('GP247TemplatePath', $this->viewRoot);
        $this->closeStore();

        $this->get('/')->assertStatus(503)->assertSee('ZZ back at noon');
    }

    public function test_a_signed_in_admin_still_browses_the_store_during_maintenance(): void
    {
        $this->closeStore();
        $admin = AdminUser::query()->firstOrFail();

        // WHY a buffer: the reminder bar is echoed ahead of the page, not part of the response.
        ob_start();
        $response = $this->actingAs($admin, 'admin')->get('/');
        $printed = (string) ob_get_clean();

        $response->assertOk();
        $this->assertStringContainsString('Maintenance', $printed);
    }

    public function test_an_open_store_is_not_affected(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $this->assertFalse($response->headers->has('Retry-After'));
    }

    /** Switch the current store to maintenance; the transaction rolls it back. */
    private function closeStore(): void
    {
        AdminStore::query()->whereKey(config('app.storeId'))->update(['active' => 0]);
        self::clearAdminStoreCache();
        $this->assertSame('0', (string) gp247_store_info('active'), 'the store is in maintenance mode');
    }
}
