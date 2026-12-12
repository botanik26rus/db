<?php

namespace Tests\Feature;

use App\Filament\Resources\DomainRegistrarResource\Pages\ManageDomainRegistrars;
use App\Filament\Resources\DomainResource;
use App\Filament\Resources\DomainResource\Pages\CreateDomain;
use App\Filament\Resources\DomainResource\Pages\ListDomains;
use App\Filament\Resources\EmailAccountResource\Pages\CreateEmailAccount;
use App\Filament\Support\InventoryCounts;
use App\Models\DomainRegistrar;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Tables\Enums\RecordActionsPosition;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PanelUiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:' . base64_encode(str_repeat('x', 32))]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_create_and_close_and_create_another_are_real_save_modes(): void
    {
        $owner = User::factory()->create();
        $this->actingAs($owner);
        $registrar = DomainRegistrar::firstOrFail();
        $page = Livewire::test(CreateDomain::class);
        foreach (['Создать', 'Создать и закрыть', 'Создать и ещё создать', 'Отменить'] as $label) {
            $page->assertSee($label);
        }
        $page->fillForm(['name' => 'closed.test', 'domain_registrar_id' => $registrar->id])
            ->call('createAndClose')->assertHasNoFormErrors()->assertRedirect(DomainResource::getUrl('index'));
        $this->assertDatabaseHas('domains', ['user_id' => $owner->id, 'name' => 'closed.test']);
        Livewire::test(CreateDomain::class)
            ->fillForm(['name' => 'open.test', 'domain_registrar_id' => $registrar->id])
            ->call('create')->assertHasNoFormErrors()
            ->assertRedirect(DomainResource::getUrl('edit', ['record' => $owner->domains()->where('name', 'open.test')->firstOrFail()]));
        Livewire::test(CreateEmailAccount::class)
            ->fillForm(['login' => 'new@example.test', 'password' => 'synthetic-password'])
            ->call('createAnother')->assertHasNoFormErrors()->assertSet('record', null)
            ->assertSet('data.password', null);
        $this->assertSame(1, $owner->emailAccounts()->count());
    }

    public function test_table_actions_are_left_and_row_is_not_clickable(): void
    {
        $owner = User::factory()->create();
        $this->actingAs($owner);
        $domain = $owner->domains()->create(['name' => 'own.test', 'domain_registrar_id' => DomainRegistrar::firstOrFail()->id]);
        $table = Livewire::test(ListDomains::class)->instance()->getTable();
        $this->assertTrue($table->isStackedOnMobile());
        $this->assertSame(RecordActionsPosition::BeforeColumns, $table->getRecordActionsPosition());
        $this->assertSame('start', $table->getRecordActionsAlignment());
        $this->assertNull($table->getRecordUrl($domain));
        $this->assertNull($table->getRecordAction($domain));
        $this->assertSame('heroicon-o-pencil-square', $table->getAction('edit')->getIcon());
    }

    public function test_dashboard_counts_only_owner_and_shared_entities(): void
    {
        $owner = User::factory()->create();
        $foreign = User::factory()->create();
        $owner->forceFill(['is_super_admin' => true])->save();
        $owner->emailAccounts()->create(['login' => 'own@example.test', 'password' => 'test-only']);
        $foreign->emailAccounts()->create(['login' => 'foreign@example.test', 'password' => 'test-only']);
        $this->actingAs($owner);
        $cards = InventoryCounts::forUser($owner);
        $this->assertSame(1, $cards['email_accounts']['count']);
        $this->assertSame(2, $cards['users']['count']);
        $this->assertSame(DomainRegistrar::count(), $cards['domain_registrars']['count']);
        $this->assertArrayHasKey('vps_server_accounts', $cards);
        $this->get(route('filament.admin.pages.dashboard'))->assertOk()->assertSee('Добро пожаловать')->assertSee('Filament');
        $this->actingAs($foreign);
        $this->assertArrayNotHasKey('users', InventoryCounts::forUser($foreign));
    }

    public function test_modal_create_footer_has_four_choices(): void
    {
        $owner = User::factory()->create();
        $owner->forceFill(['is_super_admin' => true])->save();
        $this->actingAs($owner);
        $page = Livewire::test(ManageDomainRegistrars::class)->mountAction('create')
            ->assertSee('Создать и закрыть')->assertSee('Создать и ещё создать')->assertSee('Отменить');
        $page->fillForm(['name' => 'Test close registrar', 'website' => 'https://close.example.test'])
            ->callMountedAction(['closeAfterCreate' => true])->assertHasNoFormErrors();
        $this->assertSame([], $page->instance()->mountedActions);
        $page->mountAction('create')->fillForm(['name' => 'Test another registrar'])
            ->callMountedAction(['another' => true])->assertHasNoFormErrors();
        $this->assertSame('create', $page->instance()->mountedActions[0]['name']);
        $page->fillForm(['name' => 'Test open registrar'])->callMountedAction()->assertHasNoFormErrors();
        $this->assertSame('edit', $page->instance()->mountedActions[0]['name']);
        foreach (['Test close registrar', 'Test another registrar', 'Test open registrar'] as $name) {
            $this->assertDatabaseHas('domain_registrars', ['name' => $name]);
        }
    }
}
