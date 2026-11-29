# Laporan Implementasi Fitur Multiple Reviewer per Modul — SIPeMo

## 1. Ringkasan Implementasi

Fitur **Multiple Reviewer per Modul** telah diimplementasikan secara *end-to-end* pada proyek SIPeMo (Laravel 12, PHP 8.3, MySQL) dengan mempertahankan kompatibilitas penuh terhadap fitur lama (periode & 4 tahap penyusunan, validasi LPM, publikasi, notifikasi email, serta integrasi API kampus) dan menjaga seluruh data pada database utama `sipemo` tetap utuh.

Implementasi ini mencakup penugasan banyak Reviewer per mata kuliah, *immutable snapshot* Reviewer saat pengajuan Final Draft, mekanisme agregasi **Wait-All** dengan prioritas penolakan, **Selective Re-Review** berbasis versi dokumen dan putaran review, perlindungan **Blind Review** di backend, penanganan akun Reviewer nonaktif, integrasi notifikasi email antrean (*queued + afterCommit*), kompatibilitas arsip periode (*read-only*), serta pengujian otomatis terisolasi (`DatabaseTransactions`).

---

## 2. Daftar Seluruh File Baru

1. `database/migrations/2026_11_29_042000_create_multiple_reviewer_tables.php`
2. `app/Models/FinalDraftVersion.php`
3. `app/Models/FinalDraftReview.php`
4. `app/Models/FinalDraftReviewHistory.php`
5. `app/Services/FinalDraftReviewService.php`
6. `app/Notifications/FinalDraftSubmittedForReviewerNotification.php`
7. `app/Notifications/FinalDraftRevisionForReviewerNotification.php`
8. `resources/views/emails/final_draft_submitted_for_reviewer.blade.php`
9. `resources/views/emails/final_draft_revision_for_reviewer.blade.php`
10. `tests/Feature/MultipleReviewerWorkflowTest.php`
11. `laporan-implementasi-multiple-reviewer.md`

---

## 3. Daftar Seluruh File yang Diubah

1. `app/Models/MataKuliah.php` — Relasi `reviewers()` (`BelongsToMany` ke `mata_kuliah_reviewer`).
2. `app/Models/User.php` — Relasi `assignedMataKuliahs()`, `finalDraftReviews()`, dan helper `isActiveReviewer()`.
3. `app/Models/FinalDraft.php` — Kolom `current_version`, `current_round`, relasi `reviews()`, `versions()`, `reviewHistories()`, serta helper `reviewForUser()`, `isArchivedPeriode()`, `hasAllReviewersApproved()`, `isReadyForLpm()`, dan `reviewProgressSummary()`.
4. `app/Services/NotificationService.php` — Method `sendFinalDraftSubmittedToReviewers()` dan `sendFinalDraftRevisionToReviewers()`.
5. `app/Notifications/FinalDraftReviewerValidatedNotification.php` — Penyesuaian subjek untuk status `approved_by_reviewer`, `revision_by_reviewer`, dan `rejected_by_reviewer`.
6. `app/Providers/AppServiceProvider.php` — Penghitungan badge notifikasi navbar Reviewer berdasarkan snapshot `FinalDraftReview` yang masih `pending`.
7. `app/Http/Controllers/Admin/MataKuliahController.php` — Tampilan jumlah reviewer pada daftar MK, serta method `assignReviewers()` dan `removeReviewer()` dengan validasi minimal 1 reviewer aktif yang telah disetujui.
8. `app/Http/Controllers/Admin/ReviewerApplicationAdminController.php` — Sinkronisasi pivot `mata_kuliah_reviewer` tanpa menimpa reviewer lain atau mengubah snapshot berjalan; proteksi riwayat review saat penghapusan.
9. `app/Http/Controllers/Admin/FinalDraftController.php` — Eager loading `reviews.reviewer`, `versions.uploader`, dan `reviewHistories` pada `show()`.
10. `app/Http/Controllers/Reviewer/DashboardController.php` — Statistik dan daftar tugas berbasis snapshot `FinalDraftReview`.
11. `app/Http/Controllers/Reviewer/FinalDraftController.php` — Otorisasi Blind Review berbasis snapshot, aksi `approved`/`revision`/`rejected` melalui `FinalDraftReviewService`, dan proteksi arsip *read-only*.
12. `app/Http/Controllers/Penyusun/FinalDraftController.php` — Pembuatan snapshot saat submit awal, *selective re-review* saat unggah revisi, dan pembatasan catatan internal reviewer.
13. `app/Http/Controllers/Lpm/FinalDraftController.php` — Penegakan syarat `isReadyForLpm()` (seluruh reviewer snapshot menyetujui) dan `!isArchivedPeriode()`.
14. `routes/web.php` — Penambahan route `admin.mata-kuliah.assign-reviewers` dan `admin.mata-kuliah.remove-reviewer`.
15. `resources/views/emails/final_draft_reviewer_validated.blade.php` — Template status hasil putaran (`approved_by_reviewer`, `revision_by_reviewer`, `rejected_by_reviewer`).
16. `resources/views/admin/mata-kuliah/index.blade.php` — Kolom jumlah Reviewer.
17. `resources/views/admin/mata-kuliah/show.blade.php` — UI manajemen Multiple Reviewer per mata kuliah.
18. `resources/views/admin/reviewer/show.blade.php` — Penyesuaian tampilan daftar reviewer per mata kuliah.
19. `resources/views/admin/final-draft/show.blade.php` — Panel monitoring progres snapshot, catatan tiap reviewer, versi dokumen, dan riwayat review (tanpa tombol penggantian reviewer).
20. `resources/views/reviewer/dashboard.blade.php` — Status tugas individual reviewer.
21. `resources/views/reviewer/final-draft/index.blade.php` — Filter & status tugas individual reviewer serta info versi/putaran.
22. `resources/views/reviewer/final-draft/show.blade.php` — Form 3 keputusan (`approved`, `revision`, `rejected`) dan riwayat milik sendiri (Blind Review).
23. `resources/views/penyusun/final-draft/index.blade.php` — Status `revision_by_reviewer`, progres Wait-All, dan tombol unggah revisi.
24. `resources/views/penyusun/final-draft/show.blade.php` — Progres review, catatan resmi hasil putaran, dan riwayat versi dokumen.
25. `resources/views/lpm/final-draft/show.blade.php` — Informasi snapshot reviewer dan penjagaan form validasi LPM.

---

## 4. Penjelasan Perubahan Database

Migration `2026_11_29_042000_create_multiple_reviewer_tables` bersifat **additive / non-destruktif**:
- Menambahkan kolom `current_version` (default `1`) dan `current_round` (default `1`) pada `final_drafts`.
- Membuat 4 tabel baru: `mata_kuliah_reviewer`, `final_draft_versions`, `final_draft_reviews`, dan `final_draft_review_histories`.
- Melakukan *backfill* aman (`insertOrIgnore`) dari `mata_kuliahs.reviewer_id` ke `mata_kuliah_reviewer` untuk 4 mata kuliah yang sudah memiliki reviewer.
- **Kolom lama dipertahankan:** `mata_kuliahs.reviewer_id`, `final_drafts.reviewer_validated_by`, `final_drafts.reviewer_validated_at`, dan `final_drafts.catatan_reviewer` tetap dipertahankan untuk kompatibilitas.

---

## 5. Struktur Tabel dan Relasi

1. **`mata_kuliah_reviewer`**: `id`, `mata_kuliah_id` (FK `mata_kuliahs`, cascade delete), `reviewer_id` (FK `users`, cascade delete), `assigned_by` (FK `users`, nullOnDelete), `timestamps`. Unique constraint `mk_reviewer_unique (mata_kuliah_id, reviewer_id)`.
2. **`final_draft_versions`**: `id`, `final_draft_id` (FK `final_drafts`, restrictOnDelete), `version_number`, `judul_modul`, `deskripsi_modul`, `file_path`, `file_name`, `uploaded_by`, `uploaded_at`, `timestamps`. Unique constraint `(final_draft_id, version_number)`.
3. **`final_draft_reviews`**: `id`, `final_draft_id` (FK `final_drafts`, restrictOnDelete), `reviewer_id` (FK `users`, restrictOnDelete), `task_status` (`pending`/`completed`), `decision` (`approved`/`revision`/`rejected`/null), `catatan`, `round`, `document_version`, `reviewed_at`, `snapshot_at`, `timestamps`. Unique constraint `fd_reviewer_snapshot_unique (final_draft_id, reviewer_id)`.
4. **`final_draft_review_histories`**: `id`, `final_draft_id` (FK `final_drafts`, restrictOnDelete), `final_draft_review_id` (FK `final_draft_reviews`, nullOnDelete), `reviewer_id`, `actor_id`, `round`, `document_version`, `action`, `status_before`, `status_after`, `decision`, `catatan`, `timestamps`.

---

## 6. Penjelasan Snapshot Reviewer

Saat Penyusun mengajukan Final Draft baru melalui `FinalDraftReviewService::createFinalDraftWithSnapshot()`, sistem membaca daftar Reviewer aktif dari `mata_kuliah_reviewer` (minimal 1 Reviewer, jika kosong pengajuan ditolak), lalu mengunci daftar tersebut ke tabel `final_draft_reviews` dengan `snapshot_at`. Perubahan penugasan Reviewer di tingkat mata kuliah setelahnya tidak pernah memodifikasi `final_draft_reviews` yang sudah berjalan, dan tidak tersedia endpoint maupun tombol penggantian Reviewer pada Final Draft berjalan.

---

## 7. Penjelasan Wait-All dan Agregasi Hasil

Pada `FinalDraftReviewService::submitIndividualReview()` (dijalankan di dalam `DB::transaction()` dengan `lockForUpdate()`):
- Setiap Reviewer hanya memperbarui baris `final_draft_reviews` miliknya sendiri.
- Selama masih ada baris `final_draft_reviews` berstatus `task_status = 'pending'`, status `final_drafts` tetap `pending_review` dan tidak diteruskan ke LPM.
- Setelah seluruh Reviewer pada putaran tersebut berstatus `completed`, sistem menghitung hasil akhir dengan prioritas:
  1. Minimal 1 `rejected` → `rejected_by_reviewer`
  2. Tidak ada `rejected`, minimal 1 `revision` → `revision_by_reviewer`
  3. Seluruhnya `approved` → `approved_by_reviewer` (diteruskan ke LPM).

---

## 8. Penjelasan Selective Re-Review

Ketika Final Draft berstatus `revision_by_reviewer` dan Penyusun mengunggah dokumen revisi melalui `FinalDraftReviewService::submitRevision()`:
- `current_version` dan `current_round` bertambah 1, serta record baru disimpan pada `final_draft_versions`.
- Hanya Reviewer dengan `decision === 'revision'` yang di-reset ke `task_status = 'pending'` untuk putaran dan versi terbaru.
- Reviewer yang sebelumnya `approved` tetap mempertahankan status `completed` + `approved` tanpa harus mengulang review.
- Seluruh riwayat putaran sebelumnya tetap tersimpan di `final_draft_review_histories`.

---

## 9. Penjelasan Blind Review dan Otorisasi

- `Reviewer\FinalDraftController` (`index`, `show`, `download`, `validateDraft`) hanya mengizinkan akses apabila `FinalDraftReview` untuk `final_draft_id` dan `Auth::id()` terdaftar.
- Query `show()` hanya memuat `myReview` dan `myHistories` milik `Auth::id()`, tidak pernah mengirimkan catatan atau keputusan Reviewer lain ke view.
- Admin dapat memantau seluruh review pada `admin/final-draft/{id}`.
- Penyusun hanya menerima progres ringkas (`completed / total`) selama review berjalan dan catatan resmi hasil putaran setelah putaran selesai.
- LPM hanya dapat memvalidasi apabila `FinalDraft::isReadyForLpm()` bernilai `true`.

---

## 10. Penjelasan Penanganan Reviewer Nonaktif

- `ReviewerMiddleware` dan `FinalDraftReviewService::submitIndividualReview()` menolak akses jika `is_reviewer` bernilai `false`.
- Tugas review di `final_draft_reviews` tetap berstatus `pending` tanpa penggantian otomatis dan tanpa dianggap menyetujui/menolak.
- Saat akun Reviewer diaktifkan kembali (`is_reviewer = true`), Reviewer langsung dapat melanjutkan tugas review yang masih menunggu.

---

## 11. Penjelasan Notifikasi Email

- `FinalDraftSubmittedForReviewerNotification` (`ShouldQueue`, `afterCommit()`) dikirim ke seluruh Reviewer dalam snapshot saat Final Draft baru diajukan.
- `FinalDraftRevisionForReviewerNotification` (`ShouldQueue`, `afterCommit()`) dikirim **hanya** kepada Reviewer yang meminta revisi saat revisi diunggah, tanpa membocorkan catatan Reviewer lain.
- `NotificationService` membungkus pengiriman dalam `try-catch` sehingga kegagalan mail tidak membatalkan transaksi database Final Draft atau hasil review.

---

## 12. Penjelasan Integrasi Periode dan Arsip

- Method `FinalDraft::isArchivedPeriode()` memeriksa status periode pada `penyusunApplication->periode`.
- Jika periode berstatus `archived`, seluruh halaman tetap dapat diakses secara *read-only* oleh Admin, LPM, Reviewer terkait, dan Penyusun pemilik, sedangkan seluruh aksi mutasi (submit review, unggah revisi, validasi LPM) ditolak di backend.
- Aturan 4 tahap penyusunan per periode dan aktivasi manual tahap tetap utuh.

---

## 13. Hasil Seluruh Pengujian

Seluruh test suite PHPUnit dijalankan menggunakan `DatabaseTransactions` (otomatis rollback, tidak mengubah data utama `sipemo`):
- **Perintah:** `.\vendor\bin\phpunit --testdox`
- **Hasil:** **OK (79 tests, 334 assertions)**
- Mencakup `MultipleReviewerWorkflowTest` (6 test, 64 assertions):
  1. Penugasan banyak reviewer tanpa duplikat & imutabilitas snapshot.
  2. Mekanisme Wait-All & prioritas penolakan (`rejected` > `revision` > `approved`) serta blokir LPM sebelum semua selesai.
  3. Selective re-review mempertahankan persetujuan reviewer lain, menjaga riwayat & versi, dan hanya mengirim email ke reviewer yang meminta revisi.
  4. Blind review memblokir akses URL langsung (403) dan menyembunyikan catatan antar reviewer.
  5. Reviewer nonaktif tetap memiliki tugas `pending` dan dapat melanjutkan setelah aktif kembali.
  6. Periode arsip bersifat *read-only* untuk review dan LPM serta kompatibilitas dashboard 4 role.
- Seluruh test lama (`Authentication`, `EmailNotificationService`, `KampusApiIntegration`, `NotificationIntegrationFlow`, `PeriodeDatabaseFoundation`, `Profile`, `TahapActivationControl`) tetap lulus 100%.

---

## 14. Hasil Pemeriksaan Data Sebelum dan Sesudah Migration

| Tabel / Metrik | Sebelum Migration | Sesudah Migration & Test |
|---|---:|---:|
| `users` | 4 | 4 |
| `mata_kuliahs` | 37 | 37 |
| `mata_kuliahs` (`reviewer_id` terisi) | 4 | 4 |
| `reviewer_applications` | 1 | 1 |
| `penyusun_applications` | 1 | 1 |
| `final_drafts` | 0 | 0 |
| `periode_penyusunans` | 2 | 2 |
| `tahap_penyusunans` | 8 | 8 |
| `moduls` | 1 | 1 |
| `publication_moduls` | 0 | 0 |

---

## 15. Lokasi Backup Database

- **File Backup:** `C:\laragon\www\sipemo\storage\app\backups\sipemo_before_multiple_reviewer_20261129.sql`
- **Ukuran:** `47.680` bytes (terverifikasi tidak kosong)
- **Waktu Pembuatan:** `2026-11-29 04:18:48 WIB`

---

## 16. Risiko atau Kendala yang Belum Terselesaikan

Tidak ada kendala kritis. Satu hal operasional yang perlu diperhatikan: mata kuliah yang saat ini belum memiliki reviewer (`33` dari `37` mata kuliah) perlu ditugaskan minimal 1 reviewer oleh Admin sebelum Penyusun mata kuliah tersebut dapat mengajukan Final Draft.

---

## 17. Daftar Skenario yang Belum Berhasil Diverifikasi

- Uji interaktif manual di browser (*end-to-end* klik UI responsif desktop/mobile dan pengiriman email ke SMTP riil) belum dijalankan secara langsung melalui browser; seluruh logika backend, otorisasi, view rendering status HTTP, dan antrean notifikasi telah diverifikasi melalui PHPUnit (`79 tests, 334 assertions`).

---

## 18. Petunjuk Penggunaan Fitur

- **Admin:** Buka menu **Kelola Mata Kuliah → Lihat** untuk menugaskan/menghapus Reviewer (minimal 1). Pantau progres, status individual, catatan tiap reviewer, dan riwayat versi pada **Publikasi → Final Draft → Detail**.
- **Penyusun:** Setelah minimal 4 modul tahap disetujui, unggah Final Draft melalui menu **Final Draft**. Jika hasil putaran meminta revisi, klik **Unggah Revisi**; dokumen akan dikirim ulang hanya ke Reviewer yang meminta revisi.
- **Reviewer:** Buka menu **Review Final Draft** untuk melihat daftar tugas pribadi, mengunduh dokumen versi terbaru, dan memilih keputusan (**Setujui**, **Minta Revisi**, atau **Tolak**).
- **LPM:** Buka menu **Final Draft**; dokumen baru dapat divalidasi oleh LPM setelah seluruh Reviewer pada snapshot menyetujui Final Draft tersebut.
