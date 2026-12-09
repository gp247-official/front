<?php

namespace GP247\Front\Admin\Livewire\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Store scope for a FormComponent that edits one store-owned record (banner, banner type, link group).
 *
 * The root admin of a multi-store site may open every store's records; any other context (store-admin, single-store
 * site) only its own store — the same condition as `baseQuery()` of the ResourcePanel screens. Loading and saving both
 * go through it, so an id sent by the browser never reaches a record outside the admin's scope. Hosts use
 * HasStoreScopeUi and declare `scopedModel()`.
 *
 * @aidlc-unit front-admin
 * @aidlc-story US-FADM-store-single-owner
 * @aidlc-adr front-admin_content-input-integrity, multi-store_one-to-one-store-ownership
 */
trait ScopesEditedRecord
{
    /**
     * @return class-string<Model> Model of the record the form edits.
     *
     * @aidlc-unit front-admin
     * @aidlc-story US-FADM-store-single-owner
     */
    abstract protected function scopedModel(): string;

    /**
     * Query of the records this admin may open.
     *
     * @return Builder
     *
     * @aidlc-unit front-admin
     * @aidlc-story US-FADM-store-single-owner
     */
    protected function scopedQuery(): Builder
    {
        $class = $this->scopedModel();
        $query = $class::query();
        if (!($this->storeScopeActive() && $this->isRootScope())) {
            $query->where('store_id', (string) $this->storeContext());
        }

        return $query;
    }

    /**
     * The record with this id inside the admin's scope; a 404 otherwise, without saying whether it exists elsewhere.
     *
     * @param string|int|null $id Record id.
     * @return Model
     *
     * @aidlc-unit front-admin
     * @aidlc-story US-FADM-store-single-owner
     */
    protected function findScopedOrAbort($id): Model
    {
        $record = ($id === null || $id === '') ? null : $this->scopedQuery()->whereKey($id)->first();
        if ($record === null) {
            abort(404);
        }

        return $record;
    }

    /**
     * Refuse a save whose editing id points outside the admin's scope, before any validation runs.
     *
     * @return void
     *
     * @aidlc-unit front-admin
     * @aidlc-story US-FADM-store-single-owner
     */
    protected function assertEditingInScope(): void
    {
        if ($this->editingId !== null) {
            $this->findScopedOrAbort($this->editingId);
        }
    }

    /**
     * A column of the record being edited, read inside the admin's scope (null on create or out of scope).
     *
     * @param string $column Column name.
     * @return mixed
     *
     * @aidlc-unit front-admin
     * @aidlc-story US-FADM-store-single-owner
     */
    protected function editedValue(string $column)
    {
        if ($this->editingId === null || $this->editingId === '') {
            return null;
        }

        return $this->scopedQuery()->whereKey($this->editingId)->value($column);
    }
}
