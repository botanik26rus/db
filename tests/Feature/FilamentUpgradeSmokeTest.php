<?php

namespace Tests\Feature;

use App\Filament\Resources\DomainRegistrarResource;
use App\Filament\Resources\DomainResource;
use App\Filament\Resources\VkAccountResource;
use App\Models\DomainRegistrar;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Support\Enums\Width;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FilamentUpgradeSmokeTest extends TestCase
{
    use RefreshDatabase;

    public function test_panel_resources_render_after_upgrade(): void
    {
        config(['app.key' => 'base64:' . base64_encode(str_repeat('x', 32))]);
        $owner = User::factory()->create();
        $this->actingAs($owner);

        $panel = Filament::getPanel('admin');
        Filament::setCurrentPanel($panel);
        $this->assertSame(Width::Full, $panel->getMaxContentWidth());

        $registrar = DomainRegistrar::firstOrFail();
        $domain = $owner->domains()->create(['name' => 'example.test', 'domain_registrar_id' => $registrar->id]);
        $vk = $owner->vkAccounts()->create(['vkid' => '12345', 'token' => 'synthetic-test-token']);

        $this->get(\App\Filament\Pages\BrowserAccess::getUrl(panel: 'admin'))->assertForbidden();
        foreach ([
            \App\Filament\Resources\EmailDomainResource::getUrl(panel: 'admin'),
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
