<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use App\Services\Kampus\KampusAuthService;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'identity' => ['required', 'string', 'max:100'],
            'password' => ['required', 'string'],
        ];
    }

    /**
     * Pesan validasi berbahasa Indonesia.
     */
    public function messages(): array
    {
        return [
            'identity.required' => 'Username Portal (NIP/NIDN) atau Username Internal wajib diisi.',
            'password.required' => 'Password wajib diisi.',
        ];
    }

    /**
     * Attempt to authenticate the request's credentials based on auth_source.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

        $identity = trim((string) $this->input('identity'));
        $password = (string) $this->input('password');
        $remember = $this->boolean('remember');

        // Email tidak boleh digunakan sebagai username login.
        if ($identity === '' || str_contains($identity, '@')) {
            RateLimiter::hit($this->throttleKey());

            throw ValidationException::withMessages([
                'identity' => trans('auth.failed'),
            ]);
        }

        $matches = User::findByLoginIdentity($identity)->get();

        // Tolak secara aman bila satu identitas cocok dengan lebih dari satu akun.
        if ($matches->count() > 1) {
            RateLimiter::hit($this->throttleKey());

            Log::warning('Konflik identitas login: satu identitas cocok dengan lebih dari satu akun.', [
                'identity' => $identity,
                'matched_user_ids' => $matches->pluck('id')->all(),
                'ip' => $this->ip(),
            ]);

            throw ValidationException::withMessages([
                'identity' => 'Identitas login tidak dapat diproses karena konflik data akun. Silakan hubungi Admin.',
            ]);
        }

        if ($matches->count() === 1) {
            $user = $matches->first();

            if (! $user->isActiveAccount()) {
                RateLimiter::hit($this->throttleKey());

                Log::info('Login ditolak karena akun tidak aktif.', [
                    'user_id' => $user->id,
                    'ip' => $this->ip(),
                ]);

                throw ValidationException::withMessages([
                    'identity' => trans('auth.failed'),
                ]);
            }

            if ($user->isPortalAuth()) {
                $authenticatedUser = $this->authenticateViaPortal($identity, $password, $user);
                RateLimiter::clear($this->throttleKey());
                Auth::guard('web')->login($authenticatedUser, $remember);
                return;
            }

            if ($user->isLocalAuth()) {
                if (! Hash::check($password, (string) $user->password)) {
                    RateLimiter::hit($this->throttleKey());

                    throw ValidationException::withMessages([
                        'identity' => trans('auth.failed'),
                    ]);
                }

                RateLimiter::clear($this->throttleKey());
                Auth::guard('web')->login($user, $remember);
                return;
            }

            RateLimiter::hit($this->throttleKey());
            Log::warning('Login ditolak: auth_source akun tidak dikenali.', ['user_id' => $user->id]);

            throw ValidationException::withMessages([
                'identity' => trans('auth.failed'),
            ]);
        }

        // Jika identitas belum ada di tabel users, coba autentikasi Portal sekali untuk dosen baru.
        // Akun hanya dibuat bila Portal memverifikasi kredensial dengan sukses.
        $portalUser = $this->authenticateViaPortal($identity, $password, null);

        RateLimiter::clear($this->throttleKey());
        Auth::guard('web')->login($portalUser, $remember);
    }

    /**
     * Jalankan autentikasi ke API Portal tanpa membocorkan informasi sensitif atau status akun.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    private function authenticateViaPortal(string $identity, string $password, ?User $existingUser): User
    {
        try {
            $kampusAuth = app(KampusAuthService::class);

            return $existingUser
                ? $kampusAuth->authenticateExistingPortalUser($existingUser, $identity, $password)
                : $kampusAuth->authenticateAndSyncUser($identity, $password);
        } catch (\Throwable $e) {
            RateLimiter::hit($this->throttleKey());

            Log::warning('Autentikasi Portal gagal.', [
                'existing_user_id' => $existingUser?->id,
                'reason' => $e->getMessage(),
                'ip' => $this->ip(),
            ]);

            throw ValidationException::withMessages([
                'identity' => trans('auth.failed'),
            ]);
        }
    }

    /**
     * Ensure the login request is not rate limited.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            return;
        }

        event(new Lockout($this));

        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            'identity' => trans('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    /**
     * Get the rate limiting throttle key for the request.
     */
    public function throttleKey(): string
    {
        return Str::transliterate(Str::lower(trim((string) $this->input('identity'))) . '|' . $this->ip());
    }
}
