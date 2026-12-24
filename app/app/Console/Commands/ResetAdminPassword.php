<?php

namespace App\Console\Commands;

use App\Models\Admin;
use App\Services\StoreProvisioner;
use Illuminate\Console\Command;

class ResetAdminPassword extends Command
{
    protected $signature = 'store:reset-password {email : Email admin toko}';

    protected $description = 'Ganti password admin dengan password acak baru.';

    public function handle(StoreProvisioner $provisioner): int
    {
        $admin = Admin::where('email', $this->argument('email'))->first();

        if (! $admin) {
            $this->error('Admin dengan email itu tidak ditemukan.');

            return self::FAILURE;
        }

        $password = $provisioner->resetPassword($admin);
        $this->line("Toko     : ".($admin->store?->name ?? '(admin platform)')."");
        $this->line("Password : {$password}");

        return self::SUCCESS;
    }
}
