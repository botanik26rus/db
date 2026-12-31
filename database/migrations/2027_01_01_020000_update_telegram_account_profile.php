<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // SQLite preserves the FK when rebuilding the table for change().
        $mysql = in_array(Schema::getConnection()->getDriverName(), ['mysql','mariadb'], true);
        if ($mysql) Schema::table('telegram_accounts', function (Blueprint $table) {
            $table->dropForeign(['phone_number_id']);
        });
        Schema::table('telegram_accounts', function (Blueprint $table) {
            $table->unsignedBigInteger('phone_number_id')->nullable()->change();
            $table->string('profile_name')->nullable();
            $table->boolean('is_premium')->nullable();
        });
        if ($mysql) Schema::table('telegram_accounts', function (Blueprint $table) {
            $table->foreign('phone_number_id')->references('id')->on('phone_numbers')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Restore the pre-migration backup instead of deleting Telegram profile data.');
    }
};
