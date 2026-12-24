<?php

namespace App\Console\Commands;

use App\Services\StoreProvisioner;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class CreateStore extends Command
{
    protected $signature = 'store:create
        {slug : Alamat toko, misalnya kopi-senja}
        {name : Nama toko}
        {email : Email admin toko}
        {--whatsapp= : Nomor WhatsApp penerima pesanan}';

    protected $description = 'Buat toko baru beserta akun adminnya. Password dibuat acak dan ditampilkan sekali.';

    public function handle(StoreProvisioner $provisioner): int
    {
        $data = [
            'slug' => $this->argument('slug'),
            'name' => trim($this->argument('name')),
            'email' => Str::lower(trim($this->argument('email'))),
            'whatsapp' => $this->option('whatsapp'),
        ];

        $validator = Validator::make($data, StoreProvisioner::rules(), StoreProvisioner::messages());

        if ($validator->fails()) {
            array_map($this->error(...), $validator->errors()->all());

            return self::FAILURE;
        }

        [$store, $password] = $provisioner->create($data);

        $this->info("Toko \"{$store->name}\" siap.");
        $this->line('Alamat toko : '.$store->url());
        $this->line('Login admin : '.url('/admin/login'));
        $this->line('Email       : '.$data['email']);
        $this->line('Password    : '.$password);
        if (! $data['whatsapp']) {
            $this->warn('Nomor WhatsApp belum diisi. Toko belum bisa menerima pesanan sampai nomor diisi di Pengaturan.');
        }

        return self::SUCCESS;
    }
}
