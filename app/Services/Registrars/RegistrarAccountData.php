<?php

namespace App\Services\Registrars;

use App\Models\DomainRegistrar;
use App\Models\RegistrarAccount;
use Illuminate\Validation\ValidationException;

final class RegistrarAccountData
{
    // Whitelist form fields; never accept owner, class name, URL or unrecognised credentials from Livewire.
    public static function prepare(#[\SensitiveParameter] array $data, ?RegistrarAccount $record = null): array
    {
        $registrar = $record?->registrar ?? DomainRegistrar::query()->find(is_scalar($data['domain_registrar_id'] ?? null) ? $data['domain_registrar_id'] : null);
        if ($registrar === null || ! array_key_exists($registrar->api_driver ?? '', RegistrarDrivers::options())) {
            throw ValidationException::withMessages(['data.domain_registrar_id' => 'Выберите регистратора с поддержкой API.']);
        }
        $previous = $record?->credentials ?? [];
        $credentials = [];
        foreach (RegistrarDrivers::get($registrar->api_driver)->credentialFields() as $key => $field) {
            $value = $data['credential_'.$registrar->api_driver.'_'.$key] ?? null;
            if ($record !== null && (! $field['secret'] || $value === null || $value === '')) {
                $value = $previous[$key] ?? null;
            }
            if (! is_string($value) || trim($value) === '' || strlen($value) > 1024) {
                throw ValidationException::withMessages(['data.credential_'.$registrar->api_driver.'_'.$key => 'Заполните корректное значение.']);
            }
            $credentials[$key] = $value;
        }
        $label = $data['label'] ?? '';
        if (! is_string($label) || trim($label) === '' || mb_strlen($label) > 255) {
            throw ValidationException::withMessages(['data.label' => 'Укажите название подключения.']);
        }
        return ['label' => $label, 'domain_registrar_id' => $registrar->id, 'credentials' => $credentials];
    }
}
