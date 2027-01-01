<?php

namespace App\Services;

use App\Models\Akun;
use App\Models\Anggaran;
use App\Models\Anggota;
use App\Models\JenisSimpanan;
use App\Models\ShuTahunan;
use App\Models\Topup;
use App\Models\UnitKerja;
use App\Support\Ditolak;
use App\Support\KodeAkun;
use App\Support\Rentang;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Rekapan simpanan, daftar pinjaman, kas, kekayaan, anggaran, dan analisa. Bentuk datanya sama dengan LaporanService. */
class RincianLaporan
{
    /** Pembatalan mengurangi sisi asalnya, sehingga setoran yang dibatalkan tidak terlihat sebagai penarikan. */
    private const MASUK = "CASE WHEN t.arah = 'masuk' AND t.membalik_id IS NULL THEN t.nominal WHEN t.arah = 'keluar' AND t.membalik_id IS NOT NULL THEN -t.nominal ELSE 0 END";

    private const KELUAR = "CASE WHEN t.arah = 'keluar' AND t.membalik_id IS NULL THEN t.nominal WHEN t.arah = 'masuk' AND t.membalik_id IS NOT NULL THEN -t.nominal ELSE 0 END";

    private LaporanService $l;

    public function buat(LaporanService $l, string $jenis, array $f, Rentang $r): array
    {
        $this->l = $l;
        $j = (int) ($f['jenis'] ?? 0);
        $u = (int) ($f['unit'] ?? 0);

        return match ($jenis) {
            'analisa-keuangan' => $this->analisa($r), 'rekap-simpanan' => $this->rekapSimpanan($r, $j, $u), 'setoran-bulanan' => $this->setoranBulanan($r, $j, $u), 'simpanan-per-jenis' => $this->perJenis($r), 'simpanan-per-unit' => $this->perUnit($r),
            'daftar-pinjaman' => $this->pinjaman($r), 'penerimaan-angsuran' => $this->penerimaan($r), 'tagihan-angsuran' => $this->tagihan($r), 'daftar-topup' => $this->topup($r), 'daftar-talangan' => $this->talangan($r),
            'daftar-anggota' => $this->anggota($r), 'pembagian-shu' => $this->alokasiShu((int) ($f['tahun_shu'] ?? $f['tahun'] ?? app(ShuService::class)->tahunKerja())), 'bagan-akun' => $this->bagan($r),
            'rekap-kas' => $this->mutasi($r, 'Rekap Kas dan Bank', ['kas'], ['Uang masuk', 'Uang keluar'], 'Belum ada transaksi kas atau bank'),
            'daftar-investasi' => $this->mutasi($r, 'Daftar Investasi dan Penempatan Dana', ['penempatan', 'investasi', 'pinjaman_koperasi'], ['Penambahan', 'Pencairan'], 'Belum ada deposito, penyertaan, atau investasi lain'),
            'daftar-utang' => $this->mutasi($r, 'Daftar Utang dan Kewajiban', array_keys(array_filter(config('coa.pos'), fn ($p) => str_starts_with($p[1], 'liabilitas'))), ['Penambahan', 'Pembayaran'], 'Belum ada kewajiban'),
            'daftar-aset-tetap' => $this->asetTetap($r), 'realisasi-anggaran' => $this->anggaran($r),
            default => throw new Ditolak('Laporan tidak ditemukan.'),
        };
    }

    /** Baris total: teks di kolom $di, lalu jumlah kolom yang disebut. */
    private function total(array $baris, int $kolom, string $teks, int $di, array $jumlah, string $gaya = 'total'): array
    {
        $b = array_fill(0, $kolom, '');
        $b[$di] = $teks;
        foreach ($jumlah as $i) {
            $b[$i] = (int) array_sum(array_column(array_filter($baris, fn ($x) => ! isset($x['_'])), $i));
        }

        return ['_' => $gaya, ...$b];
    }

    private function isi(array $baris, int $kolom, string $kosong, int $di = 1): array
    {
        $b = array_fill(0, $kolom, '-');
        $b[$di] = $kosong;

        return $baris ?: [$b];
    }

    // --- Simpanan --------------------------------------------------------------------------

    private function namaSaring(int $jenis, int $unit): string
    {
        return ($jenis ? JenisSimpanan::find($jenis)?->nama ?? 'Jenis tidak dikenal' : 'Semua jenis simpanan').($unit ? ', unit '.(UnitKerja::find($unit)?->nama ?? '-') : '');
    }

    private function rekapSimpanan(Rentang $r, int $jenis, int $unit): array
    {
        $n = DB::table('transaksi_simpanan as t')->where('t.tanggal', '<=', $r->sampai)->when($jenis, fn ($q) => $q->where('t.jenis_simpanan_id', $jenis))->groupBy('t.anggota_id')
            ->selectRaw("t.anggota_id, SUM(CASE WHEN t.tanggal < ? THEN (CASE WHEN t.arah = 'masuk' THEN t.nominal ELSE -t.nominal END) ELSE 0 END) as awal, SUM(CASE WHEN t.tanggal >= ? THEN ".self::MASUK.' ELSE 0 END) as masuk, SUM(CASE WHEN t.tanggal >= ? THEN '.self::KELUAR.' ELSE 0 END) as keluar', [$r->dari, $r->dari, $r->dari])->get()->keyBy('anggota_id');
        $no = 0;
        $baris = [];
        foreach (Anggota::where('status', '<>', 'Calon')->where('tanggal_masuk', '<=', $r->sampai)->when($unit, fn ($q) => $q->where('unit_kerja_id', $unit))->orderBy('nomor')->get() as $a) {
            [$w, $m, $k] = [(int) ($n[$a->id]->awal ?? 0), (int) ($n[$a->id]->masuk ?? 0), (int) ($n[$a->id]->keluar ?? 0)];
            if ($a->status === 'Aktif' || $w || $m || $k) {
                $baris[] = [(string) ++$no, $a->nomor, $a->nama, $w, $m, $k, $w + $m - $k];
            }
        }

        return ['judul' => 'Rekap Simpanan Anggota', 'sub' => $this->namaSaring($jenis, $unit).", periode {$r->label}", 'kolom' => ['^No', 'No. anggota', 'Nama anggota', '>Saldo awal', '>Setoran', '>Penarikan', '>Saldo akhir'], 'bobot' => [0.5, 1.4, 2.2, 1.4, 1.3, 1.3, 1.4],
            'baris' => [...$this->isi($baris, 7, 'Belum ada anggota', 2), $this->total($baris, 7, 'TOTAL SIMPANAN', 2, [3, 4, 5, 6])]];
    }

    private function setoranBulanan(Rentang $r, int $jenis, int $unit): array
    {
        $tahun = substr($r->sampai, 0, 4);
        $n = DB::table('transaksi_simpanan as t')->whereBetween('t.tanggal', ["$tahun-01-01", "$tahun-12-31"])->where('t.sumber', '<>', 'saldo_awal')->when($jenis, fn ($q) => $q->where('t.jenis_simpanan_id', $jenis))
            ->groupByRaw('t.anggota_id, SUBSTR(t.tanggal, 6, 2)')->selectRaw('t.anggota_id, SUBSTR(t.tanggal, 6, 2) as b, SUM('.self::MASUK.') as n')->get()->groupBy('anggota_id');
        $baris = [];
        foreach (Anggota::where('status', '<>', 'Calon')->where('tanggal_masuk', '<=', "$tahun-12-31")->when($unit, fn ($q) => $q->where('unit_kerja_id', $unit))->orderBy('nomor')->get() as $a) {
            $b = ($n[$a->id] ?? collect())->pluck('n', 'b');
            $v = array_map(fn ($i) => (int) ($b[sprintf('%02d', $i)] ?? 0), range(1, 12));
            if ($a->status === 'Aktif' || array_filter($v)) {
                $baris[] = [$a->nama, ...$v, array_sum($v)];
            }
        }

        return ['judul' => "Rekap Setoran Bulanan Tahun $tahun", 'sub' => $this->namaSaring($jenis, $unit).', menurut tanggal setor, dalam rupiah', 'kolom' => ['Nama anggota', ...array_map(fn ($b) => ">$b", ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des']), '>Jumlah'],
            'bobot' => [2.3, ...array_fill(0, 12, 1), 1.25], 'lebar' => true, 'polos' => true, 'baris' => [...$this->isi($baris, 14, 'Belum ada setoran', 0), $this->total($baris, 14, 'TOTAL', 0, range(1, 13))]];
    }

    private function perJenis(Rentang $r): array
    {
        $n = DB::table('transaksi_simpanan as t')->where('t.tanggal', '<=', $r->sampai)->groupBy('t.jenis_simpanan_id', 't.anggota_id')
            ->selectRaw("t.jenis_simpanan_id as j, SUM(CASE WHEN t.tanggal < ? THEN (CASE WHEN t.arah = 'masuk' THEN t.nominal ELSE -t.nominal END) ELSE 0 END) as awal, SUM(CASE WHEN t.tanggal >= ? THEN ".self::MASUK.' ELSE 0 END) as masuk, SUM(CASE WHEN t.tanggal >= ? THEN '.self::KELUAR.' ELSE 0 END) as keluar', [$r->dari, $r->dari, $r->dari])->get()->groupBy('j');
        $baris = [];
        foreach (['ekuitas' => 'SIMPANAN (EKUITAS)', 'kewajiban' => 'TABUNGAN (LIABILITAS)'] as $kategori => $judul) {
            $sub = [];
            foreach (JenisSimpanan::where('kategori', $kategori)->orderBy('id')->get() as $j) {
                $x = $n[$j->id] ?? collect();
                [$w, $m, $k] = [(int) $x->sum('awal'), (int) $x->sum('masuk'), (int) $x->sum('keluar')];
                if ($j->aktif || $w || $m || $k) {
                    $sub[] = [$j->nama, $x->filter(fn ($y) => $y->awal + $y->masuk - $y->keluar > 0)->count().' orang', $w, $m, $k, $w + $m - $k];
                }
            }
            if ($sub) {
                $baris = [...$baris, ['_' => 'kepala', $judul, '', '', '', '', ''], ...$sub, $this->total($sub, 6, 'Jumlah', 0, [2, 3, 4, 5], 'sub')];
            }
        }

        return ['judul' => 'Rekap Simpanan per Jenis', 'sub' => "Periode {$r->label}", 'kolom' => ['Jenis simpanan', '^Penyimpan', '>Saldo awal', '>Setoran', '>Penarikan', '>Saldo akhir'], 'bobot' => [2.2, 1, 1.4, 1.3, 1.3, 1.4], 'baris' => [...$baris, $this->total($baris, 6, 'TOTAL SIMPANAN', 0, [2, 3, 4, 5])]];
    }

    /** @return Collection saldo simpanan per unit kerja dan jenis pada satu tanggal */
    public function saldoUnit(string $sampai): Collection
    {
        return DB::table('transaksi_simpanan as t')->join('anggota as a', 'a.id', '=', 't.anggota_id')->where('t.tanggal', '<=', $sampai)->groupBy('a.unit_kerja_id', 't.jenis_simpanan_id')
            ->selectRaw("a.unit_kerja_id as unit, t.jenis_simpanan_id as jenis, SUM(CASE WHEN t.arah = 'masuk' THEN t.nominal ELSE -t.nominal END) as n")->get();
    }

    private function perUnit(Rentang $r): array
    {
        $jenis = JenisSimpanan::orderBy('id')->get();
        $utama = $jenis->take(4);
        $n = $this->saldoUnit($r->sampai)->groupBy(fn ($x) => (int) $x->unit);
        $orang = Anggota::where('status', '<>', 'Calon')->where('tanggal_masuk', '<=', $r->sampai)->where(fn ($q) => $q->whereNull('tanggal_keluar')->orWhere('tanggal_keluar', '>', $r->sampai))->get()->countBy(fn ($a) => (int) $a->unit_kerja_id);
        $baris = [];
        foreach (UnitKerja::orderBy('urutan')->pluck('nama', 'id')->put(0, 'Belum ada unit kerja') as $id => $nama) {
            $s = ($n[$id] ?? collect())->pluck('n', 'jenis')->map(fn ($v) => (int) $v);
            $v = $utama->map(fn ($j) => $s[$j->id] ?? 0)->values()->all();
            if ($id || ($orang[0] ?? 0) || $s->sum()) {
                $baris[] = [$nama, ($orang[$id] ?? 0).' orang', ...$v, $s->sum() - array_sum($v), $s->sum()];
            }
        }
        $k = 4 + $utama->count();

        return ['judul' => 'Rekap Simpanan per Unit Kerja', 'sub' => 'Posisi per '.tgl($r->sampai, 'j F Y'), 'kolom' => ['Unit kerja', '^Anggota', ...$utama->map(fn ($j) => ">{$j->nama}")->all(), '>Tab. lain', '>Jumlah'], 'bobot' => [2.2, 1, ...array_fill(0, $k - 2, 1.3)], 'lebar' => true,
            'baris' => [...$this->isi($baris, $k, 'Belum ada unit kerja', 0), $this->total($baris, $k, 'TOTAL', 0, range(2, $k - 1))]];
    }

    // --- Pinjaman dan talangan -----------------------------------------------------------------

    private function pinjaman(Rentang $r): array
    {
        $nama = Anggota::pluck('nama', 'id');
        // Angsuran yang dibayar sesudah tanggal laporan belum dihitung.
        $nanti = DB::table('jadwal_angsuran as j')->join('pembayaran_pinjaman as b', 'b.id', '=', 'j.pembayaran_id')->where('j.status', 'lunas')->where('b.tanggal', '>', $r->sampai)->groupBy('j.pinjaman_id')->selectRaw('j.pinjaman_id, COUNT(*) as n')->pluck('n', 'pinjaman_id');
        $baris = $this->l->pinjamanPer($r->sampai)->addSelect('p.tanggal_cair', 'p.pokok', 'p.tenor', 'p.jasa_bulanan', 'p.angsuran_dibayar')->orderBy('p.nomor')->get()
            ->map(fn ($p) => [$p->nomor, $nama[$p->anggota_id], tgl($p->tanggal_cair), (int) $p->pokok, max(0, $p->angsuran_dibayar - ($nanti[$p->id] ?? 0))." dari {$p->tenor}", (int) $p->jasa_bulanan, (int) $p->sisa])->all();

        return ['judul' => 'Daftar Pinjaman Berjalan', 'sub' => 'Posisi per '.tgl($r->sampai, 'j F Y').', '.count($baris).' pinjaman', 'kolom' => ['Nomor', 'Nama anggota', 'Dicairkan', '>Pokok pinjaman', '^Angsuran', '>Jasa per bulan', '>Sisa pokok'], 'bobot' => [1.7, 1.9, 1.2, 1.4, 1, 1.2, 1.4],
            'baris' => [...$this->isi($baris, 7, 'Tidak ada pinjaman berjalan'), $this->total($baris, 7, 'TOTAL', 1, [3, 5, 6])]];
    }

    private function penerimaan(Rentang $r): array
    {
        $label = ['pelunasan' => 'Pelunasan dipercepat', 'topup' => 'Pelunasan lewat top up', 'keluar' => 'Pelunasan anggota keluar'];
        $p = DB::table('pembayaran_pinjaman as b')->join('pinjaman as p', 'p.id', '=', 'b.pinjaman_id')->join('anggota as a', 'a.id', '=', 'b.anggota_id')->whereBetween('b.tanggal', [$r->dari, $r->sampai])
            ->get(['b.id', 'b.tanggal', 'p.nomor', 'a.nama', 'b.jenis', 'b.ke', 'b.pokok', 'b.jasa', 'b.membalik_id'])->map(fn ($b) => [$b->tanggal, 1, $b->id, $b->nomor, $b->nama, $label[$b->jenis] ?? "Angsuran ke-{$b->ke}", $b]);
        $t = DB::table('pembayaran_talangan as b')->join('talangan as p', 'p.id', '=', 'b.talangan_id')->join('anggota as a', 'a.id', '=', 'b.anggota_id')->whereBetween('b.tanggal', [$r->dari, $r->sampai])
            ->get(['b.id', 'b.tanggal', 'p.nomor', 'a.nama', 'b.pokok', 'b.jasa', 'b.membalik_id'])->map(fn ($b) => [$b->tanggal, 2, $b->id, $b->nomor, $b->nama, 'Pembayaran talangan', $b]);
        $baris = $p->concat($t)->sortBy(fn ($x) => sprintf('%s-%d-%09d', $x[0], $x[1], $x[2]))->map(fn ($x) => [tgl($x[0]), $x[3], $x[4], $x[5].($x[6]->membalik_id ? ' (dibatalkan)' : ''), (int) $x[6]->pokok, (int) $x[6]->jasa, (int) $x[6]->pokok + (int) $x[6]->jasa])->values()->all();

        return ['judul' => 'Penerimaan Angsuran dan Jasa', 'sub' => "Periode {$r->label}", 'kolom' => ['Tanggal', 'Nomor', 'Nama anggota', 'Keterangan', '>Pokok', '>Jasa', '>Jumlah'], 'bobot' => [1.2, 1.7, 1.8, 1.8, 1.3, 1.2, 1.3],
            'baris' => [...$this->isi($baris, 7, 'Belum ada penerimaan pada periode ini', 3), $this->total($baris, 7, 'TOTAL PENERIMAAN', 3, [4, 5, 6])]];
    }

    private function tagihan(Rentang $r): array
    {
        $baris = DB::table('jadwal_angsuran as j')->join('pinjaman as p', 'p.id', '=', 'j.pinjaman_id')->join('anggota as a', 'a.id', '=', 'p.anggota_id')->leftJoin('pembayaran_pinjaman as b', 'b.id', '=', 'j.pembayaran_id')
            ->whereBetween('j.jatuh_tempo', [$r->dari, $r->sampai])->whereIn('p.status', ['Berjalan', 'Lunas'])->where('j.status', '<>', 'ditutup')->orderBy('j.jatuh_tempo')->orderBy('a.nama')
            ->get(['j.jatuh_tempo', 'p.nomor', 'a.nama', 'j.ke', 'p.tenor', 'j.pokok', 'j.jasa', 'j.status', 'b.tanggal'])
            ->map(fn ($j) => [tgl($j->jatuh_tempo), $j->nomor, $j->nama, "{$j->ke} dari {$j->tenor}", (int) $j->pokok, (int) $j->jasa, (int) $j->pokok + (int) $j->jasa, $j->status === 'lunas' ? 'Dibayar'.($j->tanggal ? ' '.tgl($j->tanggal) : '') : 'Belum'])->all();
        $belum = (int) array_sum(array_column(array_filter($baris, fn ($b) => $b[7] === 'Belum'), 6));

        return ['judul' => 'Tagihan Angsuran Pinjaman', 'sub' => "Jatuh tempo {$r->label}", 'kolom' => ['Jatuh tempo', 'Nomor', 'Nama anggota', '^Angsuran', '>Pokok', '>Jasa', '>Tagihan', '^Status'], 'bobot' => [1.2, 1.6, 1.7, 1, 1.2, 1.1, 1.3, 1.5], 'lebar' => true,
            'baris' => [...$this->isi($baris, 8, 'Tidak ada angsuran jatuh tempo pada periode ini', 2), $this->total($baris, 8, 'TOTAL TAGIHAN', 2, [4, 5, 6]), ['_' => 'sub', '', '', 'Belum dibayar', '', '', '', $belum, '']]];
    }

    private function topup(Rentang $r): array
    {
        $baris = Topup::with('anggota')->where('status', '<>', 'Draf')->whereBetween('tanggal_ajukan', [$r->dari, $r->sampai])->orderBy('tanggal_ajukan')->orderBy('id')->get()
            ->map(fn ($t) => [tgl($t->tanggal_ajukan), $t->nomor, $t->anggota->nama, (int) $t->pokok, (int) $t->pelunasan, (int) $t->diterima, $t->status])->all();
        $selesai = array_filter($baris, fn ($b) => $b[6] === 'Selesai');

        return ['judul' => 'Daftar Top Up Pinjaman', 'sub' => "Diajukan pada periode {$r->label}", 'kolom' => ['Diajukan', 'Nomor', 'Nama anggota', '>Pinjaman baru', '>Pelunasan lama', '>Dana diterima', '^Status'], 'bobot' => [1.2, 1.7, 1.9, 1.4, 1.4, 1.4, 1.1],
            'baris' => [...$this->isi($baris, 7, 'Tidak ada top up pada periode ini', 2), $this->total($selesai, 7, 'TOTAL YANG SELESAI', 2, [3, 4, 5])]];
    }

    private function talangan(Rentang $r): array
    {
        $sisa = $this->l->talanganPer($r->sampai)->get()->pluck('sisa', 'id');
        $bayar = DB::table('pembayaran_talangan')->where('tanggal', '<=', $r->sampai)->groupBy('talangan_id')->selectRaw('talangan_id, SUM(jasa) as jasa, MAX(tanggal) as akhir')->get()->keyBy('talangan_id');
        $baris = DB::table('talangan as t')->join('anggota as a', 'a.id', '=', 't.anggota_id')->whereIn('t.status', ['Berjalan', 'Lunas'])->where('t.tanggal_cair', '<=', $r->sampai)->orderBy('t.tanggal_cair')->orderBy('t.id')->get(['t.*', 'a.nama'])
            // Talangan lama yang sudah lunas sebelum periode ini tidak perlu tampil lagi.
            ->filter(fn ($t) => ($sisa[$t->id] ?? 0) || $t->tanggal_cair >= $r->dari || ($bayar[$t->id]->akhir ?? '') >= $r->dari)
            ->map(fn ($t) => [$t->nomor, $t->nama, tgl($t->tanggal_cair), tgl($t->jatuh_tempo), (int) $t->nominal, (int) $t->nominal - (int) ($sisa[$t->id] ?? 0), (int) ($bayar[$t->id]->jasa ?? 0), (int) ($sisa[$t->id] ?? 0)])->values()->all();

        return ['judul' => 'Daftar Talangan', 'sub' => "Periode {$r->label}, sisa per ".tgl($r->sampai, 'j F Y'), 'kolom' => ['Nomor', 'Nama anggota', 'Dicairkan', 'Jatuh tempo', '>Nominal', '>Pokok dibayar', '>Jasa diterima', '>Sisa'], 'bobot' => [1.7, 1.8, 1.2, 1.2, 1.2, 1.2, 1.2, 1.2], 'lebar' => true,
            'baris' => [...$this->isi($baris, 8, 'Tidak ada talangan pada periode ini'), $this->total($baris, 8, 'TOTAL', 1, [4, 5, 6, 7])]];
    }

    // --- Anggota dan SHU -----------------------------------------------------------------------

    private function anggota(Rentang $r): array
    {
        $no = 0;
        $semua = Anggota::with('unit')->where('status', '<>', 'Calon')->where('tanggal_masuk', '<=', $r->sampai)->orderBy('nomor')->get();
        $ada = fn ($a) => ! $a->tanggal_keluar || $a->tanggal_keluar > $r->sampai;
        $baris = $semua->map(function ($a) use (&$no, $ada) {
            return [(string) ++$no, $a->nomor, $a->nama, $a->unit->nama ?? '-', $a->jenis, tgl($a->tanggal_masuk), $ada($a) ? 'Terdaftar' : 'Keluar '.tgl($a->tanggal_keluar)];
        })->all();
        $n = $semua->filter($ada)->countBy('jenis');

        return ['judul' => 'Buku Daftar Anggota', 'sub' => 'Per '.tgl($r->sampai, 'j F Y').', '.($n['Aktif'] ?? 0).' anggota Aktif dan '.($n['Penabung'] ?? 0).' Penabung', 'kolom' => ['^No', 'No. anggota', 'Nama anggota', 'Unit kerja', '^Jenis', 'Tanggal masuk', '^Status'], 'bobot' => [0.5, 1.4, 2, 2, 1, 1.2, 1.5], 'baris' => $this->isi($baris, 7, 'Belum ada anggota', 2)];
    }

    private function alokasiShu(int $tahun): array
    {
        $s = ShuTahunan::find($tahun);
        $h = $s?->hasil ?? app(ShuService::class)->hitung($tahun)['ringkas'];
        $p = $h['persen'];
        $pc = fn ($n) => str_replace('.', ',', (string) (float) $n).'%';
        $bagian = $h['anggota'] + $h['pengurus'] + $h['souvenir'] + $h['cadangan'];
        $kini = $s ? "Status {$s->status}".($s->tanggal_sah ? ', disahkan '.tgl($s->tanggal_sah, 'j F Y') : '') : 'Perhitungan sementara, belum ada draf tersimpan';

        return ['judul' => "Alokasi SHU Tahun $tahun", 'sub' => $kini, 'kolom' => ['Uraian', '^Persentase', '>Jumlah'], 'bobot' => [3.6, 1.2, 1.6], 'baris' => [
            ['_' => 'golongan', 'Perhitungan SHU', '', ''], ['Pendapatan jasa pinjaman dan talangan', '', $h['pendapatan_jasa']], ['Pendapatan bunga bank', '', $h['pendapatan_bunga']], ['Pendapatan lain', '', $h['pendapatan_lain']], ['Beban', '', -$h['beban']],
            ...($h['shu_keluar'] ? [['SHU yang sudah dibayar kepada anggota keluar', '', -$h['shu_keluar']]] : []), ['_' => 'sub', 'SHU bersih yang dibagi', '100%', $h['bersih']],
            ['_' => 'golongan', 'Pembagian', '', ''], ['Anggota', $pc($p['anggota']), $h['anggota']], ['   Menurut modal (simpanan pokok dan wajib)', $pc($p['modal']).' dari bagian anggota', $h['pool_modal']], ['   Menurut jasa pinjaman', $pc($p['jasa']).' dari bagian anggota', $h['pool_jasa']],
            ['Jasa pengurus', $pc($p['pengurus']), $h['pengurus']], ['Souvenir', $pc($p['souvenir']), $h['souvenir']], ['Dana cadangan', $pc($p['cadangan']), $h['cadangan']],
            ...($bagian !== $h['bersih'] ? [['Selisih pembulatan', '', $h['bersih'] - $bagian]] : []), ['_' => 'total', 'TOTAL PEMBAGIAN', $pc($p['anggota'] + $p['pengurus'] + $p['souvenir'] + $p['cadangan']), $h['bersih']],
        ]];
    }

    // --- Akun, kas, dan kekayaan -----------------------------------------------------------------

    private function bagan(Rentang $r): array
    {
        $saldo = $this->l->saldoAkun(null, $r->sampai);
        $akun = Akun::orderBy('kode')->get()->groupBy(fn ($a) => config("coa.pos.{$a->pos}")[1]);
        $baris = [];
        foreach (config('coa.golongan') as $g => [$judul]) {
            if (isset($akun[$g])) {
                $baris = [...$baris, ['_' => 'golongan', '', $judul, '', '', ''], ...$akun[$g]->map(fn ($a) => [(string) $a->kode, $a->nama.($a->aktif ? '' : ' (nonaktif)'), config("coa.pos.{$a->pos}")[0], ucfirst($a->saldo_normal), $saldo[$a->kode]->saldo])->all()];
            }
        }

        return ['judul' => 'Bagan Akun', 'sub' => $akun->flatten()->count().' akun, saldo per '.tgl($r->sampai, 'j F Y'), 'kolom' => ['Kode', 'Nama akun', 'Pos laporan', '^Saldo normal', '>Saldo'], 'bobot' => [0.8, 2.8, 2.4, 1.1, 1.4], 'baris' => $baris];
    }

    /** Saldo awal, tambah, kurang, dan saldo akhir untuk akun pada pos tertentu. */
    private function mutasi(Rentang $r, string $judul, array $pos, array $arah, string $kosong): array
    {
        $awal = $this->l->saldoAkun(null, Carbon::parse($r->dari)->subDay()->toDateString());
        $baris = $this->l->saldoAkun($r->dari, $r->sampai)->whereIn('pos', $pos)->filter(fn ($a) => $a->debit || $a->kredit || $awal[$a->kode]->saldo)->map(function ($a) use ($awal) {
            [$tambah, $kurang] = in_array($a->kelompok, ['aset', 'beban'], true) ? [$a->debit, $a->kredit] : [$a->kredit, $a->debit];

            return [$a->kode, $a->nama, $awal[$a->kode]->saldo, $tambah, $kurang, $awal[$a->kode]->saldo + $tambah - $kurang];
        })->values()->all();

        return ['judul' => $judul, 'sub' => "Periode {$r->label}", 'kolom' => ['Kode', 'Nama akun', '>Saldo awal', ">{$arah[0]}", ">{$arah[1]}", '>Saldo akhir'], 'bobot' => [0.7, 2.6, 1.4, 1.4, 1.4, 1.4], 'baris' => [...$this->isi($baris, 6, $kosong), $this->total($baris, 6, 'TOTAL', 1, [2, 3, 4, 5])]];
    }

    private function asetTetap(Rentang $r): array
    {
        $saldo = $this->l->saldoAkun(null, $r->sampai);
        $baris = [];
        $induk = null;
        foreach ($saldo->whereIn('pos', ['aset_tetap', 'aset_takberwujud']) as $a) {
            // Akun akumulasi penyusutan selalu ditulis tepat sesudah akun asetnya.
            if ($a->normal === 'kredit') {
                $induk === null || $baris[$induk][3] += -$a->saldo;
            } else {
                $baris[$induk = $a->kode] = [$a->kode, $a->nama, $a->saldo, 0];
            }
        }
        $baris = array_values(array_map(fn ($b) => [...$b, $b[2] - $b[3]], array_filter($baris, fn ($b) => $b[2] || $b[3])));
        $beli = DB::table('jurnal_baris as b')->join('jurnal as j', 'j.id', '=', 'b.jurnal_id')->whereIn('b.akun_kode', array_column($baris, 0))->where('b.debit', '>', 0)->where('j.tanggal', '<=', $r->sampai)->orderBy('j.tanggal')->orderBy('j.id')->get(['j.tanggal', 'j.nomor', 'j.keterangan', 'b.akun_kode', 'b.debit']);
        $rinci = $beli->map(fn ($b) => [(string) $b->akun_kode, tgl($b->tanggal).", {$b->keterangan} ({$b->nomor})", (int) $b->debit, '', ''])->all();

        return ['judul' => 'Daftar Aset Tetap', 'sub' => 'Per '.tgl($r->sampai, 'j F Y'), 'kolom' => ['Kode', 'Aset', '>Harga perolehan', '>Akumulasi penyusutan', '>Nilai buku'], 'bobot' => [0.7, 3.2, 1.4, 1.5, 1.4],
            'baris' => [...$this->isi($baris, 5, 'Belum ada aset tetap'), $this->total($baris, 5, 'TOTAL ASET TETAP', 1, [2, 3, 4]), ...($rinci ? [['_' => 'golongan', '', 'Riwayat perolehan', '', '', ''], ...$rinci] : [])]];
    }

    // --- Anggaran ------------------------------------------------------------------------------

    private function anggaran(Rentang $r): array
    {
        $tahun = (int) substr($r->sampai, 0, 4);
        $rencana = Anggaran::where('tahun', $tahun)->pluck('nominal', 'akun_kode');
        $nyata = $this->l->saldoAkun("$tahun-01-01", $r->sampai);
        $capai = fn (int $a, int $b) => $a ? number_format($b / $a * 100, 0, ',', '.').'%' : '-';
        $baris = [];
        $jumlah = [];
        foreach (['pendapatan' => 'Pendapatan', 'beban' => 'Beban'] as $kel => $judul) {
            $isi = $nyata->where('kelompok', $kel)->filter(fn ($a) => $a->saldo || ($rencana[$a->kode] ?? 0))->map(fn ($a) => ["   {$a->kode} {$a->nama}", $n = (int) ($rencana[$a->kode] ?? 0), $a->saldo, $a->saldo - $n, $capai($n, $a->saldo)])->values()->all();
            [$x, $y] = $jumlah[$kel] = [(int) array_sum(array_column($isi, 1)), (int) array_sum(array_column($isi, 2))];
            $baris = [...$baris, ['_' => 'golongan', $judul, '', '', '', ''], ...$this->isi($isi, 5, "Belum ada $kel", 0), ['_' => 'sub', 'Jumlah '.mb_strtolower($judul), $x, $y, $y - $x, $capai($x, $y)]];
        }
        [$a, $b] = [$jumlah['pendapatan'][0] - $jumlah['beban'][0], $jumlah['pendapatan'][1] - $jumlah['beban'][1]];

        return ['judul' => "Realisasi Anggaran Tahun $tahun", 'sub' => 'Realisasi 1 Januari sampai '.tgl($r->sampai, 'j F Y'), 'kolom' => ['Uraian', '>Anggaran setahun', '>Realisasi', '>Selisih', '^Capaian'], 'bobot' => [3.4, 1.5, 1.5, 1.5, 0.9],
            'baris' => [...$baris, ['_' => 'total', 'SISA HASIL USAHA', $a, $b, $b - $a, $a > 0 ? $capai($a, $b) : '-']], 'anggaran' => $rencana->isNotEmpty(), 'tahun_anggaran' => $tahun];
    }

    // --- Analisa --------------------------------------------------------------------------------

    private function analisa(Rentang $r): array
    {
        $sampai = $r->sampai;
        $lalu = Carbon::parse($sampai)->subYearNoOverflow()->toDateString();
        $awal = fn (string $t) => Carbon::parse($t)->subYearNoOverflow()->addDay()->toDateString();
        [$kini, $dulu] = [$this->l->angkaPosisi($sampai), $this->l->angkaPosisi($lalu)];
        [$h, $hd] = [$this->l->saldoAkun($awal($sampai), $sampai), $this->l->saldoAkun($awal($lalu), $lalu)];
        $gol = fn (Collection $s, string ...$g) => (int) $s->filter(fn ($a) => in_array(config("coa.pos.{$a->pos}")[1], $g, true))->sum('saldo');
        $pos = fn (Collection $s, string ...$p) => (int) $s->whereIn('pos', $p)->sum('saldo');
        $shu = fn (Collection $s) => (int) $s->where('kelompok', 'pendapatan')->sum('saldo') - (int) $s->where('kelompok', 'beban')->sum('saldo');
        $a = $kini['akun'];
        $pendek = $gol($a, 'liabilitas_pendek');
        $pinjam = $a[KodeAkun::PIUTANG]->saldo + $a[KodeAkun::PIUTANG_TALANGAN]->saldo;
        $macet = (int) array_sum(array_column(array_filter($this->l->daftarUmur($sampai), fn ($d) => $d[5] > 90), 4));
        $operasi = $gol($h, 'partisipasi');
        $beban = $gol($h, 'beban_usaha', 'beban_perkoperasian');
        $pendapatan = (int) $h->where('kelompok', 'pendapatan')->sum('saldo');
        $bagi = fn (int $x, int $y) => $y > 0 ? $x / $y * 100 : null;
        $tumbuh = fn (int $x, int $y) => $y > 0 ? ($x - $y) / $y * 100 : null;
        $nilai = [
            'Likuiditas' => [
                'kas' => ['Rasio kas', 'Kas dan bank dibagi kewajiban jangka pendek', $bagi($pos($a, 'kas'), $pendek), 'Tahan pencairan pinjaman baru sampai kas cukup untuk membayar tabungan yang bisa ditarik sewaktu-waktu.'],
                'lancar' => ['Rasio lancar', 'Aset lancar dibagi kewajiban jangka pendek', $bagi($gol($a, 'aset_lancar'), $pendek), 'Perbesar simpanan pokok atau tagih pinjaman supaya aset lancar melebihi kewajiban jangka pendek.'],
                'salur' => ['Pinjaman terhadap dana diterima', 'Pinjaman anggota dibagi tabungan dan utang pinjaman', $bagi($pinjam, $pos($a, 'simpanan_anggota', 'simpanan_koperasi', 'utang_pinjaman')), 'Masih ada dana menganggur. Tawarkan pinjaman kepada anggota yang angsurannya lancar.'],
            ],
            'Kualitas pinjaman' => [
                'bermasalah' => ['Pinjaman bermasalah', 'Sisa pokok yang lewat lebih dari 90 hari dibagi semua pinjaman', $bagi($macet, $pinjam), 'Hubungi peminjam yang menunggak dan jadwalkan ulang angsurannya. Daftarnya ada di laporan umur tunggakan.'],
                'cadangan' => ['Cadangan risiko', 'Penyisihan dan cadangan risiko dibagi pinjaman bermasalah', $macet ? $bagi(($a['3202']->saldo ?? 0) - ($a['1202']->saldo ?? 0), $macet) : null, 'Bentuk penyisihan piutang setiap akhir tahun sesuai umur tunggakan.'],
            ],
            'Permodalan' => [
                'modal' => ['Ekuitas terhadap aset', 'Jumlah ekuitas dibagi jumlah aset', $bagi($kini['ekuitas'], $kini['aset']), 'Tambah modal sendiri lewat simpanan pokok atau bagian SHU untuk dana cadangan.'],
            ],
            'Hasil usaha dan efisiensi, 12 bulan terakhir' => [
                'roa' => ['Rentabilitas aset', 'SHU setelah pajak dibagi jumlah aset', $bagi($shu($h), $kini['aset']), 'Dana yang mengendap di bank menekan hasil. Naikkan penyaluran pinjaman yang sehat.'],
                'roe' => ['Rentabilitas ekuitas', 'SHU setelah pajak dibagi jumlah ekuitas', $bagi($shu($h), $kini['ekuitas']), 'Naikkan pendapatan jasa atau kurangi beban agar modal anggota memberi hasil lebih besar.'],
                'shu_simpanan' => ['SHU terhadap simpanan anggota', 'SHU dibagi simpanan pokok dan wajib', $bagi($shu($h), $pos($a, 'simpanan_pokok', 'simpanan_wajib')), 'Hasil bagi anggota masih kecil dibanding simpanannya. Tinjau porsi dana yang disalurkan.'],
                'mandiri' => ['Kemandirian operasional', 'Pendapatan jasa dari anggota dibagi beban operasional', $bagi($operasi, $beban), 'Pendapatan jasa belum longgar menutup beban. Tinjau beban yang paling besar.'],
                'biaya' => ['Beban terhadap pendapatan', 'Beban operasional dibagi pendapatan jasa dari anggota', $bagi($beban, $operasi), 'Tekan beban kantor atau tambah pendapatan jasa.'],
                'utama' => ['Pendapatan utama', 'Pendapatan jasa dari anggota dibagi semua pendapatan', $bagi($operasi, $pendapatan), 'Sebagian besar hasil seharusnya datang dari layanan kepada anggota.'],
            ],
            'Pertumbuhan dalam setahun' => [
                'tumbuh_aset' => ['Pertumbuhan aset', 'Dibanding '.tgl($lalu), $tumbuh($kini['aset'], $dulu['aset']), 'Ajak anggota menambah tabungan dan rekrut anggota baru.'],
                'tumbuh_ekuitas' => ['Pertumbuhan ekuitas', 'Dibanding '.tgl($lalu), $tumbuh($kini['ekuitas'], $dulu['ekuitas']), 'Pastikan simpanan pokok bulanan tertagih dan sisihkan SHU untuk cadangan.'],
                'tumbuh_shu' => ['Pertumbuhan SHU', '12 bulan terakhir dibanding 12 bulan sebelumnya', $tumbuh($shu($h), $shu($hd)), 'SHU tidak tumbuh. Bandingkan pendapatan dan beban dengan tahun sebelumnya.'],
            ],
        ];
        $baris = $saran = [];
        [$baik, $dinilai] = [0, 0];
        foreach ($nilai as $judul => $isi) {
            $baris[] = ['_' => 'golongan', $judul, '', '', '', ''];
            foreach ($isi as $k => [$nama, $cara, $v, $tindakan]) {
                [$tanda, $batas] = config("laporan.ukuran.$k");
                $v = $v === null ? null : round($v, 1);
                $ok = $v !== null && match ($tanda) { '>=' => $v >= $batas, '<=' => $v <= $batas, '<' => $v < $batas };
                $hasil = $v === null ? ($k === 'cadangan' && ! $macet ? 'Tidak diperlukan' : 'Belum bisa dinilai') : ($ok ? 'Baik' : 'Perlu perhatian');
                $baris[] = [$nama, $cara, $v === null ? '-' : number_format($v, 1, ',', '.').'%', ['>=' => 'Minimal ', '<=' => 'Maksimal ', '<' => 'Di bawah '][$tanda]."$batas%", $hasil];
                if ($v !== null) {
                    $dinilai++;
                    $ok ? $baik++ : $saran[] = [$nama, $tindakan, '', '', ''];
                }
            }
        }

        return ['judul' => 'Analisa Keuangan', 'sub' => 'Per '.tgl($sampai, 'j F Y').", $baik dari $dinilai ukuran sudah baik", 'kolom' => ['Ukuran', 'Cara menghitung', '^Nilai', '^Batas sehat', '^Hasil'], 'bobot' => [2, 3.4, 0.9, 1.3, 1.4], 'cap' => 4,
            'baris' => [...$baris, ...($saran ? [['_' => 'kepala', 'SARAN TINDAKAN', '', '', '', ''], ...$saran] : [])]];
    }

    // --- Ringkasan di halaman Laporan ---------------------------------------------------------------

    /** Uang masuk dan keluar per bulan. Pemindahan antar kas dan saldo awal tidak dihitung. */
    public function ringkasan(LaporanService $l): array
    {
        $kini = hari_ini();
        $awal = Carbon::parse($kini)->startOfMonth()->subMonths(11);
        $deret = array_map(fn ($i) => $awal->copy()->addMonths($i)->format('Y-m'), range(0, 11));
        $jurnal = DB::table('jurnal as j')->join('jurnal_baris as x', 'x.jurnal_id', '=', 'j.id')->leftJoin('jurnal as o', 'o.id', '=', 'j.membalik_id')->whereIn('x.akun_kode', Akun::where('pos', 'kas')->select('kode'))->whereBetween('j.tanggal', [$awal->toDateString(), $kini])
            ->whereRaw("COALESCE(o.sumber, j.sumber) <> 'saldo_awal'")->groupBy('j.id', 'j.tanggal', 'j.membalik_id')->selectRaw('j.tanggal, j.membalik_id, SUM(x.debit) - SUM(x.kredit) as n')->get();
        $seri = ['masuk' => array_fill_keys($deret, 0), 'keluar' => array_fill_keys($deret, 0)];
        foreach ($jurnal as $j) {
            $n = (int) $j->n;
            // Pembatalan mengurangi sisi transaksi asalnya.
            $sisi = ($n > 0) === ($j->membalik_id === null) ? 'masuk' : 'keluar';
            $seri[$sisi][substr($j->tanggal, 0, 7)] += $sisi === 'masuk' ? $n : -$n;
        }
        $beban = $l->saldoAkun($awal->toDateString(), $kini)->where('kelompok', 'beban')->where('saldo', '>', 0);
        $posisi = $l->saldoAkun(null, $kini);
        $unit = UnitKerja::pluck('nama', 'id');
        $milik = Anggota::pluck('unit_kerja_id', 'id');
        $batang = fn (Collection $c) => $c->map(fn ($n) => (int) $n)->filter(fn ($n) => $n > 0)->sortDesc()->all();
        $pinjam = $l->pinjamanPer($kini)->get()->concat($l->talanganPer($kini)->get());

        return [
            'grafik' => ['label' => array_map(fn ($m) => tgl("$m-01", 'M Y'), $deret), 'seri' => [['Uang masuk', array_values($seri['masuk'])], ['Uang keluar', array_values($seri['keluar'])]]],
            'batang' => [
                ['Saldo per jenis simpanan', 'Hari ini', 'toska', $batang(JenisSimpanan::orderBy('id')->get()->mapWithKeys(fn ($j) => [$j->nama => $posisi[$j->akun_kode]->saldo]))],
                ['Simpanan per unit kerja', 'Hari ini', 'ungu', $batang($this->saldoUnit($kini)->groupBy(fn ($x) => $unit[$x->unit] ?? 'Belum ada unit kerja')->map(fn ($x) => $x->sum('n')))],
                ['Sisa pinjaman per unit kerja', 'Hari ini, termasuk talangan', 'biru', $batang($pinjam->groupBy(fn ($x) => $unit[$milik[$x->anggota_id] ?? 0] ?? 'Belum ada unit kerja')->map(fn ($x) => $x->sum('sisa')))],
                ['Beban per akun', '12 bulan terakhir', 'jingga', $batang($beban->mapWithKeys(fn ($a) => [$a->nama => $a->saldo]))],
            ],
        ];
    }
}
