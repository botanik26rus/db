<?php

namespace App\Services\Telegram;

use Symfony\Component\Process\Process;
use Throwable;

/** One child process, no shell, no network credentials in arguments or disk session files. */
class MtprotoTransport
{
    public function call(#[\SensitiveParameter] array $payload): array
    {
        $failure = ($payload['operation'] ?? null)==='tokens' ? 'tokens_bridge_error' : 'error';
        try {
            $python = config('telegram.python');
            if (!is_string($python) || !is_executable($python)) return ['status'=>'unavailable'];
            $process = new Process([$python,base_path('scripts/telegram/mtproto.py')], base_path(), [
                'PYTHONUNBUFFERED'=>'1','PYTHONDONTWRITEBYTECODE'=>'1',
            ]);
            $payload['transport'] = config('telegram.transport','tcp');
            $payload['wss_ip'] = config('telegram.wss_ip');
            $process->setInput(json_encode($payload, JSON_THROW_ON_ERROR));
            $process->setTimeout(32);
            $process->run();
            if (!$process->isSuccessful() || strlen($process->getOutput()) > 2 * 1024 * 1024) return ['status'=>$failure];
            $result = json_decode($process->getOutput(),true,32,JSON_THROW_ON_ERROR);
            if (!is_array($result) || !is_string($result['status'] ?? null) || $result['status']==='error') return ['status'=>$failure];
            return $result;
        } catch (Throwable) {
            // Process exceptions may contain stdout/stderr. Never report or rethrow them.
            return ['status'=>$failure];
        }
    }
}
