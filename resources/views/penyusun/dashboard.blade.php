@extends('layouts.app')

@section('header')
    <h2 class="font-semibold text-xl text-gray-800 leading-tight">
        Dashboard Penyusun
    </h2>
@endsection

@section('content')
<div class="py-6">
    <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
        <!-- Welcome Card -->
        <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg ring-1 ring-green-100 mb-6">
            <div class="p-6 text-gray-900">
                Selamat datang, {{ auth()->user()->name }}! Anda login sebagai <span class="font-semibold text-green-700">Penyusun</span>.
            </div>
        </div>

        <!-- Banner Konteks Periode Aktif -->
        @if(!isset($activePeriode) || !$activePeriode)
            <div class="mb-6 mx-4 sm:mx-0 bg-amber-50 border-l-4 border-amber-400 p-4 rounded-r-lg shadow-sm">
                <p class="text-sm font-semibold text-amber-900">Belum Ada Periode Penyusunan Aktif</p>
                <p class="text-xs sm:text-sm text-amber-800 mt-1">
                    Saat ini belum ada periode penyusunan modul yang berstatus aktif. Progres siklus baru akan dimulai setelah Admin membuka periode aktif berikutnya.
                </p>
            </div>
        @elseif(!isset($activeApplication) || !$activeApplication)
            <div class="mb-6 mx-4 sm:mx-0 bg-blue-50 border-l-4 border-blue-500 p-4 rounded-r-lg shadow-sm">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div>
                        <p class="text-sm font-semibold text-blue-900">
                            Periode Aktif: {{ $activePeriode->nama_periode }}
                        </p>
                        @if($penyusunApplications->isNotEmpty())
                            <p class="text-xs sm:text-sm text-blue-800 mt-1">
                                Pengajuan Anda untuk periode aktif sedang berstatus
                                <span class="font-semibold">{{ strtoupper($penyusunApplications->first()->status) }}</span>.
                            </p>
                        @else
                            <p class="text-xs sm:text-sm text-blue-800 mt-1">
                                Anda belum memiliki pengajuan penyusunan pada periode aktif ini. Ajukan mata kuliah untuk memulai siklus penyusunan baru.
                            </p>
                        @endif
                    </div>
                    @if($penyusunApplications->isEmpty() || $penyusunApplications->first()->status === 'rejected')
                        <a href="{{ route('penyusun.apply.create') }}"
                           class="inline-flex items-center px-4 py-2 bg-blue-600 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-blue-700 shrink-0">
                            Ajukan Penyusunan Periode Baru
                        </a>
                    @endif
                </div>
            </div>
        @else
            <div class="mb-6 mx-4 sm:mx-0 bg-green-50 border-l-4 border-green-500 p-4 rounded-r-lg shadow-sm">
                <p class="text-sm font-semibold text-green-900">
                    Periode Aktif: {{ $activePeriode->nama_periode }}
                </p>
                <p class="text-xs sm:text-sm text-green-800 mt-1">
                    Mata Kuliah: <span class="font-medium">{{ $activeApplication->mata_kuliah }}</span>
                </p>
            </div>
        @endif

        <!-- Notification Summary -->
        <x-notification-summary :penyusun-applications="$penyusunApplications" />

        <!-- Judul Aksi dengan teks besar dan garis bawah -->
        <div class="mt-6 mb-2 px-4 sm:px-0">
            <div>
                <span class="text-lg font-bold text-gray-700 uppercase block mb-1">Aksi</span>
                <div class="w-full border-b border-gray-300"></div>
            </div>
        </div>

        <!-- Progress Cards -->
        <div class="grid grid-cols-1 md:grid-cols-3 gap-6 px-4 sm:px-0">
            <!-- Card 1: Penyusunan Modul -->
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg ring-1 ring-blue-100">
                <div class="p-6">
                    <div class="flex items-center">
                        <div class="flex-shrink-0">
                            <div class="w-8 h-8 bg-blue-100 rounded-full flex items-center justify-center">
                                <svg class="w-5 h-5 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                                </svg>
                            </div>
                        </div>
                        <div class="ml-4">
                            <h3 class="text-lg font-medium text-gray-900">Penyusunan Modul</h3>
                            <p class="text-sm text-gray-500">Upload modul untuk setiap tahap</p>
                        </div>
                    </div>
                    <div class="mt-4">
                        <a href="{{ route('penyusun.modul.index') }}" class="inline-flex items-center px-4 py-2 bg-blue-600 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-blue-700 focus:bg-blue-700 active:bg-blue-900 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 transition ease-in-out duration-150">
                            Penyusunan Modul
                        </a>
                    </div>
                </div>
            </div>

            <!-- Card 2: Final Draft dan Validasi Modul -->
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg ring-1 ring-purple-100">
                <div class="p-6">
                    <div class="flex items-center">
                        <div class="flex-shrink-0">
                            <div class="w-8 h-8 bg-purple-100 rounded-full flex items-center justify-center">
                                <svg class="w-5 h-5 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                </svg>
                            </div>
                        </div>
                        <div class="ml-4">
                            <h3 class="text-lg font-medium text-gray-900">Final Draft dan Validasi</h3>
                            <p class="text-sm text-gray-500">Upload final draft untuk validasi</p>
                        </div>
                    </div>
                    <div class="mt-4">
                        @php
                            $application = $activeApplication ?? null;
                            $allTahapsValidated = false;
                            if ($application && $application->status === 'approved') {
                                $modulQuery = \App\Models\Modul::where('penyusun_application_id', $application->id)
                                    ->where('status', 'approved');
                                if ($application->periode_id) {
                                    $modulQuery->whereHas('tahapPenyusunan', fn ($q) => $q->where('periode_id', $application->periode_id));
                                }
                                $allTahapsValidated = $modulQuery->count() >= 4;
                            }
                        @endphp
                        
                        @if($allTahapsValidated)
                            <a href="{{ route('penyusun.final-draft.index') }}" class="inline-flex items-center px-4 py-2 bg-purple-600 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-purple-700 focus:bg-purple-700 active:bg-purple-900 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 transition ease-in-out duration-150">
                                Ajukan Final Draft
                            </a>
                        @else
                            <span class="inline-flex items-center px-4 py-2 bg-gray-300 border border-transparent rounded-md font-semibold text-xs text-gray-500 uppercase tracking-widest cursor-not-allowed">
                                Belum Tersedia
                            </span>
                            <p class="text-xs text-gray-400 mt-1">Semua tahap harus divalidasi terlebih dahulu</p>
                        @endif
                    </div>
                </div>
            </div>

            <!-- Card 3: Publikasi Modul -->
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg ring-1 ring-gray-100">
                <div class="p-6">
                    <div class="flex items-center">
                        <div class="flex-shrink-0">
                            <div class="w-8 h-8 bg-gray-100 rounded-full flex items-center justify-center">
                                <svg class="w-5 h-5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.746 0 3.332.477 4.5 1.253v13C19.832 18.477 18.246 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"></path>
                                </svg>
                            </div>
                        </div>
                        <div class="ml-4">
                            <h3 class="text-lg font-medium text-gray-900">Publikasi Modul</h3>
                            <p class="text-sm text-gray-500">Modul yang sudah divalidasi</p>
                        </div>
                    </div>
                    <div class="mt-4">
                        @php
                            $canPublish = false;
                            $publicationStatus = 'Belum Tersedia';
                            
                            foreach($penyusunApplications as $application) {
                                $finalDraft = $application->finalDrafts->first();
                                $publication = $application->publicationModuls->first();
                                
                                if ($finalDraft && 
                                    (($finalDraft->status == 'approved') || 
                                     ($finalDraft->status == 'pending' && $finalDraft->isLpmValidated()))) {
                                    $canPublish = true;
                                    if ($publication) {
                                        if ($publication->status == 'approved') {
                                            $publicationStatus = 'Disetujui';
                                        } elseif ($publication->status == 'rejected') {
                                            $publicationStatus = 'Ditolak';
                                        } else {
                                            $publicationStatus = 'Menunggu Validasi';
                                        }
                                    } else {
                                        $publicationStatus = 'Siap Upload';
                                    }
                                    break;
                                }
                            }
                        @endphp
                        
                        <div class="items-center justify-between mb-2">
                            <span class="text-sm text-gray-500">Status:</span>
                            <span class="text-sm font-medium 
                                @if($publicationStatus == 'Disetujui') text-green-600
                                @elseif($publicationStatus == 'Ditolak') text-red-600
                                @elseif($publicationStatus == 'Siap Upload') text-blue-600
                                @elseif($publicationStatus == 'Menunggu Validasi') text-yellow-600
                                @else text-gray-500 @endif">
                                {{ $publicationStatus }}
                            </span>
                        </div>
                        
                        @if($canPublish)
                            <a href="{{ route('penyusun.publication.index') }}" 
                               class="inline-flex items-center px-3 py-2 border border-transparent text-sm leading-4 font-medium rounded-md text-white bg-blue-600 hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500">
                                Kirim Bukti Publikasi
                            </a>
                        @else
                            <span class="inline-flex items-center px-3 py-2 border border-gray-300 text-sm leading-4 font-medium rounded-md text-gray-500 bg-gray-100 cursor-not-allowed">
                                Belum Tersedia
                            </span>
                            <p class="text-xs text-gray-400 mt-1">Final draft harus disetujui admin dan LPM</p>
                        @endif
                    </div>
                </div>
            </div>
        </div>

        @if(isset($archivedApplications) && $archivedApplications->isNotEmpty())
            <div class="mt-8 px-4 sm:px-0">
                <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg ring-1 ring-gray-200">
                    <div class="p-6">
                        <div class="flex items-center justify-between mb-4">
                            <div>
                                <h3 class="text-lg font-semibold text-gray-900">Riwayat Periode Sebelumnya (Arsip)</h3>
                                <p class="text-xs sm:text-sm text-gray-500">Data siklus penyusunan yang telah diarsipkan bersifat read-only.</p>
                            </div>
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-700">
                                {{ $archivedApplications->count() }} arsip
                            </span>
                        </div>

                        <div class="space-y-3">
                            @foreach($archivedApplications as $archivedApp)
                                @php
                                    $archivedFinalDraft = $archivedApp->finalDrafts->first();
                                    $archivedPublication = $archivedApp->publicationModuls->first();
                                    $archivedApprovedModuls = $archivedApp->moduls->where('status', 'approved')->count();
                                @endphp
                                <div class="border border-gray-200 rounded-lg p-4 bg-gray-50 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                                    <div>
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="text-sm font-semibold text-gray-900">
                                                {{ $archivedApp->periode?->nama_periode ?? 'Periode Sebelumnya' }}
                                            </span>
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-gray-200 text-gray-700">
                                                Arsip (Read-Only)
                                            </span>
                                        </div>
                                        <p class="text-sm text-gray-700 mt-1">{{ $archivedApp->mata_kuliah }}</p>
                                        <p class="text-xs text-gray-500 mt-0.5">
                                            Modul disetujui: {{ $archivedApprovedModuls }}
                                            @if($archivedFinalDraft)
                                                • Final Draft: {{ $archivedFinalDraft->status }}
                                            @endif
                                            @if($archivedPublication)
                                                • Publikasi: {{ $archivedPublication->status }}
                                            @endif
                                        </p>
                                    </div>
                                    <div class="flex flex-wrap gap-2">
                                        @if($archivedFinalDraft)
                                            <a href="{{ route('penyusun.final-draft.show', $archivedFinalDraft) }}"
                                               class="inline-flex items-center px-3 py-1.5 border border-gray-300 rounded-md text-xs font-medium text-gray-700 bg-white hover:bg-gray-100">
                                                Lihat Final Draft
                                            </a>
                                        @endif
                                        @if($archivedPublication)
                                            <a href="{{ route('penyusun.publication.show', $archivedPublication) }}"
                                               class="inline-flex items-center px-3 py-1.5 border border-gray-300 rounded-md text-xs font-medium text-gray-700 bg-white hover:bg-gray-100">
                                                Lihat Publikasi
                                            </a>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>
        @endif
    </div>
</div>
@endsection


