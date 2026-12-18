<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Prod. Order tidak unik: satu bendel picklist berisi beberapa lembar dengan Prod. Order sama,
 * dibedakan oleh kode proses di barcode (4002-100, 4002-200, ...).
 * -> kolom `kode` (isi barcode, UNIK) menjadi pengenal pekerjaan; `prod_order` boleh berulang.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE work_orders ADD COLUMN kode VARCHAR(60) NULL AFTER prod_order, ADD COLUMN kode_proses VARCHAR(20) NULL AFTER kode');

        // data lama: kode = isi prod_order yang lama; kalau berbentuk 4002-100 pecah jadi Prod. Order + kode proses
        DB::statement('UPDATE work_orders SET kode = prod_order');
        DB::statement("UPDATE work_orders SET kode_proses = SUBSTRING_INDEX(kode, '-', -1), prod_order = SUBSTRING_INDEX(kode, '-', 1) WHERE kode REGEXP '^[^-]+-[0-9]+$' AND kode NOT LIKE 'MAN\\_%'");

        DB::statement('ALTER TABLE work_orders MODIFY kode VARCHAR(60) NOT NULL');
        DB::statement('ALTER TABLE work_orders DROP INDEX work_orders_prod_order_unique');
        DB::statement('ALTER TABLE work_orders ADD UNIQUE KEY work_orders_kode_unique (kode), ADD KEY work_orders_prod_order_index (prod_order)');
    }

    public function down(): void
    {
        // kembali ke aturan lama: hanya bisa kalau tidak ada Prod. Order kembar
        DB::statement('UPDATE work_orders SET prod_order = kode');
        DB::statement('ALTER TABLE work_orders DROP INDEX work_orders_kode_unique, DROP INDEX work_orders_prod_order_index');
        DB::statement('ALTER TABLE work_orders ADD UNIQUE KEY work_orders_prod_order_unique (prod_order)');
        DB::statement('ALTER TABLE work_orders DROP COLUMN kode_proses, DROP COLUMN kode');
    }
};
