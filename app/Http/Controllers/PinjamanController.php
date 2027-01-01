<?php

namespace App\Http\Controllers;

use App\Models\Anggota;
use App\Models\PembayaranPinjaman;
use App\Models\Pinjaman;
use App\Models\Topup;
use App\Services\Aturan;
use App\Services\PinjamanService;
use App\Support\Ditolak;
use App\Support\Hitung;
use App\Support\Isian;
use Illuminate\Http\Request;

class PinjamanController extends Controller
{
    private const TERBUKA = ['Diajukan', 'Disetujui', 'Berjalan'];

    public function __construct(private PinjamanService $s, private Aturan $aturan) {}

    // --- Simulasi ---------------------------------------------------------------------------

    public function simulasi(Request $r)
    {
        $a = $this->aturan->grup('aturan');
        $pokok = $r->filled('pokok') ? angka($r->input('pokok')) : min(10_000_000, $a['pinjaman_maks']);
        $tenor = $r->filled('tenor') ? angka($r->input('tenor')) : min(12, $a['tenor_maks']);
        $cair = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $r->input('cair')) && strtotime($r->input('cair')) ? $r->input('cair') : hari_ini();
        $galat = match (true) {
            $pokok < 100_000 || $pokok > $a['pinjaman_maks'] => 'Isi nominal antara '.rp(100_000).' dan '.rp($a['pinjaman_maks']).'.',
            $tenor < $a['tenor_min'] || $tenor > $a['tenor_maks'] => "Isi tenor {$a['tenor_min']} sampai {$a['tenor_maks']} bulan.",
            default => null,
        };

        return view('pinjaman.simulasi', ['aturan' => $a, 'pokok' => $pokok, 'tenor' => $tenor, 'cair' => $cair, 'galat' => $galat, 'h' => $galat ? null : Hitung::angsuran($pokok, $tenor, $a['jasa_pinjaman'], $a['bulat_pokok'])]);
    }

    // --- Pengajuan --------------------------------------------------------------------------

    public function pengajuan(Request $r)
    {
        $u = $r->user();
        $sendiri = $u->hanyaSendiri();

        return view('pinjaman.pengajuan', [
            'aturan' => $this->aturan->grup('aturan'), 'formulir' => $u->boleh('pinjaman_pengajuan.tambah') ? $this->isianAjukan($r) : null, 'topup' => Topup::whereNotNull('pinjaman_baru_id')->pluck('pinjaman_baru_id')->flip(),
            'daftar' => Pinjaman::with('anggota')->when($sendiri, fn ($q) => $q->where('anggota_id', $u->anggota_id ?? 0))->latest('id')->paginate(20)->withQueryString(),
        ]);
    }

    private function isianAjukan(Request $r): array
    {
        $u = $r->user();
        $a = $this->aturan->grup('aturan');
        $pemohon = $u->hanyaSendiri() ? Isian::cari('anggota_id', 'Anggota pemohon', $u->anggota ? [[$u->anggota->id, $u->anggota->nama, $u->anggota->nomor]] : [], $u->anggota_id)
            : Isian::anggota(fn ($q) => $q->where('jenis', 'Aktif')->whereDoesntHave('pinjaman', fn ($q) => $q->whereIn('status', self::TERBUKA)), $r->integer('anggota') ?: null);

        return ['aksi' => url('pinjaman/pengajuan'), 'judul' => 'Formulir pengajuan baru', 'tombol' => 'Kirim pengajuan pinjaman', 'hitung' => url('hitung/angsuran'), 'kolom' => 'dua', 'isian' => [
            [...$pemohon, 'label' => 'Anggota pemohon'], Isian::uang('pokok', 'Nominal pengajuan', angka($r->input('pokok')) ?: null, 'Paling banyak '.rp($a['pinjaman_maks']).'.'),
            Isian::angka('tenor', 'Tenor (bulan)', angka($r->input('tenor')) ?: 12, $a['tenor_min'], $a['tenor_maks']), Isian::tanggal('tanggal', 'Tanggal pengajuan'),
            $u->hanyaSendiri() ? Isian::pilih('akun', 'Rencana pencairan', ['1102' => 'Transfer bank', '1101' => 'Tunai']) : Isian::kas('Rencana pencairan melalui'), Isian::teks('keperluan', 'Keperluan', contoh: 'Contoh: biaya renovasi rumah'),
        ]];
    }

    public function hitungAngsuran(Request $r)
    {
        $a = $this->aturan->grup('aturan');
        [$pokok, $tenor] = [angka($r->input('pokok')), angka($r->input('tenor'))];
        Ditolak::bila($pokok < 100_000 || $pokok > $a['pinjaman_maks'], 'Isi nominal antara '.rp(100_000).' dan '.rp($a['pinjaman_maks']).'.');
        Ditolak::bila($tenor < $a['tenor_min'] || $tenor > $a['tenor_maks'], "Isi tenor {$a['tenor_min']} sampai {$a['tenor_maks']} bulan.");
        $h = Hitung::angsuran($pokok, $tenor, $a['jasa_pinjaman'], $a['bulat_pokok']);

        return ['baris' => [['Pokok per bulan', rp($h['pokok_bulanan'])], ["Jasa {$a['jasa_pinjaman']}% flat per bulan", rp($h['jasa_bulanan'])], ['Angsuran terakhir', rp($h['terakhir'])], ['Angsuran normal', rp($h['normal']), 1]]];
    }

    public function ajukan(Request $r)
    {
        $u = $r->user();
        $id = $u->hanyaSendiri() ? ($u->anggota_id ?? abort(403)) : $r->integer('anggota_id');
        Ditolak::bila(! $id, 'Pilih anggota pemohon.');
        Ditolak::bila(mb_strlen(trim((string) $r->input('keperluan'))) < 3, 'Isi keperluan pinjaman.');
        $p = $this->s->ajukan($id, angka($r->input('pokok')), angka($r->input('tenor')), $r->input('tanggal'), $r->input('akun'), $r->input('keperluan'));

        return $this->selesai("Pengajuan {$p->nomor} sebesar ".rp($p->pokok).' terkirim dan menunggu persetujuan Ketua.', url('pinjaman/pengajuan'));
    }

    // --- Persetujuan dan pencairan ------------------------------------------------------------

    public function persetujuan(Request $r, \App\Services\Buku $buku)
    {
        return view('pinjaman.persetujuan', [
            'antrean' => Pinjaman::with('anggota', 'pembuat')->whereIn('status', ['Diajukan', 'Disetujui'])->oldest('id')->get(),
            'topup' => Topup::with('anggota', 'lama', 'pembuat')->whereIn('status', ['Diajukan', 'Diperiksa'])->oldest('id')->get(),
            'saldo' => collect(\App\Support\KodeAkun::kas())->map(fn ($k) => $buku->saldo($k))->max() ?? 0,
            'riwayat' => Pinjaman::with('anggota')->whereNotIn('status', ['Diajukan', 'Disetujui'])->latest('id')->paginate(20)->withQueryString(),
        ]);
    }

    public function formPutuskan(Pinjaman $pinjaman)
    {
        return $this->jendela(['judul' => 'Konfirmasi persetujuan pinjaman', 'tombol' => 'Setujui pinjaman', 'tolak' => 'Tolak', 'ringkas' => [
            ['Nomor', $pinjaman->nomor], ['Anggota', $pinjaman->anggota->nama], ['Tanggal pengajuan', tgl($pinjaman->tanggal_ajukan)], ['Keperluan', $pinjaman->keperluan ?: '-'], ['Diajukan oleh', $pinjaman->pembuat->name],
            ['Angsuran', rp($pinjaman->pokok_bulanan + $pinjaman->jasa_bulanan)." x {$pinjaman->tenor} bulan"], ['Pokok pinjaman', rp($pinjaman->pokok), 1],
        ], 'isian' => [Isian::tanggal('tanggal', 'Tanggal persetujuan')]]);
    }

    public function putuskan(Request $r, Pinjaman $pinjaman)
    {
        $ya = $this->setuju($r);
        $this->s->putuskan($pinjaman->id, $ya, $r->input('alasan_tolak'), $ya ? $r->input('tanggal') : null);

        return $this->selesai($ya ? "{$pinjaman->nomor} disetujui dan siap dicairkan." : 'Pengajuan pinjaman ditolak.');
    }

    public function formCairkan(Pinjaman $pinjaman)
    {
        return $this->jendela(['judul' => 'Konfirmasi pencairan pinjaman', 'tombol' => 'Cairkan sekarang', 'pratinjau' => true, 'ringkas' => [
            ['Nomor', $pinjaman->nomor], ['Anggota', $pinjaman->anggota->nama], ['Pengajuan', tgl($pinjaman->tanggal_ajukan)], ['Persetujuan', tgl($pinjaman->tanggal_setuju)], ['Nominal pencairan', rp($pinjaman->pokok).", {$pinjaman->tenor} bulan", 1],
        ], 'isian' => [Isian::tanggal('tanggal', 'Tanggal pencairan'), Isian::kas('Sumber dana', $pinjaman->akun_kode)]]);
    }

    public function cairkan(Request $r, Pinjaman $pinjaman)
    {
        $this->s->cairkan($pinjaman->id, $r->input('tanggal'), $r->input('akun'));

        return $this->selesai("{$pinjaman->nomor} dicairkan beserta {$pinjaman->tenor} jadwal angsuran dan jurnalnya.");
    }

    public function formTarik(Pinjaman $pinjaman)
    {
        $cair = $pinjaman->status === 'Berjalan';

        return $this->jendela(['judul' => $cair ? 'Batalkan pencairan' : 'Batalkan pengajuan', 'teks' => $cair ? 'Bisa selama belum ada angsuran yang dibayar. Uang kembali ke kas lewat jurnal pembalik.' : "Pengajuan {$pinjaman->nomor} akan ditutup.", 'tombol' => 'Batalkan', 'bahaya' => true, 'pratinjau' => $cair, 'isian' => [Isian::alasan()]]);
    }

    public function tarik(Request $r, Pinjaman $pinjaman)
    {
        $pinjaman->status === 'Berjalan' ? $this->s->batalkanCair($pinjaman->id, $r->input('alasan')) : $this->s->tarik($pinjaman->id, $r->input('alasan'));

        return $this->selesai("{$pinjaman->nomor} dibatalkan.");
    }

    // --- Angsuran -----------------------------------------------------------------------------

    public function angsuran(Request $r)
    {
        $tab = in_array($r->input('tab'), ['massal', 'riwayat'], true) ? $r->input('tab') : 'satuan';
        $jalan = Pinjaman::with('anggota', 'berikutnya')->withCount('tunggakan')->where('status', 'Berjalan')->get()->sortBy('anggota.nama')->values();
        $q = PembayaranPinjaman::query()->when($r->integer('anggota'), fn ($q, $a) => $q->where('anggota_id', $a));

        return view('pinjaman.angsuran', [
            'tab' => $tab, 'jalan' => $jalan, 'banyak' => PembayaranPinjaman::count(),
            'jumlah' => $tab === 'riwayat' ? (clone $q)->selectRaw('COUNT(*) as n, COALESCE(SUM(pokok), 0) as pokok, COALESCE(SUM(jasa), 0) as jasa')->first() : null,
            'riwayat' => $tab === 'riwayat' ? $q->with('pinjaman', 'anggota')->withExists('pembalik')->latest('tanggal')->latest('id')->paginate(25)->withQueryString() : null,
            'orang' => $tab === 'riwayat' ? Anggota::whereIn('id', PembayaranPinjaman::select('anggota_id'))->orderBy('nama')->get(['id', 'nama', 'nomor']) : null,
        ]);
    }

    public function jadwal(Request $r, Pinjaman $pinjaman)
    {
        abort_if($r->user()->hanyaSendiri() && $pinjaman->anggota_id !== $r->user()->anggota_id, 403);

        return $this->jendela(['baca' => true, 'judul' => "Jadwal angsuran {$pinjaman->nomor}", 'teks' => "{$pinjaman->anggota->nama}, pokok ".rp($pinjaman->pokok).", tenor {$pinjaman->tenor} bulan", 'sisip' => ['pinjaman.jadwal', ['p' => $pinjaman, 'jadwal' => $pinjaman->jadwal]]]);
    }

    public function formBayar(Pinjaman $pinjaman)
    {
        $j = $pinjaman->berikutnya ?? abort(404);

        return $this->jendela(['judul' => 'Konfirmasi pembayaran angsuran', 'teks' => 'Pastikan nominal dan akun penerimaan sudah benar.', 'tombol' => 'Konfirmasi bayar', 'pratinjau' => true, 'ringkas' => [
            ['Anggota', "{$pinjaman->anggota->nama} ({$pinjaman->anggota->nomor})"], ['Angsuran', "Ke-{$j->ke} dari {$pinjaman->tenor}, jatuh tempo ".tgl($j->jatuh_tempo)], ['Pokok angsuran', rp($j->pokok)], ['Jasa pinjaman', rp($j->jasa)], ['Total dibayar', rp($j->pokok + $j->jasa), 1],
        ], 'isian' => [Isian::sembunyi('ke', $j->ke), Isian::tanggal('tanggal', 'Tanggal pembayaran'), Isian::kas('Masuk ke akun'), Isian::teks('keterangan', 'Keterangan', wajib: false)]]);
    }

    public function bayar(Request $r, Pinjaman $pinjaman)
    {
        $n = $this->s->angsur([$pinjaman->id => $r->integer('ke')], $r->input('tanggal'), $r->input('akun'), $r->input('keterangan'));

        return $this->selesai("Angsuran ke-{$r->integer('ke')} {$pinjaman->anggota->nama} sebesar ".rp($n).' tercatat beserta jurnalnya.');
    }

    public function massal(Request $r)
    {
        $pilih = array_flip((array) $r->input('pilih', []));
        Ditolak::bila(! $pilih, 'Centang angsuran yang dibayar.');
        $n = $this->s->angsur(array_map(intval(...), array_intersect_key((array) $r->input('ke', []), $pilih)), $r->input('tanggal'), $r->input('akun'), $r->input('keterangan') ?: 'Potong gaji massal');

        return $this->selesai('Potong gaji massal berhasil untuk '.count($pilih).' pinjaman sebesar '.rp($n).'.');
    }

    public function formBatalBayar(int $id)
    {
        $b = PembayaranPinjaman::with('pinjaman.anggota')->findOrFail($id);

        return $this->jendela(['judul' => 'Batalkan pembayaran', 'teks' => 'Dibuat jurnal pembalik, lalu sisa pokok dan jadwalnya dibuka lagi.', 'tombol' => 'Buat jurnal balik', 'bahaya' => true, 'pratinjau' => true, 'ringkas' => [['Pinjaman', $b->pinjaman->nomor], ['Anggota', $b->pinjaman->anggota->nama], ['Jumlah', rp($b->pokok + $b->jasa), 1]], 'isian' => [Isian::alasan('Alasan pembatalan')]]);
    }

    public function batalBayar(Request $r, int $id)
    {
        $this->s->batalkanBayar($id, $r->input('alasan'));

        return $this->selesai('Pembayaran dibatalkan dengan jurnal balik.');
    }

    // --- Top up dan pelunasan dipercepat ---------------------------------------------------------

    public function topup(Request $r)
    {
        $u = $r->user();
        $menunggu = Topup::whereIn('status', ['Diajukan', 'Diperiksa'])->count();
        $selesai = Topup::where('status', 'Selesai')->count();
        $tab = in_array($r->input('tab'), ['daftar', 'riwayat', 'pelunasan'], true) ? $r->input('tab') : 'baru';
        $draf = $tab === 'baru' && $r->integer('draf') ? Topup::where('status', 'Draf')->findOrFail($r->integer('draf')) : null;
        $cari = trim((string) $r->input('cari'));
        $q = Topup::with('anggota', 'lama', 'baru', 'pembuat')->latest('id');
        if ($tab === 'daftar') {
            $q->where('status', '<>', 'Selesai')->when($r->input('status'), fn ($q, $s) => $q->where('status', $s))
                ->when($cari !== '', fn ($q) => $q->where(fn ($q) => $q->where('nomor', 'like', "%$cari%")->orWhereHas('anggota', fn ($q) => $q->where('nama', 'like', "%$cari%"))->orWhereHas('lama', fn ($q) => $q->where('nomor', 'like', "%$cari%"))));
        } else {
            $q->where('status', 'Selesai');
        }
        $boleh = $this->bolehAjukan($u);

        return view('pinjaman.topup', [
            'tab' => $tab, 'menunggu' => $menunggu, 'selesai' => $selesai, 'boleh' => $boleh, 'daftar' => $q->paginate(20)->withQueryString(), 'putus' => $this->bolehPutus($u),
            'formulir' => $tab === 'baru' && $boleh ? $this->isianTopup($r, $draf) : null, 'pelunasan' => $tab === 'pelunasan' && $this->bolehBayar($u) ? $this->isianLunas($r) : null,
        ]);
    }

    private function bolehAjukan($u): bool
    {
        return $u->boleh('pinjaman.tambah') || $u->boleh('pinjaman_pengajuan.tambah');
    }

    private function bolehPutus($u): bool
    {
        return $u->boleh('pinjaman.setujui') || $u->boleh('pinjaman_pengajuan.setujui');
    }

    private function bolehBayar($u): bool
    {
        return $u->boleh('pinjaman.tambah') || $u->boleh('pinjaman.ubah');
    }

    private function pilihanBerjalan(): array
    {
        return Pinjaman::with('anggota')->where('status', 'Berjalan')->get()->sortBy('anggota.nama')->map(fn ($p) => [$p->id, "{$p->anggota->nama} ({$p->anggota->nomor})", "{$p->nomor}, sisa ".rp($p->sisa_pokok).", {$p->angsuran_dibayar}/{$p->tenor} bln"])->values()->all();
    }

    private function isianTopup(Request $r, ?Topup $t): array
    {
        $a = $this->aturan->grup('aturan');

        return ['aksi' => url('pinjaman/topup/ajukan'.($t ? "/{$t->id}" : '')), 'judul' => $t ? "Ubah draf {$t->nomor}" : 'Formulir pengajuan top up', 'tombol' => 'Ajukan top up', 'kedua' => ['Simpan draf', 'draf'], 'hitung' => url('hitung/topup'), 'kolom' => 'dua', 'isian' => [
            Isian::cari('pinjaman_id', 'Pinjaman lama yang masih berjalan', $this->pilihanBerjalan(), $t?->pinjaman_lama_id ?? ($r->integer('pinjaman') ?: null), 'Cari anggota atau nomor pinjaman'),
            Isian::uang('pokok', 'Plafon pinjaman baru', $t?->pokok, 'Paling banyak '.rp($a['pinjaman_maks']).'.'), Isian::angka('tenor', 'Tenor baru (bulan)', $t?->tenor ?? 12, $a['tenor_min'], $a['tenor_maks'], "Jasa {$a['jasa_pinjaman']}% per bulan."),
            Isian::tanggal('tanggal', 'Tanggal pengajuan', $t?->tanggal_ajukan), Isian::kas('Sumber pencairan', $t?->akun_kode), Isian::teks('keperluan', 'Keterangan atau keperluan', $t?->keperluan, wajib: false, contoh: 'Contoh: tambahan modal renovasi rumah'),
        ]];
    }

    private static function rincianTopup(array $h, int $pokok): array
    {
        return [['1. Pokok awal pinjaman lama', rp($h['pokok_awal'])], ['2. Sisa pokok pinjaman lama', rp($h['pokok'])], ["3. Jasa pelunasan ({$h['kali']} x)", rp($h['jasa'])], ['4. Denda', rp(0)], ['5. Biaya administrasi', rp(0)], ['6. Total pelunasan pinjaman lama', rp($h['pelunasan'])], ['7. Nilai pinjaman baru', rp($pokok)], ['8. Dana bersih diterima anggota', rp($h['diterima']), 1]];
    }

    private static function awas(int $telat): string
    {
        return $telat ? "Pinjaman lama punya $telat angsuran lewat jatuh tempo. Ini menjadi catatan pemeriksaan Ketua sebelum menyetujui." : '';
    }

    public function hitungTopup(Request $r)
    {
        Ditolak::bila(! $r->integer('pinjaman_id'), 'Pilih pinjaman untuk melihat simulasi.');
        [$pokok, $tenor] = [angka($r->input('pokok')), angka($r->input('tenor'))];
        $p = Pinjaman::findOrFail($r->integer('pinjaman_id'));
        $h = $this->s->hitungPelunasan($p, $r->input('tanggal') ?: hari_ini(), false);
        if (! $pokok) {
            return ['baris' => [['Pokok awal', rp($p->pokok)], ['Sisa pokok', rp($p->sisa_pokok)], ['Angsuran dibayar', "{$p->angsuran_dibayar} / {$p->tenor} bulan"], ['Jasa per bulan', rp($p->jasa_bulanan)], ['Total pelunasan', rp($h['total']), 1]], 'awas' => self::awas($h['telat'])];
        }
        $h = $this->s->hitungTopup($p, $pokok, $tenor, $r->input('tanggal') ?: hari_ini());
        $baru = Hitung::angsuran($pokok, $tenor, $this->aturan->get('jasa_pinjaman'), $this->aturan->get('bulat_pokok'));

        return ['baris' => [...self::rincianTopup($h, $pokok), ['Pokok baru per bulan', rp($baru['pokok_bulanan'])], ['Jasa baru per bulan', rp($baru['jasa_bulanan'])], ['Angsuran baru per bulan', rp($baru['normal']), 1]], 'awas' => self::awas($h['telat'])];
    }

    public function ajukanTopup(Request $r, ?Topup $topup = null)
    {
        abort_unless($this->bolehAjukan($r->user()), 403);
        Ditolak::bila(! $r->integer('pinjaman_id'), 'Pilih pinjaman lama lebih dulu.');
        $draf = $r->boolean('draf');
        $t = $this->s->ajukanTopup($r->integer('pinjaman_id'), angka($r->input('pokok')), angka($r->input('tenor')), $r->input('tanggal'), $r->input('akun'), $r->input('keperluan'), $draf, $topup?->id);

        return $this->selesai($draf ? "Draf {$t->nomor} tersimpan." : "Pengajuan {$t->nomor} terkirim ke antrean Ketua.", url('pinjaman/topup?tab=daftar'));
    }

    public function formKirimTopup(Topup $topup)
    {
        return $this->jendela(['judul' => "Ajukan {$topup->nomor}", 'teks' => 'Draf akan masuk antrean pemeriksaan Ketua.', 'tombol' => 'Ajukan sekarang']);
    }

    public function kirimTopup(Request $r, Topup $topup)
    {
        abort_unless($this->bolehAjukan($r->user()), 403);
        $this->s->kirimTopup($topup->id);

        return $this->selesai("Pengajuan {$topup->nomor} dikirim untuk pemeriksaan.");
    }

    public function formPeriksaTopup(Topup $topup)
    {
        return $this->jendela(['judul' => 'Tandai diperiksa', 'teks' => "{$topup->nomor}, {$topup->anggota->nama}", 'tombol' => 'Tandai diperiksa', 'ringkas' => self::rincianTopup($topup->rincian, $topup->pokok)]);
    }

    public function periksaTopup(Request $r, Topup $topup)
    {
        abort_unless($this->bolehPutus($r->user()), 403);
        $this->s->periksaTopup($topup->id);

        return $this->selesai("{$topup->nomor} ditandai sudah diperiksa.");
    }

    public function formPutuskanTopup(Topup $topup)
    {
        abort_unless($this->bolehPutus(request()->user()), 403);
        $h = $this->s->hitungTopup($topup->lama, $topup->pokok, $topup->tenor, hari_ini());

        return $this->jendela(['judul' => 'Setujui dan cairkan top up', 'teks' => "{$topup->nomor}, {$topup->anggota->nama}, pinjaman lama {$topup->lama->nomor}", 'awas' => self::awas($h['telat']) ?: null, 'tombol' => 'Konfirmasi dan proses', 'tolak' => 'Tolak', 'tolakTanggal' => true, 'pratinjau' => true,
            'ringkas' => self::rincianTopup($h, $topup->pokok), 'isian' => [Isian::tanggal('tanggal_setuju', 'Tanggal persetujuan', $topup->tanggal_setuju), Isian::tanggal('tanggal_cair', 'Tanggal pencairan'), Isian::kas('Sumber dana bersih', $topup->akun_kode)]]);
    }

    public function putuskanTopup(Request $r, Topup $topup)
    {
        abort_unless($this->bolehPutus($r->user()), 403);
        $ya = $this->setuju($r);
        $this->s->putuskanTopup($topup->id, $ya, $r->input('alasan_tolak'), $r->input($ya ? 'tanggal_setuju' : 'tanggal_tolak'), $r->input('tanggal_cair'), $r->input('akun'));

        return $this->selesai($ya ? "{$topup->nomor} diproses. Pinjaman lama lunas karena top up dan pinjaman baru berjalan." : "{$topup->nomor} ditolak.");
    }

    public function formTarikTopup(Topup $topup)
    {
        return $this->jendela(['judul' => 'Batalkan pengajuan top up', 'teks' => "{$topup->nomor}. Pinjaman lama tetap berjalan seperti biasa.", 'tombol' => 'Batalkan', 'bahaya' => true, 'isian' => [Isian::alasan('Alasan pembatalan')]]);
    }

    public function tarikTopup(Request $r, Topup $topup)
    {
        abort_unless($topup->dibuat_oleh === $r->user()->id || $r->user()->boleh('pinjaman.batalkan'), 403);
        $this->s->tarikTopup($topup->id, $r->input('alasan'));

        return $this->selesai("Pengajuan {$topup->nomor} dibatalkan.");
    }

    private function isianLunas(Request $r): array
    {
        return ['aksi' => url('pinjaman/pelunasan'), 'judul' => 'Pelunasan dipercepat tanpa top up', 'teks' => 'Rumus: sisa pokok + jasa bulanan x (max(0, separuh tenor dibulatkan ke atas - angsuran dibayar) + 1).', 'tombol' => 'Proses pelunasan dipercepat', 'hitung' => url('hitung/pelunasan'), 'pratinjau' => true, 'kolom' => 'dua', 'isian' => [
            Isian::cari('pinjaman_id', 'Pinjaman', $this->pilihanBerjalan(), $r->integer('pinjaman') ?: null, 'Cari anggota atau nomor pinjaman'), Isian::tanggal('tanggal', 'Tanggal pelunasan'), Isian::kas('Akun penerimaan'), Isian::teks('keterangan', 'Keterangan', wajib: false, contoh: 'Pelunasan dipercepat anggota'),
        ]];
    }

    public function hitungPelunasan(Request $r)
    {
        Ditolak::bila(! $r->integer('pinjaman_id'), 'Pilih pinjaman untuk melihat rincian pelunasan.');
        $p = Pinjaman::findOrFail($r->integer('pinjaman_id'));
        $h = $this->s->hitungPelunasan($p, $r->input('tanggal') ?: hari_ini());

        return ['baris' => [['Tenor / angsuran dibayar', "{$p->tenor} / {$p->angsuran_dibayar} bulan"], ['Separuh tenor', (int) ceil($p->tenor / 2).' bulan'], ['Jasa per bulan', rp($p->jasa_bulanan)], ['Sisa pokok', rp($h['pokok'])], ["Jasa pelunasan ({$h['kali']} x)", rp($h['jasa'])], ['Total pelunasan', rp($h['total']), 1]]];
    }

    public function lunasi(Request $r)
    {
        Ditolak::bila(! $r->integer('pinjaman_id'), 'Pilih pinjaman lebih dulu.');
        $n = $this->s->lunasi($r->integer('pinjaman_id'), $r->input('tanggal'), $r->input('akun'), $r->input('keterangan'));

        return $this->selesai('Pinjaman lunas dipercepat sebesar '.rp($n).' beserta jurnalnya.', url('pinjaman/topup?tab=pelunasan'));
    }
}
