@extends('emails.layouts.sipemo', ['subject' => 'Tugas Review Final Draft Modul Baru'])

@section('content')
    <div class="greeting">Yth. {{ $namaReviewer }}</div>

    <p>Anda mendapatkan tugas untuk meninjau dokumen <strong>Final Draft Modul</strong> baru pada sistem SIPeMo.</p>

    <div style="text-align: center;">
        <span class="badge badge-info">Menunggu Review (Versi {{ $versiDokumen }})</span>
    </div>

    <div class="card-details">
        <table>
            <tr>
                <td class="label">Mata Kuliah:</td>
                <td class="value">{{ $mataKuliah }}</td>
            </tr>
            @if(!empty($judulModul))
            <tr>
                <td class="label">Judul Modul:</td>
                <td class="value">{{ $judulModul }}</td>
            </tr>
            @endif
            <tr>
                <td class="label">Penyusun:</td>
                <td class="value">{{ $namaPenyusun }}</td>
            </tr>
        </table>
    </div>

    <p>Silakan masuk ke aplikasi SIPeMo untuk mengunduh dokumen Final Draft dan memberikan penilaian Anda secara independen.</p>

    <div class="button-wrapper">
        <a href="{{ $reviewUrl ?? url('/reviewer/final-draft') }}" class="btn-primary">Buka Tugas Review</a>
    </div>
@endsection
