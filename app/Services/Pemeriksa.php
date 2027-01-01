<?php

namespace App\Services;

use App\Models\JenisSimpanan;
use App\Support\KodeAkun;
use Illuminate\Support\Facades\DB;

/** Mencocokkan buku besar dengan kartu anggota. Dijalankan setiap hari oleh penjadwal dan di akhir setiap pengujian. */
class Pemeriksa
{
    public function __construct(private Buku $buku) {}

    /** @return string[] Daftar ketidakcocokan; kosong berarti pembukuan sehat. */
    public function periksa(): array
    {
        $masalah = [];
        $timpang = DB::table('jurnal as j')->leftJoin('jurnal_baris as b', 'b.jurnal_id', '=', 'j.id')->groupBy('j.id', 'j.nomor', 'j.total')
            ->havingRaw('COALESCE(SUM(b.debit), 0) <> j.total OR COALESCE(SUM(b.kredit), 0) <> j.total')->selectRaw('j.id, j.nomor, j.total')->get();
        foreach ($timpang as $j) {
            $masalah[] = "Jurnal {$j->nomor} tidak seimbang.";
        }
        foreach ([
            [KodeAkun::PIUTANG, 'pinjaman', DB::table('pinjaman')->where('status', 'Berjalan')->sum('sisa_pokok')],
            [KodeAkun::PIUTANG_TALANGAN, 'talangan', DB::table('talangan')->where('status', 'Berjalan')->sum(DB::raw('nominal - pokok_dibayar'))],
        ] as [$kode, $nama, $kartu]) {
            if (($buku = $this->buku->saldo($kode)) !== (int) $kartu) {
                $masalah[] = "Piutang $nama di buku ".rp($buku).", di kartu $nama ".rp($kartu).'.';
            }
        }
        $jadwal = DB::table('pinjaman as p')->join('jadwal_angsuran as j', 'j.pinjaman_id', '=', 'p.id')->where('p.status', 'Berjalan')->groupBy('p.id', 'p.nomor', 'p.sisa_pokok')
            ->havingRaw("SUM(IF(j.status = 'belum', j.pokok, 0)) <> p.sisa_pokok")->select('p.id', 'p.nomor', 'p.sisa_pokok')->get();
        foreach ($jadwal as $p) {
            $masalah[] = "Jadwal {$p->nomor} tidak sama dengan sisa pokoknya.";
        }
        $masalah = [...$masalah, ...$this->simpanan()];
        $minus = DB::table('transaksi_simpanan')->groupBy('anggota_id', 'jenis_simpanan_id')->havingRaw("SUM(IF(arah = 'masuk', nominal, -nominal)) < 0")->select('anggota_id')->get()->count();
        if ($minus) {
            $masalah[] = "$minus kartu simpanan bersaldo minus.";
        }
        $utang = (int) DB::table('shu_rincian as r')->join('shu_tahunan as s', 's.tahun', '=', 'r.tahun')->whereIn('s.status', ['Disahkan', 'Dibayar'])->whereNull('r.tanggal_bayar')->sum('r.nominal');
        $awal = (int) DB::table('jurnal_baris as b')->join('jurnal as j', 'j.id', '=', 'b.jurnal_id')->where(['j.sumber' => 'saldo_awal', 'b.akun_kode' => KodeAkun::UTANG_SHU])->sum(DB::raw('b.kredit - b.debit'));
        if (($buku = $this->buku->saldo(KodeAkun::UTANG_SHU)) !== $utang + $awal) {
            $masalah[] = 'Utang SHU anggota di buku '.rp($buku).', di rincian '.rp($utang + $awal).'.';
        }

        return $masalah;
    }

    /** Khusus simpanan dan tabungan: buku besar dibandingkan dengan jumlah kartu anggota. */
    public function simpanan(): array
    {
        $masalah = [];
        foreach (JenisSimpanan::all() as $j) {
            $kartu = (int) DB::table('transaksi_simpanan')->where('jenis_simpanan_id', $j->id)->sum(DB::raw("IF(arah = 'masuk', nominal, -nominal)"));
            if (($buku = $this->buku->saldo($j->akun_kode)) !== $kartu) {
                $masalah[] = "{$j->nama} di buku ".rp($buku).', di kartu anggota '.rp($kartu).'.';
            }
        }

        return $masalah;
    }
}
