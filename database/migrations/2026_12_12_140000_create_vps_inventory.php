<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vps_hosters', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('website', 2048)->nullable();
            $table->foreignId('email_account_id')->nullable()->constrained()->nullOnDelete();
            $table->string('login')->nullable();
            $table->text('password')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'name']);
        });
        Schema::create('vps_servers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('vps_hoster_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('country')->nullable();
            $table->string('city')->nullable();
            $table->text('ip_addresses')->nullable();
            $table->decimal('monthly_cost', 12, 2)->nullable();
            $table->string('currency', 3)->default('RUB');
            $table->date('last_paid_on')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'vps_hoster_id', 'name']);
        });
        Schema::create('vps_server_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('vps_server_id')->constrained()->cascadeOnDelete();
            $table->string('login');
            $table->text('password')->nullable();
            $table->timestamps();
            $table->unique(['vps_server_id', 'login']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vps_server_accounts');
        Schema::dropIfExists('vps_servers');
        Schema::dropIfExists('vps_hosters');
    }
};
