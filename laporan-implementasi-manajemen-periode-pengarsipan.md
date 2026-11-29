# Laporan Implementasi: Penyempurnaan Manajemen Periode, Aktivasi Tahap, dan Pengarsipan SIPeMo

Tanggal: 30 November 2026

---

## 1. Ringkasan Perubahan

Implementasi menyeluruh telah dilakukan untuk menyempurnakan fitur Manajemen Periode, Aktivasi Tahap, dan Pengarsipan pada proyek SIPeMo:

1. **Aturan Aktivasi Tahap (Minimal 1, Maksimal 4 Aktif Bersamaan):**
   - Menghapus batasan unique index `unique_active_tahap_per_periode` dan virtual column `active_guard` melalui migration baru (tanpa mengubah migration lama).
   - Memperbarui `PeriodePenyusunanController::activateTahap()` agar hingga 4 tahap dapat aktif bersamaan, dan menambahkan guard pada `deactivateTahap()` untuk mencegah penonaktifan tahap aktif terakhir (minimal 1 tahap harus tetap Aktif).
   - Memperbaiki bug pada `TahapPenyusunan::getModulEnd()` untuk Tahap 3 (sebelumnya mengembalikan `6`, diperbaiki menjadi `5`) dan Tahap 4 (`6`).
   - Memperbarui UI `show.blade.php` agar tombol aktivasi tetap tersedia meski ada tahap lain yang sedang aktif, serta menampilkan indikator tahap aktif terakhir.
2. **Pengarsipan Otomatis Terpusat (`PeriodeArchivingService`):**
   - Membuat service terpusat `App\Services\PeriodeArchivingService` yang mengevaluasi kelayakan pengarsipan otomatis berdasarkan: tepat 4 tahap berstatus `completed`, seluruh Penyusun dengan pengajuan atau pekerjaan pada periode terkait telah tuntas (4 modul tahap `approved`, Final Draft `approved` & tervalidasi LPM, Publikasi Modul `approved` & tervalidasi Admin), serta tidak ada pengajuan `pending` maupun pekerjaan tertunda.
   - Menghubungkan evaluasi otomatis ke titik-titik workflow relevan: `completeTahap()`, `Admin\ModulController::approve()`, `PenyusunApplicationAdminController::approve()`, `Lpm\FinalDraftController::validate()`, `Admin\PublicationController::validate()`, serta command scheduler `ArchiveExpiredPeriods`.
3. **Pengarsipan Manual oleh Admin:**
   - Menambahkan route `POST /admin/periode/{periode}/archive` (`admin.periode.archive`), method `PeriodePenyusunanController::archive()`, dan modal konfirmasi pada `show.blade.php` dengan input alasan wajib serta peringatan apabila masih ada tahap atau kewajiban Penyusun yang tertunda.
   - Mencatat audit trail `PeriodeHistory` dengan `aksi = 'archive_manual'`, identitas Admin, waktu, status sebelumnya, dan catatan kewajiban tertunda tanpa menghapus data bisnis apa pun.
4. **Perbaikan Navigasi Edit Periode:**
   - Mengarahkan tombol kembali/batal di `edit.blade.php` dan redirect setelah `update()` di `PeriodePenyusunanController` ke `route('admin.periode.index')` (halaman **Periode Penyusunan**).
5. **Proteksi Arsip:**
   - Menambahkan proteksi read-only pada `Penyusun\PublicationController::create()` dan `store()` agar periode arsip tidak dapat dimodifikasi oleh Penyusun.

---

## 2. Daftar File yang Dibuat dan Diubah

### File Baru
- `database/migrations/2026_11_30_060500_allow_multiple_active_tahaps_per_periode.php`
- `app/Services/PeriodeArchivingService.php`
- `tests/Feature/PeriodeManagementAndArchivingTest.php`
- `laporan-implementasi-manajemen-periode-pengarsipan.md`

### File yang Diubah
- `app/Models/TahapPenyusunan.php`
- `app/Http/Controllers/Admin/PeriodePenyusunanController.php`
- `app/Http/Controllers/Admin/ModulController.php`
- `app/Http/Controllers/Admin/PenyusunApplicationAdminController.php`
- `app/Http/Controllers/Admin/PublicationController.php`
- `app/Http/Controllers/Lpm/FinalDraftController.php`
- `app/Http/Controllers/Penyusun/PublicationController.php`
- `app/Console/Commands/ArchiveExpiredPeriods.php`
- `routes/web.php`
- `resources/views/admin/periode/edit.blade.php`
- `resources/views/admin/periode/show.blade.php`
- `tests/Feature/TahapActivationControlTest.php`
- `phpunit.xml` (diarahkan ke database testing terisolasi `sipemo_testing`)

---

## 3. Migration Baru yang Dibuat

**File:** `database/migrations/2026_11_30_060500_allow_multiple_active_tahaps_per_periode.php`

- `up()`: Menambahkan index non-unique `tahap_penyusunans_periode_id_index` pada `periode_id` (agar foreign key `tahap_penyusunans_periode_id_foreign` tetap memiliki index pendukung), lalu menghapus unique index `unique_active_tahap_per_periode` dan kolom virtual `active_guard`.
- `down()`: Mengembalikan kolom virtual `active_guard`, unique index `unique_active_tahap_per_periode`, dan menghapus `tahap_penyusunans_periode_id_index`.

---

## 4. Backup Database dan Lokasinya

- **Lokasi Backup:** `C:\laragon\www\sipemo\storage\app\backups\sipemo_backup_20261130_060000.sql`
- **Ukuran File:** `117.608 bytes` (terverifikasi tidak nol dan dibuat sebelum migration dijalankan).

---

## 5. Kondisi Database Sebelum dan Sesudah Migration

### Sebelum Migration
- Tabel `tahap_penyusunans` memiliki unique composite index `unique_active_tahap_per_periode` pada `(periode_id, active_guard)` yang memblokir lebih dari 1 tahap aktif per periode.
- Tidak ditemukan baris `tahap_penyusunans` dengan `periode_id = NULL`.

### Sesudah Migration
- Index `unique_active_tahap_per_periode` dan kolom `active_guard` telah dihapus.
- Tabel `tahap_penyusunans` memiliki index `tahap_penyusunans_periode_id_index` pada `periode_id` untuk mendukung foreign key constraint.
- Seluruh data periode, tahap, pengajuan penyusun, modul, final draft, publikasi, dan riwayat tetap utuh tanpa kehilangan satu baris pun.

---

## 6. Jumlah Periode dan Jumlah Tahap Aktual

Hasil pemeriksaan langsung pada database `sipemo`:

| ID | Nama Periode | Status | Tanggal Mulai | Tanggal Selesai | Jumlah Tahap | Status Tahap |
|---|---|---|---|---|---|---|
| 15 | Muhammad syifaulqulub hakim | `draft` | 2026-11-27 | 2026-11-28 | 4 | Tahap 1–4: `completed` |
| 25 | periode 2026 | `active` | 2026-11-28 | 2026-11-30 | 4 | Tahap 1–4: `inactive` |

- Seluruh periode memiliki tepat **4 tahap** (tidak ada periode dengan jumlah tahap != 4).
- Data peserta aktual pada Periode 15: 1 pengajuan `approved` (ID 1) dengan 4 modul `approved`, 1 Final Draft `approved` (lpm_validated), dan 1 Publikasi Modul `approved` (validated). Periode 25 belum memiliki pengajuan penyusun.

---

## 7. Penjelasan Logika Pengarsipan Otomatis

Dikelola terpusat pada `App\Services\PeriodeArchivingService`:
1. `evaluateEligibility(PeriodePenyusunan $periode)` memverifikasi:
   - Periode berstatus `active`.
   - Memiliki tepat 4 tahap (`1, 2, 3, 4`) yang seluruhnya berstatus `completed`.
   - Seluruh `PenyusunApplication` yang terhubung via `periode_id` atau memiliki modul pada tahap periode tersebut dihitung sebagai peserta:
     - Tidak boleh ada pengajuan berstatus `pending`.
     - Setiap peserta `approved` harus memiliki: 4 modul tahap berstatus `approved` (tanpa ada `pending`/`rejected`), `FinalDraft` berstatus `approved` & `isLpmValidated()`, serta `PublicationModul` berstatus `approved` & `isAdminValidated()`.
2. `tryAutoArchive(PeriodePenyusunan $periode, string $triggerSource)` menggunakan `DB::transaction()` dan `lockForUpdate()` untuk mencegah race condition serta mencatat `PeriodeHistory` (`aksi = 'archive'`, `user_id = null`) secara idempoten.
3. Dipanggil setelah proses: penyelesaian tahap (`completeTahap`), persetujuan modul (`Admin\ModulController::approve`), persetujuan pengajuan penyusun (`PenyusunApplicationAdminController::approve`), validasi LPM (`Lpm\FinalDraftController::validate`), validasi publikasi (`Admin\PublicationController::validate`), serta scheduler `periode:archive-expired` (yang kini mencatat alasan jika periode belum layak diarsipkan).

---

## 8. Penjelasan Fitur Arsip Manual

- Route `POST /admin/periode/{periode}/archive` (`admin.periode.archive`) dilindungi middleware `['auth', 'admin']`.
- Pada `show.blade.php`, tombol **Arsipkan Periode** membuka modal konfirmasi yang menampilkan daftar peringatan apabila masih terdapat tahap atau kewajiban Penyusun yang tertunda, serta mewajibkan Admin mengisi kolom **Alasan Pengarsipan Manual** (minimal 5 karakter).
- `PeriodeArchivingService::manualArchive()` mengubah status ke `archived`, mengisi `archived_at`, dan menyimpan riwayat audit (`aksi = 'archive_manual'`, `user_id`, waktu, status sebelumnya, alasan Admin, serta catatan kewajiban tertunda jika ada) tanpa menghapus data bisnis.

---

## 9. Penjelasan Perubahan Aktivasi Tahap

- **Backend:** `activateTahap()` mengizinkan aktivasi hingga 4 tahap secara bersamaan (`$activeCount < 4`), dan `deactivateTahap()` menolak penonaktifan apabila hanya tersisa 1 tahap aktif (`$activeCount <= 1`). Keduanya menggunakan `DB::transaction()` + `lockForUpdate()`.
- **Database:** Unique index pembatas 1 tahap aktif telah dihapus melalui migration baru.
- **UI:** `show.blade.php` menampilkan seluruh tahap yang sedang aktif dan tetap menyediakan tombol **Aktifkan Tahap** selama tahap masih nonaktif sementara.

---

## 10. Route Tujuan Navigasi Edit Periode yang Digunakan

Berdasarkan pemeriksaan `resources/views/layouts/navigation.blade.php`, menu **Periode Penyusunan** mengarah ke `route('admin.periode.index')` (`/admin/periode`).
- Tombol **Kembali** pada `resources/views/admin/periode/edit.blade.php` kini mengarah ke `route('admin.periode.index')`.
- Redirect setelah `PeriodePenyusunanController::update()` kini mengarah ke `route('admin.periode.index')`.

---

## 11. Hasil Seluruh Pengujian

Pengujian dijalankan pada database terisolasi `sipemo_testing` menggunakan perintah:
```
php artisan test tests/Feature/PeriodeManagementAndArchivingTest.php tests/Feature/TahapActivationControlTest.php tests/Feature/PeriodeDatabaseFoundationTest.php tests/Feature/MultipleReviewerWorkflowTest.php tests/Feature/NotificationIntegrationFlowTest.php
```

**Ringkasan Hasil:** **30 passed (258 assertions), 0 failed** (Durasi: 66.42s)
- `PeriodeManagementAndArchivingTest`: 5 passed
- `TahapActivationControlTest`: 5 passed
- `PeriodeDatabaseFoundationTest`: 11 passed
- `MultipleReviewerWorkflowTest`: 6 passed
- `NotificationIntegrationFlowTest`: 3 passed

---

## 12. Daftar Test yang Gagal atau Belum Dapat Dijalankan

- Tidak ada test yang gagal pada 5 suite di atas (semua 30 test lulus).
- Test suite di luar ruang lingkup (seperti `Auth/*`, `KampusApiIntegrationTest`, `BugFixesAuditTest`, `ProfileTest`, `ExampleTest`) tidak dijalankan pada sesi ini.

---

## 13. Risiko yang Masih Tersisa

1. **Periode 25 (`periode 2026`) saat ini memiliki 4 tahap berstatus `inactive`:** Kondisi data lama sebelum perubahan ini membuat Periode 25 belum memiliki tahap aktif. Admin disarankan mengaktifkan minimal 1 tahap pada Periode 25 melalui halaman Detail Periode agar penyusun dapat mengaksesnya dan aturan minimal 1 tahap aktif terpenuhi.
2. **Perubahan `phpunit.xml`:** `phpunit.xml` telah diarahkan ke `sipemo_testing` untuk mencegah reset/modifikasi database utama `sipemo` saat menjalankan `php artisan test`. Pastikan database `sipemo_testing` tetap tersedia di environment lokal/CI.

---

## 14. Langkah Verifikasi Manual Melalui Browser

1. Login sebagai **Admin**, buka menu **Kelola Periode** (`/admin/periode`).
2. Klik **Edit** pada salah satu periode → klik **Kembali** → pastikan diarahkan ke `/admin/periode` (Kelola Periode), bukan Detail Periode.
3. Klik **Edit** lagi → ubah deskripsi → klik **Simpan Perubahan** → pastikan redirect ke `/admin/periode` dengan pesan sukses.
4. Buka **Detail** periode aktif → aktifkan Tahap 1, lalu aktifkan Tahap 2, 3, dan 4 secara bersamaan → pastikan keempatnya dapat berstatus **Aktif**.
5. Nonaktifkan Tahap 2, 3, dan 4 → coba nonaktifkan Tahap 1 (tahap aktif terakhir) → pastikan sistem menolak dengan pesan minimal 1 tahap harus tetap Aktif.
6. Klik tombol **Arsipkan Periode** → verifikasi munculnya modal konfirmasi beserta peringatan kewajiban tertunda → isi alasan → submit → pastikan status berubah ke **Diarsipkan (Read-Only)** dan muncul entri **Diarsipkan Manual** pada tabel Riwayat Aktivitas.
