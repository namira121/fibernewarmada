<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * "Nomor revisi" data bersama. Berubah setiap ada penulisan lewat API (tambah/ubah pekerjaan, progress, karyawan, dst.).
 * Dipakai untuk 2 hal:
 *  1) /api/sync: browser cukup menanyakan nomor ini (murah) dan baru mengunduh data lengkap bila berubah.
 *  2) Cache hasil query berat (daftar pekerjaan, riwayat, karyawan) yang kuncinya memuat nomor ini,
 *     jadi banyak orang yang mengambil data yang sama hanya membebani database satu kali.
 */
class SyncRev
{
    private const KEY = 'fiber.sync.rev';

    public static function current(): string
    {
        $v = Cache::get(self::KEY);

        return (string) ($v ?: self::bump());
    }

    public static function bump(): string
    {
        $v = Str::lower(Str::random(10));
        Cache::forever(self::KEY, $v);

        return $v;
    }

    /** Cache hasil $fn untuk revisi saat ini. $scope membedakan data per peran / per leader. */
    public static function remember(string $name, string $scope, callable $fn, int $ttl = 120): mixed
    {
        return Cache::remember('fiber.' . $name . '.' . md5($scope) . '.' . self::current(), $ttl, $fn);
    }
}
