<?php

return [
    // Toko untuk alamat lama tanpa nama toko (/, /track, /api). Kosong = toko pertama.
    'default_slug' => env('STORE_DEFAULT_SLUG'),
    'whatsapp' => env('STORE_WHATSAPP', ''),
    'delivery_fee' => (int) env('STORE_DELIVERY_FEE', 0),
    'open_time' => env('STORE_OPEN_TIME', '08:00'),
    'close_time' => env('STORE_CLOSE_TIME', '21:00'),
    // "Cek pesanan" lewat nomor WhatsApp. Nyalakan setelah OtpService bisa
    // mengirim kode ke pelanggan; tanpa itu tidak ada yang bisa memakainya.
    'order_lookup' => (bool) env('ORDER_LOOKUP_ENABLED', false),
    'timezone' => env('STORE_TIMEZONE', 'Asia/Jakarta'),
];
