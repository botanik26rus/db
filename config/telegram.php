<?php

return [
    // The executable path is an installation setting, not a user-editable value.
    // Network endpoints are deployment settings (not arbitrary per-user destinations).
    'transport' => env('TELEGRAM_MTPROTO_TRANSPORT', 'tcp'),
    'wss_ip' => env('TELEGRAM_MTPROTO_WSS_IP'),
    'python' => env('TELEGRAM_MTPROTO_PYTHON', base_path('.venv-telegram/bin/python')),
];
