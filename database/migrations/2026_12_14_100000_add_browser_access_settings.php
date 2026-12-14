<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    private const TABLES = ['website_accounts', 'website_databases', 'email_accounts', 'registrar_accounts', 'vps_hosters', 'vps_server_accounts', 'vk_accounts', 'phone_numbers'];
    public function up(): void
    {
        foreach (self::TABLES as $name) Schema::table($name, function (Blueprint $table) use ($name) {
            $table->boolean('browser_enabled')->default(true);
            $table->string('browser_url', 2048)->nullable();
            if ($name === 'registrar_accounts') {
                $table->string('browser_login', 255)->nullable();
                $table->text('browser_password')->nullable();
            }
        });
    }
    public function down(): void
    {
        foreach (self::TABLES as $name) Schema::table($name, function (Blueprint $table) use ($name) {
            $table->dropColumn(['browser_enabled','browser_url', ...($name === 'registrar_accounts' ? ['browser_login','browser_password'] : [])]);
        });
    }
};
