<?php

namespace GP247\Front\Tests\Feature\Seo;

use GP247\Core\Testing\InteractsWithAdminUser;
use GP247\Front\Admin\Livewire\SeoMetaSettings;
use GP247\Front\Library\SeoAudit;
use GP247\Front\Support\StaticRobotsFile;
use GP247\Front\Testing\ConfiguresSeoStore;
use GP247\Front\Tests\TestCase;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;

/**
 * A web server answers with a real public/robots.txt before the application is asked, so
 * the leftover framework file is cleared once and a file the owner wrote is kept,
 * respected and pointed out in the admin.
 *
 * Every test uses a throw-away public directory: the real one is never touched.
 *
 * @aidlc-unit seo
 * @aidlc-story US-SEO-004, US-SEO-audit
 * @aidlc-adr ADR-seo-robots-static-file
 */
class StaticRobotsFileTest extends TestCase
{
    use ConfiguresSeoStore;
    use DatabaseTransactions;
    use InteractsWithAdminUser;

    private const MIGRATION = __DIR__ . '/../../../src/Admin/Database/Migrations/upgrade/2026_12_22_221031_remove_default_static_robots.php';

    private const FRAMEWORK_DEFAULT = "User-agent: *\nDisallow:\n";

    private string $publicDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->publicDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gp247-robots-' . uniqid();
        File::makeDirectory($this->publicDir);
        $this->app->usePublicPath($this->publicDir);
        $this->setSeoConfig('seo.robots_txt', "User-agent: *\nDisallow: /cart");
    }

    protected function tearDown(): void
    {
        // WHY not the facade: one test replaces its delete().
        (new Filesystem())->deleteDirectory($this->publicDir);
        $this->resetSeoConfigCache();
        parent::tearDown();
    }

    public function test_an_update_clears_the_robots_file_that_came_with_the_framework(): void
    {
        $this->writeRobots(self::FRAMEWORK_DEFAULT);

        (require self::MIGRATION)->up();

        $this->assertFileDoesNotExist($this->robotsPath());
    }

    public function test_the_framework_file_is_recognised_whatever_its_line_endings_and_spacing(): void
    {
        $this->writeRobots("\xEF\xBB\xBFuser-agent:*\r\n\r\nDisallow: \r\n");

        $this->assertTrue(StaticRobotsFile::removeFrameworkDefault());
        $this->assertFileDoesNotExist($this->robotsPath());
    }

    public function test_a_robots_file_the_owner_wrote_is_kept_word_for_word(): void
    {
        foreach ([
            "User-agent: *\nDisallow:\nSitemap: https://shop.example.com/sitemap.xml\n",
            "# our own rules\nUser-agent: *\nDisallow:\n",
            "User-agent: GPTBot\nDisallow: /\n",
            "User-agent: *\nDisallow: /\n",
            '',
        ] as $own) {
            $this->writeRobots($own);

            (require self::MIGRATION)->up();

            $this->assertStringEqualsFile($this->robotsPath(), $own);
        }
    }

    public function test_the_file_stays_while_a_store_has_saved_rules_that_block_the_whole_site(): void
    {
        $this->writeRobots(self::FRAMEWORK_DEFAULT);
        $this->setSeoConfig('seo.robots_txt', "User-agent: *\nDisallow: /", 'zz-other-store');

        $this->assertFalse(StaticRobotsFile::removeFrameworkDefault());
        $this->assertFileExists($this->robotsPath());
    }

    public function test_a_site_without_the_file_updates_without_complaint(): void
    {
        (require self::MIGRATION)->up();

        $this->assertFalse(StaticRobotsFile::exists());
        $this->assertFalse(StaticRobotsFile::removeFrameworkDefault());
    }

    public function test_a_file_that_cannot_be_deleted_does_not_stop_the_update(): void
    {
        $this->writeRobots(self::FRAMEWORK_DEFAULT);
        File::partialMock()->shouldReceive('delete')->once()->with($this->robotsPath())->andReturnFalse();

        (require self::MIGRATION)->up();

        $this->assertFileExists($this->robotsPath());
    }

    public function test_the_settings_screen_says_when_the_site_uses_its_own_robots_file(): void
    {
        $this->asUser(slugs: ['admin_seo_meta']);

        Livewire::test(SeoMetaSettings::class)->assertDontSeeHtml('data-testid="seo-meta-robots-static-file"');

        $this->writeRobots("User-agent: *\nDisallow: /private/\n");

        Livewire::test(SeoMetaSettings::class)
            ->assertSeeHtml('data-testid="seo-meta-robots-static-file"')
            ->assertSee(gp247_language_render('admin.seo.robots_static_file'));
    }

    public function test_the_seo_check_lists_an_own_robots_file_to_review_not_to_fix(): void
    {
        $this->assertArrayNotHasKey('robots_static_file', $this->findings());

        $this->writeRobots("User-agent: *\nDisallow: /private/\n");

        $this->assertSame(SeoAudit::LEVEL_REVIEW, $this->findings()['robots_static_file']['level']);
        $this->assertArrayNotHasKey('robots_blocks_site', $this->findings());
    }

    public function test_the_seo_check_reads_the_rules_crawlers_really_receive(): void
    {
        $this->writeRobots("User-agent: *\nDisallow: /\n");
        $this->assertArrayHasKey('robots_blocks_site', $this->findings(), 'the file blocks the site although the saved rules do not');

        $this->writeRobots("User-agent: *\nDisallow: /private/\n");
        $this->setSeoConfig('seo.robots_txt', "User-agent: *\nDisallow: /");
        $this->assertArrayNotHasKey('robots_blocks_site', $this->findings(), 'saved rules hidden by the file block nothing');
    }

    /** @return array<string, array> */
    private function findings(): array
    {
        return SeoAudit::run(config('app.storeId'))['findings'];
    }

    private function robotsPath(): string
    {
        return $this->publicDir . DIRECTORY_SEPARATOR . 'robots.txt';
    }

    private function writeRobots(string $content): void
    {
        file_put_contents($this->robotsPath(), $content);
    }
}
