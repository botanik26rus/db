<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class MakeSuperAdmin extends Command
{
    protected $signature = 'app:make-admin {email : Email of an existing user}';
    protected $description = 'Grant an existing user the Super Admin role (server administrator only)';

    public function handle(): int
    {
        $user = User::query()->where('email', $this->argument('email'))->first();
        if (! $user) {
            $this->error('User not found. Create the user first with make:filament-user.');
            return self::FAILURE;
        }
        $user->forceFill(['is_super_admin' => true])->save();
        $this->info('Super Admin role granted.');
        return self::SUCCESS;
    }
}
