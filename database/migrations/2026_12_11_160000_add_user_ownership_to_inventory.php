<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Validate before DDL: MySQL does not roll back most schema changes.
        $ids = DB::table('users')->orderBy('id')->pluck('id');
        $configured = config('data_ownership.legacy_owner_id');
        $owner = null;
        if ($configured !== null && $configured !== '') {
            if (! ctype_digit((string) $configured) || ! $ids->contains(fn ($id) => (string) $id === (string) $configured)) {
                throw new RuntimeException('DB_LEGACY_OWNER_ID must identify an existing user.');
            }
            $owner = (int) $configured;
        } elseif ($ids->count() === 1) {
            $owner = (int) $ids->first();
        } elseif ($ids->count() > 1 || DB::table('domains')->exists() || DB::table('vk_accounts')->exists()) {
            throw new RuntimeException('Set DB_LEGACY_OWNER_ID to the intended existing owner before migrating. If no users exist, create one first.');
        }

        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_super_admin')->default(false);
        });
        if ($owner !== null) {
            DB::table('users')->where('id', $owner)->update(['is_super_admin' => true]);
        }

        foreach (['domains' => 'name', 'vk_accounts' => 'vkid'] as $name => $identity) {
            Schema::table($name, function (Blueprint $table) {
                $table->foreignId('user_id')->nullable();
            });
            if ($owner !== null) {
                DB::table($name)->whereNull('user_id')->update(['user_id' => $owner]);
            }
            Schema::table($name, function (Blueprint $table) {
                $table->foreignId('user_id')->nullable(false)->change();
            });
            Schema::table($name, function (Blueprint $table) use ($identity) {
                $table->foreign('user_id')->references('id')->on('users')->restrictOnDelete();
                $table->unique(['user_id', $identity]);
            });
            Schema::table($name, function (Blueprint $table) use ($identity) {
                $table->dropUnique([$identity]);
            });
        }
        Schema::table('vk_accounts', function (Blueprint $table) {
            $table->text('private_image')->nullable();
        });
    }

    public function down(): void
    {
        // Removing the ownership boundary would expose personal records to other users.
        throw new RuntimeException('Ownership migration cannot be rolled back safely. Restore the pre-migration database and code backup instead.');
    }
};
