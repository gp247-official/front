<?php

namespace GP247\Front\Admin\Livewire;

use GP247\Core\AdminShell\Domain\AdminUserContract;
use GP247\Core\AdminShell\Infrastructure\HasValidationLabels;
use GP247\Core\AdminShell\Infrastructure\ResourcePanel;
use GP247\Core\Models\AdminStore;
use GP247\Front\Models\FrontLayoutBlock;
use GP247\Front\Models\FrontPage;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;

/**
 * Layout block manager — two-panel screen (form left, list right) following the
 * ResourcePanel pattern (ADR-005, ADR-007, ui-tailadmin P1). Replaces the separate
 * LayoutBlockList + LayoutBlockForm pair. Gated by `admin_layout_block`.
 *
 * @aidlc-unit front-admin
 * @aidlc-story US-FADM-004
 * @aidlc-adr ADR-001, ADR-005, ADR-006, ADR-007, front-admin_content-input-integrity
 */
class LayoutBlockManager extends ResourcePanel
{
    use HasValidationLabels;

    protected ?string $permission = 'admin_layout_block';

    /**
     * Keep list state (page/keyword/sort) and the edited record on screen when
     * editing/saving, instead of remounting via route navigation.
     *
     * @var bool
     * @aidlc-story US-AUI-two-panel-state-preservation
     * @aidlc-adr ADR-admin-shell-rbac-two-panel-state-preservation
     */
    protected bool $keepStateOnSave = true;

    /**
     * `text` carries admin-authored rich HTML (rich-text editor, type=html) or a raw view
     * name (type=view) — either way it must survive save() unescaped. See
     * ResourcePanel::$richFields.
     *
     * @var array<int, string>
     */
    protected array $richFields = ['text'];

    /**
     * Store-scoped: pick a store on create (root admin), show it in the list, lock
     * it on edit. Changing the store on create resets `text`, whose view/page
     * options (template blocks, CMS page aliases) are store-specific.
     *
     * @return array<string, mixed>|null
     *
     * @aidlc-unit front-admin
     * @aidlc-story US-SADM-store-content-assignment
     * @aidlc-adr admin-shell_store-scoped-resource-panel
     */
    protected function storeScoped(): ?array
    {
        return ['display' => 'name', 'reset' => ['text']];
    }

    /**
     * Store-scoped layout-block query: root admin shows every store's blocks; a
     * scoped context (store-admin/switcher) or single-store install filters to own.
     *
     * @return \Illuminate\Database\Eloquent\Builder
     */
    protected function baseQuery()
    {
        $query = FrontLayoutBlock::query();
        if (!($this->storeScopeActive() && $this->isRootScope())) {
            $query->where('store_id', $this->storeContext());
        }

        return $query;
    }

    /**
     * @return array<int, string>
     */
    protected function searchable(): array
    {
        return ['name'];
    }

    /**
     * Language keys naming the searched columns (shown in the search box).
     *
     * @return array<string, string>
     *
     * @aidlc-story US-admin-shell-list-search-scope-hint
     */
    protected function searchLabels(): array
    {
        return [
            'name' => 'admin.layout_block.name',
        ];
    }

    /**
     * @return array<int, string>
     */
    protected function sortableColumns(): array
    {
        return ['name', 'type', 'position', 'sort', 'status'];
    }

    /**
     * @return array{0: string, 1: string}
     */
    protected function defaultSort(): array
    {
        return ['sort', 'asc'];
    }

    /**
     * @return array<string, mixed>
     */
    protected function formDefaults(): array
    {
        return [
            'name'     => '',
            'position' => '',
            'page'     => [],
            'text'     => '',
            'type'     => 'html',
            'sort'     => 0,
            'status'   => 1,
        ];
    }

    /**
     * @param FrontLayoutBlock $model
     * @return array<string, mixed>
     */
    protected function fillForm($model): array
    {
        // Store is immutable on edit — expose it for the read-only display + to scope
        // the view/page option lists to the record's own store.
        $this->formStoreId = (string) $model->store_id;

        return [
            'name'     => (string) $model->name,
            'position' => (string) $model->position,
            'page'     => $model->page === '*' ? ['*'] : array_values(array_filter(explode(',', (string) $model->page))),
            'text'     => (string) $model->text,
            'type'     => $model->type ?: 'html',
            'sort'     => (int) $model->sort,
            'status'   => (int) $model->status,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            'form.name'     => ['required', 'string', 'max:255'],
            // WHY: lengths follow the columns (front_layout_block.position 100, .page 200 once the page types are joined).
            'form.position' => ['required', 'string', 'max:100'],
            'form.page'     => ['required', 'array', 'min:1', static function (string $attribute, $value, \Closure $fail): void {
                $pages = (array) $value;
                // WHY: a crafted payload may nest arrays; it must be a form error, not a 500 from implode().
                if (array_filter($pages, static fn ($page): bool => !is_string($page)) !== []) {
                    $fail(gp247_language_render('admin.layout_block.page'));

                    return;
                }
                if (mb_strlen(self::joinPages($pages)) > self::PAGE_MAX) {
                    $fail(gp247_language_render('admin.layout_block.page_too_many'));
                }
            }],
            'form.text'     => ['required', 'string'],
            'form.type'     => ['required', 'in:html,view,page'],
            'form.sort'     => ['required', 'numeric', 'min:0'],
        ];
    }

    /**
     * Reuse the existing v1 layout-block label keys for validator attributes.
     *
     * @return array<string, string>
     */
    protected function attributeLabels(): array
    {
        return [
            'form.name' => 'admin.layout_block.name',
            'form.position' => 'admin.layout_block.position',
            'form.page' => 'admin.layout_block.page',
            'form.text' => 'admin.layout_block.text',
            'form.type' => 'admin.layout_block.type',
            'form.sort' => 'admin.sort',
        ];
    }

    /**
     * @param array<string, mixed> $data
     * @return void
     */
    protected function persist(array $data): void
    {
        // WHY: an HTML block is printed on every page as typed, scripts included — that is what it is
        // for — so only an administrator writes one or turns one into something else.
        $current = $this->editingId !== null ? (string) $this->baseQuery()->findOrFail($this->editingId)->type : '';
        if (in_array('html', [$data['type'], $current], true) && !app(AdminUserContract::class)->isAdministrator()) {
            throw ValidationException::withMessages([
                'form.type' => gp247_language_quickly('admin.setting_administrator_only', 'Only an administrator can change this.'),
            ]);
        }

        $attributes = [
            'name'      => $data['name'],
            'position'  => $data['position'],
            'page'      => self::joinPages((array) ($data['page'] ?? [])),
            'text'      => $data['text'],
            'type'      => $data['type'],
            'sort'      => (int) ($data['sort'] ?? 0),
            'status'    => empty($data['status']) ? 0 : 1,
        ];

        if ($this->editingId !== null) {
            // Store (and the template bound to it) are immutable on edit (ADR 1-1).
            // WHY baseQuery(): write only a block of the admin's store scope.
            $this->baseQuery()->findOrFail($this->editingId)->update($attributes);
        } else {
            // WHY: 1-1 ownership — a new block is owned by the store picked on create
            // (root admin) or the current scoped store (store-admin / switcher); bind
            // that store's template (NOT NULL with no default).
            $store = $this->resolveCreateStore();
            $attributes['store_id'] = $store;
            $attributes['template'] = function_exists('gp247_store_info')
                ? (string) gp247_store_info(key: 'template', storeId: $store)
                : '';
            $created = FrontLayoutBlock::create($attributes);
            // ResourcePanel create contract: expose the new id so save() edits it in place.
            $this->editingId = (string) $created->id;
        }
    }

    /**
     * Delete a layout block of the current store scope; an id outside it is ignored.
     *
     * @param int|string $id Client-supplied layout block id.
     * @return void
     *
     * @aidlc-story US-admin-shell-store-scoped-resource
     */
    protected function deleteModel($id): void
    {
        // WHY baseQuery(): $id comes from the browser — a store-admin must not delete another store's layout block.
        $model = $this->baseQuery()->find($id);
        if ($model !== null) {
            $model->delete();
        }
    }

    /**
     * Set block type and reset text to avoid stale content across type switches.
     *
     * @param string $type One of html|view|page.
     * @return void
     */
    public function selectType(string $type): void
    {
        $this->form['type'] = in_array($type, ['html', 'view', 'page'], true) ? $type : 'html';
        $this->form['text'] = '';
    }

    /**
     * @return string
     */
    protected function panelView(): string
    {
        return 'gp247-front-admin::layout-block-manager';
    }

    /**
     * @return string
     */
    protected function pageTitle(): string
    {
        return gp247_language_render('admin.layout_block.title');
    }

    /**
     * @return string
     */
    protected function baseRoute(): string
    {
        return 'admin_layout_block.index';
    }

    /**
     * @return array<string, string>
     */
    protected function getListViewBlock(): array
    {
        // WHY: scope to the form's store (picked on create at root, own store on edit)
        // so the block's view options come from that store's active template.
        $storeId = $this->currentStore();
        if ($this->storeScopeActive() && ($storeId === null || $storeId === '')) {
            return [];
        }
        $template = function_exists('gp247_store_info') ? (string) gp247_store_info(key: 'template', storeId: $storeId) : '';

        // WHY not glob(app_path()) any more (modification 20260913T200309): a
        // template's blocks now come from several source roots — the site's
        // published overrides under app/, plus each package's own copy served
        // through the GP247TemplatePath hints. Rendering already walks those
        // hints (gp247_render_block -> view()->exists), so listing must walk the
        // same ones in the same order, or the picker would offer a different set
        // of blocks than the storefront can actually render.
        //
        // Since modification 20260922T205500 a second source joins them: blocks a
        // plugin registered in config('gp247-config.front.layout_block_views'),
        // which is how a plugin offers a block without owning a template. The merge
        // (and its precedence) lives in the helper so render and list cannot drift.
        if (!function_exists('gp247_layout_block_options')) {
            return [];
        }

        return gp247_layout_block_options($template);
    }

    /**
     * @return array<int, string>
     */
    protected function getListPageBlock(): array
    {
        // WHY: scope to the form's store (picked on create at root, own store on edit)
        // so only that store's CMS page aliases are offered.
        $storeId = $this->currentStore();
        if ($this->storeScopeActive() && ($storeId === null || $storeId === '')) {
            return [];
        }

        return (new FrontPage)->getListPageAlias($storeId);
    }

    /**
     * @return array<int, array{id: string, label: string}>
     */
    protected function positionOptions(): array
    {
        $opts = [];
        foreach (config('gp247-config.front.layout_position', []) as $code => $langKey) {
            $opts[] = ['id' => (string) $code, 'label' => gp247_language_render($langKey)];
        }
        return $opts;
    }

    /**
     * Build options for the page-SCOPE multi-select: '*' (all) first, then each
     * registered page-TYPE from config('gp247-config.front.layout_page').
     *
     * WHY: page scope is matched against $layout_page (the page-type each
     * screen/controller emits) at render time — NOT against CMS page aliases,
     * which never match. Mirrors positionOptions() ↔ layout_position; each
     * package registers its own page-types (front: config; shop:
     * ShopServiceProvider; plugin: Provider). Modification 20260728T224338, ADR
     * front-admin_layout-block-page-scope-registry.
     *
     * @return array<int, array{id: string, label: string}>
     *
     * @aidlc-unit front-admin
     * @aidlc-story US-FADM-004
     * @aidlc-adr ADR-front-admin-layout-block-page-scope
     */
    protected function pageOptions(): array
    {
        // WHY: prefix each option with its page-type key ("shop_cart — Cart")
        // so admins can identify exactly which storefront page a block targets
        // — the key is the token matched against $layout_page at render — and
        // can filter the searchable-select by typing the key.
        $opts = [['id' => '*', 'label' => '* — ' . gp247_language_render('admin.layout_block_page.all')]];
        foreach ((array) config('gp247-config.front.layout_page', []) as $code => $langKey) {
            $opts[] = ['id' => (string) $code, 'label' => $code . ' — ' . gp247_language_render((string) $langKey)];
        }
        return $opts;
    }

    /**
     * @return array<int, array{id: string, label: string}>
     */
    protected function pageViewOptions(): array
    {
        return array_map(fn($alias) => ['id' => $alias, 'label' => $alias], $this->getListPageBlock());
    }

    /** Longest stored page scope (front_layout_block.page is varchar 200). */
    private const PAGE_MAX = 200;

    /**
     * The stored form of the page scope: `*` when every page is picked, else the page types joined by commas.
     *
     * @param array<int, string> $pages Picked page types.
     * @return string
     *
     * @aidlc-unit front-admin
     * @aidlc-story US-FADM-004
     */
    private static function joinPages(array $pages): string
    {
        return in_array('*', $pages, true) ? '*' : implode(',', $pages);
    }

    /**
     * Template in use by each store that owns a listed block, read the way the storefront reads it
     * (`FrontLayoutBlock::getLayout()`: the raw `template` column of the store; a deleted store renders nothing), so
     * the list flags exactly the blocks the storefront does not render.
     *
     * @param iterable<FrontLayoutBlock> $rows Listed blocks.
     * @return array<string, string> Store id => template key.
     *
     * @aidlc-unit front-admin
     * @aidlc-story US-FADM-004
     */
    private function activeTemplatesOf(iterable $rows): array
    {
        $storeIds = [];
        foreach ($rows as $row) {
            $storeIds[(string) $row->store_id] = true;
        }
        if ($storeIds === []) {
            return [];
        }

        return AdminStore::whereIn('id', array_map('strval', array_keys($storeIds)))
            ->pluck('template', 'id')
            ->map(static fn ($template): string => (string) $template)
            ->mapWithKeys(static fn (string $template, $id): array => [(string) $id => $template])
            ->all();
    }

    /**
     * @return View
     */
    public function render(): View
    {
        $rows = $this->rows();

        return view($this->panelView(), [
            'rows'            => $rows,
            'activeTemplates' => $this->activeTemplatesOf($rows),
            'types'           => ['html' => 'Html', 'view' => 'View', 'page' => 'Page'],
            'positionOptions' => $this->positionOptions(),
            'viewBlocks'      => $this->getListViewBlock(),
            'pageOptions'     => $this->pageOptions(),
            'pageViewOptions' => $this->pageViewOptions(),
        ])->layout('gp247-admin::layouts.admin', ['title' => $this->pageTitle()]);
    }
}
