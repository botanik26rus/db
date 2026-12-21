<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('ok_accounts')) Schema::create('ok_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->integer('legacy_id')->nullable();
            $table->string('okid',255);
            $table->string('username',100)->nullable();
            $table->string('login')->nullable();
            $table->text('pass')->nullable();
            $table->string('desc')->nullable();
            $table->string('time',100)->nullable();
            $table->text('code')->nullable();
            $table->string('friends')->nullable();
            $table->integer('followers')->default(0);
            $table->text('image')->nullable();
            $table->string('price',11)->nullable();
            $table->integer('eros_rew')->default(0);
            $table->integer('legacy_is_del')->nullable();
            $table->boolean('has_phone')->nullable();
            $table->boolean('has_email')->nullable();
            $table->timestamp('profile_checked_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['user_id','okid']);
            $table->unique(['user_id','legacy_id']);
        });
        if (!Schema::hasTable('ok_applications')) Schema::create('ok_applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('client_id',32);
            $table->string('application_key')->nullable();
            $table->text('client_secret')->nullable();
            $table->string('scope',1024)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['user_id','client_id']);
        });
        if (!Schema::hasTable('ok_account_tokens')) Schema::create('ok_account_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('ok_account_id')->constrained('ok_accounts')->cascadeOnDelete();
            $table->foreignId('ok_application_id')->nullable()->constrained('ok_applications')->restrictOnDelete();
            $table->string('source',16)->default('manual');
            $table->text('access_token')->nullable();
            $table->text('refresh_token')->nullable();
            $table->text('session_secret_key')->nullable();
            $table->string('status',32)->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->string('check_error',32)->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->boolean('is_primary')->nullable();
            $table->timestamps();
            $table->unique(['ok_account_id','is_primary']);
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Restore the pre-migration backup instead of deleting OK inventory.');
    }
};
