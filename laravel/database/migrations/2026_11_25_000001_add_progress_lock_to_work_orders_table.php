<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('work_orders', function (Blueprint $table) {
            // true = progress sudah diupload karyawan (Public); setelah itu hanya Leader / Superadmin yang boleh mengubah.
            $table->boolean('progress_locked')->default(false)->after('progress');
        });
    }

    public function down(): void
    {
        Schema::table('work_orders', function (Blueprint $table) {
            $table->dropColumn('progress_locked');
        });
    }
};
