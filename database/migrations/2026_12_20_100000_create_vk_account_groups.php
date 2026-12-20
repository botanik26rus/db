<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Independent, additive changes; allow retry after interrupted MySQL DDL.
        if (!Schema::hasColumn('vk_accounts', 'groups_synced_at')) {
            Schema::table('vk_accounts', fn (Blueprint $table) => $table->timestamp('groups_synced_at')->nullable());
        }
        if (!Schema::hasTable('vk_account_groups')) {
            Schema::create('vk_account_groups', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained()->restrictOnDelete();
                $table->foreignId('vk_account_id')->constrained('vk_accounts')->cascadeOnDelete();
                $table->unsignedBigInteger('vk_group_id');
                $table->string('name');
                $table->string('screen_name')->nullable();
                $table->string('group_type', 16)->nullable();
                $table->string('visibility', 16)->nullable();
                $table->unsignedBigInteger('members_count')->nullable();
                $table->string('group_role', 24)->nullable();
                $table->string('activity')->nullable();
                $table->boolean('verified')->nullable();
                $table->timestamps();
                $table->unique(['vk_account_id', 'vk_group_id']);
                $table->index(['user_id', 'vk_account_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('vk_account_groups');
        Schema::table('vk_accounts', fn (Blueprint $table) => $table->dropColumn('groups_synced_at'));
    }
};
