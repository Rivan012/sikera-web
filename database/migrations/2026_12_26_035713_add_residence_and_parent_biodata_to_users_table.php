<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('tempat_tinggal', 100)->nullable()->after('pendidikan_terakhir');
            $table->string('pendidikan_terakhir_orang_tua', 100)->nullable()->after('tempat_tinggal');
            $table->string('pekerjaan_orang_tua', 150)->nullable()->after('pendidikan_terakhir_orang_tua');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn([
                'tempat_tinggal',
                'pendidikan_terakhir_orang_tua',
                'pekerjaan_orang_tua',
            ]);
        });
    }
};
