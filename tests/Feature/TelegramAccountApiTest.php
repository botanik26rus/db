<?php

namespace Tests\Feature;

use App\Filament\RelationManagers\{TelegramBots,TelegramChannels,TelegramGroups};
use App\Filament\Resources\TelegramAccountResource\Pages\{EditTelegramAccount,ListTelegramAccounts};
use App\Filament\Resources\TelegramCommunityResource;
use App\Models\{TelegramAccountSession,TelegramApiSetting,TelegramCommunity,User};
use App\Services\Backups\{BackupRestore,BackupSchema,PersonalBackup};
use App\Services\Telegram\{AccountApi,MtprotoTransport};
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class TelegramAccountApiTest extends TestCase
{
    use RefreshDatabase;
    private const HASH = '0123456789abcdef0123456789abcdef';
    private const SESSION = 'synthetic_session_0123456789012345678901234567890123456789';

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key'=>'base64:'.base64_encode(str_repeat('s',32))]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function account(User $owner,string $number='+79000000011')
    {
        $phone = $owner->phoneNumbers()->create(['number'=>$number]);
        return $owner->telegramAccounts()->create(['name'=>'Telegram','phone_number_id'=>$phone->id]);
    }

    private function authorized(array $extra=[]): array
    {
        return ['status'=>'authorized','session'=>self::SESSION,'id'=>'123456','phone'=>'+79000000011','username'=>'my_user']+$extra;
    }

    private function fake(array $results): MtprotoTransport
    {
        $transport = new class($results) extends MtprotoTransport {
            public array $requests = [];
            public function __construct(private array $results) {}
            public function call(#[\SensitiveParameter] array $payload): array
            {
                $this->requests[] = $payload;
                return array_shift($this->results) ?? ['status'=>'error'];
            }
        };
        $this->app->instance(MtprotoTransport::class,$transport);
        return $transport;
    }

    public function test_account_list_renders_account_without_mtproto_session(): void
    {
        $owner = User::factory()->create();
        $account = $this->account($owner);
        $this->actingAs($owner);
        $this->assertSame('none',app(AccountApi::class)->stage($owner->id,$account->id));
        Livewire::test(ListTelegramAccounts::class)
            ->assertCanSeeTableRecords([$account])
            ->assertSee('Не авторизован');
    }

    public function test_phone_login_and_import_preserve_existing_token_notes_and_owner_boundaries(): void
    {
        $owner = User::factory()->create();
        $account = $this->account($owner);
        $foreignOwner = User::factory()->create();
        $alien = $this->account($foreignOwner);
        $manual = $owner->telegramBots()->create(['telegram_account_id'=>$account->id,'bot_token'=>'98765:fake_token','notes'=>'Keep notes']);
        $foreignOwner->telegramBots()->create(['telegram_account_id'=>$alien->id,'bot_token'=>'98765:alien_token']);
        $bots = ['bots'=>[['id'=>'98765','name'=>'Imported Bot','username'=>'imported_bot'],['id'=>'98766','name'=>'Another Bot','username'=>'another_bot']]];
        $communities = ['communities'=>[
            ['id'=>'111','peer_kind'=>'channel','kind'=>'channel','title'=>'My channel','username'=>'my_channel','role'=>'owner'],
            ['id'=>'111','peer_kind'=>'chat','kind'=>'group','title'=>'Basic group','username'=>null,'role'=>'member'],
            ['id'=>'222','peer_kind'=>'channel','kind'=>'group','title'=>'Supergroup','username'=>null,'role'=>'admin'],
        ]];
        $fake = $this->fake([
            ['status'=>'code_required','session'=>self::SESSION,'code_hash'=>'synthetic_hash'],
            ['status'=>'password_required','session'=>self::SESSION],
            $this->authorized(),
            $this->authorized($bots),
            $this->authorized($bots),
            $this->authorized($communities),
            $this->authorized($communities),
            ['status'=>'logged_out'],
        ]);
        $api = app(AccountApi::class);
        $this->assertSame('saved',$api->configure($owner->id,'12345',self::HASH)['status']);
        $setting = TelegramApiSetting::query()->ownedBy($owner)->sole();
        $this->assertNotSame(self::HASH,$setting->getRawOriginal('api_hash'));
        $this->assertArrayNotHasKey('api_hash',$setting->toArray());
        $this->assertSame('code_required',$api->operate($owner->id,$account->id,'send_code')['status']);
        $this->assertSame('password_required',$api->operate($owner->id,$account->id,'code','12345')['status']);
        $this->assertSame('authorized',$api->operate($owner->id,$account->id,'password','sample_password')['status']);
        $this->assertSame('123456',$account->fresh()->telegram_id);
        $entry = TelegramAccountSession::query()->ownedBy($owner)->sole();
        $this->assertStringNotContainsString(self::SESSION,$entry->getRawOriginal('state'));
        $this->assertArrayNotHasKey('state',$entry->toArray());
        $this->assertArrayNotHasKey('code_hash',$entry->state);
        $this->assertSame('settings_locked',$api->configure($owner->id,'12346',self::HASH)['status']);
        $this->assertSame(['status'=>'imported','created'=>1,'updated'=>1,'skipped'=>0],$api->operate($owner->id,$account->id,'bots'));
        $this->assertSame('98765',$manual->fresh()->bot_id);
        $this->assertSame('98765:fake_token',$manual->fresh()->bot_token);
        $this->assertSame('Keep notes',$manual->fresh()->notes);
        $this->assertNull($owner->telegramBots()->where('bot_id','98766')->sole()->bot_token);
        $this->assertSame(0,$api->operate($owner->id,$account->id,'bots')['created']);
        $this->assertSame(3,$api->operate($owner->id,$account->id,'communities')['created']);
        $this->assertSame(0,$api->operate($owner->id,$account->id,'communities')['created']);
        $this->assertSame(3,$account->communities()->count());
        $this->assertSame(1,$foreignOwner->telegramBots()->count());
        $this->assertSame('error',$api->operate($owner->id,$alien->id,'bots')['status']);
        $this->assertSame('logged_out',$api->operate($owner->id,$account->id,'logout')['status']);
        $this->assertFalse(TelegramAccountSession::query()->ownedBy($owner)->exists());
        $this->assertSame(['send_code','code','password','bots','bots','communities','communities','logout'],array_column($fake->requests,'operation'));

        $this->actingAs($owner);
        $channel = $account->communities()->where('kind','channel')->sole();
        $groups = $account->communities()->where('kind','group')->get();
        Livewire::test(TelegramChannels::class,['ownerRecord'=>$account,'pageClass'=>EditTelegramAccount::class])
            ->assertCanSeeTableRecords([$channel])->assertCanNotSeeTableRecords($groups);
        Livewire::test(TelegramGroups::class,['ownerRecord'=>$account,'pageClass'=>EditTelegramAccount::class])
            ->assertCanSeeTableRecords($groups)->assertCanNotSeeTableRecords([$channel]);
        $this->assertSame(3,TelegramCommunityResource::getEloquentQuery()->count());
    }

    public function test_optional_phone_profile_and_token_import_preserve_existing_secrets(): void
    {
        $owner = User::factory()->create();
        $account = $this->account($owner);
        $noPhone = $owner->telegramAccounts()->create(['name'=>'Stored without number']);
        $this->actingAs($owner);
        $this->get(route('telegram.session.show',['account'=>$noPhone->id]))->assertOk()->assertSee('Номер не привязан');
        $api = app(AccountApi::class);
        $this->assertSame('no_phone',$api->operate($owner->id,$noPhone->id,'send_code')['status']);
        $token = '77777:'.str_repeat('a',35);
        $missing = $account->bots()->make(['notes'=>'Keep']);
        $missing->user_id = $owner->id;
        $missing->forceFill(['bot_id'=>'77777','username'=>'owned_bot'])->save();
        $existing = $account->bots()->make(['bot_token'=>'88888:manual']);
        $existing->user_id = $owner->id;
        $existing->forceFill(['bot_id'=>'88888','username'=>'manual_bot'])->save();
        $transport = $this->fake([
            ['status'=>'code_required','session'=>self::SESSION,'code_hash'=>'synthetic_hash'],
            $this->authorized(['is_premium'=>true,'profile_name'=>'Telegram Name']),
            $this->authorized(['is_premium'=>false,'profile_name'=>'Name Changed']),
            $this->authorized(['tokens'=>[],'token_issue'=>'tokens_menu_timeout']),
            $this->authorized(['tokens'=>[['id'=>'77777','token'=>$token]]]),
        ]);
        $api = app(AccountApi::class);
        $api->configure($owner->id,'12345',self::HASH);
        $api->operate($owner->id,$account->id,'send_code');
        $api->operate($owner->id,$account->id,'code','12345');
        $this->assertTrue($account->fresh()->is_premium);
        $api->operate($owner->id,$account->id,'check');
        $this->assertFalse($account->fresh()->is_premium);
        $this->assertSame('Name Changed',$account->fresh()->profile_name);
        $this->assertSame('Telegram',$account->fresh()->name);
        $this->assertSame(['status'=>'tokens_imported','saved'=>0,'skipped'=>1,'issue'=>'tokens_menu_timeout'],$api->operate($owner->id,$account->id,'tokens'));
        $this->assertNull($missing->fresh()->bot_token);
        $this->assertSame(['status'=>'tokens_imported','saved'=>1,'skipped'=>0],$api->operate($owner->id,$account->id,'tokens'));
        $this->assertSame(['77777'],$transport->requests[4]['bot_ids']);
        $this->assertSame($token,$missing->fresh()->bot_token);
        $this->assertNotSame($token,$missing->fresh()->getRawOriginal('bot_token'));
        $this->assertSame('Keep',$missing->fresh()->notes);
        $this->assertSame('88888:manual',$existing->fresh()->bot_token);
        $this->assertSame('tokens_done',$api->operate($owner->id,$account->id,'tokens')['status']);
        Livewire::test(TelegramBots::class,['ownerRecord'=>$account,'pageClass'=>EditTelegramAccount::class])
            ->filterTable('api_status','unchecked')->assertCanSeeTableRecords([$missing->fresh(),$existing->fresh()])
            ->filterTable('checked_at','yes')->assertCanNotSeeTableRecords([$missing->fresh(),$existing->fresh()]);

        $backup = app(PersonalBackup::class)->snapshot($owner,false);
        $this->assertFalse($backup['tables']['telegram_accounts'][0]['is_premium']);
        $restored = User::factory()->create();
        app(BackupRestore::class)->restore($restored,$backup,false);
        $this->assertNull($restored->telegramAccounts()->where('name','Stored without number')->sole()->phone_number_id);
    }

    public function test_routes_do_not_disclose_other_sessions_and_backup_does_not_export_login_keys(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $account = $this->account($owner);
        $alien = $this->account($other);
        $this->fake([
            ['status'=>'code_required','session'=>self::SESSION,'code_hash'=>'synthetic_hash'],
            $this->authorized(),
            $this->authorized(['communities'=>[['id'=>'123','peer_kind'=>'channel','kind'=>'group','title'=>'Private group','username'=>null,'role'=>'member']]]),
        ]);
        $api = app(AccountApi::class);
        $api->configure($owner->id,'12345',self::HASH);
        $api->operate($owner->id,$account->id,'send_code');
        $api->operate($owner->id,$account->id,'code','12345');
        $api->operate($owner->id,$account->id,'communities');
        $this->actingAs($owner);
        $this->get(route('telegram.session.show',['account'=>$alien->id]))->assertNotFound();
        $this->get(route('telegram.settings'))->assertOk()->assertDontSee(self::HASH);
        $this->get(route('telegram.session.show',['account'=>$account->id]))->assertOk()->assertDontSee(self::SESSION);
        $plain = app(PersonalBackup::class)->snapshot($owner,false);
        $full = app(PersonalBackup::class)->snapshot($owner,true);
        $this->assertSame(18,$full['version']);
        $this->assertArrayNotHasKey('telegram_account_sessions',$full['tables']);
        $this->assertArrayNotHasKey('api_hash',$plain['tables']['telegram_api_settings'][0]);
        $this->assertSame(self::HASH,$full['tables']['telegram_api_settings'][0]['api_hash']);
        $target = User::factory()->create();
        app(BackupRestore::class)->restore($target,$full,true);
        $this->assertSame(self::HASH,TelegramApiSetting::query()->ownedBy($target)->sole()->api_hash);
        $this->assertSame($target->telegramAccounts()->sole()->id,TelegramCommunity::query()->ownedBy($target)->sole()->telegram_account_id);
        $this->assertFalse(TelegramAccountSession::query()->ownedBy($target)->exists());
        foreach (BackupSchema::TELEGRAM_V17_TABLES as $table) unset($plain['tables'][$table]);
        foreach ($plain['tables']['telegram_accounts'] as &$row) { unset($row['profile_name'],$row['is_premium']); }
        unset($row);
        $plain['version'] = 16;
        $legacy = User::factory()->create();
        app(BackupRestore::class)->restore($legacy,$plain,false);
        $this->assertFalse(TelegramApiSetting::query()->ownedBy($legacy)->exists());
        $this->assertFalse(TelegramCommunity::query()->ownedBy($legacy)->exists());
    }
}
