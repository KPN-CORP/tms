<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Pangkas audit trail lama dari activity_logs. DESTRUKTIF.
 *
 * Contoh:
 *   php artisan tms:prune-activity-logs                  (lihat dulu, dengan konfirmasi)
 *   php artisan tms:prune-activity-logs --days=365        (simpan 1 tahun terakhir)
 *   php artisan tms:prune-activity-logs --days=365 --force
 *   php artisan tms:prune-activity-logs --days=365 --dry-run
 *
 * Tabel ini TIDAK punya batas umur: LogsActivity menulis satu baris untuk setiap
 * create/update/delete pada model yang memakainya, lengkap dengan kolom JSON
 * `changes`. Tanpa pemangkasan ia tumbuh selamanya — memperlambat halaman
 * Activity Log dan membengkakkan backup.
 *
 * Menghapus per-potong (chunk) supaya tidak mengunci tabel terlalu lama pada
 * database produksi; itu sebabnya tidak memakai satu DELETE besar.
 */
class PruneActivityLogs extends Command
{
    protected $signature = 'tms:prune-activity-logs
        {--days=365 : Simpan log yang lebih baru dari N hari}
        {--chunk=1000 : Jumlah baris yang dihapus per batch}
        {--dry-run : Hanya tampilkan jumlahnya, jangan hapus}
        {--force : Jalankan tanpa konfirmasi (non-interaktif)}';

    protected $description = 'Pangkas activity_logs yang lebih tua dari N hari (default 365). DESTRUKTIF.';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $chunk = max(100, (int) $this->option('chunk'));
        $batas = now()->subDays($days);

        $db = DB::connection('mysql');
        $query = fn () => $db->table('activity_logs')->where('created_at', '<', $batas);

        $total = $db->table('activity_logs')->count();
        $lama = $query()->count();

        $this->line('DB        : ' . $db->getDatabaseName());
        $this->line('Batas     : sebelum ' . $batas->format('Y-m-d H:i') . " (lebih tua dari {$days} hari)");
        $this->line('Total log : ' . number_format($total));
        $this->warn('Akan dihapus: ' . number_format($lama) . ' baris');

        if ($lama === 0) {
            $this->info('Tidak ada yang perlu dipangkas.');

            return self::SUCCESS;
        }

        if ($this->option('dry-run')) {
            $this->info('Dry run — tidak ada yang dihapus.');

            return self::SUCCESS;
        }

        if (! $this->option('force') && ! $this->confirm('Lanjutkan? Tindakan ini PERMANEN.')) {
            $this->info('Dibatalkan.');

            return self::SUCCESS;
        }

        $dihapus = 0;
        $bar = $this->output->createProgressBar($lama);

        do {
            // limit() pada DELETE: satu batch kecil, lalu lepas kunci sebelum batch
            // berikutnya. Jauh lebih ramah daripada satu DELETE untuk jutaan baris.
            $n = $query()->limit($chunk)->delete();
            $dihapus += $n;
            $bar->advance($n);
        } while ($n > 0);

        $bar->finish();
        $this->newLine(2);
        $this->info('Selesai: ' . number_format($dihapus) . ' baris dihapus, '
            . number_format($db->table('activity_logs')->count()) . ' tersisa.');

        return self::SUCCESS;
    }
}
