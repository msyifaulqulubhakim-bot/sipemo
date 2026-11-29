<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // 1. Tambah kolom versi & putaran pada final_drafts (additive)
        Schema::table('final_drafts', function (Blueprint $table) {
            if (!Schema::hasColumn('final_drafts', 'current_version')) {
                $table->unsignedInteger('current_version')->default(1)->after('status');
            }
            if (!Schema::hasColumn('final_drafts', 'current_round')) {
                $table->unsignedInteger('current_round')->default(1)->after('current_version');
            }
        });

        // 2. Tabel penugasan banyak reviewer per mata kuliah
        if (!Schema::hasTable('mata_kuliah_reviewer')) {
            Schema::create('mata_kuliah_reviewer', function (Blueprint $table) {
                $table->id();
                $table->foreignId('mata_kuliah_id')->constrained('mata_kuliahs')->cascadeOnDelete();
                $table->foreignId('reviewer_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->unique(['mata_kuliah_id', 'reviewer_id'], 'mk_reviewer_unique');
                $table->index(['reviewer_id', 'mata_kuliah_id'], 'mk_reviewer_rev_idx');
            });
        }

        // Backfill penugasan reviewer lama dari mata_kuliahs.reviewer_id secara aman (tanpa duplikasi)
        $existingAssignments = DB::table('mata_kuliahs')
            ->join('users', 'users.id', '=', 'mata_kuliahs.reviewer_id')
            ->whereNotNull('mata_kuliahs.reviewer_id')
            ->select('mata_kuliahs.id as mata_kuliah_id', 'mata_kuliahs.reviewer_id')
            ->get();

        $now = now();
        foreach ($existingAssignments as $row) {
            DB::table('mata_kuliah_reviewer')->insertOrIgnore([
                'mata_kuliah_id' => $row->mata_kuliah_id,
                'reviewer_id' => $row->reviewer_id,
                'assigned_by' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        // 3. Tabel versi dokumen Final Draft
        if (!Schema::hasTable('final_draft_versions')) {
            Schema::create('final_draft_versions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('final_draft_id')->constrained('final_drafts')->restrictOnDelete();
                $table->unsignedInteger('version_number');
                $table->string('judul_modul');
                $table->text('deskripsi_modul')->nullable();
                $table->string('file_path');
                $table->string('file_name');
                $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('uploaded_at')->nullable();
                $table->timestamps();

                $table->unique(['final_draft_id', 'version_number'], 'fd_version_unique');
                $table->index(['final_draft_id', 'created_at'], 'fd_version_created_idx');
            });
        }

        // 4. Tabel snapshot penugasan dan hasil review individual Final Draft
        if (!Schema::hasTable('final_draft_reviews')) {
            Schema::create('final_draft_reviews', function (Blueprint $table) {
                $table->id();
                $table->foreignId('final_draft_id')->constrained('final_drafts')->restrictOnDelete();
                $table->foreignId('reviewer_id')->constrained('users')->restrictOnDelete();
                $table->string('task_status', 30)->default('pending'); // pending, completed
                $table->string('decision', 30)->nullable(); // approved, revision, rejected
                $table->text('catatan')->nullable();
                $table->unsignedInteger('round')->default(1);
                $table->unsignedInteger('document_version')->default(1);
                $table->timestamp('reviewed_at')->nullable();
                $table->timestamp('snapshot_at')->nullable();
                $table->timestamps();

                $table->unique(['final_draft_id', 'reviewer_id'], 'fd_reviewer_snapshot_unique');
                $table->index(['reviewer_id', 'task_status'], 'fd_rev_status_idx');
                $table->index(['final_draft_id', 'task_status'], 'fd_task_status_idx');
            });
        }

        // 5. Tabel riwayat proses review dan revisi
        if (!Schema::hasTable('final_draft_review_histories')) {
            Schema::create('final_draft_review_histories', function (Blueprint $table) {
                $table->id();
                $table->foreignId('final_draft_id')->constrained('final_drafts')->restrictOnDelete();
                $table->foreignId('final_draft_review_id')->nullable()->constrained('final_draft_reviews')->nullOnDelete();
                $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
                $table->unsignedInteger('round')->default(1);
                $table->unsignedInteger('document_version')->default(1);
                $table->string('action', 50); // snapshot_created, review_submitted, round_aggregated, revision_uploaded
                $table->string('status_before', 50)->nullable();
                $table->string('status_after', 50)->nullable();
                $table->string('decision', 30)->nullable();
                $table->text('catatan')->nullable();
                $table->timestamps();

                $table->index(['final_draft_id', 'round'], 'fd_hist_round_idx');
                $table->index(['reviewer_id', 'created_at'], 'fd_hist_rev_idx');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('final_draft_review_histories');
        Schema::dropIfExists('final_draft_reviews');
        Schema::dropIfExists('final_draft_versions');
        Schema::dropIfExists('mata_kuliah_reviewer');

        Schema::table('final_drafts', function (Blueprint $table) {
            if (Schema::hasColumn('final_drafts', 'current_round')) {
                $table->dropColumn('current_round');
            }
            if (Schema::hasColumn('final_drafts', 'current_version')) {
                $table->dropColumn('current_version');
            }
        });
    }
};
