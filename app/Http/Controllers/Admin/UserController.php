<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MataKuliah;
use App\Models\PenyusunApplication;
use App\Models\ReviewerApplication;
use App\Models\User;
use App\Services\UserIdentityService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    public function index(Request $request)
    {
        $query = User::query();

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            if ($search !== '') {
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('nidn', 'like', "%{$search}%");
                });
            }
        }

        $users = $query->orderBy('name')
            ->paginate(10)
            ->withQueryString();

        return view('admin.user.index', compact('users'));
    }

    public function create()
    {
        return view('admin.user.create');
    }

    public function store(Request $request)
    {
        $authSource = $request->input('auth_source', User::AUTH_SOURCE_LOCAL);

        $request->validate([
            'name' => 'required|string|max:255',
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('users', 'email')->whereNull('deleted_at'),
            ],
            'username' => ['nullable', 'string', 'max:100', 'regex:/^[a-zA-Z0-9._-]+$/'],
            'nip' => ['nullable', 'string', 'max:32', 'regex:/^\d+$/'],
            'nidn' => ['nullable', 'string', 'max:32', 'regex:/^\d+$/'],
            'auth_source' => ['nullable', Rule::in([User::AUTH_SOURCE_LOCAL, User::AUTH_SOURCE_PORTAL])],
            'password' => $authSource === User::AUTH_SOURCE_PORTAL
                ? 'nullable|string|min:8|confirmed'
                : 'required|string|min:8|confirmed',
            'is_admin' => 'boolean',
            'is_penyusun' => 'boolean',
            'is_lpm' => 'boolean',
            'is_reviewer' => 'boolean',
            'is_active' => 'boolean',
        ], [
            'username.regex' => 'Username internal hanya boleh berisi huruf, angka, titik, garis bawah, atau tanda hubung.',
        ]);

        $username = $this->normalizeNullable($request->input('username'));
        $nip = $this->normalizeNullable($request->input('nip'));
        $nidn = $this->normalizeNullable($request->input('nidn'));

        if ($username === null && $nip === null && $nidn === null) {
            return redirect()->back()
                ->withErrors([
                    'username' => 'Minimal satu identitas login (Username Internal, NIP, atau NIDN) wajib diisi.',
                ])
                ->withInput();
        }

        $identityConflict = app(UserIdentityService::class)->validateIdentityAvailability($username, $nip, $nidn);
        if ($identityConflict !== null) {
            return redirect()->back()
                ->withErrors(['username' => $identityConflict])
                ->withInput();
        }

        $wantsReviewer = $request->boolean('is_reviewer');
        if ($wantsReviewer) {
            $hasApprovedReviewerApp = ReviewerApplication::where('email', $request->email)
                ->where('status', 'approved')
                ->where(function ($q) {
                    $q->whereNull('user_id')->orWhereHas('user');
                })
                ->exists();

            if (!$hasApprovedReviewerApp) {
                return redirect()->back()
                    ->withErrors([
                        'is_reviewer' => 'User belum memiliki pendaftaran Reviewer yang disetujui oleh Admin. Setujui pendaftaran Reviewer terlebih dahulu sebelum memberikan role Reviewer.',
                    ])
                    ->withInput();
            }
        }

        $wantsPenyusun = $request->boolean('is_penyusun');
        if ($wantsPenyusun && $authSource !== User::AUTH_SOURCE_PORTAL) {
            return redirect()->back()
                ->withErrors([
                    'is_penyusun' => 'Role Penyusun hanya dapat diberikan kepada akun dengan sumber autentikasi Portal Kampus.',
                ])
                ->withInput();
        }

        try {
            $passwordPlain = $request->filled('password')
                ? $request->password
                : Str::random(32);

            $user = User::create([
                'name' => $request->name,
                'email' => $request->email,
                'username' => $username,
                'nip' => $nip,
                'nidn' => $nidn,
                'auth_source' => $authSource,
                'password' => Hash::make($passwordPlain),
                'is_admin' => $request->has('is_admin'),
                'is_penyusun' => $wantsPenyusun,
                'is_lpm' => $request->has('is_lpm'),
                'is_reviewer' => $wantsReviewer,
                'is_active' => $request->has('is_active') ? $request->boolean('is_active') : true,
            ]);

            if ($wantsReviewer) {
                ReviewerApplication::whereNull('user_id')
                    ->where('email', $user->email)
                    ->where('status', 'approved')
                    ->update(['user_id' => $user->id]);
            }

            Log::info('User created by admin', [
                'user_id' => $user->id,
                'user_name' => $user->name,
                'user_email' => $user->email,
                'admin_id' => auth()->id(),
                'admin_name' => auth()->user()->name
            ]);

            return redirect()->route('admin.user.index')
                ->with('success', 'User berhasil dibuat.');
                
        } catch (\Exception $e) {
            Log::error('Error creating user: ' . $e->getMessage());
            
            return redirect()->back()
                ->with('error', 'Terjadi kesalahan saat membuat user: ' . $e->getMessage())
                ->withInput();
        }
    }

    public function edit(User $user)
    {
        $latestReviewerApplication = ReviewerApplication::forUser($user)
            ->orderByDesc('id')
            ->first();
        $hasApprovedReviewerApplication = $user->hasApprovedReviewerApplication();

        return view('admin.user.edit', compact(
            'user',
            'hasApprovedReviewerApplication',
            'latestReviewerApplication'
        ));
    }

    public function update(Request $request, User $user)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($user->id)->whereNull('deleted_at'),
            ],
            'username' => ['nullable', 'string', 'max:100', 'regex:/^[a-zA-Z0-9._-]+$/'],
            'nip' => ['nullable', 'string', 'max:32', 'regex:/^\d+$/'],
            'nidn' => ['nullable', 'string', 'max:32', 'regex:/^\d+$/'],
            'auth_source' => ['nullable', Rule::in([User::AUTH_SOURCE_LOCAL, User::AUTH_SOURCE_PORTAL])],
            'password' => 'nullable|string|min:8|confirmed',
            'is_admin' => 'boolean',
            'is_penyusun' => 'boolean',
            'is_lpm' => 'boolean',
            'is_reviewer' => 'boolean',
            'is_active' => 'boolean',
        ], [
            'username.regex' => 'Username internal hanya boleh berisi huruf, angka, titik, garis bawah, atau tanda hubung.',
        ]);

        $username = $request->exists('username') ? $this->normalizeNullable($request->input('username')) : $user->username;
        $nip = $request->exists('nip') ? $this->normalizeNullable($request->input('nip')) : $user->nip;
        $nidn = $request->exists('nidn') ? $this->normalizeNullable($request->input('nidn')) : $user->nidn;

        if (($request->exists('username') || $request->exists('nip') || $request->exists('nidn'))
            && $username === null && $nip === null && $nidn === null) {
            return redirect()->back()
                ->withErrors([
                    'username' => 'Minimal satu identitas login (Username Internal, NIP, atau NIDN) wajib dimiliki user.',
                ])
                ->withInput();
        }

        $identityConflict = app(UserIdentityService::class)->validateIdentityAvailability($username, $nip, $nidn, $user->id);
        if ($identityConflict !== null) {
            return redirect()->back()
                ->withErrors(['username' => $identityConflict])
                ->withInput();
        }

        $wantsAdmin = $request->boolean('is_admin');
        $wantsActive = $request->has('is_active') ? $request->boolean('is_active') : $user->isActiveAccount();

        if ($user->id === auth()->id() && !$wantsActive) {
            return redirect()->back()
                ->withErrors(['is_active' => 'Anda tidak dapat menonaktifkan akun Anda sendiri.'])
                ->withInput();
        }

        if ($user->is_admin && (!$wantsAdmin || !$wantsActive)) {
            $otherAdminCount = User::where('is_admin', true)
                ->where('is_active', true)
                ->where('id', '!=', $user->id)
                ->count();

            if ($otherAdminCount === 0) {
                return redirect()->back()
                    ->withErrors([
                        'is_admin' => 'Tidak dapat menghapus role atau menonaktifkan akun Admin aktif terakhir.',
                    ])
                    ->withInput();
            }
        }

        $wantsReviewer = $request->boolean('is_reviewer');
        if ($wantsReviewer) {
            $hasApprovedReviewerApp = ReviewerApplication::where('status', 'approved')
                ->where(function ($q) use ($user, $request) {
                    $q->where('user_id', $user->id)
                        ->orWhere(function ($legacy) use ($user, $request) {
                            $legacy->whereNull('user_id')
                                ->whereIn('email', array_unique([$user->email, $request->email]));
                        });
                })
                ->exists();

            if (!$hasApprovedReviewerApp) {
                return redirect()->back()
                    ->withErrors([
                        'is_reviewer' => 'User belum memiliki pendaftaran Reviewer yang disetujui oleh Admin. Setujui pendaftaran Reviewer terlebih dahulu sebelum memberikan role Reviewer.',
                    ])
                    ->withInput();
            }
        }

        $targetAuthSource = $request->input('auth_source', $user->auth_source ?: User::AUTH_SOURCE_LOCAL);
        $wantsPenyusun = $request->boolean('is_penyusun');
        if ($wantsPenyusun && $targetAuthSource !== User::AUTH_SOURCE_PORTAL) {
            return redirect()->back()
                ->withErrors([
                    'is_penyusun' => 'Role Penyusun hanya dapat diberikan kepada akun dengan sumber autentikasi Portal Kampus.',
                ])
                ->withInput();
        }

        try {
            $updateData = [
                'name' => $request->name,
                'email' => $request->email,
                'username' => $username,
                'nip' => $nip,
                'nidn' => $nidn,
                'auth_source' => $targetAuthSource,
                'is_admin' => $wantsAdmin,
                'is_penyusun' => $wantsPenyusun,
                'is_lpm' => $request->has('is_lpm'),
                'is_reviewer' => $wantsReviewer,
                'is_active' => $wantsActive,
            ];

            if ($request->filled('password')) {
                $updateData['password'] = Hash::make($request->password);
            }

            $user->update($updateData);

            Log::info('User updated by admin', [
                'user_id' => $user->id,
                'user_name' => $user->name,
                'user_email' => $user->email,
                'admin_id' => auth()->id(),
                'admin_name' => auth()->user()->name
            ]);

            return redirect()->route('admin.user.index')
                ->with('success', 'User berhasil diperbarui.');
                
        } catch (\Exception $e) {
            Log::error('Error updating user: ' . $e->getMessage());
            
            return redirect()->back()
                ->with('error', 'Terjadi kesalahan saat memperbarui user: ' . $e->getMessage())
                ->withInput();
        }
    }

    public function destroy(User $user)
    {
        try {
            // Jangan biarkan admin menghapus dirinya sendiri
            if ($user->id === auth()->id()) {
                return redirect()->back()
                    ->with('error', 'Anda tidak dapat menghapus akun sendiri.');
            }

            if ($user->is_admin && User::where('is_admin', true)->where('id', '!=', $user->id)->count() === 0) {
                return redirect()->back()
                    ->with('error', 'Tidak dapat menghapus akun Admin terakhir.');
            }

            $userName = $user->name;
            $userEmail = $user->email;

            DB::transaction(function () use ($user) {
                // Tambatkan aplikasi lama yang belum memiliki user_id ke akun lama sebelum soft delete
                PenyusunApplication::whereNull('user_id')
                    ->where('email', $user->email)
                    ->update(['user_id' => $user->id]);

                ReviewerApplication::whereNull('user_id')
                    ->where('email', $user->email)
                    ->update(['user_id' => $user->id]);

                // Lepas penugasan mata kuliah Reviewer untuk pengajuan baru (riwayat review Final Draft tetap utuh)
                $affectedMkIds = MataKuliah::where('reviewer_id', $user->id)->pluck('id');
                $user->assignedMataKuliahs()->detach();

                foreach ($affectedMkIds as $mkId) {
                    $fallbackReviewerId = DB::table('mata_kuliah_reviewer')
                        ->where('mata_kuliah_id', $mkId)
                        ->value('reviewer_id');
                    MataKuliah::whereKey($mkId)->update(['reviewer_id' => $fallbackReviewerId]);
                }

                $user->forceFill([
                    'is_active' => false,
                    'remember_token' => null,
                ])->save();

                $user->delete();
            });

            Log::info('User deleted by admin', [
                'deleted_user_name' => $userName,
                'deleted_user_email' => $userEmail,
                'admin_id' => auth()->id(),
                'admin_name' => auth()->user()->name
            ]);

            return redirect()->route('admin.user.index')
                ->with('success', 'User berhasil dihapus.');
                
        } catch (\Exception $e) {
            Log::error('Error deleting user: ' . $e->getMessage());
            
            return redirect()->back()
                ->with('error', 'Terjadi kesalahan saat menghapus user: ' . $e->getMessage());
        }
    }

    private function normalizeNullable(?string $value): ?string
    {
        $trimmed = $value !== null ? trim($value) : '';
        return $trimmed === '' ? null : $trimmed;
    }
}
