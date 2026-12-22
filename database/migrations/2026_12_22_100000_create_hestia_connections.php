<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('hestia_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('label');
            $table->text('panel_url');
            $table->text('access_key')->nullable();
            $table->text('secret_key')->nullable();
            $table->timestamps();
        });
    }
    public function down(): void { Schema::dropIfExists('hestia_connections'); }
};
