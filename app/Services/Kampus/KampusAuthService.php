<?php

namespace App\Services\Kampus;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

class KampusAuthService
{
    protected KampusClient $client;

    public function __construct(KampusClient $client)
    {
        $this->client = $client;
    }

    /**
     * Autentikasi ke API portal kampus dan mengembalikan Bearer token.
     */
    public function loginPortal(string $username, string $password): string
    {
        $endpoint = config('kampus.endpoints.login', '/api/v2/portal/login');

        $response = $this->client->postPortalLogin($endpoint, [
            'username' => $username,
            'password' => $password,
        ]);

        $token = $response['data']['token'] ?? $response['token'] ?? null;

        if (! $token) {
            throw new RuntimeException($response['message'] ?? 'Token tidak ditemukan dalam response login kampus.');
        }

        return (string) $token;
    }

    /**
     * Mengambil profil pengguna dari API bridge dengan Bearer token pengguna.
     */
    public function getProfile(string $token): array
    {
        $endpoint = config('kampus.endpoints.profil', '/api/v2/profil');

        $response = $this->client->getWithUserToken($endpoint, $token);

        return $response['data'] ?? $response;
    }

    /**
     * Memutus sesi token di server bridge agar token tidak menggantung.
     */
    public function logoutPortal(string $token): bool
    {
        $endpoint = config('kampus.endpoints.logout', '/api/v2/logout');

        try {
            $this->client->postWithUserToken($endpoint, $token);
            return true;
        } catch (\Throwable $e) {
            Log::warning("Gagal logout portal token bridge: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Alur lengkap autentikasi akun kampus:
     * 1. Validasi login ke bridge API
     * 2. Ambil data profil
     * 3. Tutup sesi token bridge
     * 4. Sinkronisasikan / buat user lokal SIPeMo dengan aman
     */
    public function authenticateAndSyncUser(string $username, string $password): User
    {
        $token = $this->loginPortal($username, $password);

        try {
            $profile = $this->getProfile($token);
        } finally {
            // Selalu panggil logout agar token di server bridge tidak menggantung
            $this->logoutPortal($token);
        }

        return $this->syncUserFromProfile($username, $profile);
    }

    /**
     * Autentikasi akun Portal yang sudah ada di database SIPeMo tanpa mengubah role atau auth_source.
     */
    public function authenticateExistingPortalUser(User $expectedUser, string $username, string $password): User
    {
        $token = $this->loginPortal($username, $password);

        try {
            $profile = $this->getProfile($token);
        } finally {
            $this->logoutPortal($token);
        }

        return $this->syncExistingPortalUser($expectedUser, $username, $profile);
    }

    /**
     * Sinkronisasi profil ke akun Portal yang sudah ada secara aman (tanpa duplikasi atau alih kepemilikan akun).
     */
    public function syncExistingPortalUser(User $user, string $username, array $profile): User
    {
        if (! $user->isPortalAuth()) {
            throw new RuntimeException('Akun ini tidak terdaftar sebagai akun Portal.');
        }

        if (! $user->isActiveAccount()) {
            throw new RuntimeException('Akun ini sedang dinonaktifkan.');
        }

        $nip = trim((string) ($profile['nip'] ?? $profile['username'] ?? $username));
        $nidn = isset($profile['nidn']) ? trim((string) $profile['nidn']) : null;
        $name = trim((string) ($profile['nama'] ?? $profile['name'] ?? $user->name));
        $email = isset($profile['email']) ? trim((string) $profile['email']) : null;

        // Pastikan identitas profil dari Portal tidak bentrok dengan akun lain di SIPeMo.
        $conflict = User::query()
            ->where('id', '!=', $user->id)
            ->where(function ($query) use ($nip, $nidn, $email) {
                if ($nip !== '') {
                    $query->where('nip', $nip);
                }
                if (! empty($nidn)) {
                    $query->orWhere('nidn', $nidn);
                }
                if (! empty($email)) {
                    $query->orWhere('email', $email);
                }
            })
            ->exists();

        if ($conflict) {
            throw new RuntimeException('Konflik identitas akun Portal dengan pengguna lain.');
        }

        $updated = false;

        if (empty($user->nip) && $nip !== '') {
            $user->nip = $nip;
            $updated = true;
        }

        if (empty($user->nidn) && ! empty($nidn)) {
            $user->nidn = $nidn;
            $updated = true;
        }

        if ($name !== '' && $user->name !== $name) {
            $user->name = $name;
            $updated = true;
        }

        if ($updated) {
            $user->save();
        }

        return $user;
    }

    /**
     * Mencocokkan atau membuat user lokal di SIPeMo tanpa mengubah role eksisting.
     */
    public function syncUserFromProfile(string $username, array $profile): User
    {
        $nip = trim((string) ($profile['nip'] ?? $profile['username'] ?? $username));
        $nidn = isset($profile['nidn']) ? trim((string) $profile['nidn']) : null;
        $name = trim((string) ($profile['nama'] ?? $profile['name'] ?? $username));
        $email = isset($profile['email']) ? trim((string) $profile['email']) : null;

        // Jika email kosong dari API, gunakan format fallback standar kampus
        if (empty($email)) {
            $email = Str::lower($username) . '@uinssc.ac.id';
        }

        // Cari pengguna eksisting berdasarkan NIP, NIDN, atau Email
        $matches = User::query()
            ->where(function ($query) use ($nip, $nidn, $email) {
                $hasCondition = false;
                if ($nip !== '') {
                    $query->where('nip', $nip);
                    $hasCondition = true;
                }
                if (! empty($nidn)) {
                    $hasCondition ? $query->orWhere('nidn', $nidn) : $query->where('nidn', $nidn);
                    $hasCondition = true;
                }
                if (! empty($email)) {
                    $hasCondition ? $query->orWhere('email', $email) : $query->where('email', $email);
                }
            })
            ->get();

        if ($matches->count() > 1) {
            throw new RuntimeException('Terdeteksi konflik identitas akun Portal pada lebih dari satu pengguna.');
        }

        if ($matches->count() === 1) {
            $user = $matches->first();

            // Jangan pernah menimpa akun local (Admin, LPM, atau Reviewer lokal) menjadi akun portal.
            if (! $user->isPortalAuth()) {
                throw new RuntimeException('Akun dengan identitas tersebut terdaftar sebagai akun lokal.');
            }

            return $this->syncExistingPortalUser($user, $username, $profile);
        }

        // Buat akun baru pengguna portal dengan status default (bukan penyusun/reviewer/admin/lpm)
        return User::create([
            'name' => $name,
            'email' => $email,
            'nip' => $nip !== '' ? $nip : null,
            'nidn' => ! empty($nidn) ? $nidn : null,
            'auth_source' => User::AUTH_SOURCE_PORTAL,
            'password' => Hash::make(Str::random(32)),
            'is_admin' => false,
            'is_penyusun' => false,
            'is_lpm' => false,
            'is_reviewer' => false,
            'is_active' => true,
        ]);
    }
}
