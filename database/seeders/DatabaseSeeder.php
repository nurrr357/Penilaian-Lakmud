<?php

namespace Database\Seeders;

use App\Models\User;
use App\Services\PanelPermissions;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use RuntimeException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class DatabaseSeeder extends Seeder
{
    /**
     * Isi dasar setiap instalasi, termasuk produksi: 24 izin, peran operator_penilaian, peran
     * superadmin (alias ketua), satu akun operator, akun admin opsional, dan akun superadmin
     * opsional dari environment. Tidak ada data contoh
     * di sini; data kegiatan nyata diisi LakmudDataSeeder dari berkas CSV di storage/app/seed.
     *
     * Aman dijalankan ulang: `firstOrCreate` tidak pernah mengubah kata sandi akun yang sudah ada,
     * jadi menjalankan seeder ini pada deployment pembaruan tidak mereset akun pengguna.
     *
     * Di produksi kata sandi wajib ada (OPERATOR_PASSWORD atau DEMO_PASSWORD di .env). Kalau kosong,
     * seeder berhenti dengan pesan yang jelas daripada membuat akun berkata sandi acak yang tidak
     * bisa dipakai login siapa pun.
     */
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $permissions = PanelPermissions::ALL;
        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        // Operator mengerjakan seluruh alur penilaian, TANPA membaca log aktivitas:
        // jejak audit hanya untuk ketua. activity.view sengaja dikecualikan.
        $role = Role::findOrCreate('operator_penilaian', 'web');
        $role->syncPermissions(array_values(array_filter(
            $permissions,
            fn (string $p) => $p !== PanelPermissions::ACTIVITY_VIEW,
        )));

        $operatorUsername = trim((string) config('panel.operator.username'));
        $user = User::firstOrCreate(
            ['email' => $this->email()],
            [
                'name' => 'Operator Penilaian',
                'username' => $operatorUsername ?: null,
                'password' => $this->password(),
            ],
        );
        if ($operatorUsername !== '' && $user->username !== $operatorUsername) {
            $usernameTaken = User::where('username', $operatorUsername)
                ->whereKeyNot($user->getKey())
                ->exists();
            if ($usernameTaken) {
                $this->command?->warn(sprintf('Username operator %s sudah dipakai akun lain; username akun operator tidak diubah.', $operatorUsername));
            } else {
                $user->forceFill(['username' => $operatorUsername])->save();
            }
        }
        $user->syncRoles([$role]);

        // Superadmin memantau: semua izin baca + activity.view + menyetujui finalisasi hasil.
        // Tanpa izin input, manage, calculate, unlock — input nilai dan buka kunci tetap
        // tugas operator. Peran `ketua` lama dipertahankan sebagai alias dengan izin sama.
        $superadminPermissions = array_merge(
            array_filter($permissions, fn (string $p) => str_ends_with($p, '.view')),
            [PanelPermissions::WEIGHTS_VIEW, PanelPermissions::ACTIVITY_VIEW, 'results.finalize'],
        );
        $superadminRole = Role::findOrCreate('superadmin', 'web');
        $superadminRole->syncPermissions($superadminPermissions);
        $ketuaRole = Role::findOrCreate('ketua', 'web');
        $ketuaRole->syncPermissions($superadminPermissions);

        // Akun admin opsional: operator penuh, termasuk kelola bobot dan buka kunci.
        $adminEmail = (string) config('panel.admin.email');
        $adminPassword = (string) config('panel.admin.password');
        if ($adminEmail !== '' && $adminPassword !== '') {
            $admin = User::firstOrCreate(
                ['email' => $adminEmail],
                [
                    'name' => (string) config('panel.admin.name'),
                    'username' => config('panel.admin.username') ?: null,
                    'password' => $adminPassword,
                ],
            );
            $admin->syncRoles([$role]);
            $this->command?->info(sprintf('Akun admin %s siap sebagai operator penuh.', $admin->email));
        }

        // Akun superadmin opsional. SUPERADMIN_* diutamakan; KETUA_* dibaca sebagai nama lama.
        // Tanpa email dan kata sandi, akun tidak dibuat; ini mencegah kredensial publik.
        $superadminEmail = (string) (config('panel.superadmin.email') ?: config('panel.ketua.email'));
        $superadminPassword = (string) (config('panel.superadmin.password') ?: config('panel.ketua.password'));
        $superadminUsername = config('panel.superadmin.username') ?: config('panel.ketua.username');
        $superadminName = config('panel.superadmin.name') ?: config('panel.ketua.name');
        if ($superadminEmail !== '' && $superadminPassword !== '') {
            $superadmin = User::firstOrCreate(
                ['email' => $superadminEmail],
                [
                    'name' => (string) $superadminName,
                    'username' => $superadminUsername ?: null,
                    'password' => $superadminPassword,
                ],
            );
            $superadmin->syncRoles([$superadminRole]);
            $this->command?->info(sprintf('Akun superadmin %s siap.', $superadmin->email));
        } else {
            $this->command?->warn('Akun superadmin tidak dibuat. Isi SUPERADMIN_EMAIL dan SUPERADMIN_PASSWORD (atau KETUA_EMAIL/KETUA_PASSWORD) di .env, jalankan php artisan config:clear, lalu ulangi seeder ini.');
        }

        $this->command?->info(sprintf('Peran operator_penilaian siap dengan %d izin.', count($permissions)));
        $this->command?->info(sprintf('Akun operator %s siap.', $user->email));

        if (app()->environment('production') && str_ends_with($user->email, '@example.test')) {
            $this->command?->warn('Email akun operator masih alamat contoh. Isi OPERATOR_EMAIL dengan alamat asli, jalankan php artisan config:clear, lalu ulangi seeder ini.');
        }
    }

    private function email(): string
    {
        return (string) (config('panel.operator.email') ?: 'operator@example.test');
    }

    /**
     * Kata sandi hanya dipakai saat akun belum ada. Dibaca dari config, bukan env(), supaya nilainya
     * tetap terbaca setelah `php artisan config:cache` (perintah wajib di produksi): ketika
     * konfigurasi sudah di-cache, berkas .env tidak lagi dimuat sehingga env() mengembalikan null.
     */
    private function password(): string
    {
        $password = (string) config('panel.operator.password');

        if ($password !== '') {
            return $password;
        }

        if (app()->environment('production')) {
            throw new RuntimeException(
                'Kata sandi akun operator belum diisi. Set OPERATOR_PASSWORD (atau DEMO_PASSWORD) di .env, '
                .'jalankan php artisan config:clear, lalu ulangi php artisan db:seed --force.'
            );
        }

        // Di luar produksi kata sandi acak dipakai supaya tidak ada kredensial tetap yang bisa
        // dipakai di lingkungan bersama.
        return Str::random(40);
    }
}
