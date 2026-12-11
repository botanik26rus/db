<?php

namespace App\Http\Controllers;

use App\Filament\Pages\PersonalBackups;
use App\Models\User;
use App\Services\Backups\{BackupArchive, BackupDiagnostics, BackupRestore, BackupWorkbook, PersonalBackup};
use Illuminate\Http\Request;
use Illuminate\Database\QueryException;
use Throwable;

final class PersonalBackupController extends Controller
{
    private function owner(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        return $user;
    }

    public function download(Request $request, PersonalBackup $backup, BackupArchive $archive, BackupWorkbook $workbook)
    {
        $user = $this->owner($request);
        $path = null;
        $stage = 'validate';
        $format = null;
        try {
            $format = $request->input('format');
            if (! in_array($format, ['xlsx','json','zip'], true)) return $this->error('Выберите формат экспорта.');
            $password = $format === 'zip' ? ($request->input('archive_password') ?? '') : '';
            if (! is_string($password) || ($password !== '' && (strlen($password) < 12 || strlen($password) > 128 || str_contains($password, "\0")))) return $this->error('Пароль архива: от 12 до 128 байт или оставьте поле пустым.');
            $encrypted = $format === 'zip' && $password !== '';
            $secrets = $format === 'zip' && ($encrypted || $request->input('include_plain_secrets') === 'yes');
            $stage = 'platform';
            if ($format !== 'json' && ! class_exists(\ZipArchive::class)) throw new \RuntimeException('ZIP extension unavailable');
            $stage = 'snapshot';
            $data = $backup->snapshot($user, $secrets);
            $stage = 'json_encode';
            $json = $backup->json($data); // Check capacity even when downloading Excel.
            $name = 'personal-data-'.now()->format('Y-m-d_H-i-s').'.'.$format;
            $headers = ['Cache-Control'=>'private, no-store, max-age=0','Pragma'=>'no-cache','X-Content-Type-Options'=>'nosniff'];
            if ($format === 'json') {
                return response($json, 200, $headers + ['Content-Type'=>'application/json; charset=utf-8','Content-Disposition'=>'attachment; filename="'.$name.'"']);
            }
            $stage = 'temporary_file';
            $path = BackupArchive::temp();
            $stage = $format === 'zip' ? ($encrypted ? 'encrypted_archive' : 'plain_archive') : 'workbook';
            if ($format === 'zip') $archive->write($data, $json, $path, $password);
            else $workbook->write($data, $path);
            $stage = 'download_response';
            clearstatcache(true, $path);
            $response = response()->download($path, $name, $headers + ['Content-Type'=>$format === 'zip' ? 'application/zip' : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])->deleteFileAfterSend(true);
            $path = null;
            return $response;
        } catch (Throwable $e) {
            // Exception messages/SQL bindings can contain decrypted secrets. Never report them.
            return $this->error($this->safeError($e, 'Не удалось создать резервную копию. Проверьте конфигурацию и доступность файлов.').' Код диагностики: '.BackupDiagnostics::failure('export', $stage, $format, $user, $e));
        } finally {
            if ($path !== null) @unlink($path);
        }
    }

    public function restore(Request $request, BackupArchive $archive, BackupRestore $restore)
    {
        $user = $this->owner($request);
        $stage = 'validate';
        $format = null;
        try {
            if ($request->input('confirm_restore') !== 'yes') return $this->error('Подтвердите добавление данных.');
            $file = $request->file('backup_file');
            if (! $file instanceof \Illuminate\Http\UploadedFile || ! $file->isValid() || $file->getSize() > 64*1024*1024) return $this->error('Выберите JSON или ZIP до 64 МБ.');
            $path = $file->getRealPath();
            $stage = 'read_upload';
            $magic = file_get_contents($path, false, null, 0, 4);
            $isZip = $magic === "PK\x03\x04";
            $format = $isZip ? 'zip' : 'json';
            $allowSecrets = false;
            $stage = 'decode';
            if ($isZip) {
                $password = $request->input('archive_password') ?? '';
                if (! is_string($password) || strlen($password) > 128 || str_contains($password, "\0")) return $this->error('Недопустимый пароль архива.');
                $data = $archive->read($path, $password, $encrypted);
                $allowSecrets = $encrypted || $request->input('confirm_plain_secrets') === 'yes';
                if (($data['secrets'] ?? false) === true && ! $allowSecrets) return $this->error('Архив содержит незашифрованные секреты. Подтвердите их восстановление.');
            } else {
                if ($file->getSize() > PersonalBackup::MAX_BYTES) return $this->error('JSON превышает допустимый размер 32 МБ.');
                $data = $archive->decode(file_get_contents($path));
            }
            $stage = 'restore_records';
            $counts = $restore->restore($user, $data, $allowSecrets);
            $message = 'Восстановление завершено. Добавлено записей: '.array_sum($counts).'.';
            if (! $data['secrets']) $message .= ' Секреты не восстановлены. Введите пароли и токены заново; подключения регистраторов без credentials потребуется пересоздать.';
            if (! empty($data['warnings'])) $message .= ' В исходной копии были предупреждения о файлах.';
            return redirect(PersonalBackups::getUrl(panel: 'admin'))->with('backup_success', $message);
        } catch (Throwable $e) {
            return $this->error($this->safeError($e, 'Восстановление отменено: неверный формат, пароль, конфликт данных или ошибка записи. Существующие записи не заменены.').' Код диагностики: '.BackupDiagnostics::failure('restore', $stage, $format, $user, $e));
        }
    }

    private function error(string $message)
    {
        return redirect(PersonalBackups::getUrl(panel: 'admin'))->with('backup_error', $message);
    }

    private function safeError(Throwable $e, string $default): string
    {
        if ($e instanceof QueryException) return 'Ошибка базы данных или дубликат записи. Операция отменена.';
        if ($e instanceof \RuntimeException && str_starts_with($e->getMessage(), 'Backup schema mismatch:')) return 'Схема базы изменилась: обновите обработчики резервного копирования.';
        if ($e instanceof \RuntimeException && str_starts_with($e->getMessage(), 'Unregistered personal backup module:')) return 'Обнаружена таблица, не включённая в экспорт. Проверьте журнал диагностики.';
        return match ($e->getMessage()) {
            'ZIP extension unavailable' => 'Расширение PHP ZipArchive недоступно. Установите php-zip для версии PHP сайта.',
            'Cannot create temporary directory', 'Cannot create temporary file' => 'Не удалось создать приватный временный файл. Проверьте права на storage/app/private.',
            'Invalid backup relation', 'Inconsistent registrar relation' => 'Обнаружена некорректная связь записей. Резервная копия не создана.',
            'AES ZIP support unavailable' => 'На сервере недоступно AES-256 в PHP ZipArchive. Проверьте расширение php-zip/libzip.',
            'Archive password required' => 'Введите пароль защищённого архива.',
            'Incorrect archive password' => 'Неверный пароль архива или повреждённый архив.',
            'Missing shared registrar' => 'В целевой базе отсутствует общий регистратор. Попросите администратора создать его и повторите импорт.',
            'Registrar driver conflict' => 'Обработчик существующего регистратора отличается от сохранённого в копии. Импорт отменён.',
            'Backup too large', 'Attachments too large', 'Avatar too large' => 'Превышен лимит размера резервной копии или аватара. Ничего не было выгружено.',
            default => $default,
        };
    }
}
