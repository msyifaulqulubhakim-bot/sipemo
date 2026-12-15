<?php

namespace App\Http\Controllers;

use App\Models\ReviewerApplication;
use App\Services\UserIdentityService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class ReviewerApplicationController extends Controller
{
    public function create()
    {
        return view('reviewer.daftar');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'nama_reviewer' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'email',
                'max:255',
                function (string $attribute, mixed $value, Closure $fail) {
                    $email = trim((string) $value);

                    $hasPendingActive = ReviewerApplication::where('email', $email)
                        ->where('status', 'pending')
                        ->where(function ($q) {
                            $q->whereNull('user_id')->orWhereHas('user');
                        })
                        ->exists();

                    $hasApprovedActive = ReviewerApplication::where('email', $email)
                        ->where('status', 'approved')
                        ->where(function ($q) {
                            $q->whereHas('user')
                                ->orWhere(function ($legacy) {
                                    $legacy->whereNull('user_id')
                                        ->whereExists(function ($uq) {
                                            $uq->select(DB::raw(1))
                                                ->from('users')
                                                ->whereColumn('users.email', 'reviewer_applications.email')
                                                ->whereNull('users.deleted_at');
                                        });
                                });
                        })
                        ->exists();

                    if ($hasPendingActive || $hasApprovedActive) {
                        $fail('Email ini sudah terdaftar sebagai pendaftaran Reviewer yang masih aktif atau sedang diproses.');
                    }
                },
            ],
            'no_wa' => ['required', 'string', 'max:30', 'regex:/^\d+$/'],
            'nip' => [
                Rule::requiredIf(fn () => $request->boolean('is_asn')),
                'nullable',
                'string',
                'max:32',
                'regex:/^\d+$/',
            ],
            'nidn' => ['required', 'string', 'max:32', 'regex:/^\d+$/'],
            'sertifikasi' => [
                'required',
                'file',
                'mimes:pdf,jpg,jpeg,png',
                'max:5120', // Max 5MB
            ],
            'setuju_informasi' => ['accepted'],
        ]);

        $identityError = app(UserIdentityService::class)->validateApplicationIdentity(
            $validated['email'],
            $validated['nip'] ?? null,
            $validated['nidn']
        );
        if ($identityError !== null) {
            return back()->withErrors(['nidn' => $identityError])->withInput();
        }

        $path = null;
        $fileName = null;
        if ($request->hasFile('sertifikasi')) {
            $file = $request->file('sertifikasi');
            $fileName = time() . '_' . $file->getClientOriginalName();
            $path = $file->storeAs('certifications', $fileName, 'public');
            
            // Verifikasi file tersimpan
            if (!Storage::disk('public')->exists($path) || Storage::disk('public')->size($path) === 0) {
                return back()->withErrors(['sertifikasi' => 'Gagal mengupload file sertifikasi. Silakan coba lagi.'])->withInput();
            }
        }

        $authenticatedUserId = (Auth::check() && strcasecmp(trim((string) Auth::user()->email), trim($validated['email'])) === 0)
            ? Auth::id()
            : null;

        ReviewerApplication::create([
            'user_id' => $authenticatedUserId,
            'nama_reviewer' => $validated['nama_reviewer'],
            'email' => $validated['email'],
            'no_wa' => $validated['no_wa'],
            'nip' => $validated['nip'] ?? null,
            'nidn' => $validated['nidn'],
            'sertifikasi_path' => $path,
            'sertifikasi_name' => $fileName,
            'status' => 'pending',
        ]);

        return redirect()->route('home')->with([
            'status' => 'Pengajuan pendaftaran reviewer berhasil dikirim.',
            'show_modal_reviewer' => true
        ]);
    }
}
