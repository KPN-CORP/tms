<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * Business Unit dari database hcis (kpncorp) — tabel master_bisnisunits.
 * Sumber dropdown Business Unit (nama_bisnis). Read-only.
 */
class KpnBusinessUnit extends Model
{
    protected $connection = 'kpncorp';
    protected $table = 'master_bisnisunits';
    public $timestamps = false;

    /** Kunci cache daftar nama BU. Dibersihkan oleh `php artisan optimize:clear`. */
    public const CACHE_KEY = 'org.business-unit-names';

    /** Berapa lama daftar BU dianggap masih segar. */
    public const CACHE_TTL_MINUTES = 360;

    /**
     * Daftar nama business unit (nama_bisnis), terurut.
     *
     * Di-cache karena ini master data yang nyaris tak berubah pada database
     * hcis yang READ-ONLY, sementara pemanggilnya ada di belasan halaman --
     * setiap render daftar/filter dulu menembak koneksi kedua lagi.
     *
     * Disimpan sebagai array (bukan Collection) supaya isinya tetap terbaca
     * apa pun cache driver-nya; pemanggil tetap menerima Collection.
     *
     * Deploy menjalankan `optimize:clear`, jadi cache ikut gugur setiap rilis.
     * Di luar itu panggil `forgetNames()` bila master BU baru saja berubah.
     */
    public static function names(): \Illuminate\Support\Collection
    {
        $names = Cache::remember(
            self::CACHE_KEY,
            now()->addMinutes(self::CACHE_TTL_MINUTES),
            fn () => static::query()
                ->whereNotNull('nama_bisnis')
                ->where('nama_bisnis', '!=', '')
                ->orderBy('nama_bisnis')
                ->pluck('nama_bisnis')
                ->unique()
                ->values()
                ->all()
        );

        return collect($names);
    }

    /** Buang cache daftar BU (mis. setelah master hcis diperbarui). */
    public static function forgetNames(): void
    {
        Cache::forget(self::CACHE_KEY);
    }
}
