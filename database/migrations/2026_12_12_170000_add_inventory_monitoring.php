<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('vk_accounts', function (Blueprint $table): void {
            $table->string('token_status', 32)->nullable();
            $table->timestamp('token_checked_at')->nullable();
            $table->string('token_error', 80)->nullable();
            $table->timestamp('stats_checked_at')->nullable();
            $table->timestamp('stats_attempted_at')->nullable();
            $table->string('stats_error', 80)->nullable();
            $table->timestamp('vk_last_seen_at')->nullable();
            $table->boolean('vk_online')->nullable();
            $table->string('vk_screen_name')->nullable();
            $table->string('vk_profile_status', 32)->nullable();
            $table->text('vk_photo_url')->nullable();
        });
        Schema::table('domains', function (Blueprint $table): void {
            $table->text('dns_nameservers')->nullable();
            $table->text('dns_public_ips')->nullable();
            $table->longText('dns_records')->nullable();
            $table->string('dns_zone_status', 80)->nullable();
            $table->timestamp('dns_checked_at')->nullable();
        });
    }
    public function down(): void
    {
        Schema::table('domains', fn (Blueprint $table) => $table->dropColumn(['dns_nameservers','dns_public_ips','dns_records','dns_zone_status','dns_checked_at']));
        Schema::table('vk_accounts', fn (Blueprint $table) => $table->dropColumn(['token_status','token_checked_at','token_error','stats_checked_at','stats_attempted_at','stats_error','vk_last_seen_at','vk_online','vk_screen_name','vk_profile_status','vk_photo_url']));
    }
};
