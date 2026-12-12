<?php

namespace App\Services\Backups;

use RuntimeException;
use ZipArchive;

final class BackupArchive
{
    public static function temp(): string
    {
        $directory = storage_path('app/private/personal-backup-tmp');
        if (! is_dir($directory) && ! mkdir($directory, 0700, true) && ! is_dir($directory)) throw new RuntimeException('Cannot create temporary directory');
        $path = tempnam($directory, 'backup-');
        if ($path === false || dirname($path) !== $directory || ! chmod($path, 0600)) {
            if (is_string($path)) @unlink($path);
            throw new RuntimeException('Cannot create temporary file');
        }
        return $path;
    }

    public function write(#[\SensitiveParameter] array $data, #[\SensitiveParameter] string $json, string $path, #[\SensitiveParameter] string $password): void
    {
        $this->checkSupport($password !== '');
        $xlsx = self::temp();
        try {
            app(BackupWorkbook::class)->write($data, $xlsx);
            $zip = new ZipArchive;
            if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) throw new RuntimeException('Cannot open archive');
            try {
                $this->add($zip, 'data.json', $json, $password);
                $content = file_get_contents($xlsx);
                if ($content === false) throw new RuntimeException('Cannot read workbook');
                $this->add($zip, 'data.xlsx', $content, $password);
                unset($content);
                $notice = $password !== '' ? 'AES-256 encrypted. Keep the password separately.' : 'NOT ENCRYPTED. '.($data['secrets'] ? 'Contains readable passwords and tokens. Restrict access immediately.' : 'No passwords or tokens included.');
                $this->add($zip, 'README.txt', "Personal data backup v{$data['version']}\nOpen data.xlsx for viewing. Restore this ZIP through the application.\nAll contents are confidential. ".$notice."\n", $password);
                foreach ($data['attachments'] as $a) {
                    $this->add($zip, 'files/'.$a['name'], base64_decode($a['base64'], true), $password);
                }
            } finally {
                if (! $zip->close()) throw new RuntimeException('Cannot finalize archive');
            }
            // Verify every entry against the requested mode; never fall back to plaintext.
            if ($zip->open($path, ZipArchive::RDONLY) !== true) throw new RuntimeException('Cannot verify archive');
            try {
                for ($i=0; $i<$zip->numFiles; $i++) {
                    if (($zip->statIndex($i)['encryption_method'] ?? null) !== ($password !== '' ? ZipArchive::EM_AES_256 : ZipArchive::EM_NONE)) throw new RuntimeException('Archive encryption verification failed');
                }
            } finally { $zip->close(); }
        } finally {
            @unlink($xlsx);
        }
    }

    private function add(ZipArchive $zip, string $name, #[\SensitiveParameter] string $bytes, #[\SensitiveParameter] string $password): void
    {
        if (! $zip->addFromString($name, $bytes)) throw new RuntimeException('Cannot write archive');
        if ($password !== '' && ! $zip->setEncryptionName($name, ZipArchive::EM_AES_256, $password)) throw new RuntimeException('Archive encryption failed');
    }

    public function read(string $path, #[\SensitiveParameter] string $password, ?bool &$encrypted = null): array
    {
        $encrypted = false;
        $this->checkSupport(false);
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) throw new RuntimeException('Invalid archive');
        try {
            $stat = $zip->statName('data.json');
            if (! $stat || $stat['size'] > PersonalBackup::MAX_BYTES) throw new RuntimeException('Invalid archive');
            $method = $stat['encryption_method'] ?? null;
            if ($method === ZipArchive::EM_AES_256) {
                $this->checkSupport(true);
                if ($password === '') throw new RuntimeException('Archive password required');
                if (! $zip->setPassword($password)) throw new RuntimeException('Incorrect archive password');
                $encrypted = true;
            } elseif ($method !== ZipArchive::EM_NONE) {
                throw new RuntimeException('Invalid encrypted archive');
            }
            // Do not extract arbitrary ZIP entries or trust archive paths.
            $json = $zip->getFromName('data.json', PersonalBackup::MAX_BYTES + 1);
            if ($json === false || strlen($json) !== $stat['size']) throw new RuntimeException('Incorrect archive password');
            return $this->decode($json);
        } finally { $zip->close(); }
    }

    public function decode(#[\SensitiveParameter] string $json): array
    {
        if (strlen($json) > PersonalBackup::MAX_BYTES) throw new RuntimeException('Backup too large');
        $data = json_decode($json, true, 64, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        if (! is_array($data)) throw new RuntimeException('Invalid backup format');
        return $data;
    }

    private function checkSupport(bool $aes): void
    {
        if (! class_exists(ZipArchive::class)) throw new RuntimeException('ZIP extension unavailable');
        if ($aes && (! ZipArchive::isEncryptionMethodSupported(ZipArchive::EM_AES_256, true) || ! ZipArchive::isEncryptionMethodSupported(ZipArchive::EM_AES_256, false))) throw new RuntimeException('AES ZIP support unavailable');
    }
}
