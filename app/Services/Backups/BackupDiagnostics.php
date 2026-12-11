<?php

namespace App\Services\Backups;

use App\Models\User;
use Illuminate\Support\Facades\Log;
use Throwable;
use ZipArchive;

final class BackupDiagnostics
{
    public static function failure(string $operation, string $stage, mixed $format, User $user, Throwable $error): string
    {
        $id = bin2hex(random_bytes(6));
        $context = [
            'diagnostic_id' => $id,
            'operation' => $operation,
            'stage' => $stage,
            'format' => in_array($format, ['xlsx', 'json', 'zip'], true) ? $format : null,
            'user_id' => $user->getKey(),
            'exception' => get_class($error),
            'reason' => self::reason($error),
            'code' => preg_match('/^[A-Za-z0-9]{1,10}$/D', (string) $error->getCode()) ? $error->getCode() : null,
            'php' => PHP_VERSION,
            'sapi' => PHP_SAPI,
            'zip' => class_exists(ZipArchive::class),
            'mbstring' => extension_loaded('mbstring'),
        ];
        // Only fixed application code locations; no stack arguments, SQL, paths to user files,
        // request body, exception message, or decrypted values.
        $frames = [['file' => $error->getFile(), 'line' => $error->getLine()], ...$error->getTrace()];
        foreach ($frames as $frame) {
            $file = $frame['file'] ?? '';
            $prefix = app_path().DIRECTORY_SEPARATOR;
            if (str_starts_with($file, $prefix)) {
                $relative = substr($file, strlen($prefix));
                if (str_starts_with($relative, 'Services/Backups/') || $relative === 'Http/Controllers/PersonalBackupController.php') {
                    $context['location'] = $relative.':'.($frame['line'] ?? 0);
                    break;
                }
            }
        }
        try {
            Log::channel('personal_backup')->warning('Personal backup failed', $context);
        } catch (Throwable) {
            // Logging must not mask the original failure. The fallback contains the same safe metadata.
            error_log('Personal backup failed '.json_encode($context, JSON_INVALID_UTF8_SUBSTITUTE));
        }
        return $id;
    }

    private static function reason(Throwable $error): string
    {
        $message = $error->getMessage();
        if ($error instanceof \Illuminate\Contracts\Encryption\DecryptException) return 'decrypt_failed';
        if ($error instanceof \Illuminate\Database\QueryException) return 'database_query_failed';
        if ($error instanceof \JsonException) return 'json_error';
        if ($error instanceof \RuntimeException) {
            foreach (array_keys(BackupSchema::MODULES) as $table) {
                if ($message === 'Backup schema mismatch: '.$table) return 'schema_mismatch:'.$table;
            }
            if (str_starts_with($message, 'Unregistered personal backup module:')) {
                // Identifier comes from database metadata, never a row value. Reject unusual names.
                $table = substr($message, strlen('Unregistered personal backup module: '));
                return preg_match('/^[a-zA-Z_][a-zA-Z0-9_]{0,62}$/D', $table) ? 'unregistered_table:'.$table : 'unregistered_table';
            }
            return match ($message) {
                'ZIP extension unavailable' => 'zip_missing',
                'AES ZIP support unavailable' => 'zip_aes_missing',
                'Cannot create temporary directory' => 'temp_directory_failed',
                'Cannot create temporary file' => 'temp_file_failed',
                'Cannot create workbook' => 'workbook_open_failed',
                'Cannot write workbook' => 'workbook_write_failed',
                'Cannot finalize workbook' => 'workbook_close_failed',
                'Cannot open archive' => 'archive_open_failed',
                'Cannot finalize archive' => 'archive_close_failed',
                'Cannot write archive' => 'archive_write_failed',
                'Archive password required' => 'archive_password_required',
                'Cannot read workbook' => 'workbook_read_failed',
                'Cannot verify archive' => 'archive_verify_failed',
                'Archive encryption failed' => 'archive_encryption_failed',
                'Archive encryption verification failed' => 'archive_encryption_verify_failed',
                'Invalid backup relation' => 'invalid_relation',
                'Inconsistent registrar relation' => 'inconsistent_registrar_relation',
                'Duplicate backup ID' => 'duplicate_id',
                'Backup too large' => 'backup_too_large',
                'Attachments too large' => 'attachments_too_large',
                'Avatar too large' => 'avatar_too_large',
                'Excel capacity exceeded' => 'excel_capacity',
                'Incorrect archive password' => 'incorrect_archive_password',
                'Invalid archive', 'Invalid encrypted archive' => 'invalid_archive',
                'Cannot write avatar' => 'avatar_write_failed',
                'Missing shared registrar' => 'missing_shared_registrar',
                'Registrar driver conflict' => 'registrar_driver_conflict',
                default => 'runtime_error',
            };
        }
        return 'unexpected_error';
    }
}
