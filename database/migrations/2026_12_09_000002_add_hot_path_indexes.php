<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Indeks untuk jalur query yang paling sering dilewati.
 *
 * Semuanya KOMPOSIT dengan kolom paling selektif di depan. Indeks satu kolom
 * yang sudah ada (mis. committee_assignments.user_id) tetap dibiarkan: ia masih
 * dipakai query lain, dan menghapusnya bukan bagian dari perubahan ini.
 *
 * Catatan: kolom ber-"user_id" di sini menunjuk ke direktori hcis (kpncorp) dan
 * memang tidak punya foreign key — lihat CLAUDE.md soal dua database.
 */
return new class extends Migration
{
    /**
     * [tabel, kolom, nama indeks] — nama ditulis eksplisit supaya down()
     * tidak bergantung pada aturan penamaan otomatis Laravel.
     */
    private const INDEXES = [
        // reviewQueueFor() ketiga service: "assignment milik user ini, untuk
        // alur dan layer tertentu". Indeks user_id yang ada hanya menyaring
        // kolom pertama, sisanya tetap harus dibaca baris per baris.
        ['committee_assignments', ['user_id', 'approval_type', 'layer'], 'ca_user_type_layer_index'],

        // Project::scopeRelatedTo() & SidebarBuilder::canManageProject():
        // "project mana saja yang melibatkan user ini sebagai anggota tim".
        ['project_members', ['user_id', 'project_id'], 'project_members_user_project_index'],

        // Antrean Sponsor (Task Box) dan daftar My Project milik Leader.
        ['projects', ['project_sponsor_id', 'status'], 'projects_sponsor_status_index'],
        ['projects', ['project_leader_id', 'status'], 'projects_leader_status_index'],

        // My Ideas (user_id + tab status) dan cacah metrik Dashboard.
        ['ideas', ['user_id', 'status'], 'ideas_user_status_index'],

        // Activity Log disaring per pelaku lalu diurut terbaru.
        ['activity_logs', ['causer_id', 'created_at'], 'activity_logs_causer_created_index'],
    ];

    public function up(): void
    {
        foreach (self::INDEXES as [$tabel, $kolom, $nama]) {
            Schema::table($tabel, function (Blueprint $table) use ($kolom, $nama) {
                $table->index($kolom, $nama);
            });
        }
    }

    public function down(): void
    {
        foreach (array_reverse(self::INDEXES) as [$tabel, , $nama]) {
            Schema::table($tabel, function (Blueprint $table) use ($nama) {
                $table->dropIndex($nama);
            });
        }
    }
};
