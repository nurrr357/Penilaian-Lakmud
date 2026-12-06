<?php

return [
    /*
     | Akun operator pertama yang dibuat `DatabaseSeeder`.
     |
     | Di produksi `OPERATOR_PASSWORD` wajib diisi di .env sebelum `php artisan db:seed --force`;
     | kalau kosong seeder berhenti dengan pesan yang jelas, karena kata sandi acak berarti tidak
     | ada seorang pun yang bisa login. `DEMO_PASSWORD` tetap dibaca sebagai nama lama supaya
     | panduan instalasi sebelumnya dan skrip uji lokal yang memakainya tidak langsung rusak.
     |
     | Nilainya sengaja lewat config, bukan env() di dalam seeder: setelah `php artisan config:cache`
     | (langkah wajib di produksi) berkas .env tidak lagi dibaca saat runtime, sehingga env() di
     | dalam seeder akan mengembalikan null dan kata sandi akun menjadi acak.
     */
    'operator' => [
        'email' => env('OPERATOR_EMAIL', 'operator@example.test'),
        'username' => env('OPERATOR_USERNAME', 'operator'),
        'password' => env('OPERATOR_PASSWORD') ?: env('DEMO_PASSWORD'),
    ],

    /*
     | Akun admin opsional. Admin adalah operator penuh: seluruh alur penilaian, termasuk
     | mengubah bobot dan membuka kunci hasil. Dibuat hanya kalau ADMIN_EMAIL dan
     | ADMIN_PASSWORD diisi.
     */
    'admin' => [
        'name' => env('ADMIN_NAME', 'Admin Operator'),
        'email' => env('ADMIN_EMAIL'),
        'username' => env('ADMIN_USERNAME'),
        'password' => env('ADMIN_PASSWORD'),
    ],

    /*
     | Akun superadmin opsional. Superadmin hanya memantau: semua halaman baca, log aktivitas,
     | dan finalisasi hasil. Tidak ada izin input, hitung, buka kunci, atau kelola. KETUA_*
     | tetap dibaca sebagai nama lama supaya instalasi sebelumnya tidak langsung rusak.
     */
    'superadmin' => [
        'name' => env('SUPERADMIN_NAME'),
        'email' => env('SUPERADMIN_EMAIL'),
        'username' => env('SUPERADMIN_USERNAME'),
        'password' => env('SUPERADMIN_PASSWORD'),
    ],

    /*
     | Akun ketua lama. Dipertahankan agar konfigurasi KETUA_* yang sudah ada tetap terbaca;
     | akun ini memakai peran superadmin yang sama.
     */
    'ketua' => [
        'name' => env('KETUA_NAME', 'Ketua Penilaian'),
        'email' => env('KETUA_EMAIL'),
        'username' => env('KETUA_USERNAME'),
        'password' => env('KETUA_PASSWORD'),
    ],

    /*
     | Saklar tampilan hasil MOORA (Perhitungan & Hasil Perangkingan). Default tampil.
     | Set PANEL_SHOW_RESULTS=false untuk menyembunyikan menu sementara, misalnya
     | selama sidang. Backend tetap menjaga route dengan permission; saklar ini hanya
     | menyembunyikan tampilan.
     */
    'show_results' => env('PANEL_SHOW_RESULTS', true),
];
