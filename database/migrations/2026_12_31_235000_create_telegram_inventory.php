<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('telegram_accounts')) Schema::create('telegram_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('phone_number_id')->constrained('phone_numbers')->restrictOnDelete();
            $table->foreignId('email_account_id')->nullable()->constrained('email_accounts')->nullOnDelete();
            $table->string('name');
            $table->string('username', 64)->nullable();
            $table->string('telegram_id', 20)->nullable();
            $table->text('cloud_password')->nullable();
            $table->text('local_passcode')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'phone_number_id']);
            $table->unique(['user_id', 'telegram_id']);
        });
        if (!Schema::hasTable('telegram_bots')) Schema::create('telegram_bots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('telegram_account_id')->constrained('telegram_accounts')->restrictOnDelete();
            $table->string('label')->nullable();
            $table->text('bot_token')->nullable();
            $table->string('bot_id', 20)->nullable();
            $table->string('name')->nullable();
            $table->string('username', 64)->nullable();
            $table->text('description')->nullable();
            $table->string('short_description', 512)->nullable();
            $table->string('api_status', 20)->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'bot_id']);
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Restore the pre-migration backup instead of deleting Telegram inventory.');
    }
};
