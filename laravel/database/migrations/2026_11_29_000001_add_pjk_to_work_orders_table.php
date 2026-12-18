<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('work_orders', function (Blueprint $table) {
            // PJK = kerja lembur. Penanda saja: status dan progres pekerjaan tidak berubah.
            $table->boolean('pjk')->default(false)->after('status');
            $table->string('pjk_issue', 30)->nullable()->after('pjk');     // jenis masalah (Man/Material/...) saat dijadikan PJK
            $table->string('pjk_reason', 500)->nullable()->after('pjk_issue');
        });
    }

    public function down(): void
    {
        Schema::table('work_orders', function (Blueprint $table) {
            $table->dropColumn(['pjk', 'pjk_issue', 'pjk_reason']);
        });
    }
};
