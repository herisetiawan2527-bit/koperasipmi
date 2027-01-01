<?php

namespace App\Services;

use App\Models\Akun;
use App\Models\Anggota;
use App\Models\AnggotaKeluar;
use App\Models\Jurnal;
use App\Models\LogAudit;
use App\Models\ShuTahunan;
use App\Models\User;
use App\Support\Ditolak;
use App\Support\KodeAkun;
use Closure;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Inti pembukuan. Setiap perubahan uang berjalan di dalam transaksi(), yang mengunci satu baris
 * bersama lebih dulu, sehingga dua orang yang menekan tombol bersamaan diproses bergantian.
 */
class Buku
{
    public function transaksi(Closure $kerja): mixed
    {
        return DB::transaction(function () use ($kerja) {
            $kunci = DB::table('nomor_dokumen')->where('kunci', 'buku')->lockForUpdate()->first();
            if (! $kunci) {
                DB::table('nomor_dokumen')->insertOrIgnore(['kunci' => 'buku', 'terakhir' => 0]);
                DB::table('nomor_dokumen')->where('kunci', 'buku')->lockForUpdate()->first();
            }

            return $kerja();
        }, 3);
    }

    public function pelaku(): User
    {
        return Auth::user() ?? throw new Ditolak('Silakan masuk kembali.');
    }

    /** Yang mengajukan tidak boleh memutuskan sendiri, kecuali Super Admin. */
    public function pastikanBukanPengaju(int $pembuat): void
    {
        $u = $this->pelaku();
        Ditolak::bila($pembuat === $u->id && ! $u->superAdmin(), 'Pengajuan ini Anda buat sendiri, jadi harus diputuskan orang lain.');
    }

    /** Nomor dokumen berurutan per bulan, misalnya PJM-202612-0007. */
    public function nomor(string $awalan, string $tanggal): string
    {
        $kunci = $awalan.'-'.str_replace('-', '', substr($tanggal, 0, 7));
        DB::table('nomor_dokumen')->insertOrIgnore(['kunci' => $kunci, 'terakhir' => 0]);
        DB::table('nomor_dokumen')->where('kunci', $kunci)->increment('terakhir');

        return sprintf('%s-%04d', $kunci, DB::table('nomor_dokumen')->where('kunci', $kunci)->value('terakhir'));
    }

    public function tanggal(?string $tanggal, ?string $minimal = null, string $label = 'tanggal sebelumnya'): string
    {
        $tanggal = $tanggal ?: hari_ini();
        $d = date_create_immutable_from_format('!Y-m-d', $tanggal);
        Ditolak::bila(! $d || $d->format('Y-m-d') !== $tanggal, 'Tanggal tidak valid.');
        Ditolak::bila($tanggal > hari_ini(), 'Tanggal tidak boleh melewati hari ini.');
        Ditolak::bila($minimal !== null && $tanggal < $minimal, 'Tanggal tidak boleh sebelum '.$label.' ('.tgl($minimal).').');

        return $tanggal;
    }

    private function bulanTutup(string $tanggal): bool
    {
        return DB::table('periode_tutup')->where('periode', substr($tanggal, 0, 7))->exists();
    }

    public function periodeTerbuka(string $tanggal): bool
    {
        return ! $this->bulanTutup($tanggal)
            && ! ShuTahunan::where('tahun', (int) substr($tanggal, 0, 4))->whereIn('status', ['Disahkan', 'Dibayar'])->exists();
    }

    public function pastikanPeriode(string $tanggal): void
    {
        Ditolak::bila(! $this->periodeTerbuka($tanggal), 'Periode '.tgl($tanggal, 'F Y').' sudah tutup buku atau SHU tahunnya sudah disahkan.');
    }

    /** Saldo mengikuti sisi normal akun. */
    public function saldo(string $kode, ?string $sampai = null): int
    {
        $normal = Akun::where('kode', $kode)->value('saldo_normal');
        $n = (int) DB::table('jurnal_baris as b')->join('jurnal as j', 'j.id', '=', 'b.jurnal_id')->where('b.akun_kode', $kode)
            ->when($sampai, fn ($q) => $q->where('j.tanggal', '<=', $sampai))->sum(DB::raw('b.debit - b.kredit'));

        return $normal === 'debit' ? $n : -$n;
    }

    public function akunKas(?string $kode): string
    {
        $kode = $kode ?: KodeAkun::BANK;
        Ditolak::bila(! in_array($kode, KodeAkun::kas(), true), 'Pilih akun kas atau bank.');

        return $kode;
    }

    public function pastikanSaldo(string $kode, int $perlu): void
    {
        $ada = $this->saldo($kode);
        Ditolak::bila($ada < $perlu, 'Saldo '.Akun::where('kode', $kode)->value('nama').' hanya '.rp($ada).', kurang dari '.rp($perlu).'.');
    }

    /**
     * Satu-satunya pintu pencatatan jurnal.
     *
     * @param  array<int,array{0:string,1:int,2:int}>  $baris  [kode akun, debit, kredit]
     */
    public function jurnal(string $tanggal, string $sumber, string $keterangan, array $baris, ?Jurnal $membalik = null, ?string $referensi = null): Jurnal
    {
        if ($sumber === 'bayar_shu') {
            // Membayar SHU tidak mengubah hasil usaha, jadi boleh di tahun yang sudah disahkan.
            Ditolak::bila($this->bulanTutup($tanggal), 'Periode '.tgl($tanggal, 'F Y').' sudah tutup buku.');
        } elseif (! in_array($sumber, ['pengesahan_shu', 'saldo_awal'], true)) {
            $this->pastikanPeriode($tanggal);
        }
        $rapi = [];
        foreach ($baris as [$kode, $debit, $kredit]) {
            Ditolak::bila($debit < 0 || $kredit < 0, 'Nilai jurnal tidak boleh minus.');
            if ($debit > 0) {
                $rapi[] = ['akun_kode' => $kode, 'debit' => $debit, 'kredit' => 0];
            }
            if ($kredit > 0) {
                $rapi[] = ['akun_kode' => $kode, 'debit' => 0, 'kredit' => $kredit];
            }
        }
        $total = array_sum(array_column($rapi, 'debit'));
        Ditolak::bila($total <= 0 || $total !== array_sum(array_column($rapi, 'kredit')), 'Jurnal tidak seimbang, transaksi dibatalkan.');
        $j = Jurnal::create([
            'nomor' => $this->nomor('JU', $tanggal), 'tanggal' => $tanggal, 'sumber' => $sumber, 'keterangan' => mb_substr($keterangan, 0, 300), 'referensi' => $referensi ? mb_substr($referensi, 0, 80) : null,
            'total' => $total, 'membalik_id' => $membalik?->id, 'user_id' => $this->pelaku()->id,
        ]);
        DB::table('jurnal_baris')->insert(array_map(fn ($b) => [...$b, 'jurnal_id' => $j->id], $rapi));

        return $j;
    }

    /** Koreksi selalu lewat jurnal pembalik; catatan asal tidak pernah dihapus. */
    public function balik(Jurnal $asal, string $alasan): Jurnal
    {
        Ditolak::bila(Jurnal::where('membalik_id', $asal->id)->exists(), 'Transaksi ini sudah pernah dibatalkan.');
        foreach (KodeAkun::kas() as $kas) {
            $masuk = (int) $asal->baris()->where('akun_kode', $kas)->sum(DB::raw('debit - kredit'));
            if ($masuk > 0) {
                $this->pastikanSaldo($kas, $masuk);
            }
        }
        $tanggal = $this->periodeTerbuka($asal->tanggal) ? $asal->tanggal : hari_ini();

        return $this->jurnal($tanggal, 'pembatalan', "Pembatalan {$asal->nomor}: {$alasan}", $asal->baris->map(fn ($b) => [$b->akun_kode, $b->kredit, $b->debit])->all(), $asal);
    }

    public function alasan(?string $alasan): string
    {
        $alasan = trim((string) $alasan);
        Ditolak::bila(mb_strlen($alasan) < 3, 'Isi alasannya terlebih dahulu.');

        return mb_substr($alasan, 0, 250);
    }

    /** Anggota yang boleh bertransaksi: berstatus Aktif dan tidak sedang proses keluar. */
    public function anggotaAktif(int $id): Anggota
    {
        $a = Anggota::findOrFail($id);
        Ditolak::bila($a->status !== 'Aktif', "{$a->nama} berstatus {$a->status}, jadi tidak bisa bertransaksi.");
        Ditolak::bila(AnggotaKeluar::where('anggota_id', $id)->whereIn('status', AnggotaKeluar::TERBUKA)->exists(), "{$a->nama} sedang dalam proses keluar. Selesaikan atau batalkan proses itu dulu.");

        return $a;
    }

    private const AKSI = [
        'Mengubah' => 'ubah', 'Memperbarui' => 'ubah', 'Menghapus' => 'hapus', 'Mereset' => 'hapus', 'Membatalkan' => 'batal', 'Menolak' => 'batal',
        'Menyetujui' => 'setujui', 'Mengesahkan' => 'setujui', 'Memeriksa' => 'setujui', 'Masuk' => 'masuk', 'Mencetak' => 'cetak', 'Mengunduh' => 'cetak',
    ];

    public function catat(string $modul, string $ringkasan, string $target = '', ?string $alasan = null): void
    {
        $u = Auth::user();
        // Nomor dokumen di dalam ringkasan menjadi sasaran catatan bila tidak disebut khusus.
        $target = $target ?: (preg_match('/\b[A-Z]{2,4}-\d{6}-\d+\b/', $ringkasan, $m) ? $m[0] : '');
        LogAudit::create([
            'user_id' => $u?->id, 'pelaku' => $u?->name ?? 'Sistem', 'modul' => $modul, 'aksi' => self::AKSI[strtok($ringkasan, ' ')] ?? 'tambah',
            'target' => mb_substr($target, 0, 120), 'ringkasan' => mb_substr($ringkasan, 0, 500), 'alasan' => $alasan === null ? null : mb_substr($alasan, 0, 300),
        ]);
    }
}
