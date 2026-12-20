<?php

namespace App\Console\Commands;

use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('permissions:reset {--force : Skip confirmation}')]
#[Description('Restore every role to its default permissions')]
class ResetPermissions extends Command
{
    public function handle(): int
    {
        if (! $this->option('force') && ! $this->confirm('Overwrite all role permissions with the defaults?')) {
            return self::FAILURE;
        }
        (new RolesAndPermissionsSeeder)->run(reset: true);
        $this->info('Role permissions reset to defaults.');

        return self::SUCCESS;
    }
}
