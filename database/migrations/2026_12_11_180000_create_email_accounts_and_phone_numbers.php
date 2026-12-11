<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('login', 254);
            $table->text('password');
            $table->timestamps();
            $table->unique(['user_id', 'login']);
        });

        Schema::create('phone_numbers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('number', 16);
            $table->string('operator')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('phone_numbers');
        Schema::dropIfExists('email_accounts');
    }
};
