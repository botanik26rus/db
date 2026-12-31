<?php

namespace Tests\Feature;

use App\Filament\RelationManagers\{LinkedTelegramAccounts, TelegramBots};
use App\Filament\Resources\{TelegramAccountResource, TelegramBotResource};
use App\Filament\Resources\TelegramAccountResource\Pages\{CreateTelegramAccount, EditTelegramAccount};
use App\Filament\Resources\TelegramBotResource\Pages\{CreateTelegramBot, EditTelegramBot};
use App\Filament\Resources\PhoneNumberResource\Pages\EditPhoneNumber;
use App\Models\{TelegramAccount, TelegramBot, User};
use App\Services\Backups\{BackupRestore, BackupSchema, PersonalBackup};
use App\Services\Telegram\BotApi;
use Filament\Facades\Filament;
use GuzzleHttp\{Client, HandlerStack, Middleware};
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Gate};
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class TelegramInventoryTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = '123456:synthetic_test_token';

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key'=>'base64:'.base64_encode(str_repeat('t',32))]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function account(User $owner, string $number = '+79000000011'): TelegramAccount
    {
        $phone = $owner->phoneNumbers()->create(['number'=>$number]);
        $email = $owner->emailAccounts()->create(['login'=>'mail@example.test','password'=>'fake']);
        return $owner->telegramAccounts()->create(['phone_number_id'=>$phone->id,'email_account_id'=>$email->id,'name'=>'Test Telegram','username'=>'test_account','telegram_id'=>'123','cloud_password'=>'cloud-secret','local_passcode'=>'0123','notes'=>'Test notes']);
    }

    private function bot(TelegramAccount $account): TelegramBot
    {
        return $account->owner->telegramBots()->create(['telegram_account_id'=>$account->id,'label'=>'My bot','bot_token'=>self::TOKEN]);
    }

    private function fakeApi(array &$history, ?array $responses = null): BotApi
    {
        $responses ??= [
            new Response(200,[],json_encode(['ok'=>true,'result'=>['id'=>123456,'is_bot'=>true,'first_name'=>'Example Bot','username'=>'example_bot']])),
            new Response(200,[],json_encode(['ok'=>true,'result'=>['description'=>'Bot description']])),
            new Response(200,[],json_encode(['ok'=>true,'result'=>['short_description'=>'Short description']])),
        ];
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($history));
        return new BotApi(new Client(['handler'=>$stack]));
    }

    public function test_owner_scopes_and_required_real_phone_are_enforced(): void
    {
        $owner = User::factory()->create();
        $owner->forceFill(['is_super_admin'=>true])->save();
        $other = User::factory()->create();
        $account = $this->account($owner);
        $alien = $this->account($other);
        $bot = $this->bot($account);
        $alienBot = $this->bot($alien);
        $adapter = $owner->phoneNumbers()->create(['type'=>'adapter','description'=>'Adapter']);
        $this->actingAs($owner);
        foreach ([$alien->phone_number_id,$adapter->id] as $id) {
            try { $account->update(['phone_number_id'=>$id]); $this->fail('Invalid phone accepted'); }
            catch (ValidationException $e) { $this->assertArrayHasKey('phone_number_id',$e->errors()); }
            $account->refresh();
        }
        try { $account->update(['email_account_id'=>$alien->email_account_id]); $this->fail('Foreign email accepted'); }
        catch (ValidationException $e) { $this->assertArrayHasKey('email_account_id',$e->errors()); }
        try { $bot->update(['telegram_account_id'=>$alien->id]); $this->fail('Foreign account accepted'); }
        catch (ValidationException $e) { $this->assertArrayHasKey('telegram_account_id',$e->errors()); }
        $this->assertFalse(Gate::allows('view',$alienBot));
        $this->assertFalse(TelegramAccountResource::getEloquentQuery()->whereKey($alien->id)->exists());
        $this->assertFalse(TelegramBotResource::getEloquentQuery()->whereKey($alienBot->id)->exists());
        // Simulate corrupt legacy data to verify the parent scope independently.
        DB::table('telegram_bots')->where('id',$alienBot->id)->update(['telegram_account_id'=>$account->id]);
        Livewire::test(TelegramBots::class,['ownerRecord'=>$account,'pageClass'=>EditTelegramAccount::class])
            ->assertCanSeeTableRecords([$bot->fresh()])->assertCanNotSeeTableRecords([$alienBot->fresh()]);
        Livewire::test(LinkedTelegramAccounts::class,['ownerRecord'=>$account->phoneNumber,'pageClass'=>EditPhoneNumber::class])
            ->assertCanSeeTableRecords([$account->fresh()])->assertCanNotSeeTableRecords([$alien]);
        try { $account->phoneNumber->delete(); $this->fail('Required phone deleted'); }
        catch (ValidationException $e) { $this->assertArrayHasKey('number',$e->errors()); }
    }

    public function test_api_reads_metadata_and_preserves_last_profile_on_error(): void
    {
        $owner = User::factory()->create();
        $bot = $this->bot($this->account($owner));
        $history = [];
        $this->assertSame('valid',$this->fakeApi($history)->refresh($owner->id,$bot->id));
        $bot->refresh();
        $this->assertSame('123456',$bot->bot_id);
        $this->assertSame('Example Bot',$bot->name);
        $this->assertSame('example_bot',$bot->username);
        $this->assertSame('Bot description',$bot->description);
        $this->assertCount(3,$history);
        $this->assertSame(['getMe','getMyDescription','getMyShortDescription'],array_map(fn ($entry)=>basename($entry['request']->getUri()->getPath()),$history));
        foreach ($history as $entry) {
            $this->assertSame('api.telegram.org',$entry['request']->getUri()->getHost());
            $this->assertSame('https',$entry['request']->getUri()->getScheme());
        }
        $errors = [];
        $this->assertSame('invalid',$this->fakeApi($errors,[new Response(401)])->refresh($owner->id,$bot->id));
        $this->assertSame('example_bot',$bot->fresh()->username);
        $bot->update(['bot_token'=>'987654:replacement']);
        $this->assertNull($bot->fresh()->bot_id);
        $this->assertNull($bot->fresh()->api_status);
    }

    public function test_forms_create_and_keep_existing_secrets_out_of_edit_state(): void
    {
        $owner = User::factory()->create();
        $phone = $owner->phoneNumbers()->create(['number'=>'+79000000011']);
        $this->actingAs($owner);
        Livewire::test(CreateTelegramAccount::class)->fillForm(['name'=>'New Telegram','phone_number_id'=>$phone->id,'cloud_password'=>'cloud-secret','local_passcode'=>'0123'])
            ->call('create')->assertHasNoFormErrors();
        $account = $owner->telegramAccounts()->sole();
        $this->assertSame('0123',$account->local_passcode);
        $this->assertNotSame('0123',$account->getRawOriginal('local_passcode'));
        Livewire::test(EditTelegramAccount::class,['record'=>$account->getRouteKey()])
            ->assertFormSet(['cloud_password'=>null,'local_passcode'=>null])
            ->fillForm(['name'=>'Edited'])->call('save')->assertHasNoFormErrors();
        $this->assertSame('cloud-secret',$account->fresh()->cloud_password);
        $history = [];
        $this->app->instance(BotApi::class,$this->fakeApi($history));
        Livewire::test(CreateTelegramBot::class)->fillForm(['telegram_account_id'=>$account->id,'bot_token'=>self::TOKEN])
            ->call('create')->assertHasNoFormErrors();
        $bot = $owner->telegramBots()->sole();
        $this->assertSame('example_bot',$bot->username);
        Livewire::test(EditTelegramBot::class,['record'=>$bot->getRouteKey()])->assertFormSet(['bot_token'=>null])
            ->fillForm(['label'=>'Changed'])->call('save')->assertHasNoFormErrors();
        $this->assertSame(self::TOKEN,$bot->fresh()->bot_token);
        $this->assertNotSame(self::TOKEN,$bot->getRawOriginal('bot_token'));
        $this->assertArrayNotHasKey('bot_token',$bot->toArray());
    }

    public function test_backup_v16_remaps_links_and_encrypts_restored_secrets_and_v15_is_supported(): void
    {
        $owner = User::factory()->create();
        $account = $this->account($owner);
        $bot = $this->bot($account);
        $history = [];
        $this->fakeApi($history)->refresh($owner->id,$bot->id);
        $backup = app(PersonalBackup::class);
        $plain = $backup->snapshot($owner,false);
        $full = $backup->snapshot($owner,true);
        $this->assertSame(18,$full['version']);
        $this->assertArrayNotHasKey('cloud_password',$plain['tables']['telegram_accounts'][0]);
        $this->assertArrayNotHasKey('local_passcode',$plain['tables']['telegram_accounts'][0]);
        $this->assertArrayNotHasKey('bot_token',$plain['tables']['telegram_bots'][0]);
        $this->assertSame(self::TOKEN,$full['tables']['telegram_bots'][0]['bot_token']);
        $target = User::factory()->create();
        app(BackupRestore::class)->restore($target,$full,true);
        $copy = $target->telegramAccounts()->sole();
        $copyBot = $target->telegramBots()->sole();
        $this->assertSame($target->phoneNumbers()->sole()->id,$copy->phone_number_id);
        $this->assertSame($target->emailAccounts()->sole()->id,$copy->email_account_id);
        $this->assertSame($copy->id,$copyBot->telegram_account_id);
        $this->assertNotSame($account->id,$copy->id);
        $this->assertSame('cloud-secret',$copy->cloud_password);
        $this->assertSame('0123',$copy->local_passcode);
        $this->assertNotSame($account->getRawOriginal('cloud_password'),$copy->getRawOriginal('cloud_password'));
        $this->assertSame(self::TOKEN,$copyBot->bot_token);
        $this->assertNull($copyBot->api_status);
        $this->assertSame('example_bot',$copyBot->username);
        $noSecrets = User::factory()->create();
        app(BackupRestore::class)->restore($noSecrets,$plain,false);
        $this->assertNull($noSecrets->telegramAccounts()->sole()->cloud_password);
        $this->assertNull($noSecrets->telegramBots()->sole()->bot_token);
        $this->assertSame('example_bot',$noSecrets->telegramBots()->sole()->username);
        foreach ([...BackupSchema::TELEGRAM_TABLES,...BackupSchema::TELEGRAM_V17_TABLES] as $table) unset($plain['tables'][$table]);
        $plain['version'] = 15;
        $legacy = User::factory()->create();
        app(BackupRestore::class)->restore($legacy,$plain,false);
        $this->assertSame(0,$legacy->telegramAccounts()->count());
        $this->assertSame(0,$legacy->telegramBots()->count());
    }
}
