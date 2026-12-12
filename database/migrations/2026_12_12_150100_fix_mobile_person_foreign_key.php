<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $keys = collect(Schema::getForeignKeys('phone_numbers'))
            ->filter(fn (array $key): bool => $key['columns'] === ['person_id'])->values();
        if ($keys->count() === 1 && $keys[0]['foreign_table'] === 'persons'
            && $keys[0]['foreign_columns'] === ['id'] && strtolower($keys[0]['on_delete'] ?? '') === 'set null') {
            return;
        }

        // Do not guess or silently remove invalid or cross-owner links.
        if (DB::table('phone_numbers as n')->leftJoin('persons as p', 'p.id', '=', 'n.person_id')
            ->whereNotNull('n.person_id')->where(function ($query): void {
                $query->whereNull('p.id')->orWhereColumn('n.user_id', '!=', 'p.user_id');
            })->exists()) {
            throw new \RuntimeException('Mobile inventory: invalid person links; review person_id and user_id before retrying. No links have been changed.');
        }
        // Never drop an unrelated/custom foreign key automatically.
        if ($keys->count() > 1 || ($keys->count() === 1 && ! in_array($keys[0]['foreign_table'], ['people', 'persons'], true))) {
            throw new \RuntimeException('Mobile inventory: unexpected person foreign key; inspect schema before retrying.');
        }
        $sqlite = DB::connection()->getDriverName() === 'sqlite';
        if ($keys->isNotEmpty() && ! $sqlite && ! $keys[0]['name']) {
            throw new \RuntimeException('Mobile inventory: cannot identify existing foreign key.');
        }
        if ($sqlite) {
            // One SQLite table rebuild. Laravel preserves columns and indexes.
            Schema::table('phone_numbers', function (Blueprint $table) use ($keys): void {
                if ($keys->isNotEmpty()) $table->dropForeign(['person_id']);
                $table->foreign('person_id')->references('id')->on('persons')->nullOnDelete();
            });
        } else {
            if ($keys->isNotEmpty()) {
                Schema::table('phone_numbers', function (Blueprint $table) use ($keys): void {
                    $table->dropForeign($keys[0]['name']);
                });
            }
            Schema::table('phone_numbers', function (Blueprint $table): void {
                $table->foreign('person_id')->references('id')->on('persons')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        // Intentionally do not restore the broken FK. The original migration's
        // down() owns removal of the mobile schema.
    }
};
