<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Browser\ChromeExtension;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use ZipArchive;

class ChromeExtensionDownloadTest extends TestCase
{
    use RefreshDatabase;

    public function test_download_requires_session_and_rejects_stale_version(): void
    {
        $extension=app(ChromeExtension::class);
        $version=$extension->version();
        $this->assertNotNull($version);
        $this->get(route('chrome-extension.download',['version'=>$version]))->assertRedirect();
        $this->actingAs(User::factory()->create())
            ->get(route('chrome-extension.download',['version'=>'0.0.0']))->assertNotFound();
    }

    public function test_current_version_download_contains_only_extension_files_and_matches_sidebar(): void
    {
        if (!class_exists(ZipArchive::class)) $this->markTestSkipped('PHP ZIP is required.');
        $this->actingAs(User::factory()->create());
        $extension=app(ChromeExtension::class);
        $version=$extension->version();
        $this->assertNotNull($version);
        $url=route('chrome-extension.download',['version'=>$version]);
        $this->assertStringContainsString($url,view('filament.chrome-extension-link')->render());
        $this->assertStringContainsString('v'.$version,view('filament.chrome-extension-link')->render());

        $response=$this->get($url)->assertOk()->assertDownload($extension->filename($version));
        $path=$response->baseResponse->getFile()->getPathname();
        $zip=new ZipArchive;
        try {
            $this->assertTrue($zip->open($path));
            $all=[];
            for ($i=0;$i<$zip->numFiles;$i++) {
                $name=$zip->getNameIndex($i);
                $this->assertStringStartsWith('personal_panel/',$name);
                $relative=substr($name,strlen('personal_panel/'));
                $all[]=$relative;
                $this->assertStringNotContainsString('..',$relative);
                $this->assertSame(file_get_contents(base_path('extensions/chrome/'.$relative)),$zip->getFromIndex($i));
            }
            $source=collect(\Illuminate\Support\Facades\File::allFiles(base_path('extensions/chrome')))
                ->map(fn ($file)=>$file->getRelativePathname())->all();
            $this->assertEqualsCanonicalizing($source,$all);
            $this->assertSame($version,json_decode($zip->getFromName('personal_panel/manifest.json'),true)['version']);
        } finally {
            $zip->close();
            @unlink($path);
        }
    }
}
