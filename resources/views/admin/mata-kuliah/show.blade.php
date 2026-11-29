@extends('layouts.app')

@section('header')
    <div class="flex justify-between items-center">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            Detail Mata Kuliah: {{ $mataKuliah->nama_mata_kuliah }}
        </h2>
        <div class="flex space-x-2">
            <a href="{{ route('admin.mata-kuliah.edit', $mataKuliah) }}" class="bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-2 px-4 rounded">
                Edit
            </a>
            <a href="{{ route('admin.mata-kuliah.index') }}" class="bg-gray-600 hover:bg-gray-700 text-white font-bold py-2 px-4 rounded">
                Kembali
            </a>
        </div>
    </div>
@endsection

@section('content')
<div class="py-6">
    <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
        <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
            <div class="p-6">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div>
                        <h3 class="text-lg font-medium text-gray-900 mb-4">Informasi Mata Kuliah</h3>
                        <dl class="space-y-3">
                            <div>
                                <dt class="text-sm font-medium text-gray-500">Kode Mata Kuliah</dt>
                                <dd class="text-sm text-gray-900">{{ $mataKuliah->kode_mata_kuliah }}</dd>
                            </div>
                            <div>
                                <dt class="text-sm font-medium text-gray-500">Nama Mata Kuliah</dt>
                                <dd class="text-sm text-gray-900">{{ $mataKuliah->nama_mata_kuliah }}</dd>
                            </div>
                            <div>
                                <dt class="text-sm font-medium text-gray-500">Jurusan</dt>
                                <dd class="text-sm text-gray-900">{{ $mataKuliah->jurusan->nama_jurusan }} ({{ $mataKuliah->jurusan->kode_jurusan }})</dd>
                            </div>
                            <div>
                                <dt class="text-sm font-medium text-gray-500">Semester</dt>
                                <dd class="text-sm text-gray-900">Semester {{ $mataKuliah->semester }}</dd>
                            </div>
                            <div>
                                <dt class="text-sm font-medium text-gray-500">SKS</dt>
                                <dd class="text-sm text-gray-900">{{ $mataKuliah->sks }} SKS</dd>
                            </div>
                            <div>
                                <dt class="text-sm font-medium text-gray-500">Deskripsi</dt>
                                <dd class="text-sm text-gray-900">{{ $mataKuliah->deskripsi ?: 'Tidak ada deskripsi' }}</dd>
                            </div>
                        </dl>
                    </div>
                    
                    <div>
                        <h3 class="text-lg font-medium text-gray-900 mb-4">Informasi Jurusan</h3>
                        <div class="border rounded-lg p-4">
                            <h4 class="font-medium text-gray-900">{{ $mataKuliah->jurusan->nama_jurusan }}</h4>
                            <p class="text-sm text-gray-600 mt-1">{{ $mataKuliah->jurusan->kode_jurusan }}</p>
                            @if($mataKuliah->jurusan->deskripsi)
                                <p class="text-sm text-gray-700 mt-2">{{ $mataKuliah->jurusan->deskripsi }}</p>
                            @endif
                        </div>
                    </div>
                </div>

                <!-- Manajemen Multiple Reviewer -->
                <div class="mt-8 pt-6 border-t border-gray-200">
                    @if(session('success'))
                        <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded mb-4 text-sm">
                            {{ session('success') }}
                        </div>
                    @endif
                    @if(session('error'))
                        <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-4 text-sm">
                            {{ session('error') }}
                        </div>
                    @endif

                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between mb-4">
                        <div>
                            <h3 class="text-lg font-medium text-gray-900">Penugasan Reviewer ({{ $mataKuliah->reviewers->count() }} Reviewer)</h3>
                            <p class="text-xs text-gray-500 mt-1">Perubahan daftar Reviewer hanya berlaku untuk pengajuan Final Draft baru dan tidak mengubah snapshot Final Draft yang sedang berjalan.</p>
                        </div>
                    </div>

                    <!-- Daftar Reviewer Saat Ini -->
                    <div class="mb-6">
                        <h4 class="text-sm font-semibold text-gray-700 mb-2">Reviewer Ditugaskan Saat Ini</h4>
                        @if($mataKuliah->reviewers->isEmpty())
                            <div class="p-4 bg-yellow-50 border border-yellow-200 rounded-lg text-sm text-yellow-800">
                                Belum ada Reviewer yang ditugaskan. Minimal satu Reviewer harus ditugaskan sebelum Penyusun dapat mengajukan Final Draft.
                            </div>
                        @else
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                                @foreach($mataKuliah->reviewers as $rev)
                                    <div class="flex items-center justify-between p-3 bg-gray-50 border border-gray-200 rounded-lg">
                                        <div>
                                            <div class="text-sm font-medium text-gray-900">{{ $rev->name }}</div>
                                            <div class="text-xs text-gray-500">{{ $rev->email }}</div>
                                        </div>
                                        @if($mataKuliah->reviewers->count() > 1)
                                            <form method="POST" action="{{ route('admin.mata-kuliah.remove-reviewer', [$mataKuliah, $rev]) }}" onsubmit="return confirm('Hapus reviewer ini dari penugasan mata kuliah?');">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="px-2.5 py-1 text-xs font-medium text-red-700 bg-red-100 hover:bg-red-200 rounded">
                                                    Hapus
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>

                    <!-- Form Tambah / Sinkronisasi Banyak Reviewer -->
                    <form method="POST" action="{{ route('admin.mata-kuliah.assign-reviewers', $mataKuliah) }}" class="bg-gray-50 border border-gray-200 rounded-lg p-4">
                        @csrf
                        <h4 class="text-sm font-semibold text-gray-800 mb-3">Pilih Reviewer yang Ditugaskan (Minimal 1)</h4>
                        @if($eligibleReviewers->isEmpty())
                            <p class="text-sm text-gray-500 italic">Belum ada akun Reviewer aktif yang telah disetujui Admin.</p>
                        @else
                            @php $assignedIds = $mataKuliah->reviewers->pluck('id')->all(); @endphp
                            <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-3 mb-4">
                                @foreach($eligibleReviewers as $rev)
                                    <label class="flex items-start p-2.5 bg-white border border-gray-200 rounded hover:border-blue-400 cursor-pointer">
                                        <input type="checkbox" name="reviewer_ids[]" value="{{ $rev->id }}"
                                            class="h-4 w-4 text-blue-600 border-gray-300 rounded focus:ring-blue-500 mt-0.5"
                                            {{ in_array($rev->id, old('reviewer_ids', $assignedIds)) ? 'checked' : '' }}>
                                        <span class="ml-2 text-xs">
                                            <span class="block font-semibold text-gray-900">{{ $rev->name }}</span>
                                            <span class="block text-gray-500">{{ $rev->email }}</span>
                                        </span>
                                    </label>
                                @endforeach
                            </div>
                            <button type="submit" class="inline-flex items-center px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white text-sm font-medium rounded-md shadow-sm transition">
                                Simpan Penugasan Reviewer
                            </button>
                        @endif
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
