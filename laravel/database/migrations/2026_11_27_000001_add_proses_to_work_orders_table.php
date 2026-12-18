<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('work_orders', function (Blueprint $table) {
            // Proses pekerjaan: Rangka / Cetak / Cutting & Pembenahan / Setting & Cropping / Finishing / Moulding / Repair.
            // NULL = pekerjaan lama (dibuat sebelum fitur proses).
            $table->string('proses', 30)->nullable()->after('work');
            $table->index('proses');
        });
    }

    public function down(): void
    {
        Schema::table('work_orders', function (Blueprint $table) {
            $table->dropIndex(['proses']);
            $table->dropColumn('proses');
        });
    }
};
