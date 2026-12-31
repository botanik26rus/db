<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('telegram_api_settings')) Schema::create('telegram_api_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->restrictOnDelete();
            $table->text('api_id')->nullable();
            $table->text('api_hash')->nullable();
            $table->timestamps();
        });
        if (!Schema::hasTable('telegram_account_sessions')) Schema::create('telegram_account_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('telegram_account_id')->unique()->constrained('telegram_accounts')->restrictOnDelete();
            // The whole state (session key, phone-code hash, expiry and binding) is encrypted.
            $table->text('state');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Close Telegram sessions and restore the pre-migration backup instead of deleting access data.');
    }
};
