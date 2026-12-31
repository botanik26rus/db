<?php

return [
    // The executable path is an installation setting, not a user-editable value.
    'python' => env('TELEGRAM_MTPROTO_PYTHON', base_path('.venv-telegram/bin/python')),
];
