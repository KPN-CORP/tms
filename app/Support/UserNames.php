<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Peta id user -> nama, di-cache selama SATU request.
 *
 * Nama orang tinggal di database hcis (kpncorp), koneksi terpisah yang tidak bisa
 * di-join. Setiap pemanggil yang butuh "siapa nama user #123" karena itu harus
 * menembak koneksi kedua. Pada operasi massal pemanggilnya banyak dan id-nya
 * berulang: menyimpan 20 baris Implementation Plan dengan PIC yang sama dulu
 * mengirim 20 query identik ke hcis — satu per baris, lewat LogsActivity.
 *
 * Service ini terdaftar `scoped` (lihat AppServiceProvider), jadi cache-nya hidup
 * selama satu request lalu hilang. Itu penting untuk LogsActivity: nama tetap
 * di-SNAPSHOT pada saat kejadian, hanya saja kejadian-kejadian dalam satu request
 * yang sama berbagi satu pembacaan.
 */
class UserNames
{
    /** @var array<int, ?string> id => nama (null = tidak ditemukan di hcis) */
    private array $cache = [];

    /**
     * Nama untuk sekumpulan id, dalam satu query untuk yang belum pernah dibaca.
     *
     * @param  iterable<int|string>  $ids
     * @return Collection<int, string> hanya id yang ketemu; id yang hilang tidak muncul
     */
    public function forIds(iterable $ids): Collection
    {
        $diminta = collect($ids)
            ->map(fn ($id) => is_numeric($id) ? (int) $id : null)
            ->filter()
            ->unique()
            ->values();

        $belum = $diminta->reject(fn (int $id) => array_key_exists($id, $this->cache))->values();

        if ($belum->isNotEmpty()) {
            $ketemu = User::whereIn('id', $belum->all())->pluck('name', 'id');

            // id yang tidak ketemu ikut di-cache sebagai null, supaya tidak
            // ditanyakan ulang pada penulisan berikutnya di request yang sama.
            foreach ($belum as $id) {
                $this->cache[$id] = $ketemu->get($id);
            }
        }

        return $diminta
            ->mapWithKeys(fn (int $id) => [$id => $this->cache[$id] ?? null])
            ->filter(fn (?string $nama) => $nama !== null);
    }

    /** Nama satu user (null bila tidak ada di hcis). */
    public function forId($id): ?string
    {
        return $this->forIds([$id])->get(is_numeric($id) ? (int) $id : -1);
    }
}
