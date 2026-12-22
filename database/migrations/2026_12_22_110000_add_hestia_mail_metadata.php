<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::table('email_domains', function (Blueprint $table) {
            $table->foreignId('hestia_connection_id')->nullable()->constrained()->nullOnDelete();
            $table->string('hestia_user',64)->nullable();
            $table->string('hestia_status',16)->nullable();
        });
        Schema::table('email_accounts', fn(Blueprint $table) => $table->string('hestia_status',16)->nullable());
    }
    public function down(): void {
        Schema::table('email_accounts', fn(Blueprint $table) => $table->dropColumn('hestia_status'));
        Schema::table('email_domains', function(Blueprint $table) {
            $table->dropConstrainedForeignId('hestia_connection_id');
            $table->dropColumn(['hestia_user','hestia_status']);
        });
    }
};
