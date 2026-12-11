<?php

namespace App\Services\Registrars;

final readonly class DomainSnapshot
{
    public function __construct(public string $name, public array $attributes) {}
}
