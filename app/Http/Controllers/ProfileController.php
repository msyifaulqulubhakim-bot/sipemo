<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use App\Models\MataKuliah;
use App\Models\PenyusunApplication;
use App\Models\ReviewerApplication;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Illuminate\View\View;

class ProfileController extends Controller
{
    /**
     * Tolak akses halaman profil untuk akun Admin dan LPM.
     */
    private function authorizeNonAdminLpm(Request $request): void
    {
        $user = $request->user();
        if ($user && ($user->is_admin || $user->is_lpm)) {
            abort(403, 'Fitur profil tidak tersedia untuk akun Admin dan LPM.');
        }
    }

    /**
     * Display the user's profile form.
     */
    public function edit(Request $request): View
    {
        $this->authorizeNonAdminLpm($request);

        return view('profile.edit', [
            'user' => $request->user(),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $this->authorizeNonAdminLpm($request);

        $request->user()->fill($request->validated());

        if ($request->user()->isDirty('email')) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        return Redirect::route('profile.edit')->with('status', 'profile-updated');
    }

    /**
     * Delete the user's account.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $this->authorizeNonAdminLpm($request);

        $request->validateWithBag('userDeletion', [
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        Auth::logout();

        DB::transaction(function () use ($user) {
            PenyusunApplication::whereNull('user_id')
                ->where('email', $user->email)
                ->update(['user_id' => $user->id]);

            ReviewerApplication::whereNull('user_id')
                ->where('email', $user->email)
                ->update(['user_id' => $user->id]);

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

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }
}
