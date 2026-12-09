<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Idempotent upgrade: banner-type and link-group codes become unique within a store — the unique index on `code` is
 * replaced by a unique index on `(store_id, code)`, matching the admin forms. Every store can then own the codes the
 * storefront looks up (`menu`, `footer`, `banner`). No row changes: the existing data is unique on `code`, so it cannot
 * break the looser index. Safe to run again (reads the real indexes first) and on a site without the tables.
 *
 * @aidlc-unit compat-foundation
 * @aidlc-story US-CMP-store-1to1-schema
 * @aidlc-story US-FADM-001
 * @aidlc-story US-FADM-003
 * @aidlc-adr front-admin_content-input-integrity
 */
return new class extends Migration
{
    /** @var array<int, string> Tables without prefix. */
    private array $tables = ['front_banner_type', 'front_link_group'];

    /**
     * Add the per-store unique index, then drop the one on `code` (never a moment without a unique index).
     *
     * @return void
     *
     * @aidlc-unit compat-foundation
     * @aidlc-story US-CMP-store-1to1-schema
     */
    public function up()
    {
        $schema = Schema::connection(GP247_DB_CONNECTION);
        foreach ($this->tables as $name) {
            $table = GP247_DB_PREFIX . $name;
            if (!$schema->hasTable($table)) {
                continue;
            }
            $codeOnly = $this->uniqueIndexOn($table, ['code']);
            $perStore = $this->uniqueIndexOn($table, ['store_id', 'code']);
            if ($perStore === null) {
                $schema->table($table, fn (Blueprint $t) => $t->unique(['store_id', 'code']));
            }
            if ($codeOnly !== null) {
                $schema->table($table, fn (Blueprint $t) => $t->dropUnique($codeOnly));
            }
        }
    }

    /**
     * WARNING: restoring the unique index on `code` FAILS once two stores use the same code (the reason for this
     * migration). Rename the duplicates first; no data is changed here.
     *
     * @return void
     *
     * @aidlc-unit compat-foundation
     * @aidlc-story US-CMP-store-1to1-schema
     */
    public function down()
    {
        $schema = Schema::connection(GP247_DB_CONNECTION);
        foreach ($this->tables as $name) {
            $table = GP247_DB_PREFIX . $name;
            if (!$schema->hasTable($table)) {
                continue;
            }
            if ($this->uniqueIndexOn($table, ['code']) === null) {
                $schema->table($table, fn (Blueprint $t) => $t->unique('code'));
            }
            $perStore = $this->uniqueIndexOn($table, ['store_id', 'code']);
            if ($perStore !== null) {
                $schema->table($table, fn (Blueprint $t) => $t->dropUnique($perStore));
            }
        }
    }

    /**
     * Name of the unique index covering exactly these columns, in order; null when there is none.
     *
     * @param string             $table   Table name with prefix.
     * @param array<int, string> $columns Indexed columns.
     * @return string|null
     */
    private function uniqueIndexOn(string $table, array $columns): ?string
    {
        foreach (Schema::connection(GP247_DB_CONNECTION)->getIndexes($table) as $index) {
            if (!empty($index['unique']) && empty($index['primary']) && array_values($index['columns']) === $columns) {
                return (string) $index['name'];
            }
        }

        return null;
    }
};
