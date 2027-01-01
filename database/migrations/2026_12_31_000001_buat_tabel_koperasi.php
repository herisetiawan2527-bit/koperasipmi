<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // --- Pengguna dan pengaturan ------------------------------------------------
        Schema::create('peran', function (Blueprint $t) {
            $t->string('id', 40)->primary();
            $t->string('nama', 80);
            $t->string('deskripsi', 200)->default('');
            $t->enum('cakupan', ['semua', 'sendiri'])->default('semua');
            $t->json('izin');
            $t->boolean('bawaan')->default(false);
            $t->timestamps();
        });
        Schema::create('unit_kerja', function (Blueprint $t) {
            $t->id();
            $t->string('nama', 120)->unique();
            $t->unsignedSmallInteger('urutan')->default(0);
            $t->string('keterangan', 200)->default('');
            $t->boolean('aktif')->default(true);
            $t->timestamps();
        });
        Schema::create('anggota', function (Blueprint $t) {
            $t->id();
            $t->string('nomor', 32)->unique();
            $t->string('nama', 120)->index();
            $t->foreignId('unit_kerja_id')->nullable()->constrained('unit_kerja')->restrictOnDelete();
            $t->enum('jenis', ['Aktif', 'Penabung']);
            $t->enum('status', ['Calon', 'Aktif', 'Keluar'])->default('Calon')->index();
            $t->string('telepon', 30)->default('');
            $t->string('alamat', 300)->default('');
            $t->date('tanggal_masuk');
            $t->date('tanggal_keluar')->nullable();
            $t->boolean('contoh')->default(false);
            $t->foreignId('dibuat_oleh')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::table('users', function (Blueprint $t) {
            $t->string('email')->nullable()->change();
            $t->string('username', 32)->nullable()->unique()->after('name');
            $t->string('peran_id', 40)->nullable()->after('password');
            $t->foreignId('anggota_id')->nullable()->unique()->after('peran_id')->constrained('anggota')->nullOnDelete();
            $t->boolean('aktif')->default(true)->after('anggota_id');
            // Pendaftar baru menunggu sampai Super Admin memberi peran.
            $t->boolean('menunggu')->default(false)->after('aktif');
            $t->foreign('peran_id')->references('id')->on('peran')->restrictOnDelete();
        });
        Schema::create('riwayat_jenis', function (Blueprint $t) {
            $t->id();
            $t->foreignId('anggota_id')->constrained('anggota')->cascadeOnDelete();
            $t->enum('jenis_lama', ['Aktif', 'Penabung']);
            $t->enum('jenis_baru', ['Aktif', 'Penabung']);
            $t->date('tanggal');
            $t->string('alasan', 300);
            $t->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $t->timestamps();
        });
        Schema::create('pengaturan', function (Blueprint $t) {
            $t->string('kunci', 40)->primary();
            $t->json('nilai');
            $t->timestamps();
        });
        Schema::create('pengurus', function (Blueprint $t) {
            $t->id();
            $t->foreignId('anggota_id')->nullable()->constrained('anggota')->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('nama', 120);
            $t->string('jabatan', 80);
            $t->unsignedSmallInteger('urutan')->default(0);
            $t->string('ttd', 200)->nullable();
            $t->date('mulai');
            $t->date('selesai');
            $t->boolean('aktif')->default(true);
            $t->timestamps();
        });
        Schema::create('nomor_dokumen', function (Blueprint $t) {
            $t->string('kunci', 40)->primary();
            $t->unsignedInteger('terakhir')->default(0);
        });
        Schema::create('log_audit', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('pelaku', 120);
            $t->string('modul', 40)->index();
            $t->string('aksi', 20)->default('tambah')->index();
            $t->string('target', 120)->default('');
            $t->string('ringkasan', 500);
            $t->string('alasan', 300)->nullable();
            $t->timestamp('created_at')->useCurrent()->index();
        });

        // --- Akuntansi --------------------------------------------------------------
        Schema::create('akun', function (Blueprint $t) {
            $t->string('kode', 16)->primary();
            $t->string('nama', 120);
            $t->enum('kelompok', ['aset', 'kewajiban', 'ekuitas', 'pendapatan', 'beban'])->index();
            $t->string('pos', 40);
            $t->enum('saldo_normal', ['debit', 'kredit']);
            $t->string('keterangan', 200)->default('');
            $t->boolean('bawaan')->default(false);
            $t->boolean('aktif')->default(true);
            $t->timestamps();
        });
        Schema::create('jurnal', function (Blueprint $t) {
            $t->id();
            $t->string('nomor', 32)->unique();
            $t->date('tanggal')->index();
            $t->string('sumber', 40)->index();
            $t->string('keterangan', 300);
            $t->string('referensi', 80)->nullable();
            $t->bigInteger('total');
            $t->foreignId('membalik_id')->nullable()->unique()->constrained('jurnal')->restrictOnDelete();
            $t->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $t->timestamps();
        });
        Schema::create('jurnal_baris', function (Blueprint $t) {
            $t->id();
            $t->foreignId('jurnal_id')->constrained('jurnal')->cascadeOnDelete();
            $t->string('akun_kode', 16);
            $t->bigInteger('debit')->default(0);
            $t->bigInteger('kredit')->default(0);
            $t->foreign('akun_kode')->references('kode')->on('akun')->restrictOnDelete()->cascadeOnUpdate();
        });
        Schema::create('periode_tutup', function (Blueprint $t) {
            $t->char('periode', 7)->primary();
            $t->string('catatan', 300)->default('');
            $t->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $t->timestamps();
        });

        // --- Simpanan ---------------------------------------------------------------
        Schema::create('jenis_simpanan', function (Blueprint $t) {
            $t->id();
            $t->string('kode', 40)->unique();
            $t->string('nama', 100);
            $t->string('akun_kode', 16)->unique();
            $t->enum('kategori', ['ekuitas', 'kewajiban']);
            $t->enum('frekuensi', ['sekali', 'bulanan']);
            $t->bigInteger('nominal')->default(0);
            $t->date('berlaku_mulai')->default('2026-01-01');
            $t->boolean('hanya_aktif')->default(false);
            $t->boolean('bawaan')->default(false);
            $t->boolean('aktif')->default(true);
            $t->timestamps();
            $t->foreign('akun_kode')->references('kode')->on('akun')->restrictOnDelete()->cascadeOnUpdate();
        });
        Schema::create('nominal_anggota', function (Blueprint $t) {
            $t->foreignId('anggota_id')->constrained('anggota')->cascadeOnDelete();
            $t->foreignId('jenis_simpanan_id')->constrained('jenis_simpanan')->cascadeOnDelete();
            $t->bigInteger('nominal');
            $t->primary(['anggota_id', 'jenis_simpanan_id']);
        });
        Schema::create('transaksi_simpanan', function (Blueprint $t) {
            $t->id();
            $t->foreignId('anggota_id')->constrained('anggota')->restrictOnDelete();
            $t->foreignId('jenis_simpanan_id')->constrained('jenis_simpanan')->restrictOnDelete();
            $t->foreignId('jurnal_id')->constrained('jurnal')->restrictOnDelete();
            $t->enum('arah', ['masuk', 'keluar']);
            $t->bigInteger('nominal');
            $t->date('tanggal')->index();
            $t->string('sumber', 40);
            $t->string('akun_lawan', 16);
            $t->string('keterangan', 300)->default('');
            // Terisi hanya untuk setoran yang masih berlaku, sehingga setoran ganda ditolak oleh database.
            $t->string('kunci_setoran', 60)->nullable()->unique();
            $t->foreignId('membalik_id')->nullable()->unique()->constrained('transaksi_simpanan')->restrictOnDelete();
            $t->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $t->timestamps();
        });
        Schema::create('pencairan', function (Blueprint $t) {
            $t->id();
            $t->string('nomor', 32)->unique();
            $t->foreignId('jenis_simpanan_id')->constrained('jenis_simpanan')->restrictOnDelete();
            $t->string('akun_kode', 16);
            $t->date('tanggal');
            $t->bigInteger('total');
            $t->string('keterangan', 300)->default('');
            $t->enum('status', ['Diajukan', 'Selesai', 'Ditolak', 'Dibatalkan'])->default('Diajukan')->index();
            $t->string('alasan_tolak', 300)->nullable();
            $t->foreignId('jurnal_id')->nullable()->constrained('jurnal')->restrictOnDelete();
            $t->foreignId('dibuat_oleh')->constrained('users')->restrictOnDelete();
            $t->foreignId('diputuskan_oleh')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamps();
        });
        Schema::create('pencairan_item', function (Blueprint $t) {
            $t->foreignId('pencairan_id')->constrained('pencairan')->cascadeOnDelete();
            $t->foreignId('anggota_id')->constrained('anggota')->restrictOnDelete();
            $t->bigInteger('nominal');
            $t->primary(['pencairan_id', 'anggota_id']);
        });

        // --- Pinjaman, top up, talangan -----------------------------------------------
        Schema::create('pinjaman', function (Blueprint $t) {
            $t->id();
            $t->string('nomor', 32)->unique();
            $t->foreignId('anggota_id')->constrained('anggota')->restrictOnDelete();
            $t->bigInteger('pokok');
            $t->unsignedSmallInteger('tenor');
            $t->decimal('jasa_persen', 6, 3);
            $t->unsignedInteger('bulat')->default(100);
            $t->bigInteger('pokok_bulanan');
            $t->bigInteger('jasa_bulanan');
            $t->enum('status', ['Diajukan', 'Disetujui', 'Ditolak', 'Dibatalkan', 'Berjalan', 'Lunas'])->default('Diajukan')->index();
            $t->enum('cara_lunas', ['angsuran', 'dipercepat', 'topup', 'keluar'])->nullable();
            $t->unsignedSmallInteger('angsuran_dibayar')->default(0);
            $t->bigInteger('sisa_pokok')->default(0);
            $t->date('tanggal_ajukan');
            $t->date('tanggal_setuju')->nullable();
            $t->date('tanggal_cair')->nullable();
            $t->date('tanggal_lunas')->nullable();
            $t->string('akun_kode', 16);
            $t->string('keperluan', 300)->default('');
            $t->string('alasan_tolak', 300)->nullable();
            $t->foreignId('jurnal_cair_id')->nullable()->constrained('jurnal')->restrictOnDelete();
            $t->foreignId('dibuat_oleh')->constrained('users')->restrictOnDelete();
            $t->foreignId('diputuskan_oleh')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamps();
        });
        Schema::create('jadwal_angsuran', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pinjaman_id')->constrained('pinjaman')->cascadeOnDelete();
            $t->unsignedSmallInteger('ke');
            $t->date('jatuh_tempo');
            $t->bigInteger('pokok');
            $t->bigInteger('jasa');
            $t->bigInteger('sisa_sesudah');
            $t->enum('status', ['belum', 'lunas', 'ditutup'])->default('belum');
            $t->foreignId('pembayaran_id')->nullable();
            $t->unique(['pinjaman_id', 'ke']);
            $t->index(['status', 'jatuh_tempo']);
        });
        Schema::create('pembayaran_pinjaman', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pinjaman_id')->constrained('pinjaman')->restrictOnDelete();
            $t->foreignId('anggota_id')->constrained('anggota')->restrictOnDelete();
            $t->enum('jenis', ['angsuran', 'pelunasan', 'topup', 'keluar']);
            $t->unsignedSmallInteger('ke')->default(0);
            $t->bigInteger('pokok');
            $t->bigInteger('jasa');
            $t->string('keterangan', 300)->default('');
            $t->date('tanggal')->index();
            $t->string('akun_kode', 16)->nullable();
            $t->foreignId('jurnal_id')->constrained('jurnal')->restrictOnDelete();
            $t->foreignId('membalik_id')->nullable()->unique()->constrained('pembayaran_pinjaman')->restrictOnDelete();
            $t->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $t->timestamps();
        });
        Schema::table('jadwal_angsuran', fn (Blueprint $t) => $t->foreign('pembayaran_id')->references('id')->on('pembayaran_pinjaman')->restrictOnDelete());
        Schema::create('topup', function (Blueprint $t) {
            $t->id();
            $t->string('nomor', 32)->unique();
            $t->foreignId('pinjaman_lama_id')->constrained('pinjaman')->restrictOnDelete();
            $t->foreignId('pinjaman_baru_id')->nullable()->constrained('pinjaman')->restrictOnDelete();
            $t->foreignId('anggota_id')->constrained('anggota')->restrictOnDelete();
            $t->bigInteger('pokok');
            $t->unsignedSmallInteger('tenor');
            $t->bigInteger('pelunasan')->default(0);
            $t->bigInteger('diterima')->default(0);
            $t->string('akun_kode', 16);
            $t->string('keperluan', 300)->default('');
            $t->enum('status', ['Draf', 'Diajukan', 'Diperiksa', 'Selesai', 'Ditolak', 'Dibatalkan'])->default('Diajukan')->index();
            $t->json('rincian')->nullable();
            $t->date('tanggal_ajukan');
            $t->date('tanggal_periksa')->nullable();
            $t->date('tanggal_setuju')->nullable();
            $t->date('tanggal_cair')->nullable();
            $t->string('alasan_tolak', 300)->nullable();
            $t->foreignId('dibuat_oleh')->constrained('users')->restrictOnDelete();
            $t->foreignId('diputuskan_oleh')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamps();
        });
        Schema::create('talangan', function (Blueprint $t) {
            $t->id();
            $t->string('nomor', 32)->unique();
            $t->foreignId('anggota_id')->constrained('anggota')->restrictOnDelete();
            $t->bigInteger('nominal');
            $t->decimal('jasa_persen', 6, 3);
            $t->unsignedSmallInteger('hari');
            $t->enum('status', ['Diajukan', 'Disetujui', 'Ditolak', 'Dibatalkan', 'Berjalan', 'Lunas'])->default('Diajukan')->index();
            $t->string('keperluan', 200);
            $t->enum('metode', ['sekaligus_potong_gaji', 'bertahap', 'tunai_transfer'])->default('sekaligus_potong_gaji');
            $t->bigInteger('rencana_potongan')->nullable();
            $t->string('catatan', 300)->default('');
            $t->bigInteger('pokok_dibayar')->default(0);
            $t->bigInteger('jasa_dibayar')->default(0);
            $t->date('tanggal_ajukan');
            $t->date('tanggal_periksa')->nullable();
            $t->date('tanggal_setuju')->nullable();
            $t->date('tanggal_cair')->nullable();
            $t->date('jatuh_tempo')->nullable();
            $t->date('tanggal_lunas')->nullable();
            $t->string('akun_kode', 16);
            $t->string('alasan_tolak', 300)->nullable();
            $t->foreignId('jurnal_cair_id')->nullable()->constrained('jurnal')->restrictOnDelete();
            $t->foreignId('dibuat_oleh')->constrained('users')->restrictOnDelete();
            $t->foreignId('diputuskan_oleh')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamps();
        });
        Schema::create('pembayaran_talangan', function (Blueprint $t) {
            $t->id();
            $t->foreignId('talangan_id')->constrained('talangan')->restrictOnDelete();
            $t->foreignId('anggota_id')->constrained('anggota')->restrictOnDelete();
            $t->bigInteger('pokok');
            $t->bigInteger('jasa');
            $t->bigInteger('sisa_sesudah')->default(0);
            $t->string('keterangan', 300)->default('');
            $t->date('tanggal')->index();
            $t->string('akun_kode', 16)->nullable();
            $t->foreignId('jurnal_id')->constrained('jurnal')->restrictOnDelete();
            $t->foreignId('membalik_id')->nullable()->unique()->constrained('pembayaran_talangan')->restrictOnDelete();
            $t->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $t->timestamps();
        });

        // --- Kas ----------------------------------------------------------------------
        Schema::create('transaksi_kas', function (Blueprint $t) {
            $t->id();
            $t->string('nomor', 32)->unique();
            $t->enum('tipe', ['penerimaan', 'pengeluaran', 'setor_bank', 'tarik_bank', 'bunga_bank', 'pajak_bank']);
            $t->date('tanggal')->index();
            $t->string('akun_debit', 16);
            $t->string('akun_kredit', 16);
            $t->bigInteger('nominal');
            $t->string('keterangan', 300);
            $t->string('bukti', 200)->nullable();
            $t->enum('status', ['Diajukan', 'Selesai', 'Ditolak', 'Dibatalkan'])->default('Diajukan')->index();
            $t->string('alasan', 300)->nullable();
            $t->foreignId('jurnal_id')->nullable()->constrained('jurnal')->restrictOnDelete();
            $t->foreignId('dibuat_oleh')->constrained('users')->restrictOnDelete();
            $t->foreignId('diputuskan_oleh')->nullable()->constrained('users')->restrictOnDelete();
            $t->foreign('akun_debit')->references('kode')->on('akun')->restrictOnDelete()->cascadeOnUpdate();
            $t->foreign('akun_kredit')->references('kode')->on('akun')->restrictOnDelete()->cascadeOnUpdate();
            $t->timestamps();
        });
        Schema::create('rekonsiliasi', function (Blueprint $t) {
            $t->id();
            $t->date('tanggal');
            $t->bigInteger('kas_buku');
            $t->bigInteger('kas_fisik');
            $t->bigInteger('bank_buku');
            $t->bigInteger('bank_koran');
            $t->string('catatan', 300)->default('');
            $t->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $t->timestamps();
        });

        // --- Pengaturan SHU per tahun dan catatan laporan ---------------------------------
        Schema::create('shu_pengaturan', function (Blueprint $t) {
            $t->unsignedSmallInteger('tahun')->primary();
            foreach (['pengurus', 'souvenir', 'cadangan', 'anggota', 'modal', 'jasa'] as $k) {
                $t->decimal($k, 7, 4);
            }
            $t->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $t->timestamps();
        });
        Schema::create('catatan_laporan', function (Blueprint $t) {
            $t->string('periode', 24)->primary();
            $t->string('judul', 200);
            $t->mediumText('isi');
            $t->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $t->timestamps();
        });

        // --- SHU, anggota keluar, saldo awal ----------------------------------------------
        Schema::create('shu_tahunan', function (Blueprint $t) {
            $t->unsignedSmallInteger('tahun')->primary();
            $t->enum('status', ['Draf', 'Diperiksa', 'Disahkan', 'Dibayar'])->default('Draf');
            $t->json('hasil');
            $t->string('catatan_pengawas', 500)->nullable();
            $t->string('catatan_rat', 500)->nullable();
            $t->date('tanggal_sah')->nullable();
            $t->foreignId('jurnal_id')->nullable()->constrained('jurnal')->restrictOnDelete();
            $t->foreignId('dibuat_oleh')->constrained('users')->restrictOnDelete();
            $t->foreignId('diperiksa_oleh')->nullable()->constrained('users')->restrictOnDelete();
            $t->foreignId('disahkan_oleh')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamps();
        });
        Schema::create('shu_rincian', function (Blueprint $t) {
            $t->id();
            $t->unsignedSmallInteger('tahun');
            $t->foreignId('anggota_id')->constrained('anggota')->restrictOnDelete();
            $t->bigInteger('modal');
            $t->bigInteger('jasa');
            $t->bigInteger('shu_modal');
            $t->bigInteger('shu_jasa');
            $t->bigInteger('nominal');
            $t->enum('metode', ['tunai', 'transfer', 'tabungan'])->nullable();
            $t->date('tanggal_bayar')->nullable();
            $t->foreignId('jurnal_id')->nullable()->constrained('jurnal')->restrictOnDelete();
            $t->unique(['tahun', 'anggota_id']);
            $t->foreign('tahun')->references('tahun')->on('shu_tahunan')->cascadeOnDelete();
        });
        Schema::create('anggota_keluar', function (Blueprint $t) {
            $t->id();
            $t->string('nomor', 32)->unique();
            $t->foreignId('anggota_id')->constrained('anggota')->restrictOnDelete();
            $t->date('tanggal_keluar');
            $t->string('alasan', 300);
            $t->json('rincian');
            $t->string('akun_kode', 16);
            $t->bigInteger('shu')->default(0);
            $t->string('alasan_shu', 300)->nullable();
            $t->bigInteger('hak');
            $t->bigInteger('kewajiban');
            $t->bigInteger('bersih');
            $t->enum('status', ['Diajukan', 'Disetujui', 'Selesai', 'Ditolak', 'Dibatalkan'])->default('Diajukan')->index();
            $t->string('catatan', 300)->nullable();
            $t->date('tanggal_bayar')->nullable();
            $t->string('referensi', 80)->nullable();
            $t->string('catatan_bayar', 300)->nullable();
            $t->json('riwayat')->nullable();
            $t->foreignId('jurnal_id')->nullable()->constrained('jurnal')->restrictOnDelete();
            $t->foreignId('dibuat_oleh')->constrained('users')->restrictOnDelete();
            $t->foreignId('dibayar_oleh')->nullable()->constrained('users')->restrictOnDelete();
            $t->foreignId('diputuskan_oleh')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamps();
        });
        Schema::create('saldo_awal', function (Blueprint $t) {
            $t->id();
            $t->date('tanggal');
            $t->json('ringkasan');
            $t->boolean('dibatalkan')->default(false);
            $t->string('alasan_batal', 300)->nullable();
            $t->foreignId('jurnal_id')->constrained('jurnal')->restrictOnDelete();
            $t->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $t->timestamps();
        });

        DB::statement('ALTER TABLE jurnal ADD CONSTRAINT cek_jurnal_total CHECK (total > 0)');
        DB::statement('ALTER TABLE jurnal_baris ADD CONSTRAINT cek_baris_satu_sisi CHECK (debit >= 0 AND kredit >= 0 AND (debit = 0) <> (kredit = 0))');
        DB::statement('ALTER TABLE transaksi_simpanan ADD CONSTRAINT cek_simpanan_nominal CHECK (nominal > 0)');
        DB::statement('ALTER TABLE pinjaman ADD CONSTRAINT cek_pinjaman CHECK (pokok > 0 AND tenor > 0 AND sisa_pokok >= 0)');
        DB::statement('ALTER TABLE talangan ADD CONSTRAINT cek_talangan CHECK (nominal > 0 AND pokok_dibayar BETWEEN 0 AND nominal)');
    }

    public function down(): void
    {
        Schema::disableForeignKeyConstraints();
        Schema::table('users', function (Blueprint $t) {
            $t->dropForeign(['peran_id']);
            $t->dropForeign(['anggota_id']);
            $t->dropColumn(['username', 'peran_id', 'anggota_id', 'aktif', 'menunggu']);
        });
        foreach (['saldo_awal', 'anggota_keluar', 'shu_rincian', 'shu_tahunan', 'catatan_laporan', 'shu_pengaturan', 'rekonsiliasi', 'transaksi_kas', 'pembayaran_talangan', 'talangan', 'topup', 'jadwal_angsuran', 'pembayaran_pinjaman', 'pinjaman', 'pencairan_item', 'pencairan', 'transaksi_simpanan', 'nominal_anggota', 'jenis_simpanan', 'periode_tutup', 'jurnal_baris', 'jurnal', 'akun', 'log_audit', 'nomor_dokumen', 'pengurus', 'pengaturan', 'riwayat_jenis', 'anggota', 'unit_kerja', 'peran'] as $tabel) {
            Schema::dropIfExists($tabel);
        }
        Schema::enableForeignKeyConstraints();
    }
};
