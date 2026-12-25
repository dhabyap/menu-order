<?php

namespace App\Notifications;

use App\Models\StoreApplication;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class NewStoreApplicationNotification extends Notification
{
    use Queueable;

    public function __construct(public readonly StoreApplication $application) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Pengajuan Toko Baru: '.$this->application->store_name)
            ->greeting('Ada pengajuan toko baru!')
            ->line('Nama toko: '.$this->application->store_name)
            ->line('Pemilik: '.$this->application->owner_name)
            ->line('WhatsApp: '.$this->application->whatsapp)
            ->when($this->application->note, fn (MailMessage $msg) => $msg->line('Catatan: '.$this->application->note))
            ->action('Buka Panel Platform', route('platform.index', ['pengajuan' => $this->application->id]));
    }
}
