<?php

namespace App\Console\Commands;

use App\Models\Admin;
use App\Models\Store;
use App\Support\CurrentStore;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class CreateStore extends Command
{
    protected $signature = 'store:create
        {slug : Alamat toko, misalnya kopi-senja}
        {name : Nama toko}
        {email : Email admin toko}
        {--whatsapp= : Nomor WhatsApp penerima pesanan}';

    protected $description = 'Buat toko baru beserta akun adminnya. Password dibuat acak dan ditampilkan sekali.';

    public function handle(): int
    {
        $data = [
            'slug' => $this->argument('slug'),
            'name' => trim($this->argument('name')),
            'email' => Str::lower(trim($this->argument('email'))),
            'whatsapp' => $this->option('whatsapp'),
        ];

        $validator = Validator::make($data, [
            'slug' => ['required', 'max:60', 'regex:/^'.Store::SLUG_PATTERN.'$/D', Rule::notIn(Store::RESERVED_SLUGS), 'unique:stores,slug'],
            'name' => ['required', 'max:120'],
            'email' => ['required', 'email', 'max:255', 'unique:admins,email'],
            'whatsapp' => ['nullable', 'regex:/^62[1-9][0-9]{7,12}$/D'],
        ], [
            'slug.regex' => 'Alamat toko hanya boleh huruf kecil, angka, dan tanda hubung.',
            'slug.not_in' => 'Alamat toko ini dipakai oleh sistem.',
            'slug.unique' => 'Alamat toko ini sudah dipakai.',
            'email.email' => 'Email tidak valid.',
            'email.unique' => 'Email ini sudah dipakai admin lain.',
            'whatsapp.regex' => 'Nomor WhatsApp ditulis seperti 6281234567890.',
        ]);

        if ($validator->fails()) {
            array_map($this->error(...), $validator->errors()->all());

            return self::FAILURE;
        }

        $password = Str::password(16, symbols: false);

        $store = DB::transaction(function () use ($data, $password) {
            $store = Store::create(['slug' => $data['slug'], 'name' => $data['name'], 'active' => true]);
            Admin::create(['store_id' => $store->id, 'email' => $data['email'], 'password' => $password]);

            CurrentStore::set($store);
            CurrentStore::putSetting('store_name', $data['name']);
            CurrentStore::putSetting('whatsapp', $data['whatsapp'] ?? '');

            return $store;
        });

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
