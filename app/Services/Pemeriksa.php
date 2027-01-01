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
        $masalah = [...$masalah, ...$this->relasi()];
        $utang = (int) DB::table('shu_rincian as r')->join('shu_tahunan as s', 's.tahun', '=', 'r.tahun')->whereIn('s.status', ['Disahkan', 'Dibayar'])->whereNull('r.tanggal_bayar')->sum('r.nominal');
        $awal = (int) DB::table('jurnal_baris as b')->join('jurnal as j', 'j.id', '=', 'b.jurnal_id')->where(['j.sumber' => 'saldo_awal', 'b.akun_kode' => KodeAkun::UTANG_SHU])->sum(DB::raw('b.kredit - b.debit'));
        if (($buku = $this->buku->saldo(KodeAkun::UTANG_SHU)) !== $utang + $awal) {
            $masalah[] = 'Utang SHU anggota di buku '.rp($buku).', di rincian '.rp($utang + $awal).'.';
        }

        return $masalah;
    }

    /** Hubungan antartabel yang tidak bisa dijaga kunci asing saja. Setiap aturan: kalimat bila dilanggar, lalu baris yang melanggar. */
    private function relasi(): array
    {
        $terbuka = ['Diajukan', 'Disetujui', 'Berjalan'];
        $ganda = fn (string $t) => DB::table($t)->whereIn('status', $terbuka)->groupBy('anggota_id')->havingRaw('COUNT(*) > 1')->select('anggota_id');
        $bayar = fn (string $t) => DB::table("pembayaran_$t")->groupBy("{$t}_id")->selectRaw("{$t}_id as id, SUM(pokok) as pokok, SUM(jasa) as jasa");
        $awal = DB::table('jurnal')->where('sumber', 'saldo_awal')->select('id');
        $aturan = [
            'anggota punya lebih dari satu pinjaman terbuka' => $ganda('pinjaman'),
            'anggota punya lebih dari satu talangan terbuka' => $ganda('talangan'),
            'pinjaman yang sisa pokoknya tidak sama dengan pembayarannya' => DB::table('pinjaman as p')->leftJoinSub($bayar('pinjaman'), 'b', 'b.id', '=', 'p.id')->whereIn('p.status', ['Berjalan', 'Lunas'])->whereNotIn('p.jurnal_cair_id', $awal)->whereRaw('p.pokok - COALESCE(b.pokok, 0) <> p.sisa_pokok')->select('p.id'),
            'talangan yang sisanya tidak sama dengan pembayarannya' => DB::table('talangan as p')->leftJoinSub($bayar('talangan'), 'b', 'b.id', '=', 'p.id')->whereIn('p.status', ['Berjalan', 'Lunas'])->whereNotIn('p.jurnal_cair_id', $awal)->whereRaw('(p.pokok_dibayar <> COALESCE(b.pokok, 0) OR p.jasa_dibayar <> COALESCE(b.jasa, 0))')->select('p.id'),
            'pinjaman berjalan tanpa jurnal pencairan' => DB::table('pinjaman')->whereIn('status', ['Berjalan', 'Lunas'])->whereNull('jurnal_cair_id')->select('id'),
            'talangan berjalan tanpa jurnal pencairan' => DB::table('talangan')->whereIn('status', ['Berjalan', 'Lunas'])->whereNull('jurnal_cair_id')->select('id'),
            'top up selesai tanpa pinjaman baru' => DB::table('topup')->where('status', 'Selesai')->whereNull('pinjaman_baru_id')->select('id'),
            'transaksi kas selesai tanpa jurnal' => DB::table('transaksi_kas')->where('status', 'Selesai')->whereNull('jurnal_id')->select('id'),
            'pencairan yang totalnya tidak sama dengan rinciannya' => DB::table('pencairan as p')->leftJoin('pencairan_item as i', 'i.pencairan_id', '=', 'p.id')->groupBy('p.id', 'p.total')->havingRaw('COALESCE(SUM(i.nominal), 0) <> p.total')->select('p.id', 'p.total'),
            'anggota keluar yang masih bersaldo' => DB::table('anggota as a')->join('transaksi_simpanan as t', 't.anggota_id', '=', 'a.id')->where('a.status', 'Keluar')->groupBy('a.id')->havingRaw("SUM(IF(t.arah = 'masuk', t.nominal, -t.nominal)) <> 0")->select('a.id'),
            'anggota keluar yang masih punya pinjaman atau talangan' => DB::table('anggota as a')->where('a.status', 'Keluar')->where(fn ($q) => $q->whereExists(fn ($q) => $q->from('pinjaman')->whereColumn('anggota_id', 'a.id')->whereIn('status', $terbuka))->orWhereExists(fn ($q) => $q->from('talangan')->whereColumn('anggota_id', 'a.id')->whereIn('status', $terbuka)))->select('a.id'),
            'kartu simpanan yang tanggalnya berbeda dari jurnalnya' => DB::table('transaksi_simpanan as t')->join('jurnal as j', 'j.id', '=', 't.jurnal_id')->whereColumn('t.tanggal', '<>', 'j.tanggal')->select('t.id'),
        ];

        return collect($aturan)->map(fn ($q) => $q->get()->count())->filter()->map(fn ($n, $kalimat) => "Ada $n $kalimat.")->values()->all();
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
