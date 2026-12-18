<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('work_order_logs', function (Blueprint $table) {
            // Target plan (%) saat progres disimpan di bawah target (kind = 'target'). NULL = entri biasa.
            $table->unsignedTinyInteger('target')->nullable()->after('progress');
        });
    }

    public function down(): void
    {
        Schema::table('work_order_logs', function (Blueprint $table) {
            $table->dropColumn('target');
        });
    }
};
