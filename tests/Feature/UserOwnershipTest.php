<?php

namespace Tests\Feature;

use App\Filament\Resources\DomainResource;
use App\Filament\Resources\DomainResource\Pages\CreateDomain;
use App\Filament\Resources\DomainResource\Pages\ListDomains;
use App\Filament\Resources\UserResource;
use App\Filament\Resources\VkAccountResource;
use App\Filament\Resources\VkAccountResource\Pages\ListVkAccounts;
use App\Models\Domain;
use App\Models\DomainRegistrar;
use App\Models\User;
use App\Models\VkAccount;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Tests\TestCase;

class UserOwnershipTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:' . base64_encode(str_repeat('x', 32))]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_lists_queries_and_direct_urls_are_isolated_even_for_admin(): void
    {
        $a = User::factory()->create();
        $a->forceFill(['is_super_admin' => true])->save();
        $b = User::factory()->create();
        $registrar = DomainRegistrar::firstOrFail();
        $own = $a->domains()->create(['name' => 'own.test', 'domain_registrar_id' => $registrar->id]);
        $foreign = $b->domains()->create(['name' => 'foreign.test', 'domain_registrar_id' => $registrar->id]);
        $ownVk = $a->vkAccounts()->create(['vkid' => '123', 'token' => 'test-own']);
        $foreignVk = $b->vkAccounts()->create(['vkid' => '123', 'token' => 'test-foreign']);
        $foreignVk->delete();
        $this->actingAs($a);

        $this->assertSame([$own->id], DomainResource::getEloquentQuery()->pluck('id')->all());
        $this->assertSame([$ownVk->id], VkAccountResource::getEloquentQuery()->pluck('id')->all());
        Livewire::test(ListDomains::class)->assertCanSeeTableRecords([$own])->assertCanNotSeeTableRecords([$foreign]);
        Livewire::test(ListVkAccounts::class)->assertCanSeeTableRecords([$ownVk])->assertCanNotSeeTableRecords([$foreignVk]);
        foreach ([
            DomainResource::getUrl('edit', ['record' => $foreign], panel: 'admin'),
            VkAccountResource::getUrl('edit', ['record' => $foreignVk], panel: 'admin'),
        ] as $url) {
            $this->assertContains($this->get($url)->getStatusCode(), [403, 404]);
        }
        foreach (['view', 'update', 'delete', 'restore', 'forceDelete'] as $ability) {
            $this->assertFalse(Gate::allows($ability, $foreignVk));
            $this->assertFalse(Gate::allows($ability, $foreign));
        }
        $this->assertTrue(Gate::allows('update', $own));
        $this->assertTrue(Gate::allows('update', $ownVk));
    }

    public function test_regular_user_can_create_own_domain_but_not_manage_shared_registrars_or_users(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        $registrar = DomainRegistrar::firstOrFail();
        $b->domains()->create(['name' => 'same.test', 'domain_registrar_id' => $registrar->id]);
        $this->actingAs($a);
        $this->assertTrue(Gate::allows('viewAny', DomainRegistrar::class));
        $this->assertFalse(Gate::allows('create', DomainRegistrar::class));
        $this->assertFalse(Gate::allows('update', $registrar));
        $this->assertFalse(Gate::allows('delete', $registrar));
        $this->get(UserResource::getUrl(panel: 'admin'))->assertForbidden();
        Livewire::test(CreateDomain::class)->fillForm([
            'name' => 'same.test', 'domain_registrar_id' => $registrar->id,
        ])->call('create')->assertHasNoFormErrors();
        $this->assertDatabaseHas('domains', ['user_id' => $a->id, 'name' => 'same.test']);
        $this->assertDatabaseHas('domains', ['user_id' => $b->id, 'name' => 'same.test']);
        $this->assertFalse((new Domain)->isFillable('user_id'));
        $this->assertFalse((new VkAccount)->isFillable('user_id'));
        $this->assertFalse((new User)->isFillable('is_super_admin'));
    }

    public function test_only_admin_can_manage_registrars_and_users(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_super_admin' => true])->save();
        $this->actingAs($admin);
        $this->assertTrue(Gate::allows('create', DomainRegistrar::class));
        $this->assertTrue(Gate::allows('create', User::class));
        $this->get(UserResource::getUrl(panel: 'admin'))->assertOk();
    }
}
