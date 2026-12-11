<?php

return [
    // Preserve the v3 disk and existing avatar paths, including custom disk settings.
    // Filament's package config supplies all remaining defaults.
    'default_filesystem_disk' => env('FILAMENT_FILESYSTEM_DISK', 'public'),
];
