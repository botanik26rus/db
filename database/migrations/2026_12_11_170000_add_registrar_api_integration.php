<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('domain_registrars', function (Blueprint $table) {
            $table->string('api_driver', 50)->nullable();
        });
        DB::table('domain_registrars')->where('name', 'REG.RU')->update(['api_driver' => 'regru']);
        Schema::create('registrar_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('domain_registrar_id')->constrained()->restrictOnDelete();
            $table->string('label');
            $table->text('credentials');
            $table->timestamps();
            $table->unique(['user_id', 'domain_registrar_id', 'label'], 'registrar_accounts_owner_label_unique');
        });
        Schema::table('domains', function (Blueprint $table) {
            $table->foreignId('registrar_account_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('external_service_id', 100)->nullable();
            $table->string('external_state', 50)->nullable();
            $table->string('external_service_type', 100)->nullable();
            $table->string('external_subtype', 100)->nullable();
            $table->string('external_uplink_id', 100)->nullable();
            $table->date('registered_on')->nullable();
            $table->date('expires_on')->nullable();
            $table->timestamp('api_synced_at')->nullable();
            $table->index(['registrar_account_id', 'external_service_id'], 'domains_external_service_index');
        });
    }

    public function down(): void
    {
        Schema::table('domains', function (Blueprint $table) {
            $table->dropIndex('domains_external_service_index');
            $table->dropConstrainedForeignId('registrar_account_id');
            $table->dropColumn(['external_service_id', 'external_state', 'external_service_type', 'external_subtype', 'external_uplink_id', 'registered_on', 'expires_on', 'api_synced_at']);
        });
        Schema::dropIfExists('registrar_accounts');
        Schema::table('domain_registrars', fn (Blueprint $table) => $table->dropColumn('api_driver'));
    }
};
