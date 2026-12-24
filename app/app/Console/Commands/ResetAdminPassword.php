<?php

namespace App\Console\Commands;

use App\Models\Admin;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class ResetAdminPassword extends Command
{
    protected $signature = 'store:reset-password {email : Email admin toko}';

    protected $description = 'Ganti password admin toko dengan password acak baru.';

    public function handle(): int
    {
        $admin = Admin::where('email', $this->argument('email'))->first();

        if (! $admin) {
            $this->error('Admin dengan email itu tidak ditemukan.');

            return self::FAILURE;
        }

        $password = Str::password(16, symbols: false);
        // A new remember token signs out devices that used "ingat saya".
        $admin->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
        $this->line("Toko     : {$admin->store?->name}");
        $this->line("Password : {$password}");

        return self::SUCCESS;
    }
}
