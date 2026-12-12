<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('persons', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->text('notes')->nullable();
            $table->timestamps();
        });
        Schema::create('mobile_devices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->text('notes')->nullable();
            $table->timestamps();
        });
        Schema::create('mobile_device_slots', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('mobile_device_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('slot_number');
            $table->string('imei', 15)->nullable();
            $table->timestamps();
            $table->unique(['mobile_device_id', 'slot_number']);
        });
        // Preserve the existing number IDs and operators. Numberless adapters and
        // data-only eSIM profiles are allowed without synthetic phone numbers.
        Schema::table('phone_numbers', function (Blueprint $table): void {
            $table->string('number', 16)->nullable()->change();
        });
        Schema::table('phone_numbers', function (Blueprint $table): void {
            $table->string('type', 24)->default('unknown');
            $table->text('description')->nullable();
            $table->foreignId('mobile_device_slot_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->foreignId('adapter_id')->nullable()->constrained('phone_numbers')->nullOnDelete();
            $table->string('contract_number')->nullable();
            $table->date('contract_signed_on')->nullable();
            $table->string('cabinet_url', 2048)->nullable();
            $table->text('password')->nullable();
            $table->foreignId('person_id')->nullable()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (\Illuminate\Support\Facades\DB::table('phone_numbers')->whereNull('number')->exists()) {
            throw new \RuntimeException('Rollback would invalidate numberless SIM records. Export and resolve them before rollback.');
        }
        Schema::table('phone_numbers', function (Blueprint $table): void {
            $table->dropForeign(['mobile_device_slot_id']);
            $table->dropForeign(['adapter_id']);
            $table->dropForeign(['person_id']);
            $table->dropUnique(['mobile_device_slot_id']);
            $table->dropColumn(['type','description','mobile_device_slot_id','adapter_id','contract_number','contract_signed_on','cabinet_url','password','person_id']);
        });
        Schema::table('phone_numbers', function (Blueprint $table): void {
            $table->string('number', 16)->nullable(false)->change();
        });
        Schema::dropIfExists('mobile_device_slots');
        Schema::dropIfExists('mobile_devices');
        Schema::dropIfExists('persons');
    }
};
