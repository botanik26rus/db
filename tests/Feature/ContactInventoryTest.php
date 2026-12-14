<?php

namespace Tests\Feature;

use App\Filament\Resources\EmailAccountResource;
use App\Filament\Resources\EmailAccountResource\Pages\CreateEmailAccount;
use App\Filament\Resources\EmailAccountResource\Pages\EditEmailAccount;
use App\Filament\Resources\EmailAccountResource\Pages\ListEmailAccounts;
use App\Filament\Resources\PhoneNumberResource;
use App\Filament\Resources\PhoneNumberResource\Pages\CreatePhoneNumber;
use App\Filament\Resources\PhoneNumberResource\Pages\ListPhoneNumbers;
use App\Models\EmailAccount;
use App\Models\PhoneNumber;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Tests\TestCase;

class ContactInventoryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:' . base64_encode(str_repeat('x', 32))]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_email_password_is_encrypted_and_only_revealed_explicitly(): void
    {
        $owner = User::factory()->create();
        $this->actingAs($owner);
        $secret = 'synthetic-only-secret-2967';
        $domain = new \App\Models\EmailDomain(['name'=>'example.test','webmail_host'=>'mail.example.test']); $domain->user_id=$owner->id; $domain->save();
        Livewire::test(CreateEmailAccount::class)->fillForm([
            'login' => 'own', 'email_domain_id'=>$domain->id, 'password' => $secret,
        ])->call('create')->assertHasNoFormErrors();
        $account = $owner->emailAccounts()->sole();
        $raw = DB::table('email_accounts')->where('id', $account->id)->value('password');
        $this->assertIsString($raw);
        $this->assertNotSame($secret, $raw);
        $this->assertStringNotContainsString($secret, $raw);
        $this->assertSame($secret, $account->password);
        $this->assertArrayNotHasKey('password', $account->toArray());
        $this->assertStringNotContainsString($secret, $account->toJson());
        $other = User::factory()->create()->emailAccounts()->create(['login' => $account->login, 'password' => $secret]);
        $this->assertNotSame($raw, $other->getRawOriginal('password'));

        $this->get(EmailAccountResource::getUrl('index', panel: 'admin'))->assertOk()->assertDontSee($secret);
        $this->get(EmailAccountResource::getUrl('edit', ['record' => $account], panel: 'admin'))->assertOk()->assertDontSee($secret);
        Livewire::test(ListEmailAccounts::class)
            ->assertDontSee($secret)
            ->mountAction(TestAction::make('revealPassword')->table($account))
            ->assertMountedActionModalSee($secret);
        Livewire::test(EditEmailAccount::class, ['record' => $account->getRouteKey()])
            ->assertDontSee($secret)
            ->mountAction('revealPassword')->assertMountedActionModalSee($secret);

        Livewire::test(EditEmailAccount::class, ['record' => $account->getRouteKey()])
            ->fillForm(['login' => 'renamed', 'password' => ''])
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame($secret, $account->fresh()->password);
        $this->assertSame($raw, $account->fresh()->getRawOriginal('password'));
        Livewire::test(EditEmailAccount::class, ['record' => $account->getRouteKey()])
            ->fillForm(['password' => 'new-synthetic-secret-5912'])
            ->call('save')->assertHasNoFormErrors()->assertDontSee('new-synthetic-secret-5912');
        $this->assertSame('new-synthetic-secret-5912', $account->fresh()->password);
        $this->assertNotSame($raw, $account->fresh()->getRawOriginal('password'));
        Livewire::test(CreateEmailAccount::class)->fillForm([
            'login' => 'renamed', 'email_domain_id'=>$domain->id, 'password' => 'synthetic-duplicate',
        ])->call('create')->assertHasFormErrors(['login']);
    }

    public function test_phone_normalization_and_owner_scoped_uniqueness(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $other->phoneNumbers()->create(['number' => '+79001234567']);
        $this->actingAs($owner);
        Livewire::test(CreatePhoneNumber::class)->fillForm([
            'number' => '+7 (900) 123-45-67', 'operator' => 'Test operator',
        ])->call('create')->assertHasNoFormErrors();
        $this->assertDatabaseHas('phone_numbers', [
            'user_id' => $owner->id, 'number' => '+79001234567', 'operator' => 'Test operator',
        ]);
        Livewire::test(CreatePhoneNumber::class)->fillForm(['number' => '+79001234567'])
            ->call('create')->assertHasFormErrors(['number']);
        Livewire::test(CreatePhoneNumber::class)->fillForm(['number' => '123'])
            ->call('create')->assertHasFormErrors(['number']);
        $this->assertSame(1, $owner->phoneNumbers()->count());
    }

    public function test_private_contacts_are_isolated_even_from_super_admin(): void
    {
        $owner = User::factory()->create();
        $admin = User::factory()->create();
        $admin->forceFill(['is_super_admin' => true])->save();
        $foreign = $owner->emailAccounts()->create(['login' => 'foreign@example.test', 'password' => 'foreign-secret-5921']);
        $own = $admin->emailAccounts()->create(['login' => 'admin@example.test', 'password' => 'own-test-secret']);
        $foreignPhone = $owner->phoneNumbers()->create(['number' => '+79000000001']);
        $ownPhone = $admin->phoneNumbers()->create(['number' => '+79000000002']);
        foreach ([$admin, $owner] as $actor) {
            $this->actingAs($actor);
            [$visible, $hidden, $visiblePhone, $hiddenPhone] = $actor->isSuperAdmin()
                ? [$own, $foreign, $ownPhone, $foreignPhone]
                : [$foreign, $own, $foreignPhone, $ownPhone];
            $this->assertSame([$visible->id], EmailAccountResource::getEloquentQuery()->pluck('id')->all());
            $this->assertSame([$visiblePhone->id], PhoneNumberResource::getEloquentQuery()->pluck('id')->all());
            Livewire::test(ListEmailAccounts::class)->assertCanSeeTableRecords([$visible])->assertCanNotSeeTableRecords([$hidden]);
            Livewire::test(ListPhoneNumbers::class)->assertCanSeeTableRecords([$visiblePhone])->assertCanNotSeeTableRecords([$hiddenPhone]);
            foreach ([[$hidden, EmailAccountResource::class], [$hiddenPhone, PhoneNumberResource::class]] as [$record, $resource]) {
                foreach (['view', 'update', 'delete'] as $ability) {
                    $this->assertFalse(Gate::allows($ability, $record));
                }
                $url = $resource::getUrl('edit', ['record' => $record], panel: 'admin');
                $this->assertContains($this->get($url)->getStatusCode(), [403, 404]);
            }
        }
        $this->assertFalse((new EmailAccount)->isFillable('user_id'));
        $this->assertFalse((new PhoneNumber)->isFillable('user_id'));
    }
}
