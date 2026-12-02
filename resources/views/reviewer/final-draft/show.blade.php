@extends('layouts.app')

@section('header')
    <h2 class="font-semibold text-xl text-gray-800 leading-tight">
        Tinjau Final Draft Modul
    </h2>
@endsection

@section('content')
<div class="py-4 sm:py-6">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">

        <!-- Back Button -->
        <div class="mb-4">
            <a href="{{ route('reviewer.final-draft.index') }}" class="inline-flex items-center text-sm font-medium text-gray-600 hover:text-gray-900">
                <svg class="w-5 h-5 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path>
                </svg>
                Kembali ke Daftar Pekerjaan
            </a>
        </div>

        @if(session('success'))
            <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded mb-4">
                {{ session('success') }}
            </div>
        @endif

        @if(session('error'))
            <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-4">
                {{ session('error') }}
            </div>
        @endif

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <!-- Left Column: Draft Details -->
            <div class="bg-white shadow-sm sm:rounded-lg border border-gray-200 p-6 lg:col-span-2">
                <h3 class="text-lg font-semibold text-gray-900 mb-4 pb-2 border-b border-gray-100">Informasi Modul Ajar</h3>

                <div class="space-y-4 mb-6">
                    <div>
                        <span class="block text-xs font-semibold text-gray-500 uppercase">Judul Modul</span>
                        <span class="text-base font-semibold text-gray-900">{{ $finalDraft->judul_modul }}</span>
                    </div>
                    <div>
                        <span class="block text-xs font-semibold text-gray-500 uppercase">Deskripsi / Abstrak Modul</span>
                        <p class="text-sm text-gray-700 mt-1 whitespace-pre-line">{{ $finalDraft->deskripsi_modul ?: 'Tidak ada deskripsi.' }}</p>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <span class="block text-xs font-semibold text-gray-500 uppercase">Mata Kuliah</span>
                            <span class="text-sm font-medium text-gray-900">{{ $finalDraft->mataKuliah->nama_mata_kuliah }}</span>
                        </div>
                        <div>
                            <span class="block text-xs font-semibold text-gray-500 uppercase">Jurusan</span>
                            <span class="text-sm font-medium text-gray-900">{{ $finalDraft->mataKuliah->jurusan->nama_jurusan }}</span>
                        </div>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <span class="block text-xs font-semibold text-gray-500 uppercase">Penyusun</span>
                            <span class="text-sm font-medium text-gray-900">{{ $finalDraft->penyusunApplication->nama_penyusun }}</span>
                        </div>
                        <div>
                            <span class="block text-xs font-semibold text-gray-500 uppercase">NIDN Penyusun</span>
                            <span class="text-sm font-medium text-gray-900">{{ $finalDraft->penyusunApplication->nidn }}</span>
                        </div>
                    </div>
                    <div>
                        <span class="block text-xs font-semibold text-gray-500 uppercase">Tanggal Diunggah</span>
                        <span class="text-sm font-medium text-gray-900">{{ $finalDraft->uploaded_at->format('d F Y - H:i') }} WIB</span>
                    </div>
                </div>

                <div class="bg-gray-50 rounded-xl p-6 border border-gray-200">
                    <h4 class="text-sm font-semibold text-gray-900 mb-2">Berkas Dokumen Final Draft (Versi {{ $finalDraft->current_version ?? 1 }})</h4>
                    <p class="text-xs text-gray-500 mb-4">Silakan unduh berkas final draft di bawah ini untuk diperiksa keilmuan dan format penulisannya.</p>

                    <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between bg-white border border-gray-200 p-4 rounded-lg">
                        <div class="flex items-center space-x-3 mb-3 sm:mb-0">
                            <svg class="h-8 w-8 text-blue-500 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                            </svg>
                            <div class="max-w-[250px] sm:max-w-[400px]">
                                <span class="block text-sm font-semibold text-gray-900 truncate" title="{{ $finalDraft->file_name }}">{{ $finalDraft->file_name }}</span>
                                <span class="block text-xs text-gray-400">Word Document (.doc / .docx)</span>
                            </div>
                        </div>
                        <a href="{{ route('reviewer.final-draft.download', $finalDraft) }}"
                           class="w-full sm:w-auto inline-flex items-center justify-center px-4 py-2 border border-transparent text-sm font-medium rounded-md text-white bg-blue-600 hover:bg-blue-700 shadow-sm transition">
                            Unduh Dokumen
                        </a>
                    </div>
                </div>
            </div>

            <!-- Right Column: Blind Review Task & Actions -->
            <div class="bg-white shadow-sm sm:rounded-lg border border-gray-200 p-6">
                <h3 class="text-lg font-semibold text-gray-900 mb-1">Status & Penilaian Anda</h3>
                <p class="text-xs text-gray-500 mb-4 pb-2 border-b border-gray-100">
                    Versi Dokumen: v{{ $finalDraft->current_version ?? 1 }} &bull; Putaran Review: {{ $finalDraft->current_round ?? 1 }} (Blind Review)
                </p>

                @if($finalDraft->isArchivedPeriode())
                    <div class="mb-4 p-3 bg-gray-100 border border-gray-300 rounded-lg text-xs text-gray-700">
                        Periode penyusunan ini telah diarsipkan. Dokumen bersifat read-only.
                    </div>
                @endif

                @if($myReview->isPending() && $finalDraft->status === 'pending_review' && !$finalDraft->isArchivedPeriode())
                    <form method="POST" action="{{ route('reviewer.final-draft.validate', $finalDraft) }}" x-data="{ decision: '{{ old('status', 'approved') }}' }">
                        @csrf
                        <div class="space-y-6">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Keputusan Review Anda</label>
                                <div class="grid grid-cols-1 gap-2.5">
                                    <label class="flex items-center p-3 border rounded-lg cursor-pointer transition-colors" :class="decision === 'approved' ? 'border-green-500 bg-green-50 text-green-700' : 'border-gray-200 text-gray-600 hover:bg-gray-50'">
                                        <input type="radio" name="status" value="approved" class="sr-only" x-model="decision" />
                                        <svg class="w-5 h-5 mr-2 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                        </svg>
                                        <span class="text-xs font-semibold">Setujui (Approve)</span>
                                    </label>
                                    <label class="flex items-center p-3 border rounded-lg cursor-pointer transition-colors" :class="decision === 'revision' ? 'border-orange-500 bg-orange-50 text-orange-700' : 'border-gray-200 text-gray-600 hover:bg-gray-50'">
                                        <input type="radio" name="status" value="revision" class="sr-only" x-model="decision" />
                                        <svg class="w-5 h-5 mr-2 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path>
                                        </svg>
                                        <span class="text-xs font-semibold">Minta Revisi (Perbaikan)</span>
                                    </label>
                                    <label class="flex items-center p-3 border rounded-lg cursor-pointer transition-colors" :class="decision === 'rejected' ? 'border-red-500 bg-red-50 text-red-700' : 'border-gray-200 text-gray-600 hover:bg-gray-50'">
                                        <input type="radio" name="status" value="rejected" class="sr-only" x-model="decision" />
                                        <svg class="w-5 h-5 mr-2 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2m7-2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                        </svg>
                                        <span class="text-xs font-semibold">Tolak (Reject)</span>
                                    </label>
                                </div>
                            </div>

                            <div>
                                <label for="catatan_reviewer" class="block text-sm font-medium text-gray-700 mb-1">
                                    Catatan Review Anda
                                    <span class="text-xs text-red-500 font-normal" x-show="decision === 'revision' || decision === 'rejected'">*wajib diisi untuk revisi/penolakan</span>
                                </label>
                                <textarea id="catatan_reviewer" name="catatan_reviewer" rows="4"
                                    class="w-full border-gray-300 rounded-md focus:ring-blue-500 focus:border-blue-500 text-sm"
                                    placeholder="Tuliskan catatan review Anda di sini..."
                                    :required="decision === 'revision' || decision === 'rejected'">{{ old('catatan_reviewer') }}</textarea>
                                <x-input-error :messages="$errors->get('catatan_reviewer')" class="mt-1" />
                            </div>

                            <button type="submit"
                                    :class="decision === 'approved' ? 'bg-green-600 hover:bg-green-700 focus:ring-green-500' : (decision === 'revision' ? 'bg-orange-600 hover:bg-orange-700 focus:ring-orange-500' : 'bg-red-600 hover:bg-red-700 focus:ring-red-500')"
                                    class="w-full inline-flex justify-center items-center px-4 py-2.5 text-white font-medium rounded-md text-sm shadow-sm transition focus:outline-none focus:ring-2 focus:ring-offset-2">
                                Simpan & Kirim Penilaian
                            </button>
                        </div>
                    </form>
                @else
                    <div class="space-y-4">
                        <div class="border rounded-lg p-4 bg-gray-50">
                            <h4 class="text-xs font-semibold text-gray-500 uppercase mb-2">Keputusan Anda</h4>
                            @if($myReview->isApproved())
                                <span class="inline-flex px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800">Anda Menyetujui (v{{ $myReview->document_version }})</span>
                            @elseif($myReview->isRevisionRequested())
                                <span class="inline-flex px-2.5 py-0.5 rounded-full text-xs font-medium bg-orange-100 text-orange-800">Anda Meminta Revisi (v{{ $myReview->document_version }})</span>
                            @elseif($myReview->isRejected())
                                <span class="inline-flex px-2.5 py-0.5 rounded-full text-xs font-medium bg-red-100 text-red-800">Anda Menolak (v{{ $myReview->document_version }})</span>
                            @else
                                <span class="inline-flex px-2.5 py-0.5 rounded-full text-xs font-medium bg-yellow-100 text-yellow-800">Menunggu Review</span>
                            @endif

                            @if($myReview->reviewed_at)
                                <div class="text-xs text-gray-500 mt-2">Waktu: {{ $myReview->reviewed_at->format('d M Y H:i') }}</div>
                            @endif

                            @if($myReview->catatan)
                                <div class="mt-3 border-t border-gray-200 pt-2">
                                    <span class="block text-xs font-semibold text-gray-500 uppercase">Catatan Anda:</span>
                                    <p class="text-xs text-gray-700 mt-1 italic">"{{ $myReview->catatan }}"</p>
                                </div>
                            @endif
                        </div>

                        @if($finalDraft->status === 'pending_review')
                            <div class="p-3 bg-blue-50 border border-blue-200 rounded-lg text-xs text-blue-800">
                                Penilaian Anda sudah tercatat. Sistem sedang menunggu hasil penilaian dari Reviewer lainnya (Wait-All).
                            </div>
                        @endif
                    </div>
                @endif

                @if($myHistories->isNotEmpty())
                    <div class="mt-6 pt-4 border-t border-gray-200">
                        <h4 class="text-xs font-semibold text-gray-500 uppercase mb-2">Riwayat Penilaian Anda</h4>
                        <div class="space-y-2 max-h-48 overflow-y-auto">
                            @foreach($myHistories as $hist)
                                <div class="text-xs bg-gray-50 border border-gray-200 rounded p-2">
                                    <div class="flex justify-between font-medium text-gray-800">
                                        <span>Putaran {{ $hist->round }} (v{{ $hist->document_version }}): {{ ucfirst($hist->decision) }}</span>
                                        <span class="text-gray-400">{{ $hist->created_at?->format('d M Y H:i') }}</span>
                                    </div>
                                    @if($hist->catatan)
                                        <p class="text-gray-600 italic mt-1">"{{ $hist->catatan }}"</p>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>
        </div>

    </div>
</div>
@endsection
