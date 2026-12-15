<?php

namespace App\Models\Concerns;

/**
 * Untuk tabel yang hanya punya created_at ($timestamps = false).
 *
 * Tanpa ini kolomnya diisi DEFAULT CURRENT_TIMESTAMP, yaitu jam server DATABASE
 * (WIB), padahal aplikasi menulis & membaca semua waktu sebagai UTC — akibatnya
 * jam yang tampil maju 7 jam. Aplikasi yang mengisi, bukan database.
 *
 * Jangan diganti dengan opsi `timezone` pada koneksi mysql: kolom TIMESTAMP yang
 * sudah ada akan ikut tergeser saat dibaca.
 */
trait StampsCreatedAt
{
    protected static function bootStampsCreatedAt(): void
    {
        static::creating(function ($model) {
            $model->created_at ??= now();
        });
    }
}
