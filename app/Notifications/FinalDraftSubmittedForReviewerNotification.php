<?php

namespace App\Notifications;

use App\Models\FinalDraft;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class FinalDraftSubmittedForReviewerNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public FinalDraft $finalDraft;

    public function __construct(FinalDraft $finalDraft)
    {
        $this->afterCommit();
        $this->finalDraft = $finalDraft;
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mataKuliah = $this->finalDraft->mataKuliah?->nama_mata_kuliah
            ?? $this->finalDraft->penyusunApplication?->mata_kuliah
            ?? 'Mata Kuliah Modul';
        $namaPenyusun = $this->finalDraft->penyusunApplication?->nama_penyusun ?? 'Penyusun';

        return (new MailMessage)
            ->subject('[SIPeMo] Tugas Review Final Draft Modul Baru')
            ->view('emails.final_draft_submitted_for_reviewer', [
                'namaReviewer' => $notifiable->name ?? 'Reviewer',
                'namaPenyusun' => $namaPenyusun,
                'mataKuliah' => $mataKuliah,
                'judulModul' => $this->finalDraft->judul_modul,
                'versiDokumen' => $this->finalDraft->current_version ?? 1,
                'reviewUrl' => url('/reviewer/final-draft/' . $this->finalDraft->id),
            ]);
    }
}
