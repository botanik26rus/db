<?php

namespace App\Services\Registrars;

final class RegistrarDrivers
{
    // Explicit allowlist; never instantiate a class or send secrets to a URL from database input.
    private const DRIVERS = ['regru' => [RegRuDriver::class, 'REG.RU — REG.API 2']];

    public static function options(): array
    {
        return array_map(fn (array $driver) => $driver[1], self::DRIVERS);
    }

    public static function get(?string $key): RegistrarDriver
    {
        if (! isset(self::DRIVERS[$key])) {
            throw new RegistrarApiException('Для этого регистратора не настроен поддерживаемый API.');
        }
        return app(self::DRIVERS[$key][0]);
    }
}
