<?php
namespace Tests\Feature;

use App\Models\{OkAccount, OkApplication, OkAccountToken, User};
use App\Filament\Resources\{OkAccountResource,OkApplicationResource,OkAccountTokenResource};
use App\Services\Backups\{BackupSchema, BackupRestore, PersonalBackup};
use App\Services\Ok\OkApi;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Gate, Http, Schema};
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class OkInventoryTest extends TestCase
{
    use RefreshDatabase;
    protected function setUp(): void {
        parent::setUp();
        config(['app.key'=>'base64:'.base64_encode(str_repeat('b',32))]);
    }

    private function fixture(User $owner): array {
        $account=$owner->okAccounts()->create(['okid'=>'123456789','username'=>'Synthetic','pass'=>'test-pass','code'=>'test-code']);
        $app=$owner->okApplications()->create(['name'=>'Test','client_id'=>'567','application_key'=>'public','client_secret'=>'test-secret']);
        $token=$owner->okAccountTokens()->create(['ok_account_id'=>$account->id,'ok_application_id'=>$app->id,'access_token'=>'test-token','refresh_token'=>'test-refresh','session_secret_key'=>'test-session']);
        return [$account,$app,$token];
    }

    public function test_owner_scope_and_secrets(): void {
        $owner=User::factory()->create(); $other=User::factory()->create();
        [$account,$app,$token]=$this->fixture($owner);
        $other->forceFill(['is_super_admin'=>true])->save();
        $this->actingAs($other);
        foreach ([$account,$app,$token] as $record) $this->assertFalse(Gate::allows('view',$record));
        foreach ([OkAccountResource::class,OkApplicationResource::class,OkAccountTokenResource::class] as $resource) $this->assertSame(0,$resource::getEloquentQuery()->count());
        $this->assertNotSame('test-pass',$account->getRawOriginal('pass'));
        $this->assertNotSame('test-token',$token->getRawOriginal('access_token'));
        $this->assertArrayNotHasKey('pass',$account->toArray());
        $this->assertArrayNotHasKey('access_token',$token->toArray());
        $this->expectException(ValidationException::class);
        $other->okAccountTokens()->create(['ok_account_id'=>$account->id,'ok_application_id'=>$app->id,'access_token'=>'alien']);
    }

    public function test_legacy_import_preserves_fields_and_trash_without_touching_source(): void {
        $user=User::factory()->create();
        config(['data_ownership.legacy_owner_id'=>(string)$user->id]);
        Schema::create('ok_acc',function(Blueprint $t) {
            $t->increments('id');
            foreach (['okid','username','login','pass','desc','time','code','token','rtoken','friends','image','price'] as $field) $t->string($field);
            foreach (['followers','eros_rew','is_del'] as $field) $t->integer($field)->default(0);
        });
        try {
            DB::table('ok_acc')->insert(['id'=>42,'okid'=>'009876','username'=>'Legacy','login'=>'old-login','pass'=>'old-pass','desc'=>'memo','time'=>'old-time','code'=>'old-code','token'=>'old-token','rtoken'=>'old-rtoken','friends'=>'007','followers'=>3,'image'=>'old.png','price'=>'15','eros_rew'=>1,'is_del'=>2]);
            $migration=require database_path('migrations/2026_12_21_100100_import_legacy_ok_accounts.php');
            $migration->up(); $migration->up();
            $this->assertSame(1,DB::table('ok_acc')->count());
            $this->assertSame('old-pass',DB::table('ok_acc')->value('pass'));
            $account=$user->okAccounts()->withTrashed()->sole();
            $this->assertTrue($account->trashed());
            $this->assertSame(42,(int)$account->legacy_id);
            $this->assertSame('009876',$account->okid);
            $this->assertSame('007',$account->friends);
            $this->assertSame('old-pass',$account->pass);
            $this->assertSame('old-code',$account->code);
            $token=$account->tokens()->sole();
            $this->assertNull($token->ok_application_id);
            $this->assertSame('old-token',$token->access_token);
            $this->assertSame('old-rtoken',$token->refresh_token);
            $this->assertNotSame('old-token',$token->getRawOriginal('access_token'));
        } finally { Schema::dropIfExists('ok_acc'); }
    }

    public function test_legacy_conflicts_are_lossless_and_backup_restorable(): void {
        $owner=User::factory()->create();
        config(['data_ownership.legacy_owner_id'=>(string)$owner->id]);
        Schema::create('ok_acc',function(Blueprint $t) {
            $t->increments('id');
            foreach (['okid','username','login','pass','desc','time','code','token','rtoken','friends','image','price'] as $field) $t->string($field);
            foreach (['followers','eros_rew','is_del'] as $field) $t->integer($field)->default(0);
        });
        try {
            foreach ([10=>'321',11=>'321',12=>'',13=>'',14=>'  '] as $oldId=>$okid) {
                DB::table('ok_acc')->insert(['id'=>$oldId,'okid'=>$okid,'username'=>'Legacy','login'=>'login-'.$oldId,'pass'=>'pass-'.$oldId,
                    'desc'=>'memo','time'=>'old-time','code'=>'code-'.$oldId,'token'=>'token-'.$oldId,'rtoken'=>'rtoken-'.$oldId,
                    'friends'=>'007','followers'=>3,'image'=>'old.png','price'=>'15','eros_rew'=>1,'is_del'=>$oldId===11?1:0]);
            }
            $schemaFix=require database_path('migrations/2026_12_21_100050_allow_legacy_ok_identity_conflicts.php');
            $schemaFix->up(); // retry after schema is already fixed
            $migration=require database_path('migrations/2026_12_21_100100_import_legacy_ok_accounts.php');
            $migration->up();
            $migration->up();
            $accounts=$owner->okAccounts()->withTrashed()->orderBy('legacy_id')->get();
            $this->assertSame(5,$accounts->count());
            $this->assertSame(['321','321','','','  '],$accounts->pluck('okid')->all());
            $this->assertSame(5,DB::table('ok_acc')->count());
            foreach ($accounts as $account) {
                $this->assertSame('pass-'.$account->legacy_id,$account->pass);
                $this->assertSame('token-'.$account->legacy_id,$account->tokens()->sole()->access_token);
            }
            $this->assertTrue($accounts[1]->trashed());
            $accounts[0]->update(['username'=>'Edited duplicate']);
            $accounts[2]->update(['username'=>'Edited empty']);
            $this->assertSame('', $accounts[2]->fresh()->okid);
            Http::fake();
            $this->assertSame('missing_identity',app(OkApi::class)->check($owner->id,$accounts[2]->tokens()->sole()->id));
            Http::assertNothingSent();
            $target=User::factory()->create();
            app(BackupRestore::class)->restore($target,app(PersonalBackup::class)->snapshot($owner,true),true);
            $this->assertSame(['321','321','','','  '],$target->okAccounts()->withTrashed()->orderBy('legacy_id')->pluck('okid')->all());
            $this->assertSame(5,$target->okAccountTokens()->count());
            // Filling a missing identity is safe and retains its previous token.
            $accounts[2]->update(['okid'=>'555']);
            $this->assertSame('token-12',$accounts[2]->tokens()->sole()->access_token);
            $this->assertNull($accounts[2]->tokens()->sole()->status);
            $this->expectException(ValidationException::class);
            $owner->okAccounts()->create(['okid'=>'321']);
        } finally { Schema::dropIfExists('ok_acc'); }
    }

    public function test_ok_token_relation_tabs_render_eager_loaded_relations_without_exposing_other_owners(): void
    {
        $owner=User::factory()->create();
        $owner->forceFill(['is_super_admin'=>true])->save();
        $other=User::factory()->create();
        [$account,$app,$token]=$this->fixture($owner);
        [$otherAccount,$otherApp,$otherToken]=$this->fixture($other);
        // Existing inconsistent foreign keys must not disclose names or records of other owners.
        $otherApp->update(['name'=>'Hidden foreign app']);
        $otherAccount->update(['username'=>'Hidden foreign profile']);
        DB::table('ok_account_tokens')->where('id',$otherToken->id)->update(['ok_account_id'=>$account->id,'ok_application_id'=>$app->id]);
        $inconsistent=OkAccountToken::query()->findOrFail($otherToken->id);
        \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('admin'));
        $this->actingAs($owner);
        \Livewire\Livewire::test(\App\Filament\RelationManagers\LinkedOkAccountTokens::class,[
            'ownerRecord'=>$account,'pageClass'=>\App\Filament\Resources\OkAccountResource\Pages\EditOkAccount::class,
        ])->assertCanSeeTableRecords([$token])->assertCanNotSeeTableRecords([$inconsistent])->assertSee('Test')
            ->assertDontSee('test-token')->assertDontSee('Hidden foreign app');
        \Livewire\Livewire::test(\App\Filament\RelationManagers\LinkedOkApplicationTokens::class,[
            'ownerRecord'=>$app,'pageClass'=>\App\Filament\Resources\OkApplicationResource\Pages\EditOkApplication::class,
        ])->assertCanSeeTableRecords([$token])->assertCanNotSeeTableRecords([$inconsistent])->assertSee('Synthetic')
            ->assertDontSee('test-token')->assertDontSee('Hidden foreign profile');
        // Eager-loading the account of a token from trash must still render the record.
        $account->delete();
        \Livewire\Livewire::test(\App\Filament\RelationManagers\LinkedOkApplicationTokens::class,[
            'ownerRecord'=>$app,'pageClass'=>\App\Filament\Resources\OkApplicationResource\Pages\EditOkApplication::class,
        ])->assertCanSeeTableRecords([$token])->assertSee('Synthetic');
    }

    public function test_tokens_are_managed_from_both_tabs_without_separate_navigation(): void
    {
        $owner=User::factory()->create();
        $other=User::factory()->create();
        [$account,$app,$existing]=$this->fixture($owner);
        [$otherAccount,$otherApp]=$this->fixture($other);
        \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('admin'));
        $this->actingAs($owner);
        $this->assertFalse(OkAccountTokenResource::shouldRegisterNavigation());
        $this->assertNull(\App\Filament\Support\InventoryCounts::forUser($owner)['ok_account_tokens']['url']);

        Http::preventStrayRequests();
        Http::fake(['https://api.ok.ru/fb.do'=>fn($request)=>$request['method']==='users.getLoggedInUser'
            ? Http::response('"123456789"',200,['Content-Type'=>'application/json'])
            : Http::response([['uid'=>'123456789','name'=>'Updated','friends_count'=>17,'followers_count'=>3]])]);

        $accountTab=\Livewire\Livewire::test(\App\Filament\RelationManagers\LinkedOkAccountTokens::class,[
            'ownerRecord'=>$account,'pageClass'=>\App\Filament\Resources\OkAccountResource\Pages\EditOkAccount::class,
        ])->assertCanSeeTableRecords([$existing]);
        $accountTab->callAction(\Filament\Actions\Testing\TestAction::make('manual')->table(),data:[
            'ok_application_id'=>$app->id,'access_token'=>'second-token','session_secret_key'=>'second-key',
        ])->assertHasNoActionErrors();
        $token=$account->tokens()->whereKeyNot($existing->id)->sole();
        $this->assertSame($app->id,$token->ok_application_id);
        $this->assertSame('second-token',$token->access_token);
        $this->assertNull($token->status);
        Http::assertNothingSent();

        $accountTab->callAction(\Filament\Actions\Testing\TestAction::make('checkToken')->table($token))->assertHasNoActionErrors();
        $this->assertSame('valid',$token->fresh()->status);
        $accountTab->callAction(\Filament\Actions\Testing\TestAction::make('makePrimary')->table($token))->assertHasNoActionErrors();
        $this->assertTrue($token->fresh()->is_primary);

        $applicationTab=\Livewire\Livewire::test(\App\Filament\RelationManagers\LinkedOkApplicationTokens::class,[
            'ownerRecord'=>$app,'pageClass'=>\App\Filament\Resources\OkApplicationResource\Pages\EditOkApplication::class,
        ])->assertCanSeeTableRecords([$existing,$token])->assertDontSee('second-token');
        $applicationTab->callAction(\Filament\Actions\Testing\TestAction::make('refreshProfile')->table($token))->assertHasNoActionErrors();
        $this->assertSame('Updated',$account->fresh()->username);
        $applicationTab->callAction(\Filament\Actions\Testing\TestAction::make('edit')->table($token),data:[
            'access_token'=>'','session_secret_key'=>'','refresh_token'=>'new-refresh',
        ])->assertHasNoActionErrors();
        $token->refresh();
        $this->assertSame('second-token',$token->access_token);
        $this->assertSame('second-key',$token->session_secret_key);
        $this->assertSame('new-refresh',$token->refresh_token);
        $this->assertNull($token->status);
        $this->assertNull($token->is_primary);

        $applicationTab->callAction(\Filament\Actions\Testing\TestAction::make('manual')->table(),data:[
            'ok_account_id'=>$account->id,'access_token'=>'third-token',
        ])->assertHasNoActionErrors();
        $third=$app->tokens()->whereNotIn('id',[$existing->id,$token->id])->sole();
        $this->assertSame($account->id,$third->ok_account_id);
        $this->assertSame('third-token',$third->access_token);

        $applicationTab->callAction(\Filament\Actions\Testing\TestAction::make('delete')->table($third))->assertHasNoActionErrors();
        $this->assertDatabaseMissing('ok_account_tokens',['id'=>$third->id]);
        $this->assertDatabaseHas('ok_account_tokens',['id'=>$existing->id]);
        $this->assertSame(2,$account->tokens()->count());
        Http::assertSentCount(3);

        $accountTab->callAction(\Filament\Actions\Testing\TestAction::make('manual')->table(),data:[
            'ok_application_id'=>$otherApp->id,'access_token'=>'foreign-app-token',
        ])->assertHasActionErrors(['ok_application_id']);
        $this->assertSame(2,$account->tokens()->count());
        $this->assertSame(1,$otherAccount->tokens()->count());
    }

    public function test_missing_credentials_have_specific_reasons_without_network_requests(): void
    {
        $owner=User::factory()->create();
        [$account,$app,$token]=$this->fixture($owner);
        Http::fake();
        $check=app(OkApi::class);
        $token->update(['ok_application_id'=>null]);
        $this->assertSame('missing',$check->check($owner->id,$token->id));
        $this->assertSame('missing_application',$token->fresh()->check_error);
        $this->assertSame('Не выбрано приложение',$token->fresh()->statusLabel());

        $token->update(['access_token'=>'','ok_application_id'=>$app->id]);
        $this->assertSame('missing',$check->check($owner->id,$token->id));
        $this->assertSame('missing_access_token',$token->fresh()->check_error);
        $this->assertSame('empty',\App\Filament\Support\OkSecrets::presence($token->fresh(),'access_token'));

        $token->update(['access_token'=>'restored-token']);
        $app->update(['application_key'=>null]);
        $this->assertSame('missing',$check->check($owner->id,$token->id));
        $this->assertSame('missing_application_key',$token->fresh()->check_error);

        $app->update(['application_key'=>'public','client_secret'=>null]);
        $token->update(['session_secret_key'=>'']);
        $this->assertSame('missing',$check->check($owner->id,$token->id));
        $this->assertSame('missing_signing_key',$token->fresh()->check_error);
        Http::assertNothingSent();
        $this->assertSame('restored-token',$token->fresh()->access_token);
    }

    public function test_secret_presence_in_token_edit_modal_without_plaintext(): void
    {
        $owner=User::factory()->create();
        [$account,$app,$token]=$this->fixture($owner);
        // Migration may encrypt an empty string, which is not an available secret.
        $token->update(['refresh_token'=>'','session_secret_key'=>null]);
        $this->assertNotNull($token->fresh()->getRawOriginal('refresh_token'));
        \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('admin'));
        $this->actingAs($owner);
        foreach ([
            [\App\Filament\RelationManagers\LinkedOkAccountTokens::class,$account,\App\Filament\Resources\OkAccountResource\Pages\EditOkAccount::class],
            [\App\Filament\RelationManagers\LinkedOkApplicationTokens::class,$app,\App\Filament\Resources\OkApplicationResource\Pages\EditOkApplication::class],
        ] as [$manager,$parent,$page]) {
            \Livewire\Livewire::test($manager,['ownerRecord'=>$parent,'pageClass'=>$page])
                ->mountAction(\Filament\Actions\Testing\TestAction::make('edit')->table($token))
                ->assertMountedActionModalSee('Сохранено в базе')->assertMountedActionModalSee('Не задано')
                ->assertDontSee('test-token');
        }
        $this->assertSame('test-token',$token->fresh()->access_token);
    }

    public function test_account_actions_accept_any_selected_token_and_primary_is_optional(): void
    {
        $owner=User::factory()->create();
        $other=User::factory()->create();
        [$account,$app,$token]=$this->fixture($owner);
        [$otherAccount,$otherApp,$foreign]=$this->fixture($other);
        $legacy=$owner->okAccountTokens()->create(['ok_account_id'=>$account->id,'access_token'=>'legacy-access']);
        \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('admin'));
        $this->actingAs($owner);
        Http::fake(['https://api.ok.ru/fb.do'=>fn($request)=>$request['method']==='users.getLoggedInUser'
            ? Http::response('"123456789"',200,['Content-Type'=>'application/json'])
            : Http::response([['uid'=>'123456789','name'=>'Refreshed','friends_count'=>17]])]);

        $list=\Livewire\Livewire::test(\App\Filament\Resources\OkAccountResource\Pages\ListOkAccounts::class);
        $list->callAction(\Filament\Actions\Testing\TestAction::make('checkToken')->table($account),data:['token_id'=>$token->id])
            ->assertHasNoActionErrors();
        $this->assertSame('valid',$token->fresh()->status);
        $this->assertNull($token->fresh()->is_primary);
        $this->assertNull($legacy->fresh()->status);

        $tab=\Livewire\Livewire::test(\App\Filament\RelationManagers\LinkedOkAccountTokens::class,[
            'ownerRecord'=>$account,'pageClass'=>\App\Filament\Resources\OkAccountResource\Pages\EditOkAccount::class,
        ]);
        $tab->callAction(\Filament\Actions\Testing\TestAction::make('makePrimary')->table($legacy))->assertHasNoActionErrors();
        $this->assertTrue($legacy->fresh()->is_primary);
        $this->assertNull($legacy->fresh()->status);
        Http::assertSentCount(1);

        \Livewire\Livewire::test(\App\Filament\Resources\OkAccountResource\Pages\EditOkAccount::class,['record'=>$account->getRouteKey()])
            ->callAction('refreshProfile',data:['token_id'=>$token->id])->assertHasNoActionErrors();
        $this->assertSame('Refreshed',$account->fresh()->username);
        $this->assertTrue($legacy->fresh()->is_primary);
        $this->assertNull($token->fresh()->is_primary);
        Http::assertSentCount(3);

        $list->callAction(\Filament\Actions\Testing\TestAction::make('checkToken')->table($account),data:['token_id'=>$foreign->id])
            ->assertHasActionErrors(['token_id']);
        $this->assertNull($foreign->fresh()->status);
        Http::assertSentCount(3);
    }

    public function test_api_signature_identity_and_profile(): void {
        $owner=User::factory()->create(); [$account,$app,$token]=$this->fixture($owner);
        Http::preventStrayRequests();
        // Fake scalar JSON must be a quoted JSON string, like the provider response.
        Http::fake(['https://api.ok.ru/fb.do'=>fn($request)=>$request['method']==='users.getLoggedInUser'
            ? Http::response('"123456789"',200,['Content-Type'=>'application/json'])
            : Http::response([['uid'=>'123456789','name'=>'Updated','friends_count'=>17,'followers_count'=>3,'has_phone'=>true]])]);
        $this->assertSame('valid',app(OkApi::class)->check($owner->id,$token->id,true));
        $this->assertSame('Updated',$account->fresh()->username);
        $this->assertSame(3,$account->fresh()->followers);
        Http::assertSent(fn($request)=>$request['sig']===OkApi::signature($request->data(),'test-session') && $request['__online']==='false');
        $this->assertSame(md5('a=1b=2key'),OkApi::signature(['b'=>'2','access_token'=>'ignored','a'=>'1'],'key'));
    }

    public function test_backups_v13_and_legacy_v12(): void {
        $owner=User::factory()->create(); [$account,$app,$token]=$this->fixture($owner); $account->delete();
        $plain=app(PersonalBackup::class)->snapshot($owner,false);
        $full=app(PersonalBackup::class)->snapshot($owner,true);
        $this->assertSame(17,$full['version']);
        $this->assertArrayNotHasKey('code',$plain['tables']['ok_accounts'][0]);
        $this->assertArrayNotHasKey('session_secret_key',$plain['tables']['ok_account_tokens'][0]);
        $this->assertSame('test-pass',$full['tables']['ok_accounts'][0]['pass']);
        $target=User::factory()->create(); app(BackupRestore::class)->restore($target,$full,true);
        $copy=$target->okAccountTokens()->sole();
        $this->assertTrue($copy->account->trashed());
        $this->assertSame($target->okApplications()->sole()->id,$copy->ok_application_id);
        $this->assertSame('test-token',$copy->access_token);
        $this->assertNotSame($token->getRawOriginal('access_token'),$copy->getRawOriginal('access_token'));
        $this->assertNull($copy->status);
        $plain['version']=12; $plain=$this->withoutTelegramAndHestia($plain); foreach (BackupSchema::OK_TABLES as $table) unset($plain['tables'][$table]);
        $old=User::factory()->create(); app(BackupRestore::class)->restore($old,$plain,false);
        $this->assertSame(0,$old->okAccounts()->withTrashed()->count());
    }
}
