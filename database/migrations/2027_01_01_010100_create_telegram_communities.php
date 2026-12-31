<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('telegram_communities')) Schema::create('telegram_communities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('telegram_account_id')->constrained('telegram_accounts')->cascadeOnDelete();
            $table->string('peer_kind', 12);
            $table->string('peer_id', 20);
            $table->string('kind', 12);
            $table->string('title');
            $table->string('username',64)->nullable();
            $table->string('role',12);
            $table->timestamp('synced_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['telegram_account_id','peer_kind','peer_id'],'telegram_community_identity');
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Restore the pre-migration backup instead of deleting Telegram communities.');
    }
};
