<?php

namespace Tests\Feature;

use App\Filament\Resources\WebsiteResource\Pages\ListWebsites;
use App\Models\{CmsPlatform, DomainRegistrar, User};
use App\Services\Hestia\{HestiaClient, HestiaException, HestiaWebsiteImporter};
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class HestiaWebsiteImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('x', 32))]);
        Http::preventStrayRequests();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function server(User $owner, string $name = 'Panel VPS')
    {
        $hoster = $owner->vpsHosters()->create(['name' => $name.' host']);

        return $owner->vpsServers()->create([
            'name' => $name,
            'vps_hoster_id' => $hoster->id,
        ]);
    }

    private function domains(): array
    {
        return [
            'alice' => [
                'Example.TEST.' => [
                    'IP' => '192.0.2.10',
                    'DOCUMENT_ROOT' => '/home/alice/web/example.test/public_html',
                    'ALIAS' => 'www.example.test,alias.example.test',
                    'SSL' => 'yes',
                    'BACKEND' => 'default',
                    'SUSPENDED' => 'no',
                    'DATE' => '2024-05-06',
                ],
            ],
            'bob' => [
                'second.test' => [
                    'IP' => '192.0.2.20',
                    'DOCROOT' => '/home/bob/web/second.test/public_html',
                    'ALIAS' => 'www.second.test',
                    'SSL' => 'no',
                    'SUSPENDED' => 'yes',
                    'DATE' => '2023-04-05',
                ],
                'example.test' => ['SSL' => 'no', 'SUSPENDED' => 'no'],
                'not-a-domain' => ['SSL' => 'no'],
            ],
        ];
    }

    public function test_all_users_import_is_idempotent_and_preserves_manual_data_and_owner_isolation(): void
    {
        $owner = User::factory()->create();
        $owner->forceFill(['is_super_admin' => true])->save();
        $other = User::factory()->create();
        $registrar = DomainRegistrar::firstOrCreate(['name' => 'Hestia test registrar']);
        $domain = $owner->domains()->create(['name' => 'example.test', 'domain_registrar_id' => $registrar->id]);
        $cms = CmsPlatform::where('name', 'WordPress')->sole();
        $server = $this->server($owner, 'Existing VPS');
        $site = $owner->websites()->create([
            'name' => 'Ручное название',
            'url' => 'http://example.test',
            'status' => 'development',
            'domain_id' => $domain->id,
            'cms_platform_id' => $cms->id,
            'vps_server_id' => $server->id,
            'file_path' => '/old/manual/path',
            'started_on' => '2019-01-02',
            'notes' => 'Ручные заметки не перезаписывать',
        ]);
        $keep = $owner->websites()->create(['name' => 'Локальный сайт', 'url' => 'https://keep.test']);
        $foreign = $other->websites()->create(['name' => 'Чужой сайт', 'url' => 'http://example.test']);

        $sent = [];
        Http::fake(function (Request $request) use (&$sent) {
            $sent[] = [
                'url' => $request->url(),
                'cmd' => $request['cmd'],
                'arg1' => $request['arg1'] ?? null,
                'arg2' => $request['arg2'] ?? null,
                'hash' => $request['hash'],
            ];

            $data = match ($request['cmd']) {
                'v-list-users' => ['bob' => ['ROLE' => 'user'], 'alice' => ['ROLE' => 'user']],
                'v-list-web-domains' => $this->domains()[$request['arg1']] ?? [],
                default => null,
            };
            if ($data === null) {
                return Http::response('Unexpected command', 500);
            }

            return Http::response($data, 200, ['Hestia-Exit-Code' => '0']);
        });

        $service = app(HestiaWebsiteImporter::class);
        $arguments = [$owner, 'https://panel.example.test:8083', 'synthetic-access', 'synthetic-secret'];
        $this->assertSame(
            ['created' => 1, 'updated' => 1, 'unchanged' => 0, 'skipped' => 2],
            $service->import(...$arguments),
        );
        $this->assertSame(
            ['created' => 0, 'updated' => 0, 'unchanged' => 2, 'skipped' => 2],
            $service->import(...$arguments),
        );

        $site->refresh();
        $this->assertSame('Ручное название', $site->name);
        $this->assertSame('https://example.test', $site->url);
        $this->assertSame('active', $site->status);
        $this->assertSame('/home/alice/web/example.test/public_html', $site->file_path);
        $this->assertSame('2019-01-02', $site->started_on->format('Y-m-d'));
        $this->assertSame('Ручные заметки не перезаписывать', $site->notes);
        $this->assertSame($domain->id, $site->domain_id);
        $this->assertSame($cms->id, $site->cms_platform_id);
        $this->assertSame($server->id, $site->vps_server_id);
        $this->assertSame('Локальный сайт', $keep->fresh()->name);
        $this->assertSame('http://example.test', $foreign->fresh()->url);
        $this->assertSame('Чужой сайт', $foreign->fresh()->name);
        $this->assertSame(3, $owner->websites()->count());
        $this->assertSame(1, $other->websites()->count());

        $created = $owner->websites()->where('name', 'second.test')->sole();
        $this->assertSame('http://second.test', $created->url);
        $this->assertSame('disabled', $created->status);
        $this->assertSame('/home/bob/web/second.test/public_html', $created->file_path);
        $this->assertSame('2023-04-05', $created->started_on->format('Y-m-d'));
        $this->assertStringContainsString('Пользователь HestiaCP: bob.', $created->notes);
        $this->assertSame(0, $owner->websites()->whereIn('name', ['www.example.test', 'alias.example.test', 'www.second.test'])->count());
        $serialized = json_encode($owner->websites()->get(), JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('synthetic-access', $serialized);
        $this->assertStringNotContainsString('synthetic-secret', $serialized);

        $this->assertSame([
            ['v-list-users', 'json', null],
            ['v-list-web-domains', 'alice', 'json'],
            ['v-list-web-domains', 'bob', 'json'],
            ['v-list-users', 'json', null],
            ['v-list-web-domains', 'alice', 'json'],
            ['v-list-web-domains', 'bob', 'json'],
        ], array_map(fn (array $row): array => [$row['cmd'], $row['arg1'], $row['arg2']], $sent));
        foreach ($sent as $row) {
            $this->assertSame('https://panel.example.test:8083/api/', $row['url']);
            $this->assertSame('synthetic-access:synthetic-secret', $row['hash']);
        }
    }

    public function test_single_user_skips_user_listing_and_assigns_vps_only_to_new_sites(): void
    {
        $owner = User::factory()->create();
        $oldServer = $this->server($owner, 'Old VPS');
        $newServer = $this->server($owner, 'New VPS');
        $cms = CmsPlatform::where('name', 'WordPress')->sole();
        $existing = $owner->websites()->create([
            'name' => 'Existing',
            'url' => 'http://one.test',
            'status' => 'active',
            'vps_server_id' => $oldServer->id,
            'platform_version' => 'Ручная версия',
            'notes' => 'Ручная заметка',
        ]);

        Http::fake(function (Request $request) {
            if ($request['cmd'] !== 'v-list-web-domains' || $request['arg1'] !== 'alice') {
                return Http::response('Unexpected command', 500);
            }

            return Http::response([
                'one.test' => ['SSL' => 'no', 'SUSPENDED' => 'no'],
                'two.test' => ['SSL' => 'yes', 'SUSPENDED' => 'no', 'DATE' => '2025-02-03'],
            ], 200, ['Hestia-Exit-Code' => '0']);
        });

        $counts = app(HestiaWebsiteImporter::class)->import(
            $owner,
            'https://panel.example.test:8083/api/',
            'access',
            'secret',
            'alice',
            $newServer->id,
            [
                'cms_platform_id' => $cms->id,
                'platform_version' => '6.8.3',
                'hosting_type' => 'vps',
                'vps_hoster_id' => $oldServer->vps_hoster_id,
                'notes' => 'Общая заметка для всех новых сайтов',
            ],
        );

        $this->assertSame(['created' => 1, 'updated' => 0, 'unchanged' => 1, 'skipped' => 0], $counts);
        $existing->refresh();
        $this->assertSame($oldServer->id, $existing->vps_server_id);
        $this->assertNull($existing->cms_platform_id);
        $this->assertSame('Ручная версия', $existing->platform_version);
        $this->assertSame('Ручная заметка', $existing->notes);
        $created = $owner->websites()->where('name', 'two.test')->sole();
        $this->assertSame($newServer->id, $created->vps_server_id);
        $this->assertSame($newServer->vps_hoster_id, $created->vps_hoster_id);
        $this->assertSame('vps', $created->hosting_type);
        $this->assertSame($cms->id, $created->cms_platform_id);
        $this->assertSame('6.8.3', $created->platform_version);
        $this->assertStringStartsWith('Общая заметка для всех новых сайтов', $created->notes);
        $this->assertStringContainsString('Импортировано из HestiaCP.', $created->notes);
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => $request['cmd'] === 'v-list-web-domains'
            && $request['arg1'] === 'alice' && $request['arg2'] === 'json');
    }

    public function test_foreign_vps_and_hoster_defaults_are_rejected_before_any_api_request(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $foreignServer = $this->server($other);

        try {
            app(HestiaWebsiteImporter::class)->import(
                $owner,
                'https://panel.example.test:8083',
                'access',
                'secret',
                'alice',
                $foreignServer->id,
            );
            $this->fail('Foreign VPS was accepted.');
        } catch (HestiaException $e) {
            $this->assertStringContainsString('принадлежащий текущему пользователю', $e->getMessage());
        } finally {
            Http::assertNothingSent();
            $this->assertSame(0, $owner->websites()->count());
        }

        try {
            app(HestiaWebsiteImporter::class)->import(
                $owner,
                'https://panel.example.test:8083',
                'access',
                'secret',
                'alice',
                null,
                ['vps_hoster_id' => $foreignServer->vps_hoster_id],
            );
            $this->fail('Foreign hoster was accepted.');
        } catch (HestiaException $e) {
            $this->assertStringContainsString('принадлежащего текущему пользователю', $e->getMessage());
        } finally {
            Http::assertNothingSent();
            $this->assertSame(0, $owner->websites()->count());
        }
    }

    public function test_api_failure_is_sanitized_and_does_not_change_local_sites(): void
    {
        $owner = User::factory()->create();
        $site = $owner->websites()->create([
            'name' => 'Manual',
            'url' => 'https://example.test',
            'status' => 'development',
            'notes' => 'Keep this',
        ]);
        Http::fake(['https://panel.example.test:8083/api/' => Http::response(
            'synthetic-secret synthetic-access private-remote-diagnostic',
            403,
        )]);

        try {
            app(HestiaWebsiteImporter::class)->import(
                $owner,
                'https://panel.example.test:8083',
                'synthetic-access',
                'synthetic-secret',
                'alice',
            );
            $this->fail('API failure was not handled.');
        } catch (HestiaException $e) {
            $this->assertStringNotContainsString('private-remote-diagnostic', $e->getMessage());
            $this->assertStringNotContainsString('synthetic-secret', $e->getMessage());
            $this->assertStringNotContainsString('synthetic-access', $e->getMessage());
        }

        $site->refresh();
        $this->assertSame('development', $site->status);
        $this->assertSame('Keep this', $site->notes);
        $this->assertSame(1, $owner->websites()->count());
        Http::assertSentCount(1);
    }

    public function test_endpoint_rejects_insecure_or_nonstandard_urls_without_network_access(): void
    {
        $this->assertSame('https://panel.example.test:8083/api/', HestiaClient::endpoint('https://panel.example.test:8083'));
        $this->assertSame('https://panel.example.test/api/', HestiaClient::endpoint('https://PANEL.EXAMPLE.TEST/api'));

        foreach ([
            'http://panel.example.test:8083',
            'https://user:password@panel.example.test:8083',
            'https://panel.example.test:8083/custom-api/',
            'https://panel.example.test:8083/?token=secret',
            'https://panel.example.test:8083/#fragment',
        ] as $url) {
            try {
                HestiaClient::endpoint($url);
                $this->fail('Unsafe endpoint accepted: '.$url);
            } catch (HestiaException) {
                $this->addToAssertionCount(1);
            }
        }
        Http::assertNothingSent();
    }

    public function test_filament_header_action_imports_sites_with_common_defaults(): void
    {
        $owner = User::factory()->create();
        $cms = CmsPlatform::where('name', 'WordPress')->sole();
        $this->actingAs($owner);
        Http::fake(['https://panel.example.test:8083/api/' => Http::response([
            'ui.test' => [
                'DOCUMENT_ROOT' => '/home/alice/web/ui.test/public_html',
                'SSL' => 'yes',
                'SUSPENDED' => 'no',
                'DATE' => '2026-01-02',
            ],
        ], 200, ['Hestia-Exit-Code' => '0'])]);

        Livewire::test(ListWebsites::class)
            ->callAction('importHestia', data: [
                'panel_url' => 'https://panel.example.test:8083',
                'access_key' => 'ui-access',
                'secret_key' => 'ui-secret',
                'hestia_user' => 'alice',
                'cms_platform_id' => $cms->id,
                'platform_version' => '6.8.3',
                'hosting_type' => 'dedicated',
                'notes' => 'Общая заметка из окна импорта',
            ])
            ->assertHasNoActionErrors();

        $site = $owner->websites()->sole();
        $this->assertSame('ui.test', $site->name);
        $this->assertSame('https://ui.test', $site->url);
        $this->assertSame('/home/alice/web/ui.test/public_html', $site->file_path);
        $this->assertSame($cms->id, $site->cms_platform_id);
        $this->assertSame('6.8.3', $site->platform_version);
        $this->assertSame('dedicated', $site->hosting_type);
        $this->assertStringStartsWith('Общая заметка из окна импорта', $site->notes);
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => $request['cmd'] === 'v-list-web-domains'
            && $request['arg1'] === 'alice' && $request['arg2'] === 'json');
    }
    public function test_saved_connection_is_encrypted_and_owner_scoped(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $record = new \App\Models\HestiaConnection;
        $record->forceFill(['user_id'=>$owner->id, 'label'=>'Local', 'panel_url'=>'https://panel.example.test:8083/api/', 'access_key'=>'fake-access', 'secret_key'=>'fake-secret'])->save();
        $this->assertNotSame('fake-secret', $record->getRawOriginal('secret_key'));
        $this->assertSame('fake-secret', $record->fresh()->secret_key);
        $this->assertArrayNotHasKey('secret_key', $record->toArray());
        $this->assertFalse(\App\Models\HestiaConnection::query()->ownedBy($other)->whereKey($record->id)->exists());
        $this->actingAs($owner);
        Http::fake(['*'=>Http::response(['site.test'=>['SSL'=>'yes']], 200)]);
        Livewire::test(ListWebsites::class)->callAction('importHestia', data: ['connection_id'=>$record->id, 'hestia_user'=>'alice'])->assertHasNoActionErrors();
        Http::assertSent(fn (Request $request) => $request['hash'] === 'fake-access:fake-secret');
    }
}
