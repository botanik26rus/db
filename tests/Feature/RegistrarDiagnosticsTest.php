<?php

namespace Tests\Feature;

use App\Services\Registrars\RegistrarApiException;
use App\Services\Registrars\RegRuDriver;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class RegistrarDiagnosticsTest extends TestCase
{
    public function test_remote_errors_and_unexpected_shapes_are_logged_without_secrets(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'registrar-test-');
        $this->assertIsString($path);
        config(['logging.channels.registrar_api' => [
            'driver' => 'single', 'path' => $path, 'level' => 'info',
        ]]);
        Log::forgetChannel('registrar_api');
        Http::preventStrayRequests();
        Http::fake(['https://api.reg.ru/api/regru2/service/get_list' => Http::sequence()
            ->push(['result' => 'error', 'error_code' => 'PASSWORD_AUTH_FAILED', 'error_text' => 'private-login private-password private-domain.ru'])
            ->push(['result' => 'success', 'answer' => ['services' => ['unexpected' => 'private-domain.ru']]])
            ->push(['result' => 'success', 'answer' => ['services' => [['dname' => 'private-domain.ru']]]])
            ->push(['result' => 'error', 'error_code' => 'SECRET_PRIVATE_PASSWORD'])]);
        $driver = new RegRuDriver();
        $credentials = ['username' => 'private-login', 'password' => 'private-password'];
        try {
            for ($i = 0; $i < 2; $i++) {
                try {
                    $driver->domains($credentials);
                    $this->fail('Expected API failure.');
                } catch (RegistrarApiException $e) {
                    $this->assertStringNotContainsString('private-password', $e->getMessage());
                }
            }
            $this->assertSame([null], $driver->domains($credentials));
            try {
                $driver->domains(['username' => 'private-login', 'password' => 'PRIVATE_PASSWORD']);
                $this->fail('Expected API failure.');
            } catch (RegistrarApiException) {
                // The remote error code itself contains the supplied secret.
            }
            $log = file_get_contents($path);
            foreach (['regru.response.failed', 'PASSWORD_AUTH_FAILED', 'regru.response.unexpected_services', 'regru.list.parsed', 'invalid_or_missing_service_id'] as $entry) {
                $this->assertStringContainsString($entry, $log);
            }
            foreach (['private-login', 'private-password', 'private-domain.ru', 'SECRET_PRIVATE_PASSWORD'] as $secret) {
                $this->assertStringNotContainsString($secret, $log);
            }
        } finally {
            Log::forgetChannel('registrar_api');
            unlink($path);
        }
    }
}
