@extends('emails.layouts.sipemo', ['subject' => 'Revisi Final Draft Modul Menunggu Review Ulang'])

@section('content')
    <div class="greeting">Yth. {{ $namaReviewer }}</div>

    <p>Penyusun telah mengunggah dokumen revisi <strong>Final Draft Modul</strong> berdasarkan permintaan revisi pada putaran sebelumnya.</p>

    <div style="text-align: center;">
        <span class="badge badge-info">Review Ulang &bull; Versi {{ $versiDokumen }} (Putaran {{ $putaran }})</span>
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

    <p>Silakan masuk ke aplikasi SIPeMo untuk meninjau dokumen versi terbaru dan memberikan keputusan review Anda.</p>

    <div class="button-wrapper">
        <a href="{{ $reviewUrl ?? url('/reviewer/final-draft') }}" class="btn-primary">Tinjau Revisi</a>
    </div>
@endsection
