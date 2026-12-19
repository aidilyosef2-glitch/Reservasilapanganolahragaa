<?php

namespace App\Console\Commands;

use App\Models\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class CreateFirstSuperAdmin extends Command
{
    protected $signature = 'app:make-super-admin';

    protected $description = 'Create the first Super Admin account (one-time setup).';

    public function handle(): int
    {
        if (User::query()->whereHas('roles', fn ($query) => $query->where('name', 'super-admin'))->exists()) {
            $this->error('Super Admin sudah tersedia. Perintah bootstrap ini hanya dapat digunakan sekali.');

            return self::FAILURE;
        }

        $role = Role::query()->where('name', 'super-admin')->first();
        if (! $role) {
            $this->error('Role belum tersedia. Jalankan migrasi dan seeder terlebih dahulu.');

            return self::FAILURE;
        }

        $name = trim((string) $this->ask('Nama Super Admin'));
        $email = Str::lower((string) $this->ask('Email Super Admin'));

        if ($name === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL) || User::query()->whereNull('tenant_id')->where('email', $email)->exists()) {
            $this->error('Email tidak valid atau sudah digunakan.');

            return self::FAILURE;
        }

        $password = $this->secret('Password (minimal 12 karakter)');
        $confirmation = $this->secret('Konfirmasi password');
        if (strlen((string) $password) < 12 || ! hash_equals((string) $password, (string) $confirmation)) {
            $this->error('Password harus minimal 12 karakter dan konfirmasi harus cocok.');

            return self::FAILURE;
        }

        $created = DB::transaction(function () use ($name, $email, $password): bool {
            $role = Role::query()->where('name', 'super-admin')->lockForUpdate()->firstOrFail();
            if (User::query()->whereHas('roles', fn ($query) => $query->where('name', 'super-admin'))->exists()) {
                return false;
            }

            $user = User::query()->create([
                'name' => $name,
                'email' => $email,
                'password' => Hash::make($password),
                'email_verified_at' => now(),
                'status' => 'active',
            ]);
            $user->roles()->attach($role->id, ['tenant_id' => null]);

            return true;
        });

        if (! $created) {
            $this->error('Super Admin sudah tersedia. Perintah bootstrap ini hanya dapat digunakan sekali.');

            return self::FAILURE;
        }

        $this->info('Akun Super Admin berhasil dibuat.');

        return self::SUCCESS;
    }
}
