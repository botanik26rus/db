<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('vk_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('vkid')->unique(); // Делаем уникальным, чтобы аккаунты не дублировались
            $table->string('username')->nullable();
            $table->string('login')->nullable();
            $table->string('pass')->nullable();
            $table->string('email')->nullable();
            $table->string('desc')->nullable();
            $table->string('time')->nullable(); // Если тут хранится дата, позже переведем в timestamp
            $table->string('token');
            $table->string('friends')->nullable();
            $table->integer('friendsget')->default(0);
            $table->integer('followers')->default(0);
            $table->string('price')->nullable();
            $table->integer('mess')->default(0);

            // Переключатели (флаги)
            $table->boolean('check_token')->default(false);
            $table->boolean('mobile')->default(false);
            $table->boolean('eros_rew')->default(false);

            $table->text('image')->nullable(); // Ссылка на аватар или путь к файлу

            $table->timestamps(); // Добавит created_at и updated_at
            $table->softDeletes(); // Заменяет твой is_del на deleted_at
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('vk_accounts');
    }
};
