<?php

namespace Tests\Feature;

use App\Filament\Resources\WebsiteResource;
use App\Filament\Resources\WebsiteResource\Pages\{CreateWebsite, EditWebsite};
use App\Filament\Resources\WebsiteResource\RelationManagers\{AccountsRelationManager, DatabasesRelationManager};
use App\Models\{CmsPlatform, DomainRegistrar, User, WebsiteDatabase};
use App\Services\Backups\{BackupSchema, BackupRestore, PersonalBackup};
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class WebsiteInventoryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key'=>'base64:'.base64_encode(str_repeat('x',32))]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function fixture(): array
    {
        $owner = User::factory()->create();
        $registrar = DomainRegistrar::firstOrCreate(['name'=>'Test registrar']);
        $domain = $owner->domains()->create(['name'=>'example.test','domain_registrar_id'=>$registrar->id]);
        $hoster = $owner->vpsHosters()->create(['name'=>'Test hosting']);
        $server = $owner->vpsServers()->create(['name'=>'Test server','vps_hoster_id'=>$hoster->id]);
        $cms = CmsPlatform::where('name','WordPress')->sole();
        $site = $owner->websites()->create(['name'=>'Example site','url'=>'https://example.test','domain_id'=>$domain->id,'cms_platform_id'=>$cms->id,'vps_server_id'=>$server->id,'notes'=>'Test notes']);
        return [$owner,$site,$domain,$hoster,$server,$cms];
    }

    private function child($site, string $relation, array $data)
    {
        $record = $site->$relation()->make($data);
        $record->user_id = $site->user_id;
        $record->save();
        return $record;
    }

    public function test_defaults_relationships_and_deletion(): void
    {
        [$owner,$site,$domain,$hoster,$server,$cms] = $this->fixture();
        $this->assertSame($hoster->id,$site->vps_hoster_id);
        $this->assertSame('vps',$site->hosting_type);
        foreach ([$domain,$hoster,$server] as $parent) $this->assertSame($site->id,$parent->websites()->sole()->id);
        foreach (WebsiteDatabase::PORTS as $engine=>$port) {
            $db = $this->child($site,'databases',['name'=>$engine,'engine'=>$engine]);
            $this->assertSame($port,$db->fresh()->port);
            $this->assertSame('localhost',$db->host);
        }
        $db = $this->child($site,'databases',['name'=>'custom','engine'=>'pgsql','host'=>'db.example.test','port'=>15432]);
        $this->assertSame(15432,$db->fresh()->port);
        $sqlite = $this->child($site,'databases',['name'=>'db.sqlite','engine'=>'sqlite','host'=>'localhost','port'=>3306]);
        $this->assertNull($sqlite->host); $this->assertNull($sqlite->port);
        $account = $this->child($site,'accounts',['login'=>'admin','password'=>'synthetic-site']);
        $this->assertNotSame('synthetic-site',$account->getRawOriginal('password'));
        $this->assertArrayNotHasKey('password',$account->toArray());
        $this->actingAs($owner);
        $this->assertFalse(Gate::allows('delete',$hoster));
        $server->delete(); $domain->delete();
        $this->assertNull($site->fresh()->vps_server_id);
        $this->assertNull($site->fresh()->domain_id);
        $this->assertSame($hoster->id,$site->fresh()->vps_hoster_id);
        $site->delete();
        $this->assertDatabaseMissing('website_accounts',['id'=>$account->id]);
        $this->assertDatabaseMissing('website_databases',['id'=>$db->id]);
    }

    public function test_owner_only_even_for_admin_and_shared_cms(): void
    {
        [$owner,$site,$domain,$hoster,$server,$cms] = $this->fixture();
        $other = User::factory()->create();
        $other->forceFill(['is_super_admin'=>true])->save();
        $this->actingAs($other);
        $this->assertTrue(Gate::allows('create',CmsPlatform::class));
        $this->assertFalse(Gate::allows('delete',$cms));
        $this->assertFalse(Gate::allows('view',$site));
        $this->assertSame(0,WebsiteResource::getEloquentQuery()->count());
        $this->assertContains($this->get(WebsiteResource::getUrl('edit',['record'=>$site],panel:'admin'))->getStatusCode(),[403,404]);
        foreach (['domain_id'=>$domain->id,'vps_hoster_id'=>$hoster->id,'vps_server_id'=>$server->id] as $field=>$id) {
            try {
                $other->websites()->create(['name'=>'Forbidden','url'=>'https://example.test',$field=>$id]);
                $this->fail('Foreign relation accepted');
            } catch (ValidationException) { $this->assertSame(0,$other->websites()->count()); }
        }
        $db = $site->databases()->make(['name'=>'foreign']); $db->user_id = $other->id;
        $this->expectException(ValidationException::class); $db->save();
    }

    public function test_forms_tabs_and_nested_create(): void
    {
        [$owner,$site] = $this->fixture();
        $this->actingAs($owner);
        $this->assertFalse(Gate::allows('create',CmsPlatform::class));
        $this->get(WebsiteResource::getUrl('index',panel:'admin'))->assertOk();
        Livewire::test(CreateWebsite::class)->fillForm(['name'=>'Second site','url'=>'https://second.example.test'])->call('create')->assertHasNoFormErrors();
        Livewire::test(EditWebsite::class,['record'=>$site->getRouteKey()])
            ->assertSee('Основное')->assertSee('Пользователи')->assertSee('Базы данных')
            ->assertSee('Основные сведения')->assertSee('Название сайта')->assertSee('Example site');
        Livewire::test(AccountsRelationManager::class,['ownerRecord'=>$site,'pageClass'=>EditWebsite::class])
            ->callAction(TestAction::make('create')->table(),data:['login'=>'admin','password'=>'synthetic-site'])->assertHasNoActionErrors();
        Livewire::test(DatabasesRelationManager::class,['ownerRecord'=>$site,'pageClass'=>EditWebsite::class])
            ->callAction(TestAction::make('create')->table(),data:['name'=>'main','engine'=>'mysql','host'=>'localhost','port'=>3306,'password'=>'synthetic-db'])->assertHasNoActionErrors();
        $this->assertSame('synthetic-site',$site->accounts()->sole()->password);
        $this->assertSame('synthetic-db',$site->databases()->sole()->password);
    }

    public function test_backup_round_trip_and_v3_compatibility(): void
    {
        [$owner,$site] = $this->fixture();
        $this->child($site,'accounts',['login'=>'admin','password'=>'synthetic-site']);
        $db = $this->child($site,'databases',['name'=>'main','engine'=>'pgsql','password'=>'synthetic-db']);
        $other = User::factory()->create();
        $other->websites()->create(['name'=>'Other site','url'=>'https://other.example.test']);
        $service = app(PersonalBackup::class);
        $plain = $service->snapshot($owner,false);
        $this->assertCount(1,$plain['tables']['websites']);
        $this->assertArrayNotHasKey('password',$plain['tables']['website_accounts'][0]);
        $this->assertArrayNotHasKey('password',$plain['tables']['website_databases'][0]);
        $full = $service->snapshot($owner,true);
        $this->assertSame(16,$full['version']);
        $target = User::factory()->create();
        app(BackupRestore::class)->restore($target,$full,true);
        $restored = $target->websites()->sole();
        $this->assertSame($target->id,$restored->domain->user_id);
        $this->assertSame($target->id,$restored->server->user_id);
        $this->assertSame($restored->server->vps_hoster_id,$restored->vps_hoster_id);
        $this->assertSame($site->cms_platform_id,$restored->cms_platform_id);
        $this->assertSame('synthetic-db',$restored->databases()->sole()->password);
        $this->assertNotSame($db->getRawOriginal('password'),$restored->databases()->sole()->getRawOriginal('password'));
        $legacy = $plain; $legacy['version'] = 3; $legacy=$this->withoutTelegramAndHestia($legacy);
        $legacy = $this->withoutBrowserFields($legacy);
        foreach(BackupSchema::VK_TASK_DEFAULTS as $table=>$defaults) { foreach($legacy['tables'][$table] as &$row) $row=array_diff_key($row,$defaults); unset($row); }
        foreach ([...BackupSchema::OAUTH_TABLES, ...BackupSchema::WEBSITE_TABLES] as $table) unset($legacy['tables'][$table]);
        $oldTarget = User::factory()->create();
        foreach (BackupSchema::MONITOR_DEFAULTS as $table=>$defaults) { foreach ($legacy['tables'][$table] as &$row) { $row = array_diff_key($row,$defaults); } unset($row); }
        app(BackupRestore::class)->restore($oldTarget,$legacy,false);
        $this->assertSame(1,$oldTarget->domains()->count());
        $this->assertSame(0,$oldTarget->websites()->count());
    }
}
