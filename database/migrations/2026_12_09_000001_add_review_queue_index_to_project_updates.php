<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Indeks untuk antrean Task Box.
 *
 * ProjectChangeStagingService::reviewQueueFor() dan ProjectUpdateService::
 * reviewQueueFor() menyaring `status = 'pending' AND change_type IN (...)`,
 * dan keduanya dipanggil di SETIAP render halaman lewat badge sidebar.
 *
 * Indeks yang sudah ada, ['project_id', 'change_type', 'status'], tidak bisa
 * melayani itu: kolom terdepannya project_id, sedangkan query ini tidak
 * menyebut project_id sama sekali -- sehingga MySQL memindai seluruh tabel.
 * Indeks ini memberi jalan masuk yang benar; indeks lama tetap dipakai untuk
 * pencarian draft per (project, change_type).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_updates', function (Blueprint $table) {
            $table->index(['status', 'change_type'], 'project_updates_status_change_type_index');
        });
    }

    public function down(): void
    {
        Schema::table('project_updates', function (Blueprint $table) {
            $table->dropIndex('project_updates_status_change_type_index');
        });
    }
};
