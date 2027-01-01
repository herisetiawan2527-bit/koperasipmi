<?php

namespace App\Http\Controllers;

use App\Models\Anggota;
use App\Models\AnggotaKeluar;
use App\Models\JenisSimpanan;
use App\Models\Pencairan;
use App\Models\Pinjaman;
use App\Models\ShuRincian;
use App\Models\Talangan;
use App\Models\Topup;
use App\Models\TransaksiKas;
use App\Models\User;
use App\Services\LaporanService;
use App\Services\Pemeriksa;
use App\Services\ResetService;
use App\Services\SimpananService;
use App\Services\TunggakanService;
use App\Support\KodeAkun;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BerandaController extends Controller
{
    public function index(Request $r, LaporanService $laporan, Pemeriksa $pemeriksa, TunggakanService $tunggakan, ResetService $reset)
    {
        if ($r->user()->hanyaSendiri()) {
            return $this->saya($r);
        }
        abort_unless($r->user()->boleh('dasbor.lihat'), 403);
        $kini = hari_ini();
        $tahun = (int) substr($kini, 0, 4);
        $akun = $laporan->saldoAkun(null, $kini);
        $saldo = fn (string ...$kode) => (int) $akun->only($kode)->sum('saldo');
        // Grafik memuat 12 bulan terakhir, supaya tidak kosong di awal tahun.
        $awal = Carbon::parse($kini)->startOfMonth()->subMonths(11);
        $deret = array_map(fn ($i) => $awal->copy()->addMonths($i)->format('Y-m'), range(0, 11));
        $bulan = DB::table('jurnal_baris as b')->join('jurnal as j', 'j.id', '=', 'b.jurnal_id')->join('akun as a', 'a.kode', '=', 'b.akun_kode')
            ->whereBetween('j.tanggal', [$awal->toDateString(), $kini])->where('j.sumber', '<>', 'pengesahan_shu')->whereIn('a.kelompok', ['pendapatan', 'beban'])->groupByRaw("DATE_FORMAT(j.tanggal, '%Y-%m'), a.kelompok")
            ->selectRaw("DATE_FORMAT(j.tanggal, '%Y-%m') as m, a.kelompok, SUM(b.kredit - b.debit) as n")->get();
        $seri = fn ($k, $arah) => array_map(fn ($m) => $arah * (int) ($bulan->first(fn ($x) => $x->m === $m && $x->kelompok === $k)->n ?? 0), $deret);
        [$pendapatan, $beban] = [$seri('pendapatan', 1), $seri('beban', -1)];
        $setahun = fn ($k, $arah) => $arah * (int) $bulan->filter(fn ($x) => $x->kelompok === $k && str_starts_with($x->m, (string) $tahun))->sum('n');
        $jenis = JenisSimpanan::get();
        $tunggak = $tunggakan->aturan()->flatMap(fn ($j) => $tunggakan->hitung($j, substr($kini, 0, 7))->filter(fn ($t) => $t['total'] > 0));
        $lewat = Talangan::where('status', 'Berjalan')->where('jatuh_tempo', '<', $kini)->get();
        $anggota = Anggota::selectRaw("COUNT(*) as total, SUM(status = 'Aktif' AND jenis = 'Aktif') as aktif, SUM(status = 'Aktif' AND jenis = 'Penabung') as penabung, SUM(status = 'Calon') as calon")->first();
        $tunggu = ['Diajukan', 'Disetujui'];
        $menunggu = [
            'angsuran' => Pinjaman::whereIn('status', $tunggu)->count() + Topup::whereIn('status', ['Diajukan', 'Diperiksa'])->count(), 'talangan' => Talangan::whereIn('status', $tunggu)->count(),
            'lain' => (int) $anggota->calon + Pencairan::where('status', 'Diajukan')->count() + TransaksiKas::where('status', 'Diajukan')->count() + AnggotaKeluar::whereIn('status', AnggotaKeluar::TERBUKA)->count(),
        ];
        $jurnal = DB::table('jurnal_baris')->selectRaw('COALESCE(SUM(debit), 0) as debit, COALESCE(SUM(kredit), 0) as kredit')->first();

        return view('dasbor', [
            'tahun' => $tahun, 'saldo' => ['kas' => $saldo(KodeAkun::KAS), 'bank' => $saldo(KodeAkun::BANK), 'piutang' => $saldo(KodeAkun::PIUTANG, KodeAkun::PIUTANG_TALANGAN), 'simpanan' => $saldo(...$jenis->where('kategori', 'ekuitas')->pluck('akun_kode')), 'tabungan' => $saldo(...$jenis->where('kategori', 'kewajiban')->pluck('akun_kode'))],
            'shu' => $setahun('pendapatan', 1) - $setahun('beban', -1), 'menunggu' => $menunggu, 'anggota' => $anggota, 'jurnal' => $jurnal, 'masalah' => $pemeriksa->periksa(),
            'tunggak' => ['total' => $tunggak->sum('total'), 'orang' => $tunggak->pluck('anggota.id')->unique()->count(), 'pinjaman' => Pinjaman::where('status', 'Berjalan')->whereHas('tunggakan')->count()],
            'lewat' => ['total' => (int) $lewat->sum(fn ($t) => $t->nominal - $t->pokok_dibayar), 'n' => $lewat->count()],
            'grafik' => ['label' => array_map(fn ($m) => tgl("$m-01", 'M Y'), $deret), 'seri' => [['Pendapatan', $pendapatan], ['Beban', $beban]]],
            'donat' => ['label' => ['Aktif '.(int) $anggota->aktif, 'Penabung '.(int) $anggota->penabung, 'Calon '.(int) $anggota->calon], 'nilai' => [(int) $anggota->aktif, (int) $anggota->penabung, (int) $anggota->calon], 'satuan' => 'orang'],
            'ringkas' => $r->user()->boleh('pinjaman.lihat') ? $this->ringkas($r, $kini) : null, 'orang' => Anggota::orderBy('nama')->pluck('nama', 'id'),
            'contoh' => $r->user()->superAdmin() ? $reset->banyakContoh() : 0, 'kosong' => $r->user()->superAdmin() && ! Anggota::exists() && ! $jurnal->debit, 'daftarTunggu' => $r->user()->boleh('pengaturan_pengguna.ubah') ? User::where(['menunggu' => true, 'aktif' => true])->count() : 0,
        ]);
    }

    /** Ringkasan top up dan talangan menurut waktu dan anggota yang dipilih. */
    private function ringkas(Request $r, string $kini): array
    {
        $waktu = in_array($r->input('waktu'), ['hari_ini', 'bulan_ini', 'tahun_ini', 'rentang'], true) ? $r->input('waktu') : 'semua';
        $sah = fn ($t) => preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', (string) $t, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $t : null;
        [$dari, $sampai] = match ($waktu) {
            'hari_ini' => [$kini, $kini], 'bulan_ini' => [substr($kini, 0, 7).'-01', $kini], 'tahun_ini' => [substr($kini, 0, 4).'-01-01', $kini],
            'rentang' => [$sah($r->input('dari')) ?? substr($kini, 0, 7).'-01', $sah($r->input('sampai')) ?? $kini], default => ['1900-01-01', '9999-12-31'],
        };
        $id = $r->integer('anggota') ?: null;
        $q = fn ($m) => $m::query()->when($id, fn ($q) => $q->where('anggota_id', $id));
        $topup = $q(Topup::class)->where('status', 'Selesai')->whereBetween('tanggal_cair', [$dari, $sampai])->selectRaw('COALESCE(SUM(pokok), 0) as pokok, COALESCE(SUM(pelunasan), 0) as lunas, COALESCE(SUM(diterima), 0) as bersih')->first();
        $berjalan = $q(Pinjaman::class)->where('status', 'Berjalan');
        $talangan = $q(Talangan::class)->where('status', 'Berjalan');
        $sisa = (int) (clone $talangan)->sum(DB::raw('nominal - pokok_dibayar'));
        $bayar = DB::table('pembayaran_talangan')->when($id, fn ($q) => $q->where('anggota_id', $id))->whereBetween('tanggal', [$dari, $sampai])->sum(DB::raw('pokok + jasa'));

        return ['waktu' => $waktu, 'dari' => $dari, 'sampai' => $sampai, 'anggota' => $id, 'isi' => [
            ['Pinjaman aktif', $berjalan->count()], ['Piutang berjalan', rp((int) $berjalan->sum('sisa_pokok') + $sisa)],
            ['Pengajuan top up', $q(Topup::class)->where('status', '<>', 'Draf')->whereBetween('tanggal_ajukan', [$dari, $sampai])->count(), 'pinjaman/topup'], ['Top up disetujui', rp($topup->pokok)], ['Pelunasan lewat top up', rp($topup->lunas)], ['Dana bersih top up', rp($topup->bersih)],
            ['Talangan aktif', $talangan->count(), 'pinjaman/talangan'], ['Talangan dicairkan', rp($q(Talangan::class)->whereIn('status', ['Berjalan', 'Lunas'])->whereBetween('tanggal_cair', [$dari, $sampai])->sum('nominal'))],
            ['Pembayaran talangan', rp($bayar)], ['Sisa kewajiban talangan', rp($sisa)],
        ]];
    }

    /** Portal anggota: hanya data miliknya sendiri. */
    private function saya(Request $r)
    {
        $a = $r->user()->anggota;
        if (! $a) {
            return view('saya', ['a' => null]);
        }
        $pinjaman = $a->pinjaman()->with('jadwal')->latest('id')->get();

        return view('saya', [
            'a' => $a, 'jenis' => JenisSimpanan::orderBy('id')->get(), 'saldo' => app(SimpananService::class)->saldo($a->id), 'pinjaman' => $pinjaman, 'aktif' => $pinjaman->firstWhere('status', 'Berjalan'),
            'sisa' => (int) $pinjaman->where('status', 'Berjalan')->sum('sisa_pokok') + (int) $a->talangan()->where('status', 'Berjalan')->sum(DB::raw('nominal - pokok_dibayar')),
            'shu' => ShuRincian::where('anggota_id', $a->id)->whereIn('tahun', DB::table('shu_tahunan')->whereIn('status', ['Disahkan', 'Dibayar'])->select('tahun'))->orderByDesc('tahun')->get(),
            'transaksi' => $a->simpanan()->with('jenis')->latest('tanggal')->latest('id')->limit(30)->get(),
        ]);
    }
}
