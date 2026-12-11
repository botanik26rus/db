<?php

namespace Tests\Feature;

use App\Models\DomainRegistrar;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DomainInventoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_initial_registrars_and_domain_crud(): void
    {
        $owner = User::factory()->create();
        $registrar = DomainRegistrar::query()->where('name', 'REG.RU')->firstOrFail();
        $this->assertSame(11, DomainRegistrar::count());
        $domain = $owner->domains()->create(['name' => 'EXAMPLE.RU.', 'domain_registrar_id' => $registrar->id]);
        $this->assertSame('example.ru', $domain->name);
        $this->assertTrue($domain->registrar->is($registrar));
        $this->assertTrue($registrar->domains()->firstOrFail()->is($domain));
        $domain->update(['name' => 'another.ru']);
        $this->assertDatabaseHas('domains', ['id' => $domain->id, 'name' => 'another.ru']);
        $domain->delete();
        $this->assertDatabaseMissing('domains', ['id' => $domain->id]);
        $this->assertDatabaseHas('domain_registrars', ['id' => $registrar->id]);
    }

    public function test_idn_and_punycode_cannot_create_duplicate_domains(): void
    {
        $owner = User::factory()->create();
        $registrar = DomainRegistrar::firstOrFail();
        $domain = $owner->domains()->create(['name' => 'пример.рф', 'domain_registrar_id' => $registrar->id]);
        $this->assertSame('xn--e1afmkfd.xn--p1ai', $domain->name);
        $this->expectException(QueryException::class);
        $owner->domains()->create(['name' => 'xn--e1afmkfd.xn--p1ai', 'domain_registrar_id' => $registrar->id]);
    }

    public function test_referenced_registrar_cannot_be_deleted(): void
    {
        $owner = User::factory()->create();
        $registrar = DomainRegistrar::firstOrFail();
        $owner->domains()->create(['name' => 'example.org', 'domain_registrar_id' => $registrar->id]);
        $this->expectException(QueryException::class);
        $registrar->delete();
    }
}
