<?php

namespace GP247\Front\Admin\Livewire;

use GP247\Core\AdminShell\Infrastructure\FormComponent;
use GP247\Core\AdminShell\Infrastructure\HasStoreScopeUi;
use GP247\Core\AdminShell\Infrastructure\HasValidationLabels;
use GP247\Front\Admin\Livewire\Concerns\ScopesEditedRecord;
use GP247\Front\Models\FrontBannerType;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;

/**
 * Banner-type create/edit form (front-admin Unit) — modern port of the legacy
 * AdminBannerTypeController create/edit. Code (unique, url-formatted) + name.
 * Gated by `admin_banner`.
 *
 * @aidlc-unit front-admin
 * @aidlc-story US-FADM-001
 * @aidlc-story US-FADM-store-single-owner
 * @aidlc-adr ADR-001, ADR-006, ADR-007, front-admin_content-input-integrity
 */
class BannerTypeForm extends FormComponent
{
    use HasValidationLabels;
    use HasStoreScopeUi;
    use ScopesEditedRecord;

    /**
     * @var string|null Id of the record being edited. Locked: only the server sets it (mount), so a save cannot be
     *                  pointed at another record even inside the admin's own store scope.
     */
    #[Locked]
    public ?string $editingId = null;

    /** Longest code: fits front_banner.type (varchar 20) of the banners that use it. */
    private const CODE_MAX = 20;

    /**
     * @return class-string<FrontBannerType> Model scoped by ScopesEditedRecord.
     *
     * @aidlc-unit front-admin
     * @aidlc-story US-FADM-store-single-owner
     */
    protected function scopedModel(): string
    {
        return FrontBannerType::class;
    }

    protected ?string $permission = 'admin_banner';

    /** @var array<string, mixed> */
    public array $form = [
        'code' => '',
        'name' => '',
    ];

    /**
     * Opt into store scoping (pick a store on create, lock on edit, scope the
     * unique code check to that store).
     *
     * @return bool
     */
    protected function storeScopeOptIn(): bool
    {
        return true;
    }

    /**
     * @param string|null $id Banner-type id to edit; null to create.
     * @return void
     */
    public function mount(?string $id = null): void
    {
        parent::mount();

        if ($id === null) {
            // Create: default the picker to the current context store (ROOT at root
            // admin) — parity with ResourcePanel::resetForm() so a store is always
            // set on create.
            if ($this->storeScopeActive()) {
                $this->formStoreId = (string) $this->storeContext();
            }

            return;
        }

        // WHY: only a record inside the admin's store scope opens (an id of another store is a 404).
        $row = $this->findScopedOrAbort($id);
        $this->editingId = (string) $row->id;
        // Store is immutable on edit — expose it for the read-only display.
        $this->formStoreId = (string) $row->store_id;
        $this->form = [
            'code' => $row->code,
            'name' => $row->name,
        ];
    }

    /**
     * The store the form is bound to (for the per-store unique code check): on edit
     * the record's own store (DB, tamper-proof); on create at root the picked store
     * (null until chosen); otherwise the current context.
     *
     * @return int|string|null
     */
    private function currentStore()
    {
        if (!$this->storeScopeActive()) {
            return $this->storeContext();
        }
        if ($this->editingId !== null && $this->editingId !== '') {
            $recStore = $this->editedValue('store_id');

            return $recStore !== null ? $recStore : $this->storeContext();
        }
        if (!$this->isRootScope()) {
            return $this->storeContext();
        }

        return $this->formStoreId !== '' ? $this->formStoreId : null;
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return array_merge([
            'form.name' => ['required', 'string', 'max:255'],
            'form.code' => [
                'required',
                'string',
                // WHY: a legacy code longer than the limit stays editable (rename the record) while it is not changed.
                ...(($this->form['code'] ?? null) === $this->editedValue('code') ? [] : ['max:' . self::CODE_MAX]),
                // Unique within the store, matching the (store_id, code) index: two stores may both use `menu` or `banner`.
                Rule::unique((new FrontBannerType())->getTable(), 'code')
                    ->ignore($this->editingId)
                    ->where('store_id', $this->currentStore()),
            ],
        ], $this->storeScopeCreateRules());
    }

    /**
     * Localised validator messages (store-required on scoped create).
     *
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return $this->storeScopeMessages();
    }

    /**
     * Reuse the existing v1 banner-type label keys for validator attributes.
     *
     * @return array<string, string>
     */
    protected function attributeLabels(): array
    {
        return [
            'form.name' => 'admin.banner_type.name',
            'form.code' => 'admin.banner_type.code',
        ];
    }

    /**
     * @param array<string, mixed> $data Sanitised form values.
     * @return void
     */
    protected function persist(array $data): void
    {
        $attributes = [
            // WHY: mirror the legacy url-safe code normalization (gp247_word_format_url).
            'code' => self::normalizeCode((string) $data['code']),
            'name' => $data['name'],
        ];

        if ($this->editingId !== null) {
            // Store is immutable on edit — do NOT touch store_id (ADR 1-1).
            $this->findScopedOrAbort($this->editingId)->update($attributes);

            return;
        }

        // WHY: 1-1 ownership — a new banner type is owned by the store picked on
        // create (root admin) or the current scoped store (store-admin / switcher).
        $attributes['store_id'] = $this->resolveCreateStore();
        FrontBannerType::create($attributes);
    }

    /**
     * The stored form of a code: url-safe (legacy `gp247_word_format_url`). Not cut to the column: a code that is too
     * long is reported by the `max` rule instead of being shortened silently.
     *
     * @param string $code Code as typed.
     * @return string
     *
     * @aidlc-unit front-admin
     * @aidlc-story US-FADM-001
     */
    private static function normalizeCode(string $code): string
    {
        // WHY: drop Unicode controls / turn Unicode spaces into separators first — the save boundary strips them after
        // validation, so the checked code and the stored code must already be the same string.
        $clean = preg_replace('/[\p{C}\p{Z}]+/u', ' ', $code);

        return gp247_word_format_url(trim((string) $clean));
    }

    /**
     * Save (only a record inside the admin's store scope), then return to the list with a flash.
     *
     * @return void
     *
     * @aidlc-unit front-admin
     * @aidlc-story US-FADM-001
     * @aidlc-story US-FADM-store-single-owner
     */
    public function save(): void
    {
        $this->assertEditingInScope();
        // WHY: compare the code as it will be stored, so two spellings of one code are a form error, not a DB error.
        $code = $this->form['code'] ?? '';
        // WHY: a crafted payload may send an array; it must be a form error, not a 500.
        $this->form['code'] = is_string($code) ? self::normalizeCode($code) : '';
        parent::save();

        session()->flash('gp247_admin_success', gp247_language_render('admin.save_success'));
        $this->redirectRoute('admin_banner_type.index', navigate: true);
    }

    /**
     * @return array{name: string, url: string}
     */
    protected function listCrumb(): array
    {
        return ['name' => gp247_language_render('admin.banner_type.title'), 'url' => route('admin_banner_type.index')];
    }

    /**
     * @return View
     */
    public function render(): View
    {
        return view('gp247-front-admin::banner-type-form')->layout('gp247-admin::layouts.admin', [
            'title' => gp247_language_render($this->editingId !== null ? 'action.edit' : 'admin.banner_type.add_new'),
            'breadcrumb' => $this->listCrumb(),
        ]);
    }
}
