<?php

use App\Models\IdeaAttachment;
use App\Models\Project;
use App\Models\ProjectAttachment;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Betulkan created_at lama yang terisi jam server database (WIB), bukan UTC.
 *
 * Dulu tiga tabel ini memakai DEFAULT CURRENT_TIMESTAMP; sekarang diisi aplikasi
 * (lihat Models\Concerns\StampsCreatedAt). Hanya baris yang TERBUKTI salah yang
 * digeser: activity_logs mencatat kejadian yang sama dalam UTC, jadi baris yang
 * jamnya = jam audit + selisih zona pasti salah. Baris tanpa bukti dibiarkan.
 *
 * Aman dijalankan ulang: baris yang sudah cocok dengan audit tanpa selisih dilewati.
 */
return new class extends Migration
{
    /** Toleransi: status log & audit ditulis berurutan, bisa beda detik. */
    private const TOLERANCE = 3;

    public function up(): void
    {
        $db = DB::connection('mysql');

        if ($db->getDriverName() !== 'mysql') {
            return;
        }

        $offset = (int) $db->selectOne('select timestampdiff(second, utc_timestamp(), now()) as o')->o;

        // Database sudah UTC: nilai default-nya memang benar.
        if (abs($offset) < 60) {
            return;
        }

        // Bulatkan ke menit, kalau-kalau kedua fungsi melewati pergantian detik.
        $offset = (int) (round($offset / 60) * 60);

        // Pelaku sama, atau audit pada project yang sama (auto-approve mencatat
        // Leader sebagai pelaku walau yang menekan tombol orang lain).
        $this->shift('project_status_logs', $offset,
            '(a.causer_id = t.changed_by or (a.subject_type = ? and a.subject_id = t.project_id))',
            [Project::class]);

        foreach (['project_attachments' => ProjectAttachment::class, 'idea_attachments' => IdeaAttachment::class] as $table => $model) {
            $this->shift($table, $offset,
                "a.event = 'created' and a.subject_type = ? and a.subject_id = t.id", [$model]);
        }
    }

    private function shift(string $table, int $offset, string $match, array $bindings): void
    {
        $audit = fn (int $seconds) => "exists (select 1 from activity_logs a where {$match}"
            . " and a.created_at between t.created_at - interval ({$seconds} + " . self::TOLERANCE . ') second'
            . " and t.created_at - interval ({$seconds} - " . self::TOLERANCE . ') second)';

        $db = DB::connection('mysql');

        $ids = $db->table("{$table} as t")
            ->whereRaw($audit($offset), $bindings)
            ->whereRaw('not ' . $audit(0), $bindings)
            ->pluck('t.id');

        foreach ($ids->chunk(500) as $chunk) {
            $db->table($table)->whereIn('id', $chunk)
                ->update(['created_at' => DB::raw("created_at - interval {$offset} second")]);
        }
    }

    public function down(): void
    {
        // Koreksi data; tidak dikembalikan ke jam yang salah.
    }
};
