<?php

namespace App\Services\Browser;

use RuntimeException;
use ZipArchive;

/** Package the exact installed release; never include instance configuration or user data. */
final class ChromeExtension
{
    // Explicit allowlist of distributable files; update when adding extension assets.
    private const FILES = [
        'manifest.json', 'README.md', 'api.js', 'background.js', 'form.js', 'inline.js',
        'options.html', 'options.js', 'picker.css', 'picker.js', 'popup.html', 'popup.js',
        'style.css', 'icons/16.png', 'icons/32.png', 'icons/48.png', 'icons/128.png',
    ];

    public function version(): ?string
    {
        $path = base_path('extensions/chrome/manifest.json');
        if (!is_file($path) || !is_readable($path)) return null;
        $manifest = json_decode((string) file_get_contents($path), true);
        $version = $manifest['version'] ?? null;
        return is_string($version) && preg_match('/^[0-9]+(?:\.[0-9]+){1,3}$/D', $version) ? $version : null;
    }

    public function filename(string $version): string
    {
        return 'personal_panel-'.$version.'.zip';
    }

    public function archive(string $version): string
    {
        if ($this->version() !== $version || !class_exists(ZipArchive::class)) throw new RuntimeException('Chrome extension unavailable.');
        $root = base_path('extensions/chrome');
        $path = tempnam(sys_get_temp_dir(), 'panel-chrome-');
        if ($path === false) throw new RuntimeException('Unable to allocate extension archive.');
        $zip = new ZipArchive;
        $opened = false;
        $success = false;
        try {
            if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) throw new RuntimeException('Unable to open extension archive.');
            $opened = true;
            foreach (self::FILES as $file) {
                $source = $root.'/'.$file;
                // Do not follow symlinks or package arbitrary server files.
                if (!is_file($source) || !is_readable($source) || realpath($source) !== realpath($root).DIRECTORY_SEPARATOR.$file) {
                    throw new RuntimeException('Extension distribution file unavailable.');
                }
                $contents = file_get_contents($source);
                if ($contents === false) throw new RuntimeException('Unable to read extension file.');
                if ($file === 'manifest.json' && (json_decode($contents, true)['version'] ?? null) !== $version) {
                    throw new RuntimeException('Extension changed while being packaged.');
                }
                if (!$zip->addFromString('personal_panel/'.$file, $contents)) throw new RuntimeException('Unable to package extension.');
            }
            $closed = $zip->close();
            $opened = false;
            if (!$closed || $this->version() !== $version) throw new RuntimeException('Unable to finalize extension archive.');
            $success = true;
            return $path;
        } finally {
            if ($opened) $zip->close();
            if (!$success) @unlink($path);
        }
    }
}
