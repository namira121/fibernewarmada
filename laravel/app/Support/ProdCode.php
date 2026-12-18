<?php

namespace App\Support;

/**
 * Kode lembar picklist. Satu bendel picklist punya Prod. Order yang SAMA (mis. 4002) di beberapa lembar;
 * pembeda tiap lembar adalah kode proses pada barcode: 4002-100 (cetak), 4002-200 (cutting), dst.
 *  - kode        = isi barcode lembar ("4002-100"), UNIK, dipakai sebagai pengenal pekerjaan.
 *  - prod_order  = nomor Prod. Order ("4002"), boleh sama antar lembar. Dipakai untuk tanya SAP.
 *  - kode_proses = angka setelah tanda minus ("100"); kosong untuk pekerjaan MAN_.
 */
final class ProdCode
{
    /** @return array{0:string,1:?string} [prod_order, kode_proses] */
    public static function split(string $kode): array
    {
        $kode = trim($kode);
        if (preg_match('/^(.+?)-(\d{1,10})$/', $kode, $m) && ! preg_match('/^MAN_/i', $kode)) {
            return [$m[1], $m[2]];
        }

        return [$kode, null];
    }
}
