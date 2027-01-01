<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Rencana anggaran pendapatan dan belanja koperasi (RAPB) yang ditetapkan RAT, satu angka per akun per tahun. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('anggaran', function (Blueprint $t) {
            $t->unsignedSmallInteger('tahun');
            $t->string('akun_kode', 16);
            $t->unsignedBigInteger('nominal');
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->primary(['tahun', 'akun_kode']);
            $t->foreign('akun_kode')->references('kode')->on('akun')->cascadeOnDelete()->cascadeOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('anggaran');
    }
};
