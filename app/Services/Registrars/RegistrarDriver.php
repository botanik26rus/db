<?php

namespace App\Services\Registrars;

interface RegistrarDriver
{
    public function endpoint(): string;

    /** @return array<string, array{label: string, secret: bool}> */
    public function credentialFields(): array;

    public function test(#[\SensitiveParameter] array $credentials): void;

    /** @return list<DomainSnapshot|null> Null represents a malformed/error item. */
    public function domains(#[\SensitiveParameter] array $credentials): array;

    public function domain(#[\SensitiveParameter] array $credentials, string $name, ?string $externalId): DomainSnapshot;
}
