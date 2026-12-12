<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('vk_applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('client_id', 32);
            $table->string('mode', 16);
            $table->text('client_secret')->nullable();
            $table->text('service_token')->nullable();
            $table->text('scope')->nullable();
            $table->string('api_version', 16)->default('5.199');
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['user_id','client_id','mode']);
        });
        Schema::create('vk_account_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vk_account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vk_application_id')->constrained()->cascadeOnDelete();
            $table->text('access_token')->nullable();
            $table->text('refresh_token')->nullable();
            $table->text('device_id')->nullable();
            $table->text('granted_scope')->nullable();
            $table->dateTime('obtained_at')->nullable();
            $table->dateTime('expires_at')->nullable();
            $table->dateTime('refresh_attempted_at')->nullable();
            $table->string('status', 16)->nullable();
            $table->dateTime('checked_at')->nullable();
            $table->string('check_error', 80)->nullable();
            $table->string('refresh_error', 80)->nullable();
            $table->boolean('auto_refresh')->default(true);
            // NULL for inactive tokens: at most one primary per account.
            $table->boolean('is_primary')->nullable();
            $table->timestamps();
            $table->unique(['vk_account_id','vk_application_id']);
            $table->unique(['vk_account_id','is_primary']);
            $table->index(['auto_refresh','expires_at']);
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('vk_account_tokens');
        Schema::dropIfExists('vk_applications');
    }
};
