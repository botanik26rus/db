<?php

namespace Tests\Feature;

use App\Filament\RelationManagers\{LinkedVkAccounts,LinkedSimCards,LinkedMailboxes,LinkedHostingAccounts,LinkedWebsiteAccounts,LinkedDomains,LinkedRegistrarAccounts,LinkedVkTokens,LinkedProfiles};
use App\Filament\Resources\{PhoneNumberResource,VkAccountResource,EmailAccountResource,EmailDomainResource,PersonResource,DomainRegistrarResource,CmsPlatformResource,RegistrarAccountResource,VkApplicationResource};
use App\Filament\Resources\PhoneNumberResource\Pages\EditPhoneNumber;
use App\Filament\Resources\VkAccountResource\Pages\EditVkAccount;
use App\Filament\Resources\EmailAccountResource\Pages\EditEmailAccount;
use App\Filament\Resources\EmailDomainResource\Pages\ViewEmailDomain;
use App\Filament\Resources\DomainRegistrarResource\Pages\ViewDomainRegistrar;
use App\Models\{User,DomainRegistrar,EmailDomain,PhoneNumber};
use App\Services\Backups\{PersonalBackup,BackupRestore};
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB,Http};
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class ReciprocalRelationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key'=>'base64:'.base64_encode(str_repeat('r',32))]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Http::preventStrayRequests();
    }

    public function test_local_vk_phone_link_is_editable_and_independent_of_remote_state(): void
    {
        $owner=User::factory()->create();
        $phone=$owner->phoneNumbers()->create(['number'=>'+79000000011','type'=>'virtual']);
        $account=$owner->vkAccounts()->create(['vkid'=>'123','login'=>'old-login','mobile'=>false,'token'=>'example']);
        $this->actingAs($owner);
        Livewire::test(EditVkAccount::class,['record'=>$account->getRouteKey()])
            ->fillForm(['phone_number_id'=>$phone->id])->call('save')->assertHasNoFormErrors();
        $account->refresh();
        $this->assertSame($phone->id,$account->phone_number_id);
        $this->assertSame('old-login',$account->login);
        $this->assertFalse($account->mobile);
        $this->assertSame($account->id,$phone->vkAccounts()->sole()->id);
        $this->assertSame($phone->id,$account->phoneNumber->id);

        $archived=$owner->vkAccounts()->create(['vkid'=>'456','phone_number_id'=>$phone->id,'token'=>'']);
        $archived->delete();
        Livewire::test(LinkedVkAccounts::class,['ownerRecord'=>$phone,'pageClass'=>EditPhoneNumber::class])
            ->assertCanSeeTableRecords([$account,$archived])->assertSee(VkAccountResource::getUrl('edit',['record'=>$account]));
        $phone->delete();
        $this->assertNull($account->fresh()->phone_number_id);
        $this->assertNull($archived->fresh()->phone_number_id);
        Http::assertNothingSent();
    }

    public function test_other_owners_and_adapters_cannot_be_linked_even_by_super_admin(): void
    {
        $owner=User::factory()->create();$owner->forceFill(['is_super_admin'=>true])->save();
        $other=User::factory()->create();
        $foreign=$other->phoneNumbers()->create(['number'=>'+79000000012']);
        $own=$owner->phoneNumbers()->create(['number'=>'+79000000013']);
        $adapter=$owner->phoneNumbers()->create(['type'=>'adapter','description'=>'Adapter']);
        $account=$owner->vkAccounts()->create(['vkid'=>'1','token'=>'']);
        $this->actingAs($owner);
        foreach ([$foreign,$adapter] as $invalid) {
            try { $account->update(['phone_number_id'=>$invalid->id]); $this->fail('Invalid phone attached'); }
            catch (ValidationException $e) { $this->assertArrayHasKey('phone_number_id',$e->errors()); }
            $account->refresh();
            Livewire::test(EditVkAccount::class,['record'=>$account->getRouteKey()])
                ->fillForm(['phone_number_id'=>$invalid->id])->call('save')->assertHasFormErrors(['phone_number_id']);
        }
        $account->update(['phone_number_id'=>$own->id]);
        // A pre-existing inconsistent database relation must not reveal foreign records.
        $alien=$other->vkAccounts()->create(['vkid'=>'2','token'=>'']);
        DB::table('vk_accounts')->where('id',$alien->id)->update(['phone_number_id'=>$own->id]);
        Livewire::test(LinkedVkAccounts::class,['ownerRecord'=>$own,'pageClass'=>EditPhoneNumber::class])
            ->assertCanSeeTableRecords([$account])->assertCanNotSeeTableRecords([$alien]);
        $this->assertFalse(PhoneNumberResource::getEloquentQuery()->whereKey($foreign->id)->exists());
    }

    public function test_backup_v12_remaps_phone_links_and_v11_has_no_link(): void
    {
        $owner=User::factory()->create();
        $phone=$owner->phoneNumbers()->create(['number'=>'+79000000014']);
        $owner->vkAccounts()->create(['vkid'=>'123','phone_number_id'=>$phone->id,'token'=>'']);
        $snapshot=app(PersonalBackup::class)->snapshot($owner,false);
        $this->assertSame(16,$snapshot['version']);
        $this->assertSame($phone->id,$snapshot['tables']['vk_accounts'][0]['phone_number_id']);
        $copy=User::factory()->create();app(BackupRestore::class)->restore($copy,$snapshot,false);
        $restored=$copy->vkAccounts()->sole();
        $this->assertNotSame($phone->id,$restored->phone_number_id);
        $this->assertSame($copy->phoneNumbers()->sole()->id,$restored->phone_number_id);
        $snapshot['version']=11; $snapshot=$this->withoutTelegramAndHestia($snapshot); foreach (\App\Services\Backups\BackupSchema::OK_TABLES as $table) unset($snapshot['tables'][$table]);unset($snapshot['tables']['vk_accounts'][0]['phone_number_id']);
        $legacy=User::factory()->create();app(BackupRestore::class)->restore($legacy,$snapshot,false);
        $this->assertNull($legacy->vkAccounts()->sole()->phone_number_id);
    }

    public function test_existing_relationships_are_visible_in_reverse_and_shared_cards_are_owner_scoped(): void
    {
        $owner=User::factory()->create();$other=User::factory()->create();
        $registrar=DomainRegistrar::firstOrCreate(['name'=>'Link registrar']);
        $domain=$owner->domains()->create(['name'=>'owned.example','domain_registrar_id'=>$registrar->id]);
        $alien=$other->domains()->create(['name'=>'alien.example','domain_registrar_id'=>$registrar->id]);
        $mailDomain=new EmailDomain(['name'=>'example.test','webmail_host'=>'mail.example.test']);$mailDomain->user_id=$owner->id;$mailDomain->save();
        $mail=$owner->emailAccounts()->create(['login'=>'a@example.test','email_domain_id'=>$mailDomain->id,'password'=>'synthetic-mail-password']);
        $hoster=$owner->vpsHosters()->create(['name'=>'Test host','email_account_id'=>$mail->id]);
        $site=$owner->websites()->create(['name'=>'Site','url'=>'https://owned.example']);
        $siteAccount=$site->accounts()->make(['login'=>'login','email_account_id'=>$mail->id]);$siteAccount->user_id=$owner->id;$siteAccount->save();
        $this->actingAs($owner);
        $this->get(DomainRegistrarResource::getUrl('view',['record'=>$registrar]))->assertOk();
        $this->get(EmailDomainResource::getUrl('view',['record'=>$mailDomain]))->assertOk();
        Livewire::test(LinkedDomains::class,['ownerRecord'=>$registrar,'pageClass'=>ViewDomainRegistrar::class])
            ->assertCanSeeTableRecords([$domain])->assertCanNotSeeTableRecords([$alien]);
        Livewire::test(LinkedMailboxes::class,['ownerRecord'=>$mailDomain,'pageClass'=>ViewEmailDomain::class])
            ->assertCanSeeTableRecords([$mail])->assertDontSee('synthetic-mail-password');
        Livewire::test(LinkedHostingAccounts::class,['ownerRecord'=>$mail,'pageClass'=>EditEmailAccount::class])->assertCanSeeTableRecords([$hoster]);
        Livewire::test(LinkedWebsiteAccounts::class,['ownerRecord'=>$mail,'pageClass'=>EditEmailAccount::class])->assertCanSeeTableRecords([$siteAccount]);
        $this->assertContains(LinkedSimCards::class,PersonResource::getRelations());
        $this->assertContains(LinkedProfiles::class,PhoneNumberResource::getRelations());
        $this->assertContains(LinkedRegistrarAccounts::class,DomainRegistrarResource::getRelations());
        $this->assertContains(LinkedDomains::class,RegistrarAccountResource::getRelations());
        $this->assertContains(LinkedVkTokens::class,VkApplicationResource::getRelations());
        $this->assertNotEmpty(CmsPlatformResource::getRelations());
    }
}
