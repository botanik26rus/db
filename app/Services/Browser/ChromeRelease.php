<?php

namespace App\Services\Browser;

use RuntimeException;
use ZipArchive;

/** CRX3 RSA proof, with a persistent installation-specific signing key. */
final class ChromeRelease
{
    public function directory(): string { return storage_path('app/private/chrome-release'); }

    private static function field(int $number, string $value): string
    {
        $length = strlen($value); $encoded = '';
        while ($length >= 128) { $encoded .= chr(($length & 127) | 128); $length >>= 7; }
        return chr(($number << 3) | 2).$encoded.chr($length).$value;
    }

    public function current(): ?array
    {
        $path = $this->directory().'/release.json';
        if (!is_file($path)) return null;
        $data = json_decode((string) file_get_contents($path), true);
        if (!is_array($data) || !preg_match('/^[a-p]{32}$/D', $data['id'] ?? '') || !preg_match('/^[0-9]+(?:\.[0-9]+){1,3}$/D', $data['version'] ?? '') || !is_file($this->package($data['version']))) return null;
        return $data;
    }

    public function package(string $version): string { return $this->directory().'/'.$version.'.crx'; }

    public function publish(ChromeExtension $extension, string $url): array
    {
        if (!preg_match('~^https://[a-zA-Z0-9.-]+(?::[0-9]+)?(?:/[a-zA-Z0-9/_-]*)?$~D', $url)) throw new RuntimeException('Укажите HTTPS URL проекта.');
        $url = rtrim($url, '/');
        $dir = $this->directory();
        if (!is_dir($dir) && !mkdir($dir, 0700, true)) throw new RuntimeException('Не удалось создать каталог релизов.');
        $lock = fopen($dir.'/publish.lock', 'c');
        if (!$lock || !flock($lock, LOCK_EX)) throw new RuntimeException('Не удалось заблокировать сборку.');
        $source = $target = null;
        try {
            $version = $extension->version() ?? throw new RuntimeException('Нет версии расширения.');
            $previous = $this->current();
            if ($previous && $previous['url'] !== $url) throw new RuntimeException('Адрес сервера обновлений изменился. Требуется план переноса клиентов.');
            if ($previous && version_compare($version, $previous['version'], '<=')) throw new RuntimeException('Для нового релиза увеличьте версию manifest.json.');
            $keyPath = $dir.'/signing.pem';
            if (!is_file($keyPath)) {
                if ($previous || is_file($dir.'/release.json') || glob($dir.'/*.crx')) throw new RuntimeException('Восстановите прежний ключ подписи.');
                $key = openssl_pkey_new(['private_key_type'=>OPENSSL_KEYTYPE_RSA, 'private_key_bits'=>2048]);
                if (!$key || !openssl_pkey_export($key, $pem)) throw new RuntimeException('Не удалось создать ключ.');
                $old = umask(0077);
                try { $this->atomic($keyPath, $pem); } finally { umask($old); }
            }
            $key = openssl_pkey_get_private((string) file_get_contents($keyPath));
            if (!$key) throw new RuntimeException('Некорректный ключ подписи.');
            $details = openssl_pkey_get_details($key);
            $public = base64_decode(preg_replace('/-----[^-]+-----|\s+/', '', $details['key']), true);
            if (!$public) throw new RuntimeException('Некорректный публичный ключ.');
            $rawId = substr(hash('sha256', $public, true), 0, 16);
            $id = strtr(bin2hex($rawId), '0123456789abcdef', 'abcdefghijklmnop');
            if ($previous && $previous['id'] !== $id) throw new RuntimeException('Ключ подписи изменился.');
            $source = $extension->archive($version);
            $target = tempnam($dir, 'zip-');
            $in = new ZipArchive; $out = new ZipArchive;
            if ($in->open($source) !== true || $out->open($target, ZipArchive::OVERWRITE) !== true) throw new RuntimeException('Ошибка ZIP.');
            for ($i=0; $i<$in->numFiles; $i++) {
                $name = substr($in->getNameIndex($i), strlen('personal_panel/'));
                $content = $in->getFromIndex($i);
                if ($name === 'manifest.json') {
                    $manifest = json_decode($content, true, flags: JSON_THROW_ON_ERROR);
                    $manifest['update_url'] = $url.'/chrome-updates/update.xml';
                    $content = json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
                }
                if (!$out->addFromString($name, $content)) throw new RuntimeException('Ошибка упаковки.');
            }
            $in->close();
            if (!$out->close()) throw new RuntimeException('Ошибка ZIP.');
            $zip = file_get_contents($target);
            $signed = self::field(1, $rawId);
            if (!openssl_sign("CRX3 SignedData\0".pack('V', strlen($signed)).$signed.$zip, $signature, $key, OPENSSL_ALGO_SHA256)) throw new RuntimeException('Ошибка подписи.');
            $proof = self::field(1, $public).self::field(2, $signature);
            $header = self::field(2, $proof)."\x82\xf1\x04".chr(strlen($signed)).$signed; // field 10000, length-delimited
            $this->atomic($this->package($version), 'Cr24'.pack('VV', 3, strlen($header)).$header.$zip);
            $data = ['id'=>$id, 'version'=>$version, 'url'=>$url];
            $this->atomic($dir.'/release.json', json_encode($data, JSON_THROW_ON_ERROR));
            return $data;
        } finally {
            if ($source) @unlink($source);
            if ($target) @unlink($target);
            flock($lock, LOCK_UN); fclose($lock);
        }
    }

    private function atomic(string $path, string $contents): void
    {
        $tmp = tempnam(dirname($path), 'release-');
        if ($tmp === false) throw new RuntimeException('Ошибка временного файла.');
        try {
            if (file_put_contents($tmp, $contents) !== strlen($contents) || !chmod($tmp, 0600) || !rename($tmp, $path)) throw new RuntimeException('Ошибка записи релиза.');
        } finally { if (is_file($tmp)) @unlink($tmp); }
    }
}
