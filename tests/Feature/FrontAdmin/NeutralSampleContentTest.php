<?php

namespace GP247\Front\Tests\Feature\FrontAdmin;

use GP247\Front\Admin\Database\Seeders\DataFrontDefaultSeeder;
use GP247\Front\Models\FrontPageDescription;
use GP247\Front\Tests\TestCase;
use Illuminate\Foundation\Testing\DatabaseTransactions;

/**
 * A new site opens with text its owner can leave online: no filler, no name of another product,
 * no link to nowhere.
 *
 * @aidlc-unit front-admin
 * @aidlc-story US-FADM-neutral-sample-content
 */
class NeutralSampleContentTest extends TestCase
{
    use DatabaseTransactions;

    public function test_the_about_page_of_a_new_site_is_neutral_in_every_language(): void
    {
        $before = FrontPageDescription::pluck('page_id')->unique()->all();

        (new DataFrontDefaultSeeder)->run();

        $pages = FrontPageDescription::whereNotIn('page_id', $before)->get()->groupBy('lang');
        foreach (['vi' => 'Giới thiệu', 'en' => 'About us', 'ja' => '当店について'] as $lang => $name) {
            $about = $pages[$lang]->firstWhere('name', $name);
            $this->assertNotNull($about, $lang);
            $text = implode(' ', $about->only(['name', 'keyword', 'description', 'content']));
            $this->assertStringNotContainsStringIgnoringCase('lorem', $text);
            $this->assertStringNotContainsStringIgnoringCase('gp247', $text);
        }
    }

    public function test_no_default_link_goes_nowhere(): void
    {
        foreach ((new DataFrontDefaultSeeder)->defaultLinks() as $link) {
            $this->assertNotContains($link['url'], ['', '#'], $link['name']);
        }
    }
}
