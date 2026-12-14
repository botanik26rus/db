<?php

namespace Tests\Feature;

use App\Filament\Resources\MobileDeviceResource;
use App\Filament\Resources\MobileDeviceResource\Pages\CreateMobileDevice;
use App\Filament\Resources\PersonResource;
use App\Filament\Resources\PersonResource\Pages\ListPersons;
use App\Filament\Resources\PhoneNumberResource;
use App\Filament\Resources\PhoneNumberResource\Pages\CreatePhoneNumber;
use App\Filament\Resources\PhoneNumberResource\Pages\EditPhoneNumber;
use App\Filament\Resources\PhoneNumberResource\Pages\ListPhoneNumbers;
use App\Models\{MobileDevice, Person, PhoneNumber, User};
use App\Services\Backups\{BackupArchive, BackupRestore, BackupSchema, BackupWorkbook, PersonalBackup};
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Gate};
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;
use ZipArchive;

class MobileInventoryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key'=>'base64:'.base64_encode(str_repeat('m', 32))]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_person_model_table_matches_backup_schema_and_person_list(): void
    {
        $this->assertSame('persons', (new Person)->getTable());
        foreach (BackupSchema::MODULES as $table => [$model]) {
            $this->assertSame($table, (new $model)->getTable(), $model);
        }

        $owner = User::factory()->create();
        $other = User::factory()->create();
        $this->actingAs($owner);
        $this->get(PersonResource::getUrl('index', panel: 'admin'))->assertOk();

        $person = $owner->persons()->create(['name' => 'Own person']);
        $foreign = $other->persons()->create(['name' => 'Foreign person']);
        $number = $owner->phoneNumbers()->create([
            'type' => 'physical', 'number' => '+79000000031', 'person_id' => $person->id,
        ]);
        $this->assertSame($person->id, $number->person->id);
        $this->assertSame($number->id, $person->simCards()->sole()->id);
        $this->get(PersonResource::getUrl('index', panel: 'admin'))->assertOk();
        Livewire::test(ListPersons::class)
            ->assertCanSeeTableRecords([$person])
            ->assertCanNotSeeTableRecords([$foreign]);
        BackupSchema::assertCoverage();
    }

    public function test_sim_list_renders_and_filters_only_owned_records(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $person = $owner->persons()->create(['name' => 'Own person']);
        $adapter = $owner->phoneNumbers()->create(['type' => 'adapter', 'description' => 'Own adapter']);
        $profile = $owner->phoneNumbers()->create([
            'type' => 'esim', 'number' => '+79000000021',
            'person_id' => $person->id, 'adapter_id' => $adapter->id,
        ]);
        $physical = $owner->phoneNumbers()->create(['type' => 'physical', 'number' => '+79000000022']);
        $foreign = $other->phoneNumbers()->create(['type' => 'physical', 'number' => '+79000000023']);
        $foreignPerson = $other->persons()->create(['name' => 'Foreign person']);
        $foreignAdapter = $other->phoneNumbers()->create(['type' => 'adapter', 'description' => 'Foreign adapter']);
        $this->actingAs($owner);

        $this->get(PhoneNumberResource::getUrl('index', panel: 'admin'))->assertOk();
        $component = Livewire::test(ListPhoneNumbers::class)
            ->assertCanSeeTableRecords([$profile, $adapter, $physical])
            ->assertCanNotSeeTableRecords([$foreign, $foreignAdapter]);
        $table = $component->instance()->getTable();
        $this->assertInstanceOf(PhoneNumber::class, $table->getQuery()->getModel());
        $this->assertSame([$person->id], $table->getFilter('person_id')->getRelationshipQuery()->pluck('id')->all());
        $this->assertSame([$adapter->id], $table->getFilter('adapter_id')->getRelationshipQuery()->pluck('id')->all());
        $component->filterTable('person_id', $person->id)
            ->assertCanSeeTableRecords([$profile])
            ->assertCanNotSeeTableRecords([$physical, $adapter, $foreign]);
        Livewire::test(ListPhoneNumbers::class)->filterTable('adapter_id', $adapter->id)
            ->assertCanSeeTableRecords([$profile])
            ->assertCanNotSeeTableRecords([$physical, $adapter, $foreign]);
        Livewire::test(ListPhoneNumbers::class)->filterTable('person_id', $foreignPerson->id)
            ->assertCanNotSeeTableRecords([$profile, $physical, $adapter, $foreign]);
        Livewire::test(ListPhoneNumbers::class)->filterTable('adapter_id', $foreignAdapter->id)
            ->assertCanNotSeeTableRecords([$profile, $physical, $adapter, $foreignAdapter]);
    }

    public function test_mobile_migration_reentry_preserves_records_and_person_foreign_key(): void
    {
        $owner = User::factory()->create();
        $person = $owner->persons()->create(['name' => 'Migration check']);
        $phone = $owner->phoneNumbers()->create(['type' => 'physical', 'number' => '+79000000011', 'person_id' => $person->id]);
        $migration = require database_path('migrations/2026_12_12_150000_create_mobile_inventory.php');
        $migration->up();
        $repair = require database_path('migrations/2026_12_12_150100_fix_mobile_person_foreign_key.php');
        $repair->up();
        $keys = collect(\Illuminate\Support\Facades\Schema::getForeignKeys('phone_numbers'))
            ->filter(fn (array $key): bool => $key['columns'] === ['person_id'])->values();
        $this->assertCount(1, $keys);
        $this->assertSame('persons', $keys[0]['foreign_table']);
        $this->assertSame($person->id, $phone->fresh()->person_id);
        DB::table('persons')->where('id', $person->id)->delete();
        $this->assertNull($phone->fresh()->person_id);
        $this->assertSame('+79000000011', $phone->fresh()->number);
    }

    public function test_create_device_with_slot_and_edit_existing_number_without_duplicate(): void
    {
        $owner = User::factory()->create();
        $this->actingAs($owner);
        $legacy = $owner->phoneNumbers()->create(['number'=>'+79000000001','operator'=>'Test']);
        $this->assertSame('unknown', $legacy->fresh()->type);
        Livewire::test(CreateMobileDevice::class)->fillForm(['name'=>'Huawei test'])->call('create')->assertHasNoFormErrors();
        $device = $owner->mobileDevices()->sole();
        $slot = $device->slots()->sole();
        $this->assertSame(1, $slot->slot_number);
        $slot->update(['imei'=>'012345678901234']);
        $person = $owner->persons()->create(['name'=>'Test person']);
        Livewire::test(EditPhoneNumber::class, ['record'=>$legacy->id])->fillForm([
            'type'=>'physical','number'=>'+79000000001','operator'=>'Test','person_id'=>$person->id,
            'mobile_device_slot_id'=>$slot->id,'password'=>'synthetic-cabinet-secret',
            'contract_number'=>'TEST-01','contract_signed_on'=>'2026-12-01','cabinet_url'=>'https://example.test/',
        ])->call('save')->assertHasNoFormErrors();
        $saved = $legacy->fresh();
        $this->assertSame(1, $owner->phoneNumbers()->count());
        $this->assertSame($slot->id, $saved->mobile_device_slot_id);
        $this->assertSame($person->id, $saved->person_id);
        $this->assertSame('synthetic-cabinet-secret', $saved->password);
        $this->assertNotSame('synthetic-cabinet-secret', $saved->getRawOriginal('password'));
        $this->assertArrayNotHasKey('password', $saved->toArray());
        $this->get(PhoneNumberResource::getUrl('edit',['record'=>$saved],panel:'admin'))->assertOk()->assertDontSee('synthetic-cabinet-secret');
        Livewire::test(EditPhoneNumber::class, ['record'=>$saved->id])->fillForm(['password'=>''])->call('save')->assertHasNoFormErrors();
        $this->assertSame($saved->getRawOriginal('password'), $saved->fresh()->getRawOriginal('password'));
    }

    public function test_esim_profiles_share_adapter_and_deletion_detaches_without_data_loss(): void
    {
        $owner = User::factory()->create();
        $device = MobileDevice::createWithDefaultSlot($owner, ['name'=>'Test device']);
        $slot = $device->slots()->sole();
        $first = $owner->phoneNumbers()->create(['type'=>'esim','number'=>'+79000000002']);
        $adapter = $owner->phoneNumbers()->create(['type'=>'adapter','description'=>'Test adapter','mobile_device_slot_id'=>$slot->id]);
        $first->update(['adapter_id'=>$adapter->id]);
        $second = $owner->phoneNumbers()->create(['type'=>'esim','adapter_id'=>$adapter->id]);
        $virtual = $owner->phoneNumbers()->create(['type'=>'virtual','number'=>'+79000000003']);
        $this->assertCount(2, $adapter->profiles);
        $this->assertNull($second->number);
        $this->assertSame($slot->id,$first->fresh()->adapter->slot->id);
        $this->assertSame('Виртуальный номер',$virtual->placementLabel());
        try {
            $owner->phoneNumbers()->create(['type'=>'physical','mobile_device_slot_id'=>$slot->id]);
            $this->fail('Occupied slot must not be assigned twice');
        } catch (ValidationException $e) { $this->assertArrayHasKey('mobile_device_slot_id',$e->errors()); }
        $device->delete();
        $this->assertNull($adapter->fresh()->mobile_device_slot_id);
        $this->assertSame($adapter->id,$first->fresh()->adapter_id);
        $adapter->delete();
        $this->assertNull($first->fresh()->adapter_id);
        $this->assertNull($second->fresh()->adapter_id);
        $this->assertSame(3,$owner->phoneNumbers()->count());
    }

    public function test_cross_owner_links_and_direct_access_are_rejected(): void
    {
        $owner = User::factory()->create();
        $admin = User::factory()->create();
        $admin->forceFill(['is_super_admin'=>true])->save();
        $device = MobileDevice::createWithDefaultSlot($owner,['name'=>'Foreign device']);
        $person = $owner->persons()->create(['name'=>'Foreign person']);
        $adapter = $owner->phoneNumbers()->create(['type'=>'adapter','description'=>'Foreign adapter']);
        foreach ([['type'=>'physical','mobile_device_slot_id'=>$device->slots()->sole()->id],['type'=>'esim','person_id'=>$person->id],['type'=>'esim','adapter_id'=>$adapter->id]] as $data) {
            try {
                $admin->phoneNumbers()->create($data);
                $this->fail('Cross-owner assignment accepted');
            } catch (ValidationException) { $this->assertSame(0,$admin->phoneNumbers()->count()); }
        }
        $this->actingAs($admin);
        $this->assertFalse(Gate::allows('view',$adapter));
        $this->assertSame(0,PhoneNumberResource::getEloquentQuery()->count());
        $this->assertContains($this->get(MobileDeviceResource::getUrl('edit',['record'=>$device],panel:'admin'))->getStatusCode(),[403,404]);
    }

    public function test_backup_round_trip_includes_self_link_secrets_and_legacy_numbers(): void
    {
        $owner = User::factory()->create();
        $device = MobileDevice::createWithDefaultSlot($owner,['name'=>'Backup phone']);
        $person = $owner->persons()->create(['name'=>'Backup person']);
        $profile = $owner->phoneNumbers()->create(['type'=>'esim','number'=>'+79000000004','person_id'=>$person->id,'password'=>'test-only-password']);
        $adapter = $owner->phoneNumbers()->create(['type'=>'adapter','description'=>'Backup adapter','mobile_device_slot_id'=>$device->slots()->sole()->id]);
        $profile->update(['adapter_id'=>$adapter->id]);
        $plain = app(PersonalBackup::class)->snapshot($owner,false);
        $this->assertArrayNotHasKey('password',$plain['tables']['phone_numbers'][1]);
        $full = app(PersonalBackup::class)->snapshot($owner,true);
        $this->assertSame($adapter->id,$full['tables']['phone_numbers'][0]['id']);
        $this->assertSame('test-only-password',$full['tables']['phone_numbers'][1]['password']);
        $target = User::factory()->create();
        app(BackupRestore::class)->restore($target,$full,true);
        $restored = $target->phoneNumbers()->where('type','esim')->sole();
        $this->assertNotSame($profile->id,$restored->id);
        $this->assertSame($target->mobileDevices()->sole()->id,$restored->adapter->slot->mobile_device_id);
        $this->assertSame($target->persons()->sole()->id,$restored->person_id);
        $this->assertSame('test-only-password',$restored->password);
        $this->assertNotSame($profile->getRawOriginal('password'),$restored->getRawOriginal('password'));
        $this->assertSame(1,$target->mobileDeviceSlots()->count());
        if (class_exists(ZipArchive::class)) {
            $path = BackupArchive::temp();
            try {
                app(BackupWorkbook::class)->write($plain,$path);
                $zip = new ZipArchive;
                $this->assertTrue($zip->open($path));
                $sheet = array_search('phone_numbers',array_keys(BackupSchema::MODULES),true)+2;
                $xml = $zip->getFromName('xl/worksheets/sheet'.$sheet.'.xml');
                $this->assertStringContainsString('location=', $xml);
                $this->assertStringContainsString('SIM-карты и номера', $xml);
                $zip->close();
            } finally { @unlink($path); }
        }
        $legacyOwner = User::factory()->create();
        $legacyOwner->phoneNumbers()->create(['number'=>'+79000000005','operator'=>'Old operator']);
        foreach ([1,2] as $version) {
            $legacy = app(PersonalBackup::class)->snapshot($legacyOwner,false);
            $legacy['version'] = $version;
        $legacy = $this->withoutBrowserFields($legacy);
            foreach ([...BackupSchema::OAUTH_TABLES, ...BackupSchema::WEBSITE_TABLES, ...BackupSchema::MOBILE_TABLES,...($version===1 ? BackupSchema::VPS_TABLES : [])] as $table) unset($legacy['tables'][$table]);
            foreach (array_keys(BackupSchema::MOBILE_NUMBER_DEFAULTS) as $field) unset($legacy['tables']['phone_numbers'][0][$field]);
            $newOwner = User::factory()->create();
            foreach (BackupSchema::VK_TASK_DEFAULTS as $table=>$defaults) { if (!isset($legacy['tables'][$table])) continue; foreach($legacy['tables'][$table] as &$row) $row=array_diff_key($row,$defaults); unset($row); }
        foreach (BackupSchema::MONITOR_DEFAULTS as $table=>$defaults) { foreach ($legacy['tables'][$table] as &$row) { $row = array_diff_key($row,$defaults); } unset($row); }
            app(BackupRestore::class)->restore($newOwner,$legacy,false);
            $number = $newOwner->phoneNumbers()->sole();
            $this->assertSame('+79000000005',$number->number);
            $this->assertSame('Old operator',$number->operator);
            $this->assertSame('unknown',$number->type);
        }
    }
}
