<?php

namespace Tests\Feature;

use App\Filament\Resources\RegistrarAccountResource;
use App\Filament\Resources\DomainResource;
use App\Models\DomainRegistrar;
use App\Models\RegistrarAccount;
use App\Models\User;
use App\Services\Registrars\DomainSynchronizer;
use App\Services\Registrars\RegistrarAccountData;
use App\Services\Registrars\RegistrarApiException;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class RegistrarIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('x', 32))]);
        Http::preventStrayRequests();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function account(User $owner, string $label = 'Main'): RegistrarAccount
    {
        $registrar = DomainRegistrar::where('name', 'REG.RU')->firstOrFail();
        return $owner->registrarAccounts()->create(RegistrarAccountData::prepare([
            'domain_registrar_id' => $registrar->id,
            'label' => $label,
            'credential_regru_username' => 'test-user',
            'credential_regru_password' => 'test-password',
        ]));
    }

    private function row(string $name = 'example.ru', string $id = '123', string $expires = '2027-12-01'): array
    {
        return ['dname' => $name, 'service_id' => $id, 'servtype' => 'domain', 'state' => 'A', 'subtype' => '', 'uplink_service_id' => '0', 'creation_date' => '2025-12-01', 'expiration_date' => $expires];
    }

    private function response(array $rows): array
    {
        return ['result' => 'success', 'answer' => ['services' => $rows]];
    }

    public function test_import_updates_existing_and_normalizes_idn_without_deleting_or_mixing_accounts(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $account = $this->account($owner);
        $second = $this->account($owner, 'Second');
        $reg = $account->domain_registrar_id;
        $manual = $owner->domains()->create(['name' => 'example.ru', 'domain_registrar_id' => $reg]);
        $owner->domains()->create(['name' => 'keep.ru', 'domain_registrar_id' => $reg]);
        $owner->domains()->create(['name' => 'conflict.ru', 'domain_registrar_id' => DomainRegistrar::where('name', 'R01')->value('id')]);
        $linked = $owner->domains()->create(['name' => 'second.ru', 'domain_registrar_id' => $reg]);
        $linked->forceFill(['registrar_account_id' => $second->id])->save();
        $other->domains()->create(['name' => 'example.ru', 'domain_registrar_id' => $reg]);
        Http::fake(['https://api.reg.ru/api/regru2/service/get_list' => Http::response($this->response([
            $this->row(), $this->row('пример.рф', '124'), $this->row('xn--e1afmkfd.xn--p1ai', '124'),
            $this->row('conflict.ru', '125'), $this->row('second.ru', '126'), ['error_code' => 'DOMAIN_NOT_FOUND'],
        ]))]);
        $service = app(DomainSynchronizer::class);
        $this->assertSame(['created' => 1, 'updated' => 1, 'skipped' => 4], $service->import($owner, $account->id));
        $this->assertSame(['created' => 0, 'updated' => 2, 'skipped' => 4], $service->import($owner, $account->id));
        $this->assertSame('123', $manual->fresh()->external_service_id);
        $this->assertSame('2027-12-01', $manual->fresh()->expires_on->format('Y-m-d'));
        $this->assertSame(5, $owner->domains()->count());
        $this->assertNull($other->domains()->firstOrFail()->external_service_id);
        Http::assertSent(fn (Request $request) => $request->method() === 'POST' && $request['servtype'] === 'domain' && $request['output_format'] === 'json' && $request['username'] === 'test-user');
        Http::assertSentCount(2);
    }

    public function test_refresh_uses_id_verifies_name_and_does_not_destroy_missing_fields(): void
    {
        $owner = User::factory()->create();
        $account = $this->account($owner);
        $domain = $owner->domains()->create(['name' => 'example.ru', 'domain_registrar_id' => $account->domain_registrar_id]);
        $domain->forceFill(['registrar_account_id' => $account->id, 'external_service_id' => '123', 'registered_on' => '2025-01-01'])->save();
        Http::fake(['https://api.reg.ru/api/regru2/service/get_info' => Http::sequence()
            ->push($this->response([['dname' => 'example.ru', 'service_id' => '123', 'expiration_date' => '2028-01-01']]))
            ->push($this->response([$this->row('wrong.ru')]))]);
        $service = app(DomainSynchronizer::class);
        $service->refresh($owner, $domain->id, $account->id);
        $this->assertSame('2028-01-01', $domain->fresh()->expires_on->format('Y-m-d'));
        $this->assertSame('2025-01-01', $domain->fresh()->registered_on->format('Y-m-d'));
        Http::assertSent(fn (Request $request) => $request['service_id'] === '123');
        try {
            $service->refresh($owner, $domain->id, $account->id);
            $this->fail('Wrong domain was accepted.');
        } catch (RegistrarApiException) {
            $this->assertSame('2028-01-01', $domain->fresh()->expires_on->format('Y-m-d'));
        }
        $service->detach($owner, $domain->id);
        $this->assertNull($domain->fresh()->registrar_account_id);
        $this->assertNull($domain->fresh()->external_service_id);
    }

    public function test_failure_does_not_modify_records_and_does_not_echo_remote_error_text(): void
    {
        $owner = User::factory()->create();
        $account = $this->account($owner);
        $domain = $owner->domains()->create(['name' => 'example.ru', 'domain_registrar_id' => $account->domain_registrar_id]);
        Http::fake(['https://api.reg.ru/api/regru2/service/get_list' => Http::response(['result' => 'error', 'error_code' => 'PASSWORD_AUTH_FAILED', 'error_text' => 'secret-echo'])]);
        try {
            app(DomainSynchronizer::class)->import($owner, $account->id);
            $this->fail('API error not handled.');
        } catch (RegistrarApiException $e) {
            $this->assertStringNotContainsString('secret-echo', $e->getMessage());
            $this->assertNull($domain->fresh()->api_synced_at);
        }
    }

    public function test_credentials_encrypted_owner_scope_and_edit_does_not_disclose_password(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $owner->forceFill(['is_super_admin' => true])->save();
        $account = $this->account($owner);
        $foreign = $this->account($other);
        $this->assertStringNotContainsString('test-password', $account->getRawOriginal('credentials'));
        $this->assertStringNotContainsString('test-user', $account->getRawOriginal('credentials'));
        $this->assertArrayNotHasKey('credentials', $account->toArray());
        $this->assertSame('test-password', $account->fresh()->credentials['password']);
        $this->actingAs($owner);
        $this->assertFalse(Gate::allows('update', $foreign));
        $this->assertSame([$account->id], RegistrarAccountResource::getEloquentQuery()->pluck('id')->all());
        $this->assertContains($this->get(RegistrarAccountResource::getUrl('edit', ['record' => $foreign], panel: 'admin'))->getStatusCode(), [403, 404]);
        $this->get(RegistrarAccountResource::getUrl('index', panel: 'admin'))->assertOk();
        $this->get(RegistrarAccountResource::getUrl('create', panel: 'admin'))->assertOk();
        $this->get(RegistrarAccountResource::getUrl('edit', ['record' => $account], panel: 'admin'))->assertOk()->assertDontSee('test-password');
        $domain = $owner->domains()->create(['name' => 'example.ru', 'domain_registrar_id' => $account->domain_registrar_id]);
        $this->get(DomainResource::getUrl('edit', ['record' => $domain], panel: 'admin'))->assertOk();
        $this->expectException(ModelNotFoundException::class);
        try {
            app(DomainSynchronizer::class)->import($owner, $foreign->id);
        } finally {
            Http::assertNothingSent();
        }
    }
}
