<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('vk_accounts', function (Blueprint $table): void {
            $table->foreignId('phone_number_id')->nullable()->constrained('phone_numbers')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('vk_accounts', fn (Blueprint $table) => $table->dropConstrainedForeignId('phone_number_id'));
    }
};
