<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('ok_accounts')) throw new RuntimeException('Run the OK inventory schema migration first.');
        $indexes = Schema::getIndexes('ok_accounts');
        // Keep an ordinary lookup index and the independent unique (user_id, legacy_id).
        // Add the former first: MySQL may need an index supporting the ownership FK.
        $lookup = collect($indexes)->contains(fn(array $index): bool => !$index['unique'] && $index['columns'] === ['user_id','okid']);
        if (!$lookup) {
            Schema::table('ok_accounts', fn(Blueprint $table) => $table->index(['user_id','okid'], 'ok_accounts_owner_okid_index'));
        }
        foreach ($indexes as $index) {
            if ($index['unique'] && $index['columns'] === ['user_id','okid']) {
                Schema::table('ok_accounts', fn(Blueprint $table) => $table->dropUnique($index['name']));
            }
        }
        // The operation is safe to retry after partial MySQL DDL completion.
    }

    public function down(): void
    {
        throw new RuntimeException('Restoring uniqueness would reject preserved duplicate legacy records. Restore a backup for rollback.');
    }
};
