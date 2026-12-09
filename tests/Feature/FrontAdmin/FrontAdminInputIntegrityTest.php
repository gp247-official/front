<?php

namespace GP247\Front\Tests\Feature\FrontAdmin;

use GP247\Core\Models\AdminConfig;
use GP247\Core\Models\AdminLanguage;
use GP247\Core\Models\AdminStore;
use GP247\Core\Testing\InteractsWithAdminUser;
use GP247\Front\Admin\Livewire\BannerForm;
use GP247\Front\Admin\Livewire\BannerTypeForm;
use GP247\Front\Admin\Livewire\LayoutBlockManager;
use GP247\Front\Admin\Livewire\LinkGroupForm;
use GP247\Front\Admin\Livewire\LinkManager;
use GP247\Front\Admin\Livewire\PageManager;
use GP247\Front\Models\FrontBannerType;
use GP247\Front\Models\FrontLayoutBlock;
use GP247\Front\Models\FrontLinkGroup;
use GP247\Front\Models\FrontPage;
use GP247\Front\Models\FrontPageDescription;
use GP247\Front\Tests\TestCase;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;

/**
 * Data-entry integrity of the front content screens: banner-type and link-group codes are unique within a store (two
 * stores may share `menu` or `banner`), codes are compared after normalisation, field lengths follow the columns, saving
 * a page keeps the text of a language that is switched off, and the block list flags blocks of another template.
 *
 * @aidlc-unit front-admin
 * @aidlc-story US-FADM-001
 * @aidlc-story US-FADM-002
 * @aidlc-story US-FADM-003
 * @aidlc-story US-FADM-004
 * @aidlc-adr front-admin_content-input-integrity
 */
class FrontAdminInputIntegrityTest extends TestCase
{
    use DatabaseTransactions;
    use InteractsWithAdminUser;

    protected function setUp(): void
    {
        parent::setUp();
        // WHY: store pickers only take effect with a multi-store plugin on; the transaction removes the flag again.
        AdminConfig::updateOrCreate(
            ['group' => 'Plugins', 'key' => 'MultiStore', 'store_id' => GP247_STORE_ID_GLOBAL],
            ['code' => 'Other', 'sort' => 0, 'value' => '1', 'detail' => 'test'],
        );
        $this->resetStatic(AdminConfig::class, ['getAllGlobal' => null, 'getAllConfigOfStore' => []]);
    }

    protected function tearDown(): void
    {
        $this->resetStatic(AdminLanguage::class, ['getListActive' => null]);
        session()->forget('adminStoreId');
        parent::tearDown();
    }

    /**
     * @param class-string $class
     * @param array<string, mixed> $values Static property name => value.
     */
    private function resetStatic(string $class, array $values): void
    {
        foreach ($values as $name => $value) {
            $prop = new \ReflectionProperty($class, $name);
            $prop->setAccessible(true);
            $prop->setValue(null, $value);
        }
    }

    private function makeStore(): AdminStore
    {
        $suffix = uniqid();

        return AdminStore::create([
            'language' => 'en', 'currency' => 'USD', 'template' => 'GP247Front',
            'code' => 'ti' . substr($suffix, -10), 'domain' => 'ti-' . $suffix . '.local', 'status' => 1,
        ]);
    }

    public function test_two_stores_can_each_have_a_banner_type_with_the_same_code(): void
    {
        $this->asUser(slugs: ['admin_banner']);
        $code = 'zzb' . substr(uniqid(), -8);
        foreach ([$this->makeStore(), $this->makeStore()] as $store) {
            Livewire::test(BannerTypeForm::class)
                ->set('formStoreId', (string) $store->id)
                ->set('form.code', $code)->set('form.name', 'Shared code')
                ->call('save')
                ->assertHasNoErrors();
        }

        $this->assertSame(2, FrontBannerType::where('code', $code)->count());
    }

    public function test_two_stores_can_each_have_a_link_group_with_the_same_code(): void
    {
        $this->asUser(slugs: ['admin_link']);
        $code = 'zzg' . substr(uniqid(), -8);
        foreach ([$this->makeStore(), $this->makeStore()] as $store) {
            Livewire::test(LinkGroupForm::class)
                ->set('formStoreId', (string) $store->id)
                ->set('form.code', $code)->set('form.name', 'Shared code')
                ->call('save')
                ->assertHasNoErrors();
        }

        $this->assertSame(2, FrontLinkGroup::where('code', $code)->count());
    }

    public function test_a_code_that_normalises_to_an_existing_one_in_the_same_store_is_reported_on_the_form(): void
    {
        $this->asUser(slugs: ['admin_banner', 'admin_link']);
        $store = $this->makeStore();
        $suffix = substr(uniqid(), -6);
        FrontBannerType::create(['code' => 'zz-dup-' . $suffix, 'name' => 'First', 'store_id' => $store->id]);
        FrontLinkGroup::create(['code' => 'zz-dup-' . $suffix, 'name' => 'First', 'store_id' => $store->id]);

        Livewire::test(BannerTypeForm::class)
            ->set('formStoreId', (string) $store->id)
            ->set('form.code', 'ZZ Dup ' . $suffix)->set('form.name', 'Second')
            ->call('save')
            ->assertHasErrors('form.code');
        Livewire::test(LinkGroupForm::class)
            ->set('formStoreId', (string) $store->id)
            ->set('form.code', 'ZZ Dup ' . $suffix)->set('form.name', 'Second')
            ->call('save')
            ->assertHasErrors('form.code');
    }

    public function test_a_banner_type_code_longer_than_a_banner_can_store_is_refused(): void
    {
        $this->asUser(slugs: ['admin_banner']);

        Livewire::test(BannerTypeForm::class)
            ->set('formStoreId', (string) GP247_STORE_ID_ROOT)
            ->set('form.code', str_repeat('a', 21))->set('form.name', 'Too long')
            ->call('save')
            ->assertHasErrors('form.code');
    }

    public function test_a_legacy_banner_type_with_a_long_code_can_still_be_renamed(): void
    {
        $this->asUser(slugs: ['admin_banner']);
        $code = 'zz-legacy-long-code-' . substr(uniqid(), -6);
        $type = FrontBannerType::create(['code' => $code, 'name' => 'Old name', 'store_id' => GP247_STORE_ID_ROOT]);

        Livewire::test(BannerTypeForm::class, ['id' => (string) $type->id])
            ->set('form.name', 'New name')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('New name', FrontBannerType::find($type->id)->name);
        $this->assertSame($code, FrontBannerType::find($type->id)->code);
    }

    public function test_a_code_sent_as_an_array_or_with_unicode_controls_is_a_form_error_not_a_server_error(): void
    {
        $this->asUser(slugs: ['admin_banner', 'admin_link']);
        $suffix = substr(uniqid(), -6);
        FrontLinkGroup::create(['code' => 'zzmenu-' . $suffix, 'name' => 'First', 'store_id' => GP247_STORE_ID_ROOT]);

        Livewire::test(BannerTypeForm::class)
            ->set('formStoreId', (string) GP247_STORE_ID_ROOT)
            ->set('form.code', ['x'])->set('form.name', 'Array code')
            ->call('save')
            ->assertHasErrors('form.code');
        Livewire::test(LinkGroupForm::class)
            ->set('formStoreId', (string) GP247_STORE_ID_ROOT)
            ->set('form.code', "zzmenu-$suffix\u{A0}")->set('form.name', 'Same code with a no-break space')
            ->call('save')
            ->assertHasErrors('form.code');
        Livewire::test(LinkGroupForm::class)
            ->set('formStoreId', (string) GP247_STORE_ID_ROOT)
            ->set('form.code', "\u{85}")->set('form.name', 'Only a control character')
            ->call('save')
            ->assertHasErrors('form.code');
    }

    public function test_banner_and_link_urls_longer_than_their_column_are_refused_on_the_form(): void
    {
        $this->asUser(slugs: ['admin_banner', 'admin_link']);
        $url = '/' . str_repeat('a', 100);

        Livewire::test(BannerForm::class)
            ->set('formStoreId', (string) GP247_STORE_ID_ROOT)
            ->set('form.name', 'ZZ long url')->set('form.url', $url)
            ->set('form.target', '_self')->set('form.sort', 0)
            ->call('save')
            ->assertHasErrors('form.url');
        Livewire::test(LinkManager::class)
            ->set('formStoreId', (string) GP247_STORE_ID_ROOT)
            ->set('form.name', 'ZZ long url')->set('form.group', 'menu')
            ->set('form.url', $url)->set('form.target', '_self')->set('form.sort', 0)
            ->call('save')
            ->assertHasErrors('form.url');
    }

    public function test_layout_block_position_and_page_scope_longer_than_their_column_are_refused(): void
    {
        $this->asUser(slugs: ['admin_layout_block']);

        Livewire::test(LayoutBlockManager::class)
            ->set('form.name', 'ZZ long block')
            ->set('form.position', str_repeat('p', 101))
            ->set('form.page', array_map(fn ($i) => 'page_type_' . str_pad((string) $i, 10, '0', STR_PAD_LEFT), range(1, 12)))
            ->set('form.text', '<p>x</p>')->set('form.type', 'html')->set('form.sort', 0)->set('form.status', 1)
            ->call('save')
            ->assertHasErrors(['form.position', 'form.page']);

        Livewire::test(LayoutBlockManager::class)
            ->set('form.name', 'ZZ nested page block')->set('form.position', 'top')
            ->set('form.page', [['front_home']])
            ->set('form.text', '<p>x</p>')->set('form.type', 'html')->set('form.sort', 0)->set('form.status', 1)
            ->call('save')
            ->assertHasErrors('form.page');
    }

    public function test_saving_a_page_keeps_the_text_of_a_language_that_is_switched_off(): void
    {
        $this->asUser(slugs: ['admin_page']);
        $active = array_keys(AdminLanguage::getListActive()->all());
        $this->assertGreaterThanOrEqual(2, count($active), 'needs two active languages');
        [$kept, $off] = [$active[0], $active[1]];

        $page = FrontPage::create(['alias' => 'zz-lang-' . substr(uniqid(), -6), 'status' => 1, 'image' => '', 'store_id' => GP247_STORE_ID_ROOT]);
        foreach ([$kept => 'Visible title', $off => 'Text written while the language was on'] as $lang => $name) {
            FrontPageDescription::create(['page_id' => $page->id, 'lang' => $lang, 'name' => $name, 'keyword' => '', 'description' => '', 'content' => '']);
        }

        AdminLanguage::where('code', $off)->update(['status' => 0]);
        $this->resetStatic(AdminLanguage::class, ['getListActive' => null]);

        $component = Livewire::test(PageManager::class, ['id' => $page->id]);
        foreach (array_keys(AdminLanguage::getListActive()->all()) as $lang) {
            $component->set("descriptions.$lang.name", $lang === $kept ? 'Visible title, edited' : 'Other title');
        }
        // WHY: a crafted payload may still carry the switched-off language; it must not overwrite the stored text.
        $component->set("descriptions.$off.name", 'Overwritten from the payload')
            ->call('save')
            ->assertHasNoErrors();

        $rows = FrontPageDescription::where('page_id', $page->id)->pluck('name', 'lang');
        $this->assertSame('Visible title, edited', $rows[$kept]);
        $this->assertSame('Text written while the language was on', $rows[$off] ?? null);
    }

    public function test_the_block_list_flags_blocks_of_another_template(): void
    {
        $this->asUser(slugs: ['admin_layout_block']);
        $active = (string) gp247_store_info(key: 'template', storeId: GP247_STORE_ID_ROOT);
        $base = ['position' => 'top', 'page' => '*', 'text' => '<p>x</p>', 'type' => 'html', 'sort' => 0, 'status' => 1, 'store_id' => GP247_STORE_ID_ROOT];
        FrontLayoutBlock::create($base + ['name' => 'ZZ current template block', 'template' => $active]);
        FrontLayoutBlock::create($base + ['name' => 'ZZ old template block', 'template' => 'ZZRetiredTheme']);

        $html = Livewire::test(LayoutBlockManager::class)->set('keyword', 'ZZ ')->html();

        $this->assertSame(1, substr_count($html, 'data-testid="admin-layout-block-list-inactive-template"'));
        $this->assertStringContainsString('ZZRetiredTheme', $html);
    }
}
