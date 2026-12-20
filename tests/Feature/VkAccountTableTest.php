<?php

namespace Tests\Feature;

use App\Filament\Resources\VkAccountResource\Pages\ListVkAccounts;
use App\Models\User;
use App\Models\VkAccount;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class VkAccountTableTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('v', 32))]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Http::preventStrayRequests();
    }

    public function test_search_sort_and_filter_vk_accounts_without_leaking_other_owners(): void
    {
        $owner = User::factory()->create(['is_super_admin' => true]);
        $other = User::factory()->create();
        $this->actingAs($owner);
        $first = $owner->vkAccounts()->create([
            'vkid' => '12345', 'username' => 'Search Alice', 'email' => 'alice@example.test',
            'login' => '+79001112233', 'vk_screen_name' => 'alice_vk', 'token' => 'synthetic-first-secret',
            'token_status' => 'valid', 'mobile' => true,
        ]);
        $second = $owner->vkAccounts()->create([
            'vkid' => '56789', 'username' => 'Bob', 'token' => 'synthetic-second-secret', 'token_status' => 'invalid',
        ]);
        $unchecked = $owner->vkAccounts()->create(['vkid' => '24680', 'token' => 'synthetic-unchecked-secret']);
        $foreign = $other->vkAccounts()->create([
            'vkid' => '12345', 'username' => 'Search Alice', 'email' => 'alice@example.test',
            'login' => '+79001112233', 'vk_screen_name' => 'alice_vk', 'token' => 'synthetic-foreign-secret', 'token_status' => 'valid',
        ]);

        $page = Livewire::test(ListVkAccounts::class)
            ->assertCanSeeTableRecords([$first, $second, $unchecked])
            ->assertCanNotSeeTableRecords([$foreign])
            ->assertTableColumnVisible('email')->assertTableColumnVisible('login')
            ->assertSeeHtml('href="https://vk.com/id12345"')->assertSeeHtml('target="_blank"')
            ->assertDontSee('synthetic-first-secret');
        foreach (['12345', 'Search Alice', 'alice@example.test', '1112233', 'alice_vk'] as $term) {
            $page->searchTable($term)->assertCanSeeTableRecords([$first])
                ->assertCanNotSeeTableRecords([$second, $unchecked, $foreign]);
        }
        $page->searchTable('synthetic-first-secret')->assertCanNotSeeTableRecords([$first]);
        $page->searchTable('')->filterTable('token_status', 'valid')->assertCanSeeTableRecords([$first])
            ->assertCanNotSeeTableRecords([$second, $unchecked, $foreign]);
        $page->filterTable('token_status', 'unchecked')->assertCanSeeTableRecords([$unchecked])
            ->assertCanNotSeeTableRecords([$first, $second, $foreign]);
        $page->filterTable('token_status', null)->sortTable('token_status', 'asc')
            ->assertCanSeeTableRecords([$second, $first], inOrder: true)
            ->sortTable('token_status', 'desc')->assertCanSeeTableRecords([$first, $second], inOrder: true);
        $page->sortTable('mobile', 'desc')->assertCanSeeTableRecords([$first, $second], inOrder: true);
    }

    public function test_profile_links_use_only_vk_numeric_or_short_addresses(): void
    {
        foreach (['123'=>'https://vk.com/id123','id123'=>'https://vk.com/id123','nickname.example'=>'https://vk.com/nickname.example','https://foreign.test/profile'=>null,'../anything'=>null,'//foreign.test'=>null,'javascript:alert(1)'=>null] as $id=>$expected) {
            $record=new VkAccount(['vkid'=>(string)$id]);
            $this->assertSame($expected,$record->profileUrl());
        }
    }

    public function test_row_action_checks_only_the_selected_owned_token(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $this->actingAs($owner);
        $account = $owner->vkAccounts()->create(['vkid' => '123', 'token' => 'synthetic-token']);
        $untouched = $owner->vkAccounts()->create(['vkid' => '456', 'token' => 'synthetic-other']);
        $foreign = $other->vkAccounts()->create(['vkid' => '789', 'token' => 'synthetic-foreign']);
        $deleted = $owner->vkAccounts()->create(['vkid' => '987', 'token' => 'synthetic-deleted']);
        $deleted->delete();
        Http::fake(['https://api.vk.com/method/users.get' => Http::response(['response' => [['id' => 123]]])]);

        Livewire::test(ListVkAccounts::class)
            ->callAction(TestAction::make('checkToken')->table($account))->assertHasNoActionErrors()
            ->assertTableColumnStateSet('token_status', 'valid', $account);
        $this->assertSame('valid', $account->fresh()->token_status);
        $this->assertTrue($account->fresh()->check_token);
        $this->assertNotNull($account->fresh()->token_checked_at);
        $this->assertNull($untouched->fresh()->token_status);
        $this->assertNull($foreign->fresh()->token_status);
        $this->assertNull($deleted->fresh()->token_status);
        Http::assertSentCount(1);
    }
}
