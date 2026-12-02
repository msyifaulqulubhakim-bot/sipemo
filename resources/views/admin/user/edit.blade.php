@extends('layouts.app')

@section('header')
    <h2 class="font-semibold text-xl text-gray-800 leading-tight">
        Edit User
    </h2>
@endsection

@section('content')
<div class="py-6">
    <div class="max-w-3xl mx-auto sm:px-6 lg:px-8">
        <!-- Form Card -->
        <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg ring-1 ring-gray-200">
            <div class="p-6">
                <form action="{{ route('admin.user.update', $user) }}" method="POST">
                    @csrf
                    @method('PUT')
                    
                    <!-- Nama -->
                    <div class="mb-6">
                        <label for="name" class="block text-sm font-medium text-gray-700 mb-2">
                            Nama <span class="text-red-500">*</span>
                        </label>
                        <input type="text" 
                               name="name" 
                               id="name" 
                               value="{{ old('name', $user->name) }}"
                               class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:ring-indigo-500 focus:border-indigo-500 sm:text-sm @error('name') border-red-300 @enderror"
                               placeholder="Masukkan nama lengkap"
                               required>
                        @error('name')
                            <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <!-- Email -->
                    <div class="mb-6">
                        <label for="email" class="block text-sm font-medium text-gray-700 mb-2">
                            Email <span class="text-red-500">*</span>
                        </label>
                        <input type="email" 
                               name="email" 
                               id="email" 
                               value="{{ old('email', $user->email) }}"
                               class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:ring-indigo-500 focus:border-indigo-500 sm:text-sm @error('email') border-red-300 @enderror"
                               placeholder="Masukkan email"
                               required>
                        @error('email')
                            <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <!-- Identitas Login & Sumber Autentikasi -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-6">
                        <div>
                            <label for="username" class="block text-sm font-medium text-gray-700 mb-2">
                                Username Internal (Admin PJJ / LPM)
                            </label>
                            <input type="text"
                                   name="username"
                                   id="username"
                                   value="{{ old('username', $user->username) }}"
                                   class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:ring-indigo-500 focus:border-indigo-500 sm:text-sm @error('username') border-red-300 @enderror"
                                   placeholder="Contoh: admin_pjj atau lpm">
                            @error('username')
                                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                        <div>
                            <label for="auth_source" class="block text-sm font-medium text-gray-700 mb-2">
                                Sumber Autentikasi <span class="text-red-500">*</span>
                            </label>
                            <select name="auth_source" id="auth_source" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:ring-indigo-500 focus:border-indigo-500 sm:text-sm">
                                <option value="local" {{ old('auth_source', $user->auth_source) === 'local' ? 'selected' : '' }}>Lokal (Password SIPeMo)</option>
                                <option value="portal" {{ old('auth_source', $user->auth_source) === 'portal' ? 'selected' : '' }}>Portal Kampus</option>
                            </select>
                            @error('auth_source')
                                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                        <div>
                            <label for="nip" class="block text-sm font-medium text-gray-700 mb-2">
                                NIP
                            </label>
                            <input type="text"
                                   name="nip"
                                   id="nip"
                                   value="{{ old('nip', $user->nip) }}"
                                   class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:ring-indigo-500 focus:border-indigo-500 sm:text-sm @error('nip') border-red-300 @enderror"
                                   placeholder="Angka NIP">
                            @error('nip')
                                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                        <div>
                            <label for="nidn" class="block text-sm font-medium text-gray-700 mb-2">
                                NIDN
                            </label>
                            <input type="text"
                                   name="nidn"
                                   id="nidn"
                                   value="{{ old('nidn', $user->nidn) }}"
                                   class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:ring-indigo-500 focus:border-indigo-500 sm:text-sm @error('nidn') border-red-300 @enderror"
                                   placeholder="Angka NIDN">
                            @error('nidn')
                                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                    <!-- Status Aktif -->
                    <div class="mb-6">
                        <input type="hidden" name="is_active" value="0">
                        <label class="flex items-center">
                            <input type="checkbox"
                                   name="is_active"
                                   value="1"
                                   {{ old('is_active', $user->isActiveAccount() ? '1' : '0') == '1' ? 'checked' : '' }}
                                   class="focus:ring-indigo-500 h-4 w-4 text-indigo-600 border-gray-300 rounded">
                            <span class="ml-2 text-sm text-gray-700 font-medium">Akun Aktif (Dapat Login)</span>
                        </label>
                        @error('is_active')
                            <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <!-- Password -->
                    <div class="mb-6">
                        <label for="password" class="block text-sm font-medium text-gray-700 mb-2">
                            Password Baru
                            <span class="text-gray-500">(Kosongkan jika tidak ingin mengubah)</span>
                        </label>
                        <input type="password" 
                               name="password" 
                               id="password"
                               class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:ring-indigo-500 focus:border-indigo-500 sm:text-sm @error('password') border-red-300 @enderror"
                               placeholder="Masukkan password baru">
                        @error('password')
                            <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <!-- Password Confirmation -->
                    <div class="mb-6">
                        <label for="password_confirmation" class="block text-sm font-medium text-gray-700 mb-2">
                            Konfirmasi Password Baru
                        </label>
                        <input type="password" 
                               name="password_confirmation" 
                               id="password_confirmation"
                               class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:ring-indigo-500 focus:border-indigo-500 sm:text-sm"
                               placeholder="Konfirmasi password baru">
                    </div>

                    <!-- Roles -->
                    <div class="mb-6">
                        <label class="block text-sm font-medium text-gray-700 mb-3">Role</label>
                        <div class="space-y-3">
                            <label class="flex items-center">
                                <input type="checkbox" 
                                       name="is_admin" 
                                       value="1"
                                       {{ old('is_admin', $user->is_admin) ? 'checked' : '' }}
                                       class="focus:ring-indigo-500 h-4 w-4 text-indigo-600 border-gray-300 rounded">
                                <span class="ml-2 text-sm text-gray-700">
                                    Admin
                                    <span class="text-gray-500">(Akses penuh ke sistem)</span>
                                </span>
                            </label>
                            <label class="flex items-center">
                                <input type="checkbox" 
                                       name="is_penyusun" 
                                       value="1"
                                       {{ old('is_penyusun', $user->is_penyusun) ? 'checked' : '' }}
                                       class="focus:ring-indigo-500 h-4 w-4 text-indigo-600 border-gray-300 rounded">
                                <span class="ml-2 text-sm text-gray-700">
                                    Penyusun
                                    <span class="text-gray-500">(Upload dan kelola modul - khusus akun Portal)</span>
                                </span>
                            </label>
                            <label class="flex items-center">
                                <input type="checkbox" 
                                       name="is_lpm" 
                                       value="1"
                                       {{ old('is_lpm', $user->is_lpm) ? 'checked' : '' }}
                                       class="focus:ring-indigo-500 h-4 w-4 text-indigo-600 border-gray-300 rounded">
                                <span class="ml-2 text-sm text-gray-700">
                                    LPM
                                    <span class="text-gray-500">(Validasi final draft)</span>
                                </span>
                            </label>
                            <div>
                                <label class="flex items-center {{ !$hasApprovedReviewerApplication ? 'opacity-60 cursor-not-allowed' : '' }}">
                                    <input type="checkbox"
                                           name="is_reviewer"
                                           value="1"
                                           {{ old('is_reviewer', $user->is_reviewer) ? 'checked' : '' }}
                                           {{ !$hasApprovedReviewerApplication ? 'disabled' : '' }}
                                           class="focus:ring-indigo-500 h-4 w-4 text-indigo-600 border-gray-300 rounded disabled:bg-gray-100">
                                    <span class="ml-2 text-sm text-gray-700">
                                        Reviewer
                                        <span class="text-gray-500">(Review final draft modul)</span>
                                    </span>
                                </label>
                                @if(!$hasApprovedReviewerApplication)
                                    <p class="mt-1 ml-6 text-xs text-amber-700">
                                        @if($latestReviewerApplication && $latestReviewerApplication->status === 'pending')
                                            Role Reviewer tidak dapat diaktifkan karena pendaftaran Reviewer user ini masih menunggu persetujuan Admin.
                                        @elseif($latestReviewerApplication && $latestReviewerApplication->status === 'rejected')
                                            Role Reviewer tidak dapat diaktifkan karena pendaftaran Reviewer user ini berstatus ditolak.
                                        @else
                                            Role Reviewer hanya dapat diberikan kepada user yang memiliki pendaftaran Reviewer yang telah disetujui Admin.
                                        @endif
                                    </p>
                                @endif
                            </div>
                        </div>
                        @error('is_admin')
                            <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                        @error('is_penyusun')
                            <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                        @error('is_reviewer')
                            <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                        <p class="mt-2 text-sm text-gray-500">Pilih minimal satu role untuk user ini.</p>
                    </div>

                    <!-- User Info -->
                    <div class="mb-6 p-4 bg-gray-50 rounded-lg">
                        <h4 class="text-sm font-medium text-gray-900 mb-2">Informasi User</h4>
                        <div class="text-sm text-gray-600">
                            <p><strong>Dibuat:</strong> {{ $user->created_at->format('d M Y H:i') }}</p>
                            <p><strong>Diperbarui:</strong> {{ $user->updated_at->format('d M Y H:i') }}</p>
                        </div>
                    </div>

                    <!-- Submit Buttons -->
                    <div class="flex items-center justify-end space-x-3">
                        <a href="{{ route('admin.user.index') }}" 
                           class="inline-flex items-center px-4 py-2 border border-gray-300 shadow-sm text-sm font-medium rounded-md text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500">
                            Batal
                        </a>
                        <button type="submit" 
                                class="inline-flex items-center px-4 py-2 border border-transparent shadow-sm text-sm font-medium rounded-md text-white bg-indigo-600 hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500">
                            <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                            </svg>
                            Perbarui User
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
