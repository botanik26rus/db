<?php

namespace Tests\Feature;

use App\Filament\Resources\DomainRegistrarResource;
use App\Filament\Resources\DomainResource;
use App\Filament\Resources\VkAccountResource;
use App\Models\Domain;
use App\Models\DomainRegistrar;
use App\Models\User;
use App\Models\VkAccount;
use Filament\Facades\Filament;
use Filament\Support\Enums\Width;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FilamentUpgradeSmokeTest extends TestCase
{
    use RefreshDatabase;

    public function test_panel_resources_render_after_upgrade(): void
    {
        // Existing application has no FilamentUser access policy yet.
        // Exercise the trusted-owner panel in local mode only, not production access.
        $this->app->instance('env', 'local');
        config(['app.key' => 'base64:' . base64_encode(str_repeat('x', 32))]);
        $this->actingAs(User::factory()->create());

        $panel = Filament::getPanel('admin');
        Filament::setCurrentPanel($panel);
        $this->assertSame(Width::Full, $panel->getMaxContentWidth());

        $registrar = DomainRegistrar::firstOrFail();
        $domain = Domain::create(['name' => 'example.test', 'domain_registrar_id' => $registrar->id]);
        $vk = VkAccount::create(['vkid' => '12345', 'token' => 'synthetic-test-token']);

        foreach ([
            DomainResource::getUrl('index', panel: 'admin'),
            DomainResource::getUrl('create', panel: 'admin'),
            DomainResource::getUrl('edit', ['record' => $domain], panel: 'admin'),
            DomainRegistrarResource::getUrl('index', panel: 'admin'),
            VkAccountResource::getUrl('index', panel: 'admin'),
            VkAccountResource::getUrl('create', panel: 'admin'),
            VkAccountResource::getUrl('edit', ['record' => $vk], panel: 'admin'),
        ] as $url) {
            $this->get($url)->assertOk();
        }
    }
}
