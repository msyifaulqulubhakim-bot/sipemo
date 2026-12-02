<?php

namespace App\Services;

use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\Hash;

class UserIdentityService
{
    /**
     * Periksa apakah username, NIP, atau NIDN bentrok dengan akun lain.
     * Mencegah duplikasi maupun ambiguitas lintas-kolom (username vs nip vs nidn).
     */
    public function validateIdentityAvailability(
        ?string $username,
        ?string $nip,
        ?string $nidn,
        ?int $ignoreUserId = null
    ): ?string {
        $username = $this->normalize($username);
        $nip = $this->normalize($nip);
        $nidn = $this->normalize($nidn);

        if ($username !== null) {
            $conflict = $this->findConflictingUser($username, $ignoreUserId);
            if ($conflict) {
                return 'Username internal sudah digunakan atau bentrok dengan identitas akun lain.';
            }
        }

        if ($nip !== null) {
            $conflict = $this->findConflictingUser($nip, $ignoreUserId);
            if ($conflict) {
                return 'NIP sudah digunakan atau bentrok dengan identitas akun lain.';
            }
        }

        if ($nidn !== null) {
            $conflict = $this->findConflictingUser($nidn, $ignoreUserId);
            if ($conflict) {
                return 'NIDN sudah digunakan atau bentrok dengan identitas akun lain.';
            }
        }

        return null;
    }

    /**
     * Validasi pengajuan pendaftaran (Penyusun / Reviewer) agar tidak menimbulkan konflik akun.
     */
    public function validateApplicationIdentity(string $email, ?string $nip, string $nidn): ?string
    {
        $email = trim($email);
        $nip = $this->normalize($nip);
        $nidn = $this->normalize($nidn);

        $emailUser = User::where('email', $email)->first();
        $ignoreUserId = $emailUser?->id;

        if ($emailUser) {
            if (!empty($emailUser->nidn) && $nidn !== null && $emailUser->nidn !== $nidn) {
                return 'NIDN tidak sesuai dengan data akun yang sudah terdaftar pada email ini.';
            }

            if (!empty($emailUser->nip) && $nip !== null && $emailUser->nip !== $nip) {
                return 'NIP tidak sesuai dengan data akun yang sudah terdaftar pada email ini.';
            }
        }

        if ($nidn !== null) {
            $nidnOwner = $this->findConflictingUser($nidn, $ignoreUserId);
            if ($nidnOwner) {
                return 'NIDN sudah terdaftar pada akun lain dengan email berbeda. Gunakan email yang terhubung dengan akun Anda.';
            }
        }

        if ($nip !== null) {
            $nipOwner = $this->findConflictingUser($nip, $ignoreUserId);
            if ($nipOwner) {
                return 'NIP sudah terdaftar pada akun lain dengan email berbeda. Gunakan email yang terhubung dengan akun Anda.';
            }
        }

        return null;
    }

    /**
     * Cocokkan atau buat akun User saat Admin menyetujui pendaftaran Penyusun/Reviewer.
     * Menjaga auth_source dan role lain yang sudah dimiliki akun tersebut.
     *
     * @param  array{email: string, name: string, nip: ?string, nidn: ?string, default_password: string}  $data
     */
    public function resolveOrCreateUserForApplication(
        array $data,
        string $roleFlag,
        string $defaultAuthSource
    ): User {
        $email = trim($data['email']);
        $nip = $this->normalize($data['nip'] ?? null);
        $nidn = $this->normalize($data['nidn'] ?? null);

        $conflictError = $this->validateApplicationIdentity($email, $nip, (string) $nidn);
        if ($conflictError !== null) {
            throw new DomainException($conflictError);
        }

        $user = User::where('email', $email)->first();

        if ($user) {
            $dirty = false;

            if (!$user->{$roleFlag}) {
                $user->{$roleFlag} = true;
                $dirty = true;
            }

            if (empty($user->nip) && $nip !== null) {
                $user->nip = $nip;
                $dirty = true;
            }

            if (empty($user->nidn) && $nidn !== null) {
                $user->nidn = $nidn;
                $dirty = true;
            }

            if ($dirty) {
                $user->save();
            }

            return $user;
        }

        return User::create([
            'name' => $data['name'],
            'email' => $email,
            'nip' => $nip,
            'nidn' => $nidn,
            'auth_source' => $defaultAuthSource,
            'password' => Hash::make($data['default_password']),
            $roleFlag => true,
            'is_active' => true,
        ]);
    }

    private function findConflictingUser(string $identity, ?int $ignoreUserId = null): ?User
    {
        return User::findByLoginIdentity($identity)
            ->when($ignoreUserId !== null, fn ($q) => $q->where('id', '!=', $ignoreUserId))
            ->first();
    }

    private function normalize(?string $value): ?string
    {
        $trimmed = $value !== null ? trim($value) : '';
        return $trimmed === '' ? null : $trimmed;
    }
}
