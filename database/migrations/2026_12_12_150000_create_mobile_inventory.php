<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('persons')) {
            Schema::create('persons', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('user_id')->constrained()->restrictOnDelete();
                $table->string('name');
                $table->text('notes')->nullable();
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('mobile_devices')) {
            Schema::create('mobile_devices', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('user_id')->constrained()->restrictOnDelete();
                $table->string('name');
                $table->text('notes')->nullable();
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('mobile_device_slots')) {
            Schema::create('mobile_device_slots', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('user_id')->constrained()->restrictOnDelete();
                $table->foreignId('mobile_device_id')->constrained()->cascadeOnDelete();
                $table->unsignedSmallInteger('slot_number');
                $table->string('imei', 15)->nullable();
                $table->timestamps();
                $table->unique(['mobile_device_id', 'slot_number']);
            });
        }
        // A failed MySQL DDL migration can leave tables, columns and indexes behind.
        // Resume without deleting or re-creating existing data.
        $number = collect(Schema::getColumns('phone_numbers'))->firstWhere('name', 'number');
        if (! $number['nullable']) {
            Schema::table('phone_numbers', function (Blueprint $table): void {
                $table->string('number', 16)->nullable()->change();
            });
        }
        $existing = Schema::getColumnListing('phone_numbers');
        if (array_diff(['type','description','mobile_device_slot_id','adapter_id','contract_number','contract_signed_on','cabinet_url','password','person_id'], $existing)) Schema::table('phone_numbers', function (Blueprint $table) use ($existing): void {
            if (! in_array('type', $existing, true)) $table->string('type', 24)->default('unknown');
            if (! in_array('description', $existing, true)) $table->text('description')->nullable();
            if (! in_array('mobile_device_slot_id', $existing, true)) $table->foreignId('mobile_device_slot_id')->nullable();
            if (! in_array('adapter_id', $existing, true)) $table->foreignId('adapter_id')->nullable();
            if (! in_array('contract_number', $existing, true)) $table->string('contract_number')->nullable();
            if (! in_array('contract_signed_on', $existing, true)) $table->date('contract_signed_on')->nullable();
            if (! in_array('cabinet_url', $existing, true)) $table->string('cabinet_url', 2048)->nullable();
            if (! in_array('password', $existing, true)) $table->text('password')->nullable();
            if (! in_array('person_id', $existing, true)) $table->foreignId('person_id')->nullable();
        });
        if (! collect(Schema::getIndexes('phone_numbers'))->contains(fn (array $index): bool =>
            $index['unique'] && $index['columns'] === ['mobile_device_slot_id'])) {
            Schema::table('phone_numbers', function (Blueprint $table): void {
                $table->unique(['mobile_device_slot_id']);
            });
        }
        // Explicit targets: Laravel pluralizes person as people, not persons.
        // Add only missing keys; a previously installed wrong person key is
        // handled by the follow-up repair migration, even on an already migrated DB.
        foreach ([
            'mobile_device_slot_id' => 'mobile_device_slots',
            'adapter_id' => 'phone_numbers',
            'person_id' => 'persons',
        ] as $column => $target) {
            if (! collect(Schema::getForeignKeys('phone_numbers'))->contains(fn (array $key): bool => $key['columns'] === [$column])) {
                Schema::table('phone_numbers', function (Blueprint $table) use ($column, $target): void {
                    $table->foreign($column)->references('id')->on($target)->nullOnDelete();
                });
            }
        }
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
