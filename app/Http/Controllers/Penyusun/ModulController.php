<?php

namespace App\Http\Controllers\Penyusun;

use App\Http\Controllers\Controller;
use App\Models\MataKuliah;
use App\Models\Modul;
use App\Models\PenyusunApplication;
use App\Models\PeriodePenyusunan;
use App\Models\TahapPenyusunan;
use App\Services\PeriodeContextService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class ModulController extends Controller
{
    public function index(PeriodeContextService $periodeContext)
    {
        $user = Auth::user();
        $activePeriode = $periodeContext->getActivePeriode();
        if ($activePeriode) {
            $activePeriode->load('tahapPenyusunans');
        }

        $application = $periodeContext->getActiveApplicationForPenyusun($user, $activePeriode);
        if ($application) {
            $application->load(['mataKuliah', 'periode.tahapPenyusunans']);
        }

        $archivedApplications = $periodeContext->getArchivedApplicationsForPenyusun($user);
        $archivedApplications->load([
            'mataKuliah',
            'periode.tahapPenyusunans',
            'moduls' => fn ($query) => $query->with(['mataKuliah', 'tahapPenyusunan'])->orderBy('tahap_id'),
        ]);

        if (!$application && $archivedApplications->isEmpty()) {
            return redirect()->route('penyusun.dashboard')
                ->with('error', 'Anda belum memiliki aplikasi yang disetujui.');
        }

        // Tentukan periode yang relevan untuk penyusun pada siklus aktif
        $periode = $application?->periode ?? $activePeriode;
        if ($periode) {
            $periode->loadMissing('tahapPenyusunans');
        }
        $tahaps = $periode ? $periode->tahapPenyusunans : collect();

        // Ambil modul yang sudah diupload pada periode aktif saja
        $moduls = $application
            ? Modul::where('penyusun_application_id', $application->id)
                ->with(['mataKuliah', 'tahapPenyusunan'])
                ->orderBy('tahap_id')
                ->get()
            : collect();

        return view('penyusun.modul.index', compact('application', 'tahaps', 'moduls', 'activePeriode', 'periode', 'archivedApplications'));
    }

    public function create($tahap, PeriodeContextService $periodeContext)
    {
        $user = Auth::user();
        $activePeriode = $periodeContext->getActivePeriode();
        $application = $periodeContext->getActiveApplicationForPenyusun($user, $activePeriode);

        if (!$application) {
            if (!$activePeriode && $periodeContext->getArchivedApplicationsForPenyusun($user)->isNotEmpty()) {
                return redirect()->route('penyusun.modul.index')
                    ->with('error', 'Saat ini belum ada periode penyusunan yang berstatus aktif.');
            }

            return redirect()->route('penyusun.dashboard')
                ->with('error', 'Anda belum memiliki aplikasi yang disetujui pada periode aktif.');
        }

        $periode = $application->periode ?? $activePeriode;
        if (!$periode || $periode->isArchived()) {
            return redirect()->route('penyusun.modul.index')
                ->with('error', 'Saat ini belum ada periode penyusunan yang berstatus aktif.');
        }

        $tahapPenyusunan = TahapPenyusunan::where('periode_id', $periode->id)
            ->where('tahap', $tahap)
            ->first();

        if (!$tahapPenyusunan) {
            return redirect()->route('penyusun.modul.index')
                ->with('error', 'Tahap tidak ditemukan pada periode aktif.');
        }

        // Cek apakah tahap dapat diakses oleh user ini (hanya jika status tahap Aktif dan periode aktif)
        if (!$tahapPenyusunan->isAccessibleForUser($application->id)) {
            $errorMsg = $tahapPenyusunan->isCompletedStatus()
                ? 'Tahap ini telah dinyatakan selesai oleh Admin dan tidak dapat menerima pengunggahan baru.'
                : 'Tahap ini sedang dinonaktifkan sementara oleh Admin.';

            return redirect()->route('penyusun.modul.index')
                ->with('error', $errorMsg);
        }

        // Ambil mata kuliah untuk aplikasi ini (prioritaskan mata_kuliah_id)
        $mataKuliah = $application->mata_kuliah_id
            ? MataKuliah::find($application->mata_kuliah_id)
            : MataKuliah::where('nama_mata_kuliah', $application->mata_kuliah)->first();

        return view('penyusun.modul.create', compact('application', 'tahapPenyusunan', 'mataKuliah'));
    }

    public function store(Request $request, $tahap, PeriodeContextService $periodeContext)
    {
        try {
            $user = Auth::user();
            $activePeriode = $periodeContext->getActivePeriode();
            $application = $periodeContext->getActiveApplicationForPenyusun($user, $activePeriode);

            if (!$application) {
                $message = (!$activePeriode && $periodeContext->getArchivedApplicationsForPenyusun($user)->isNotEmpty())
                    ? 'Saat ini belum ada periode penyusunan yang berstatus aktif.'
                    : 'Anda belum memiliki aplikasi yang disetujui pada periode aktif.';

                if ($request->ajax()) {
                    return response()->json([
                        'success' => false,
                        'message' => $message
                    ], 403);
                }

                return redirect()->route(!$activePeriode ? 'penyusun.modul.index' : 'penyusun.dashboard')
                    ->with('error', $message);
            }

            $periode = $application->periode ?? $activePeriode;
            if (!$periode || $periode->isArchived()) {
                if ($request->ajax()) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Saat ini belum ada periode penyusunan yang berstatus aktif.'
                    ], 403);
                }
                return redirect()->route('penyusun.modul.index')
                    ->with('error', 'Saat ini belum ada periode penyusunan yang berstatus aktif.');
            }

            $tahapPenyusunan = TahapPenyusunan::where('periode_id', $periode->id)
                ->where('tahap', $tahap)
                ->first();

            if (!$tahapPenyusunan) {
                if ($request->ajax()) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Tahap tidak ditemukan pada periode aktif.'
                    ], 404);
                }
                return redirect()->route('penyusun.modul.index')
                    ->with('error', 'Tahap tidak ditemukan pada periode aktif.');
            }

            // Cek apakah tahap dapat diakses oleh user ini (hanya jika status tahap Aktif dan periode aktif)
            if (!$tahapPenyusunan->isAccessibleForUser($application->id)) {
                $errorMsg = $tahapPenyusunan->isCompletedStatus()
                    ? 'Tahap ini telah dinyatakan selesai oleh Admin dan tidak dapat menerima pengunggahan baru.'
                    : 'Tahap ini sedang dinonaktifkan sementara oleh Admin.';

                if ($request->ajax()) {
                    return response()->json([
                        'success' => false,
                        'message' => $errorMsg
                    ], 403);
                }
                return redirect()->route('penyusun.modul.index')
                    ->with('error', $errorMsg);
            }
        } catch (\Exception $e) {
            Log::error('Error in store method start: ' . $e->getMessage(), [
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString()
            ]);
            
            if ($request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Terjadi kesalahan: ' . $e->getMessage()
                ], 500);
            }
            
            return redirect()->back()
                ->with('error', 'Terjadi kesalahan: ' . $e->getMessage());
        }

        try {
            $request->validate([
                'judul_modul' => 'required|string|max:255',
                'deskripsi_modul' => 'nullable|string|max:1000',
                'file_modul' => [
                    'required',
                    'file',
                    function ($attribute, $value, $fail) {
                        $extension = strtolower($value->getClientOriginalExtension());
                        $mimeType = $value->getMimeType();
                        
                        Log::info('File validation', [
                            'extension' => $extension,
                            'mime_type' => $mimeType,
                            'size' => $value->getSize(),
                            'original_name' => $value->getClientOriginalName()
                        ]);
                        
                        if (!in_array($extension, ['doc', 'docx'])) {
                            $fail("File harus berupa dokumen dengan format .doc atau .docx. Ekstensi yang diterima: " . $extension);
                        }
                        
                        // Validasi tambahan untuk MIME type
                        $allowedMimeTypes = [
                            'application/msword',
                            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                            'application/octet-stream' // Beberapa browser mengirim DOC sebagai octet-stream
                        ];
                        
                        if (!in_array($mimeType, $allowedMimeTypes)) {
                            $fail("Tipe file tidak didukung. MIME type: " . $mimeType);
                        }
                    },
                    'max:10240', // Max 10MB
                ],
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            Log::error('Validation error: ' . $e->getMessage());
            
            if ($request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validasi gagal: ' . implode(', ', $e->validator->errors()->all())
                ], 422);
            }
            
            return redirect()->back()
                ->withErrors($e->validator)
                ->withInput();
        }

        try {
            // Ambil mata kuliah (prioritaskan mata_kuliah_id)
            $mataKuliah = $application->mata_kuliah_id
                ? MataKuliah::find($application->mata_kuliah_id)
                : MataKuliah::where('nama_mata_kuliah', $application->mata_kuliah)->first();

            if (!$mataKuliah) {
                if ($request->ajax()) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Mata kuliah tidak ditemukan.'
                    ], 404);
                }
                return redirect()->back()
                    ->with('error', 'Mata kuliah tidak ditemukan.');
            }
        } catch (\Exception $e) {
            Log::error('Error getting mata kuliah: ' . $e->getMessage());
            
            if ($request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Terjadi kesalahan saat mengambil data mata kuliah: ' . $e->getMessage()
                ], 500);
            }
            
            return redirect()->back()
                ->with('error', 'Terjadi kesalahan saat mengambil data mata kuliah.');
        }

        try {
            // Cek apakah modul sudah ada untuk tahap ini
            $existingModul = Modul::where('penyusun_application_id', $application->id)
                ->where('tahap_id', $tahapPenyusunan->id)
                ->first();

            if ($existingModul) {
                // Hapus file lama jika ada
                if ($existingModul->file_path && Storage::disk('public')->exists($existingModul->file_path)) {
                    Storage::disk('public')->delete($existingModul->file_path);
                    Log::info('File lama dihapus: ' . $existingModul->file_path);
                }
                
                // Hapus record modul lama
                $existingModul->delete();
                Log::info('Record modul lama dihapus: ' . $existingModul->id);
            }

            // Upload file dengan format: Tahap x_nama penyusun_tanggal-bulan-tahun
            $file = $request->file('file_modul');
            $extension = $file->getClientOriginalExtension();
            $namaPenyusun = Str::slug($application->nama_penyusun);
            $tanggal = now()->format('d-m-Y');
            $timestamp = time(); // Untuk memastikan nama file unik
            
            $fileName = "Tahap_{$tahapPenyusunan->tahap}_{$namaPenyusun}_{$tanggal}_{$timestamp}.{$extension}";
            
            // Pastikan nama file unik dengan menambahkan counter jika diperlukan
            $originalFileName = $fileName;
            $counter = 1;
            while (Storage::disk('public')->exists('moduls/' . $fileName)) {
                $fileName = "Tahap_{$tahapPenyusunan->tahap}_{$namaPenyusun}_{$tanggal}_{$timestamp}_{$counter}.{$extension}";
                $counter++;
            }
            
            $filePath = $file->storeAs('moduls', $fileName, 'public');
            
            Log::info('File uploaded successfully', [
                'original_name' => $file->getClientOriginalName(),
                'stored_name' => $fileName,
                'file_path' => $filePath,
                'file_size' => $file->getSize()
            ]);

            // Verifikasi file tersimpan dengan benar
            if (!Storage::disk('public')->exists($filePath) || Storage::disk('public')->size($filePath) === 0) {
                Log::error('File upload gagal: ' . $filePath);
                if ($request->ajax()) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Gagal mengupload file modul. Silakan coba lagi.'
                    ], 500);
                }
                return redirect()->back()
                    ->with('error', 'Gagal mengupload file modul. Silakan coba lagi.');
            }

            // Buat 1 modul untuk tahap ini
            $modul = Modul::create([
                'penyusun_application_id' => $application->id,
                'mata_kuliah_id' => $mataKuliah->id,
                'tahap_id' => $tahapPenyusunan->id,
                'nomor_modul' => $tahapPenyusunan->tahap, // Gunakan nomor tahap sebagai nomor modul
                'judul_modul' => $request->judul_modul,
                'deskripsi_modul' => $request->deskripsi_modul,
                'file_path' => $filePath,
                'file_name' => $fileName,
                'status' => 'pending',
                'uploaded_at' => now(),
            ]);
            
            Log::info('Modul berhasil dibuat', [
                'modul_id' => $modul->id,
                'file_name' => $fileName,
                'file_path' => $filePath,
                'tahap' => $tahapPenyusunan->tahap,
                'penyusun' => $application->nama_penyusun
            ]);

            if ($request->ajax()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Modul berhasil diupload dan sedang menunggu validasi admin.',
                    'file_name' => $fileName
                ]);
            }

            return redirect()->route('penyusun.modul.index')
                ->with('success', 'Modul berhasil diupload dengan nama file: ' . $fileName);
                
        } catch (\Exception $e) {
            Log::error('Error upload modul: ' . $e->getMessage(), [
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString()
            ]);
            
            if ($request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Terjadi kesalahan saat mengupload modul: ' . $e->getMessage()
                ], 500);
            }
            
            return redirect()->back()
                ->with('error', 'Terjadi kesalahan saat mengupload modul: ' . $e->getMessage());
        }
    }

    public function show(Modul $modul)
    {
        $user = Auth::user();
        $modul->loadMissing(['penyusunApplication', 'mataKuliah', 'validator', 'tahapPenyusunan.periode']);

        if (
            !$modul->penyusunApplication
            || !$modul->penyusunApplication->belongsToAuthUser($user)
            || $modul->penyusunApplication->status !== 'approved'
        ) {
            abort(403, 'Anda tidak memiliki akses ke modul ini.');
        }

        return view('penyusun.modul.show', compact('modul'));
    }

    public function download(Modul $modul)
    {
        $user = Auth::user();
        $modul->loadMissing('penyusunApplication');

        if (
            !$modul->penyusunApplication
            || !$modul->penyusunApplication->belongsToAuthUser($user)
            || $modul->penyusunApplication->status !== 'approved'
        ) {
            abort(403, 'Anda tidak memiliki akses ke modul ini.');
        }

        if (!$modul->file_path || !Storage::disk('public')->exists($modul->file_path)) {
            abort(404, 'File tidak ditemukan.');
        }

        return response()->download(Storage::disk('public')->path($modul->file_path), $modul->file_name);
    }

    public function destroy(Modul $modul)
    {
        $user = Auth::user();
        $modul->loadMissing(['penyusunApplication', 'tahapPenyusunan.periode']);

        if (
            !$modul->penyusunApplication
            || !$modul->penyusunApplication->belongsToAuthUser($user)
            || $modul->penyusunApplication->status !== 'approved'
        ) {
            if (request()->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Anda tidak memiliki akses ke modul ini.'
                ], 403);
            }
            abort(403, 'Anda tidak memiliki akses ke modul ini.');
        }

        // Hanya bisa menghapus modul jika tahapnya masih Aktif pada periode aktif
        if (!$modul->tahapPenyusunan || !$modul->tahapPenyusunan->isAccessibleForUser($modul->penyusun_application_id)) {
            $errorMsg = ($modul->tahapPenyusunan && $modul->tahapPenyusunan->isCompletedStatus())
                ? 'Tahap ini sudah dinyatakan selesai dan modul tidak dapat dihapus.'
                : 'Tahap ini sedang dinonaktifkan sementara sehingga modul tidak dapat dihapus atau diubah.';

            if (request()->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => $errorMsg
                ], 403);
            }
            return redirect()->back()
                ->with('error', $errorMsg);
        }

        // Hanya bisa menghapus modul dengan status pending
        if ($modul->status !== 'pending') {
            if (request()->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Modul yang sudah disetujui atau ditolak tidak dapat dihapus.'
                ], 400);
            }
            return redirect()->back()
                ->with('error', 'Modul yang sudah disetujui atau ditolak tidak dapat dihapus.');
        }

        try {
            // Hapus file dari storage
            if ($modul->file_path && Storage::disk('public')->exists($modul->file_path)) {
                Storage::disk('public')->delete($modul->file_path);
                Log::info('File modul dihapus: ' . $modul->file_path);
            }

            // Hapus record dari database
            $modul->delete();
            
            Log::info('Modul berhasil dihapus', [
                'modul_id' => $modul->id,
                'penyusun' => $application->nama_penyusun
            ]);

            if (request()->ajax()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Modul berhasil dihapus. Anda dapat mengupload modul baru.'
                ]);
            }

            return redirect()->route('penyusun.modul.index')
                ->with('success', 'Modul berhasil dihapus. Anda dapat mengupload modul baru.');
                
        } catch (\Exception $e) {
            Log::error('Error deleting modul: ' . $e->getMessage(), [
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString()
            ]);
            
            if (request()->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Terjadi kesalahan saat menghapus modul: ' . $e->getMessage()
                ], 500);
            }
            
            return redirect()->back()
                ->with('error', 'Terjadi kesalahan saat menghapus modul: ' . $e->getMessage());
        }
    }
}
