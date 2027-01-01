<?php

namespace App\Services;

use App\Models\Akun;
use App\Models\JenisSimpanan;
use App\Models\Jurnal;
use App\Models\Pencairan;
use App\Models\Rekonsiliasi;
use App\Models\TransaksiKas;
use App\Support\Ditolak;
use App\Support\KodeAkun;
use Illuminate\Support\Facades\DB;

class KasService
{
    /** Judul tampilan untuk setiap jenis transaksi kas. */
    public const TIPE = [
        'penerimaan' => 'Penerimaan', 'pengeluaran' => 'Pengeluaran', 'setor_bank' => 'Setor ke bank', 'tarik_bank' => 'Tarik dari bank',
        'bunga_bank' => 'Bunga bank', 'pajak_bank' => 'Pajak dan biaya bank',
    ];

    public function __construct(private Buku $buku) {}

    /** Akun yang rinciannya dijaga menu lain, jadi tidak boleh diisi lewat kas atau jurnal umum. */
    public static function terkunci(bool $umum = false): array
    {
        // Jurnal umum boleh menyentuh pendapatan jasa, untuk penyesuaian jasa yang masih harus diterima di akhir periode.
        return [...($umum ? array_diff(KodeAkun::TERKUNCI, [KodeAkun::JASA, KodeAkun::JASA_TALANGAN]) : KodeAkun::TERKUNCI), ...JenisSimpanan::pluck('akun_kode')->all()];
    }

    /** Akun lawan yang boleh dipilih: pendapatan, kewajiban, dan ekuitas untuk penerimaan; beban dan lainnya untuk pengeluaran. */
    public function akunLawan(string $tipe)
    {
        $kelompok = $tipe === 'penerimaan' ? ['pendapatan', 'kewajiban', 'ekuitas'] : ['beban'];

        return Akun::where('aktif', true)->whereIn('kelompok', $kelompok)->whereNotIn('kode', self::terkunci())->orderBy('kode')->get();
    }

    /** Penerimaan dan mutasi bank langsung tercatat. Pengeluaran menunggu Ketua. */
    public function catat(string $tipe, ?string $tanggal, ?string $kas, ?string $lawan, int $nominal, ?string $keterangan, ?string $bukti = null): TransaksiKas
    {
        return $this->buku->transaksi(function () use ($tipe, $tanggal, $kas, $lawan, $nominal, $keterangan, $bukti) {
            $tanggal = $this->buku->tanggal($tanggal);
            $this->buku->pastikanPeriode($tanggal);
            Ditolak::bila($nominal <= 0, 'Isi nominalnya.');
            $keterangan = $this->buku->alasan($keterangan);
            if (in_array($tipe, ['penerimaan', 'pengeluaran'], true)) {
                $kas = $this->buku->akunKas($kas);
                Ditolak::bila(! $this->akunLawan($tipe)->contains('kode', $lawan), 'Akun itu tidak bisa dipakai di sini. Simpanan, pinjaman, talangan, dan SHU dicatat dari menunya masing-masing.');
            }
            [$debit, $kredit] = match ($tipe) {
                'penerimaan' => [$kas, $lawan],
                'pengeluaran' => [$lawan, $kas],
                'setor_bank' => [KodeAkun::BANK, KodeAkun::KAS],
                'tarik_bank' => [KodeAkun::KAS, KodeAkun::BANK],
                'bunga_bank' => [KodeAkun::BANK, KodeAkun::BUNGA_BANK],
                'pajak_bank' => [KodeAkun::PAJAK_BANK, KodeAkun::BANK],
                default => throw new Ditolak('Jenis transaksi tidak dikenal.'),
            };
            $t = TransaksiKas::create([
                'nomor' => $this->buku->nomor('KAS', $tanggal), 'tipe' => $tipe, 'tanggal' => $tanggal, 'akun_debit' => $debit, 'akun_kredit' => $kredit,
                'nominal' => $nominal, 'keterangan' => $keterangan, 'bukti' => $bukti, 'dibuat_oleh' => $this->buku->pelaku()->id,
            ]);
            $tipe === 'pengeluaran' ? $this->buku->pastikanSaldo($kredit, $nominal) : $this->bukukan($t);
            $this->buku->catat('kas', ($t->status === 'Selesai' ? 'Mencatat ' : 'Mengajukan ').mb_strtolower(self::TIPE[$tipe])." {$t->nomor} ".rp($nominal).": $keterangan");

            return $t;
        });
    }

    private function bukukan(TransaksiKas $t): void
    {
        if (in_array($t->akun_kredit, KodeAkun::kas(), true)) {
            $this->buku->pastikanSaldo($t->akun_kredit, $t->nominal);
        }
        $j = $this->buku->jurnal($t->tanggal, "kas_{$t->tipe}", $t->keterangan, [[$t->akun_debit, $t->nominal, 0], [$t->akun_kredit, 0, $t->nominal]], null, $t->nomor);
        $t->update(['status' => 'Selesai', 'jurnal_id' => $j->id]);
    }

    /**
     * Jurnal umum dengan banyak baris, langsung dibukukan.
     *
     * @param  array<int,array{0:string,1:int,2:int}>  $baris
     */
    public function jurnalUmum(?string $tanggal, ?string $keterangan, ?string $referensi, array $baris): Jurnal
    {
        return $this->buku->transaksi(function () use ($tanggal, $keterangan, $referensi, $baris) {
            $tanggal = $this->buku->tanggal($tanggal);
            $keterangan = $this->buku->alasan($keterangan);
            $baris = array_values(array_filter($baris, fn ($b) => $b[0] !== '' && ($b[1] || $b[2])));
            Ditolak::bila(count($baris) < 2, 'Isi sedikitnya dua baris akun.');
            $kode = array_column($baris, 0);
            Ditolak::bila((bool) array_filter($baris, fn ($b) => $b[1] && $b[2]), 'Satu baris hanya boleh berisi debit atau kredit.');
            $kunci = array_intersect($kode, self::terkunci(true));
            Ditolak::bila((bool) $kunci, 'Akun '.implode(', ', array_unique($kunci)).' punya rincian sendiri. Ubah lewat menu simpanan, pinjaman, talangan, atau SHU.');
            Ditolak::bila(Akun::whereIn('kode', $kode)->where('aktif', true)->count() !== count(array_unique($kode)), 'Ada akun yang tidak aktif atau tidak dikenal.');
            foreach (array_intersect(KodeAkun::kas(), $kode) as $kas) {
                $keluar = collect($baris)->where(0, $kas)->sum(fn ($b) => $b[2] - $b[1]);
                if ($keluar > 0) {
                    $this->buku->pastikanSaldo($kas, $keluar);
                }
            }
            $j = $this->buku->jurnal($tanggal, 'umum', $keterangan, $baris, null, $referensi);
            $this->buku->catat('jurnal', "Mencatat jurnal umum {$j->nomor} ".rp($j->total).": $keterangan");

            return $j;
        });
    }

    private function pastikanManual(Jurnal $j): void
    {
        Ditolak::bila($j->sumber !== 'umum', 'Hanya jurnal umum yang bisa diubah dari sini. Jurnal otomatis dibatalkan dari menu asalnya.');
        Ditolak::bila($j->pembalik()->exists(), 'Jurnal ini sudah pernah dibatalkan atau dikoreksi.');
    }

    /** Koreksi membuat jurnal pembalik lalu jurnal baru. */
    public function koreksiJurnal(int $id, ?string $tanggal, ?string $keterangan, ?string $referensi, array $baris, ?string $alasan): Jurnal
    {
        return $this->buku->transaksi(function () use ($id, $tanggal, $keterangan, $referensi, $baris, $alasan) {
            $j = Jurnal::with('baris')->findOrFail($id);
            $this->pastikanManual($j);
            $alasan = $this->buku->alasan($alasan);
            $this->buku->balik($j, $alasan);
            $baru = $this->jurnalUmum($tanggal, $keterangan, $referensi, $baris);
            $this->buku->catat('jurnal', "Mengubah jurnal {$j->nomor} menjadi {$baru->nomor}: $alasan", $j->nomor, $alasan);

            return $baru;
        });
    }

    public function batalkanJurnal(int $id, ?string $alasan): void
    {
        $this->buku->transaksi(function () use ($id, $alasan) {
            $j = Jurnal::with('baris')->findOrFail($id);
            $this->pastikanManual($j);
            $alasan = $this->buku->alasan($alasan);
            $this->buku->balik($j, $alasan);
            $this->buku->catat('jurnal', "Membatalkan jurnal {$j->nomor}: $alasan", $j->nomor, $alasan);
        });
    }

    public function putuskan(int $id, bool $setuju, ?string $alasan = null): void
    {
        $this->buku->transaksi(function () use ($id, $setuju, $alasan) {
            $t = TransaksiKas::findOrFail($id);
            Ditolak::bila($t->status !== 'Diajukan', "Transaksi ini sudah {$t->status}.");
            $this->buku->pastikanBukanPengaju($t->dibuat_oleh);
            if ($setuju) {
                $this->bukukan($t);
            }
            $t->update(['diputuskan_oleh' => $this->buku->pelaku()->id, ...($setuju ? [] : ['status' => 'Ditolak', 'alasan' => $this->buku->alasan($alasan)])]);
            $this->buku->catat('kas', ($setuju ? 'Menyetujui' : 'Menolak')." {$t->nomor}.");
        });
    }

    public function batalkan(int $id, ?string $alasan): void
    {
        $this->buku->transaksi(function () use ($id, $alasan) {
            $t = TransaksiKas::findOrFail($id);
            $alasan = $this->buku->alasan($alasan);
            Ditolak::bila(! in_array($t->status, ['Diajukan', 'Selesai'], true), "Transaksi ini sudah {$t->status}.");
            if ($t->jurnal_id) {
                $this->buku->balik($t->jurnal()->firstOrFail(), $alasan);
            }
            $t->update(['status' => 'Dibatalkan', 'alasan' => $alasan]);
            $this->buku->catat('kas', "Membatalkan {$t->nomor}: $alasan");
        });
    }

    public function rekonsiliasi(?string $tanggal, int $kas, int $bank, ?string $catatan): Rekonsiliasi
    {
        $tanggal = $this->buku->tanggal($tanggal);
        $r = Rekonsiliasi::create([
            'tanggal' => $tanggal, 'kas_buku' => $this->buku->saldo(KodeAkun::KAS, $tanggal), 'kas_fisik' => $kas, 'bank_buku' => $this->buku->saldo(KodeAkun::BANK, $tanggal),
            'bank_koran' => $bank, 'catatan' => mb_substr((string) $catatan, 0, 300), 'user_id' => $this->buku->pelaku()->id,
        ]);
        $this->buku->catat('kas', 'Rekonsiliasi '.tgl($tanggal).'.');

        return $r;
    }

    public function tutupBuku(string $periode, ?string $catatan): void
    {
        $this->buku->transaksi(function () use ($periode, $catatan) {
            Ditolak::bila(! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $periode), 'Periode tidak valid.');
            Ditolak::bila($periode >= substr(hari_ini(), 0, 7), 'Hanya bulan yang sudah lewat yang bisa ditutup.');
            Ditolak::bila(DB::table('periode_tutup')->where('periode', $periode)->exists(), 'Periode itu sudah ditutup.');
            Ditolak::bila(TransaksiKas::where('status', 'Diajukan')->where('tanggal', 'like', "$periode%")->exists(), 'Masih ada transaksi kas di bulan itu yang menunggu keputusan.');
            Ditolak::bila(Pencairan::where('status', 'Diajukan')->where('tanggal', 'like', "$periode%")->exists(), 'Masih ada pencairan tabungan di bulan itu yang menunggu keputusan.');
            DB::table('periode_tutup')->insert(['periode' => $periode, 'catatan' => mb_substr((string) $catatan, 0, 300), 'user_id' => $this->buku->pelaku()->id, 'created_at' => now(), 'updated_at' => now()]);
            $this->buku->catat('kas', "Menutup buku $periode.");
        });
    }

    public function bukaBuku(string $periode, ?string $alasan): void
    {
        $this->buku->transaksi(function () use ($periode, $alasan) {
            Ditolak::bila(! $this->buku->pelaku()->superAdmin(), 'Hanya Super Admin yang bisa membuka kembali periode.');
            $alasan = $this->buku->alasan($alasan);
            DB::table('periode_tutup')->where('periode', $periode)->delete();
            $this->buku->catat('kas', "Membuka kembali buku $periode: $alasan");
        });
    }
}
