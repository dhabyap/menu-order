<?php

namespace App\Notifications;

use App\Models\Store;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

class StoreWelcomeNotification extends Notification
{
    use Queueable;

    public function __construct(public readonly Store $store) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $verifyUrl = URL::temporarySignedRoute(
            'admin.verification.verify',
            now()->addHours(24),
            [
                'id' => $notifiable->getKey(),
                'hash' => sha1($notifiable->email),
            ],
        );

        return (new MailMessage)
            ->subject('Selamat datang di '.config('platform.name')." — Toko {$this->store->name} aktif!")
            ->greeting("Halo, pemilik {$this->store->name}!")
            ->line('Toko online Anda sudah siap digunakan.')
            ->line('Alamat halaman menu: '.$this->store->url())
            ->line('Dashboard pengelola: '.url('/admin'))
            ->action('Verifikasi Email Pengelola', $verifyUrl)
            ->line('Langkah berikutnya: tambah menu pertama Anda dan lengkapi nomor WhatsApp penerima pesanan di menu Pengaturan.');
    }
}
