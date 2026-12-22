<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Tahap 10C-3b: saran ditujukan kepada 'admin' (Admin Program Studi) atau kepada pimpinan berjabatan tertentu. Saran lama tetap ke admin. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('saran', function (Blueprint $t) {
            $t->string('tujuan', 60)->default('admin')->after('kategori');
            $t->index('tujuan');
        });
    }

    public function down(): void
    {
        Schema::table('saran', function (Blueprint $t) {
            $t->dropIndex(['tujuan']);
            $t->dropColumn('tujuan');
        });
    }
};
