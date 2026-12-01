<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bukti tugas shift manajer.
 *
 * Satu baris = satu tugas pada satu hari operasional. Daftar tugasnya sendiri
 * ada di App\Services\Tugas\DaftarTugas, bukan di tabel: jumlahnya sedikit dan
 * isian tiap tugas berbeda-beda.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('task_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            // YYYY-MM-DD, tanggal operasional (berganti jam 06.00).
            $table->string('work_date', 10);
            $table->string('task_code', 40);
            $table->text('note')->nullable();
            $table->json('data')->nullable();
            $table->timestamps();

            $table->unique(['employee_id', 'work_date', 'task_code']);
            $table->index('work_date');
        });

        Schema::create('task_report_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('task_report_id')->constrained()->cascadeOnDelete();
            // Di disk privat, hanya bisa dibuka lewat rute yang memeriksa akses.
            $table->string('path');
            // Sidik berkas yang diunggah, untuk menandai foto yang dipakai ulang.
            $table->string('hash', 40)->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('task_report_photos');
        Schema::dropIfExists('task_reports');
    }
};
