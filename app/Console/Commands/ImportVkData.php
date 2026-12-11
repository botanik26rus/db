<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use App\Models\User;

class ImportVkData extends Command
{
    // Как мы будем вызывать эту команду в терминале
    protected $signature = 'vk:import {--user-id= : ID of the owner of the imported data}';

    // Описание команды
    protected $description = 'Перенос аккаунтов ВК из старой таблицы в новую';

    public function handle()
    {
        $id = $this->option('user-id');
        $owner = $id !== null && ctype_digit((string) $id) ? User::find($id) : null;
        if (! $owner) {
            $this->error('Укажите существующего владельца: php artisan vk:import --user-id=ID');
            return self::FAILURE;
        }
        $this->info('Начинаем импорт данных...');

        // 1. Берем все записи из твоей старой таблицы
        // ЗАМЕНИ 'старое_название_таблицы' на реальное имя!
        $oldRecords = DB::table('vk_acc')->get();

        // Создаем красивый прогресс-бар для терминала
        $bar = $this->output->createProgressBar(count($oldRecords));
        $bar->start();

        // 2. Перебираем каждую старую запись по очереди
        // 2. Перебираем каждую старую запись по очереди
        foreach ($oldRecords as $old) {

            // Первичная проверка: если vkid пустой в старой базе, даем заглушку
            $vkid = empty($old->vkid) ? 'no_id_' . $old->id : $old->vkid;

            // Проверяем, есть ли уже такой vkid в новой таблице (включая удаленные)
            $existing = $owner->vkAccounts()->withTrashed()->where('vkid', $vkid)->first();

            if ($existing) {
                // Если аккаунт найден и он мягко удален (deleted_at не пустой)
                if ($existing->trashed()) {
                    // Подменяем vkid для текущей импортируемой записи на заглушку
                    $vkid = 'deleted_dup_' . $old->id;
                }
            }

            // Определяем статус удаления для текущей записи
            $deletedAt = ($old->is_del == 1) ? now() : null;

            // 3. Сохраняем или обновляем запись с финальным значением $vkid
            $owner->vkAccounts()->withTrashed()->updateOrCreate(
                ['vkid' => $vkid],
                [
                    'username' => $old->username,
                    'login' => $old->login,
                    'pass' => $old->pass,
                    'email' => $old->email,
                    'desc' => $old->desc,
                    'time' => $old->time,
                    'token' => $old->token,
                    'friends' => $old->friends,
                    'friendsget' => $old->friendsget ?? 0,
                    'followers' => $old->followers ?? 0,
                    'price' => $old->price,
                    'mess' => $old->mess ?? 0,
                    'check_token' => $old->check_token,
                    'mobile' => $old->mobile,
                    'eros_rew' => $old->eros_rew,
                    'image' => $old->image,
                    'deleted_at' => $deletedAt,
                ]
            );

            // Двигаем полосу загрузки на 1 шаг
            $bar->advance();
        }

        $bar->finish();
        $this->newLine();
        $this->info('Импорт успешно завершен!');
        return self::SUCCESS;
    }
}
