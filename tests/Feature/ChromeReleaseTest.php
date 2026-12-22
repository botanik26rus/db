<?php

namespace Tests\Feature;

use App\Services\Browser\ChromeExtension;
use App\Services\Browser\ChromeRelease;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ChromeReleaseTest extends TestCase
{
    public function test_publish_and_public_distribution(): void
    {
        if (!class_exists(\ZipArchive::class)) $this->markTestSkipped('ZIP required');
        $original = $this->app->storagePath();
        $tmp = sys_get_temp_dir().'/chrome-test-'.bin2hex(random_bytes(8));
        $this->app->useStoragePath($tmp);
        try {
            $service = app(ChromeRelease::class);
            $this->get('/chrome-updates/update.xml')->assertNotFound();
            $data = $service->publish(app(ChromeExtension::class), 'https://panel.example.test');
            $this->assertMatchesRegularExpression('/^[a-p]{32}$/', $data['id']);
            $this->assertSame($data, $service->current());
            $this->get('/chrome-updates/update.xml')->assertOk()->assertSee($data['id']);
            $this->get('/chrome-updates/'.$data['version'].'.crx')->assertOk();
            $crx = file_get_contents($service->package($data['version']));
            $this->assertSame('Cr24'.pack('V', 3), substr($crx, 0, 8));
            $size = unpack('V', substr($crx, 8, 4))[1];
            $this->assertSame("PK\x03\x04", substr($crx, 12+$size, 4));
            $this->assertSame(0600, fileperms($service->directory().'/signing.pem') & 0777);
            $this->expectException(\RuntimeException::class);
            $service->publish(app(ChromeExtension::class), 'https://panel.example.test');
        } finally {
            $this->app->useStoragePath($original);
            File::deleteDirectory($tmp);
        }
    }
}
