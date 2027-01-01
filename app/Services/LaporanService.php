<?php

namespace App\Services;

use App\Models\Akun;
use App\Models\Anggota;
use App\Models\AnggotaKeluar;
use App\Models\CatatanLaporan;
use App\Models\JenisSimpanan;
use App\Models\Jurnal;
use App\Models\Pencairan;
use App\Models\ShuRincian;
use App\Models\TransaksiKas;
use App\Models\TransaksiSimpanan;
use App\Support\Ditolak;
use App\Support\KodeAkun;
use App\Support\Rentang;
use App\Support\Sumber;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Setiap laporan menghasilkan satu bentuk data yang dipakai layar, pratinjau cetak, PDF, dan Excel:
 * ['judul', 'sub', 'ttd', 'tanggal', 'kolom', 'bobot', 'baris', 'teks'?]. Bilangan bulat berarti rupiah.
 * Baris biasa adalah daftar isi sel; kunci '_' menandai baris kepala, sub, atau total.
 * Awalan judul kolom: '>' rata kanan, '^' rata tengah.
 */
class LaporanService
{
    /** Lima laporan keuangan menurut Permenkop UKM 2/2024 dan SAK Entitas Privat. */
    public const KEUANGAN = [
        'posisi-keuangan' => 'Laporan posisi keuangan', 'hasil-usaha' => 'Laporan perhitungan hasil usaha', 'arus-kas' => 'Laporan arus kas',
        'perubahan-ekuitas' => 'Laporan perubahan ekuitas', 'catatan' => 'Catatan atas laporan keuangan',
    ];

    /** Laporan pendukung: judul tombol dan jenis blok tanda tangannya. */
    public const PENDUKUNG = [
        'daftar-jurnal' => ['Daftar jurnal', 'laporan_pendukung'], 'buku-besar' => ['Buku besar', 'laporan_pendukung'], 'neraca-saldo' => ['Neraca saldo', 'laporan_pendukung'],
        'kartu-anggota' => ['Kartu anggota', 'kartu_anggota'], 'rekap' => ['Rekap simpanan dan pinjaman', 'laporan_pendukung'], 'umur-tunggakan' => ['Umur tunggakan', 'laporan_pendukung'],
        'anggota-masuk-keluar' => ['Anggota masuk/keluar', 'laporan_pendukung'], 'daftar-shu' => ['Daftar SHU', 'daftar_shu'], 'daftar-pencairan' => ['Daftar pencairan', 'daftar_pencairan'], 'bukti-kas' => ['Bukti kas', 'bukti_kas'],
    ];

    private array $akun;

    public function buat(string $jenis, array $f, ?Rentang $r = null): array
    {
        $r ??= Rentang::dari($f);
        $isi = match ($jenis) {
            'posisi-keuangan' => $this->posisi($r), 'hasil-usaha' => $this->hasil($r), 'arus-kas' => $this->arus($r), 'perubahan-ekuitas' => $this->ekuitas($r), 'catatan' => $this->catatan($r),
            'daftar-jurnal' => $this->daftarJurnal($r, (string) ($f['sumber'] ?? ''), trim((string) ($f['cari'] ?? ''))), 'buku-besar' => $this->bukuBesar($r, (string) ($f['akun'] ?? KodeAkun::KAS)), 'neraca-saldo' => $this->neracaSaldo($r),
            'kartu-anggota' => $this->kartu($r, (int) ($f['anggota_id'] ?? 0)), 'rekap' => $this->rekap($r), 'umur-tunggakan' => $this->umur($r), 'anggota-masuk-keluar' => $this->masukKeluar($r),
            'daftar-shu' => $this->shu($r, (int) ($f['tahun_shu'] ?? $f['tahun'] ?? app(ShuService::class)->tahunKerja()), (bool) ($f['saring_bayar'] ?? false)), 'daftar-pencairan' => $this->pencairan($r), 'bukti-kas' => $this->buktiKas($r),
            'tunggakan-simpanan' => $this->tunggakanSimpanan((int) ($f['jenis'] ?? 0), (string) ($f['sampai'] ?? '')),
            default => throw new Ditolak('Laporan tidak ditemukan.'),
        };

        return $isi + ['ttd' => self::PENDUKUNG[$jenis][1] ?? (isset(self::KEUANGAN[$jenis]) ? 'laporan_keuangan' : 'laporan_pendukung'), 'tanggal' => $r->sampai, 'jenis' => $jenis, 'nama' => "$jenis-{$r->kunci}"];
    }

    private function bagan(): array
    {
        return $this->akun ??= Akun::orderBy('kode')->get()->keyBy('kode')->all();
    }

    /** Mutasi setiap akun pada satu rentang: debit, kredit, dan saldo menurut sisi normalnya. */
    public function saldoAkun(?string $dari, string $sampai): Collection
    {
        $n = DB::table('jurnal_baris as b')->join('jurnal as j', 'j.id', '=', 'b.jurnal_id')->where('j.tanggal', '<=', $sampai)->when($dari, fn ($q) => $q->where('j.tanggal', '>=', $dari))
            ->groupBy('b.akun_kode')->selectRaw('b.akun_kode, SUM(b.debit) as d, SUM(b.kredit) as k')->get()->keyBy('akun_kode');

        return collect($this->bagan())->map(function ($a) use ($n) {
            $d = (int) ($n[$a->kode]->d ?? 0);
            $k = (int) ($n[$a->kode]->k ?? 0);
            // Akun pengurang tampil minus di dalam kelompoknya, sehingga jumlah kelompok tinggal dijumlahkan.
            $sisi = in_array($a->kelompok, ['aset', 'beban'], true) ? $d - $k : $k - $d;

            return (object) ['kode' => (string) $a->kode, 'nama' => $a->nama, 'kelompok' => $a->kelompok, 'pos' => $a->pos, 'normal' => $a->saldo_normal, 'debit' => $d, 'kredit' => $k, 'saldo' => $sisi];
        });
    }

    private function jumlah(Collection $s, string $kelompok): int
    {
        return (int) $s->where('kelompok', $kelompok)->sum('saldo');
    }

    public function angkaPosisi(string $sampai): array
    {
        $s = $this->saldoAkun(null, $sampai);
        $berjalan = $this->jumlah($s, 'pendapatan') - $this->jumlah($s, 'beban');

        return ['akun' => $s, 'berjalan' => $berjalan, 'aset' => $this->jumlah($s, 'aset'), 'kewajiban' => $this->jumlah($s, 'kewajiban'), 'ekuitas' => $this->jumlah($s, 'ekuitas') + $berjalan];
    }

    /** Pemeriksaan yang tampil di atas laporan posisi keuangan. */
    public function kesehatan(string $sampai): array
    {
        $p = $this->angkaPosisi($sampai);
        $kartu = $this->pinjamanPer($sampai)->get()->sum('sisa') + $this->talanganPer($sampai)->get()->sum('sisa');
        $buku = $p['akun'][KodeAkun::PIUTANG]->saldo + $p['akun'][KodeAkun::PIUTANG_TALANGAN]->saldo;

        return ['aset' => $p['aset'], 'pasiva' => $p['kewajiban'] + $p['ekuitas'], 'buku' => $buku, 'kartu' => (int) $kartu];
    }

    /** Baris satu golongan: pos laporan, lalu rincian akunnya. Akun bersaldo nol di kedua periode tidak ditampilkan. */
    private function golongan(string $g, Collection $kini, Collection $dulu, bool $denganKode, array $tambahan = []): array
    {
        $baris = [];
        [$jk, $jd] = [0, 0];
        foreach (config('coa.pos') as $pos => [$judul, $gol]) {
            if ($gol !== $g) {
                continue;
            }
            $isi = $kini->where('pos', $pos)->filter(fn ($a) => $a->saldo || $dulu[$a->kode]->saldo)->map(fn ($a) => [$a->kode, $a->nama, $a->saldo, $dulu[$a->kode]->saldo])->values()->all();
            $isi = [...$isi, ...($tambahan[$pos] ?? [])];
            if (! $isi) {
                continue;
            }
            $a = array_sum(array_column($isi, 2));
            $b = array_sum(array_column($isi, 3));
            $jk += $a;
            $jd += $b;
            $baris[] = $denganKode ? ['_' => 'pos', '', $judul, $a, $b] : ['_' => 'pos', $judul, $a, $b];
            foreach ($isi as [$kode, $nama, $x, $y]) {
                $baris[] = $denganKode ? [$kode, "   $nama", $x, $y] : ["   $kode $nama", $x, $y];
            }
        }

        return [$baris, $jk, $jd];
    }

    // --- Laporan keuangan ------------------------------------------------------------------

    private function posisi(Rentang $r): array
    {
        $k = $this->angkaPosisi($r->sampai);
        $d = $this->angkaPosisi($r->duluSampai);
        $baris = [];
        $total = [];
        $berjalan = $k['berjalan'] || $d['berjalan'] ? ['shu' => [['', 'SHU berjalan (pendapatan dikurangi beban)', $k['berjalan'], $d['berjalan']]]] : [];
        foreach (['aset' => 'Aset', 'kewajiban' => 'Liabilitas', 'ekuitas' => 'Ekuitas'] as $kel => $nama) {
            $baris[] = ['_' => 'kepala', '', mb_strtoupper($nama), '', ''];
            foreach (config('coa.golongan') as $g => [$judul, $milik]) {
                if ($milik !== $kel) {
                    continue;
                }
                [$isi, $x, $y] = $this->golongan($g, $k['akun'], $d['akun'], true, $kel === 'ekuitas' ? $berjalan : []);
                if (! $isi) {
                    continue;
                }
                if ($kel === 'ekuitas') {
                    $baris = [...$baris, ...$isi];
                } else {
                    $baris = [...$baris, ['_' => 'golongan', '', $judul, '', ''], ...$isi, ['_' => 'sub', '', 'Jumlah '.mb_strtolower($judul), $x, $y]];
                }
            }
            $baris[] = $total[$kel] = ['_' => 'total', '', 'TOTAL '.mb_strtoupper($nama), $k[$kel], $d[$kel]];
        }
        $baris[] = ['_' => 'total', '', 'TOTAL LIABILITAS DAN EKUITAS', $k['kewajiban'] + $k['ekuitas'], $d['kewajiban'] + $d['ekuitas']];

        return ['judul' => 'Laporan Posisi Keuangan', 'sub' => 'Per '.tgl($r->sampai, 'j F Y').' dan pembanding '.tgl($r->duluSampai, 'j F Y'), 'kolom' => ['Kode', 'Uraian pos', '>'.tgl($r->sampai), '>'.tgl($r->duluSampai)], 'bobot' => [0.7, 3.6, 1.5, 1.5], 'baris' => $baris];
    }

    private function hasil(Rentang $r): array
    {
        $k = $this->saldoAkun($r->dari, $r->sampai);
        $d = $this->saldoAkun($r->duluDari, $r->duluSampai);
        $baris = [];
        [$x, $y] = [0, 0];
        // Setiap langkah: golongan, arah, lalu judul jumlah berjalan sesudahnya.
        foreach ([['partisipasi', 1, null], ['beban_usaha', -1, 'SHU kotor (partisipasi neto)'], ['hasil_investasi', 1, null], ['beban_perkoperasian', -1, null], ['pendapatan_lain', 1, null], ['beban_lain', -1, 'SHU SEBELUM PAJAK'], ['pajak', -1, 'SHU SETELAH PAJAK']] as [$g, $arah, $judul]) {
            [$isi, $a, $b] = $this->golongan($g, $k, $d, false);
            $nama = config("coa.golongan.$g")[0];
            if ($isi || $g === 'partisipasi') {
                $baris = [...$baris, ['_' => 'golongan', $nama, '', ''], ...$isi, ['_' => 'sub', 'Jumlah '.mb_strtolower($nama), $a, $b]];
            }
            $x += $arah * $a;
            $y += $arah * $b;
            if ($judul) {
                $baris[] = ['_' => 'total', $judul, $x, $y];
            }
        }

        return ['judul' => 'Laporan Perhitungan Hasil Usaha', 'sub' => "Periode {$r->label} dan pembanding {$r->labelDulu}", 'kolom' => ['Uraian', ">{$r->label}", ">{$r->labelDulu}"], 'bobot' => [4, 1.5, 1.5], 'baris' => $baris];
    }

    /** Arus kas metode langsung. Pembatalan mengikuti sumber transaksi asalnya supaya saling meniadakan. */
    private function mutasiKas(string $dari, string $sampai): array
    {
        $kas = array_keys(array_filter($this->bagan(), fn ($a) => $a->pos === 'kas'));
        $tanda = fn (array $pos) => DB::table('jurnal_baris as y')->join('akun as c', 'c.kode', '=', 'y.akun_kode')->whereColumn('y.jurnal_id', 'j.id')->whereIn('c.pos', $pos)->selectRaw('1')->limit(1);
        $baris = DB::table('jurnal as j')->join('jurnal_baris as x', 'x.jurnal_id', '=', 'j.id')->leftJoin('jurnal as o', 'o.id', '=', 'j.membalik_id')->whereIn('x.akun_kode', $kas)->whereBetween('j.tanggal', [$dari, $sampai])
            ->groupBy('j.id', 'j.sumber', 'o.sumber')->havingRaw('SUM(x.debit) <> SUM(x.kredit)')->selectRaw('COALESCE(o.sumber, j.sumber) as sumber, SUM(x.debit) - SUM(x.kredit) as n')
            ->selectSub($tanda(['penempatan', 'investasi', 'aset_tetap', 'aset_takberwujud']), 'investasi')->selectSub($tanda(['utang_pinjaman', 'simpanan_pokok', 'simpanan_wajib', 'cadangan_umum', 'cadangan_risiko', 'ekuitas_lain']), 'danai')->get();
        $nama = [
            'angsuran' => 'Penerimaan angsuran pinjaman', 'pelunasan' => 'Penerimaan pelunasan dipercepat', 'bayar_talangan' => 'Penerimaan pembayaran talangan', 'pinjaman' => 'Pencairan pinjaman anggota', 'topup' => 'Pencairan bersih top up',
            'talangan' => 'Pencairan talangan anggota', 'kas_penerimaan' => 'Penerimaan lain', 'kas_pengeluaran' => 'Pembayaran beban operasional', 'kas_bunga_bank' => 'Penerimaan bunga bank', 'kas_pajak_bank' => 'Pembayaran pajak dan biaya bank',
            'simpanan' => 'Penerimaan setoran simpanan dan tabungan', 'pencairan' => 'Pencairan tabungan anggota', 'anggota_keluar' => 'Penyelesaian anggota keluar', 'ubah_jenis' => 'Pengembalian simpanan menjadi Penabung', 'bayar_shu' => 'Pembayaran SHU anggota', 'saldo_awal' => 'Saldo awal pembukaan',
        ];
        $hasil = ['operasi' => [], 'investasi' => [], 'pendanaan' => []];
        foreach ($baris as $b) {
            $bebas = in_array($b->sumber, ['umum', 'kas_penerimaan', 'kas_pengeluaran'], true);
            $kat = match (true) {
                in_array($b->sumber, ['simpanan', 'pencairan', 'anggota_keluar', 'ubah_jenis', 'bayar_shu', 'saldo_awal'], true), $bebas && $b->danai => 'pendanaan',
                $bebas && $b->investasi => 'investasi',
                default => 'operasi',
            };
            $label = $b->sumber === 'umum' ? ['operasi' => 'Jurnal umum, operasi lain', 'investasi' => 'Perolehan atau pelepasan aset dan investasi', 'pendanaan' => 'Pinjaman dan ekuitas lain'][$kat] : ($nama[$b->sumber] ?? Sumber::nama($b->sumber));
            $hasil[$kat][$label] = ($hasil[$kat][$label] ?? 0) + (int) $b->n;
        }

        return $hasil;
    }

    private function saldoKas(string $sampai): int
    {
        return (int) $this->saldoAkun(null, $sampai)->where('pos', 'kas')->sum('saldo');
    }

    private function sehari(string $t): string
    {
        return Carbon::parse($t)->subDay()->toDateString();
    }

    private function arus(Rentang $r): array
    {
        $k = $this->mutasiKas($r->dari, $r->sampai);
        $d = $this->mutasiKas($r->duluDari, $r->duluSampai);
        $baris = [];
        [$nk, $nd] = [0, 0];
        foreach (['operasi' => ['A', 'aktivitas operasi'], 'investasi' => ['B', 'aktivitas investasi'], 'pendanaan' => ['C', 'aktivitas pendanaan']] as $kat => [$huruf, $judul]) {
            $baris[] = ['_' => 'kepala', $huruf, 'Arus kas dari '.$judul, '', ''];
            $i = 0;
            foreach (array_unique([...array_keys($k[$kat]), ...array_keys($d[$kat])]) as $l) {
                $baris[] = [(string) ++$i, $l, $k[$kat][$l] ?? 0, $d[$kat][$l] ?? 0];
            }
            if (! $i) {
                $baris[] = ['', "Tidak ada $judul", 0, 0];
            }
            $nk += $x = array_sum($k[$kat]);
            $nd += $y = array_sum($d[$kat]);
            $baris[] = ['_' => 'sub', '', "Arus kas bersih dari $judul", $x, $y];
        }
        $ak = $this->saldoKas($this->sehari($r->dari));
        $ad = $this->saldoKas($this->sehari($r->duluDari));

        return ['judul' => 'Laporan Arus Kas', 'sub' => "Metode langsung, periode {$r->label} dan pembanding {$r->labelDulu}", 'kolom' => ['^No', 'Aktivitas arus kas', ">{$r->label}", ">{$r->labelDulu}"], 'bobot' => [0.5, 3.6, 1.5, 1.5], 'baris' => [...$baris,
            ['_' => 'sub', '', 'Kenaikan (penurunan) bersih kas dan setara kas', $nk, $nd], ['', 'Kas dan setara kas awal periode', $ak, $ad], ['_' => 'total', '', 'KAS DAN SETARA KAS AKHIR PERIODE', $ak + $nk, $ad + $nd]]];
    }

    private function ekuitas(Rentang $r): array
    {
        $awal = $this->angkaPosisi($this->sehari($r->dari));
        $m = $this->saldoAkun($r->dari, $r->sampai);
        $hasil = $this->jumlah($m, 'pendapatan') - $this->jumlah($m, 'beban');
        $baris = [];
        foreach ($m->where('kelompok', 'ekuitas') as $kode => $x) {
            $a = $awal['akun'][$kode]->saldo;
            if ($a || $x->debit || $x->kredit) {
                $baris[] = ["{$x->kode} {$x->nama}", $a, $x->kredit, $x->debit, $a + $x->kredit - $x->debit];
            }
        }
        if ($awal['berjalan'] || $hasil) {
            $baris[] = ['SHU berjalan (pendapatan dikurangi beban)', $awal['berjalan'], max(0, $hasil), max(0, -$hasil), $awal['berjalan'] + $hasil];
        }
        $jumlah = array_map(fn ($i) => (int) array_sum(array_column($baris, $i)), [1, 2, 3, 4]);

        return ['judul' => 'Laporan Perubahan Ekuitas', 'sub' => "Periode {$r->label}", 'kolom' => ['Pos ekuitas', '>Saldo awal', '>Penambahan', '>Pengurangan', '>Saldo akhir'], 'bobot' => [2.8, 1.3, 1.3, 1.3, 1.3], 'baris' => [...$baris, ['_' => 'total', 'TOTAL EKUITAS', ...$jumlah]]];
    }

    public function catatanTersimpan(Rentang $r): ?CatatanLaporan
    {
        return CatatanLaporan::with('user')->find($r->kunci);
    }

    private function catatan(Rentang $r): array
    {
        $c = $this->catatanTersimpan($r);

        return ['judul' => 'Catatan Atas Laporan Keuangan', 'sub' => "Periode {$r->label}", 'kolom' => [], 'bobot' => [], 'baris' => [], 'teks' => $c?->isi ?? $this->templatCatatan($r), 'judul_catatan' => $c?->judul ?? "Catatan Atas Laporan Keuangan {$r->label}", 'tersimpan' => $c];
    }

    /** Templat CALK dengan angka periode berjalan; isinya bisa diubah lalu disimpan per periode. */
    private function templatCatatan(Rentang $r): string
    {
        $a = app(Aturan::class);
        $x = $a->grup('aturan');
        $s = $a->persenShu((int) substr($r->sampai, 0, 4));
        $nama = trim(collect($a->grup('kop')['baris'])->take(2)->pluck(0)->join(' '));
        $p = $this->angkaPosisi($r->sampai);
        $h = $this->saldoAkun($r->dari, $r->sampai);
        $isi = fn (Collection $c) => $c->filter(fn ($b) => $b->saldo)->map(fn ($b) => "- {$b->nama}: ".rp($b->saldo))->join("\n") ?: '- Tidak ada saldo.';
        $pos = fn (string ...$k) => $isi($p['akun']->whereIn('pos', $k));
        $orang = fn (string $j) => Anggota::where('status', '<>', 'Calon')->where('jenis', $j)->where('tanggal_masuk', '<=', $r->sampai)->where(fn ($q) => $q->whereNull('tanggal_keluar')->orWhere('tanggal_keluar', '>', $r->sampai))->count();
        $susut = $p['akun'][KodeAkun::PIUTANG]->saldo + $p['akun'][KodeAkun::PIUTANG_TALANGAN]->saldo;
        $d = $this->jumlah($h, 'pendapatan');
        $b = $this->jumlah($h, 'beban');

        return implode("\n", [
            '1. INFORMASI UMUM', "$nama adalah koperasi yang menjalankan usaha simpan pinjam bagi anggotanya. Pada akhir periode terdapat {$orang('Aktif')} anggota Aktif dan {$orang('Penabung')} anggota Penabung.", '',
            '2. DASAR PENYUSUNAN DAN PERNYATAAN KEPATUHAN', 'Laporan keuangan disusun sesuai Standar Akuntansi Keuangan Indonesia untuk Entitas Privat (SAK EP) yang berlaku sejak 1 Januari 2025, dan Peraturan Menteri Koperasi dan UKM Nomor 2 Tahun 2024 tentang Kebijakan Akuntansi Koperasi. Laporan disajikan dalam rupiah penuh dengan dasar akrual, kecuali laporan arus kas yang memakai metode langsung.', '',
            '3. KEBIJAKAN AKUNTANSI PENTING',
            'a. Kas dan setara kas dicatat sebesar nilai nominal setelah dicocokkan dengan kas fisik dan rekening koran.',
            "b. Pinjaman kepada anggota dicatat sebesar sisa pokok. Jasa pinjaman {$x['jasa_pinjaman']}% per bulan dihitung tetap dari pokok awal dan jasa talangan {$x['jasa_talangan']}% per {$x['talangan_hari']} hari. Jasa diakui saat angsuran diterima; jasa yang sudah menjadi hak tetapi belum diterima pada akhir tahun diakui lewat jurnal penyesuaian.",
            'c. Penyisihan pinjaman tidak tertagih dibentuk berdasarkan penelaahan umur tunggakan setiap akhir tahun buku.',
            'd. Aset tetap dicatat sebesar harga perolehan dikurangi akumulasi penyusutan dan disusutkan sepanjang umur manfaatnya.',
            'e. Simpanan pokok dan simpanan wajib disajikan sebagai ekuitas. Tabungan hari raya dan tabungan pendidikan disajikan sebagai liabilitas karena dapat ditarik anggota.',
            "f. Sisa hasil usaha dibagi setelah disahkan RAT: anggota {$s['anggota']}%, jasa pengurus {$s['pengurus']}%, souvenir {$s['souvenir']}%, dan dana cadangan {$s['cadangan']}%. Bagian anggota dibagi {$s['modal']}% menurut simpanan pokok dan wajib serta {$s['jasa']}% menurut jasa pinjaman.",
            'g. Beban dan imbalan kerja diakui pada periode terjadinya.', '',
            '4. PENJELASAN POS PENTING', 'Kas dan setara kas', $pos('kas', 'penempatan'), 'Pinjaman yang diberikan kepada anggota', $pos('pinjaman_anggota'), '- Jumlah pinjaman sebelum penyisihan: '.rp($susut), 'Simpanan anggota pada liabilitas', $pos('simpanan_anggota'),
            'Dana bagian SHU dan liabilitas lain', $isi($p['akun']->where('kelompok', 'kewajiban')->where('pos', '<>', 'simpanan_anggota')), 'Ekuitas', $isi($p['akun']->where('kelompok', 'ekuitas')), '- SHU berjalan: '.rp($p['berjalan']), '',
            '5. HASIL USAHA PERIODE BERJALAN', 'Pendapatan', $isi($h->where('kelompok', 'pendapatan')), 'Beban', $isi($h->where('kelompok', 'beban')), '- Sisa hasil usaha periode ini: '.rp($d - $b), '',
            '6. PIHAK BERELASI', 'Pinjaman dan simpanan pengurus serta pengawas memakai ketentuan yang sama dengan anggota lain.', '',
            '7. KOMITMEN, KONTINJENSI, DAN PERISTIWA SETELAH PERIODE PELAPORAN', 'Tidak ada hal penting yang perlu diungkapkan. Ubah bagian ini bila ada.',
        ]);
    }

    // --- Laporan pendukung -------------------------------------------------------------------

    private function kosong(array $kolom, string $teks, int $di = 1): array
    {
        $b = array_fill(0, count($kolom), '-');
        $b[$di] = $teks;

        return [$b];
    }

    private function daftarJurnal(Rentang $r, string $sumber, string $cari): array
    {
        $q = Jurnal::with('baris.akun')->whereBetween('tanggal', [$r->dari, $r->sampai])->when($sumber !== '', fn ($q) => $q->where('sumber', $sumber))
            ->when($cari !== '', fn ($q) => $q->where(fn ($q) => $q->where('nomor', 'like', "%$cari%")->orWhere('keterangan', 'like', "%$cari%")->orWhereHas('baris', fn ($q) => $q->where('akun_kode', 'like', "$cari%")->orWhereHas('akun', fn ($q) => $q->where('nama', 'like', "%$cari%")))));
        $baris = $id = [];
        $total = 0;
        foreach ($q->orderBy('tanggal')->orderBy('id')->lazy(500) as $j) {
            $baris[] = [tgl($j->tanggal), $j->nomor, Sumber::nama($j->sumber), $j->keterangan, $j->baris->map(fn ($b) => ($b->debit ? 'D ' : 'K ')."{$b->akun_kode} {$b->akun->nama} ".rp($b->debit ?: $b->kredit))->join("\n"), $j->total, $j->total];
            $id[] = $j->id;
            $total += $j->total;
        }
        $kolom = ['Tanggal', 'No. jurnal', 'Sumber', 'Keterangan', 'Rincian akun (D/K)', '>Debit', '>Kredit'];

        return ['judul' => 'Daftar Jurnal Transaksi', 'sub' => "Periode {$r->label}, ".($sumber !== '' ? Sumber::nama($sumber) : 'semua sumber transaksi'), 'kolom' => $kolom, 'bobot' => [1.1, 1.4, 1.3, 2, 2.9, 1.2, 1.2], 'lebar' => true, 'jurnal' => $id,
            'baris' => [...($baris ?: $this->kosong($kolom, 'Belum ada jurnal pada periode ini', 3)), ['_' => 'total', '', '', '', '', 'TOTAL DAFTAR JURNAL', $total, $total]]];
    }

    private function bukuBesar(Rentang $r, string $kode): array
    {
        $akun = $this->bagan()[$kode] ?? throw new Ditolak('Akun tidak ditemukan.');
        $arah = $akun->saldo_normal === 'debit' ? 1 : -1;
        $q = fn () => DB::table('jurnal_baris as b')->join('jurnal as j', 'j.id', '=', 'b.jurnal_id')->where('b.akun_kode', $kode);
        $saldo = $arah * (int) $q()->where('j.tanggal', '<', $r->dari)->sum(DB::raw('b.debit - b.kredit'));
        $baris = [['_' => 'sub', '', '', 'Saldo awal sebelum '.tgl($r->dari), '', '', $saldo]];
        [$d, $k] = [0, 0];
        foreach ($q()->whereBetween('j.tanggal', [$r->dari, $r->sampai])->orderBy('j.tanggal')->orderBy('j.id')->orderBy('b.id')->get(['j.tanggal', 'j.nomor', 'j.keterangan', 'b.debit', 'b.kredit']) as $b) {
            $saldo += $arah * ($b->debit - $b->kredit);
            $d += $b->debit;
            $k += $b->kredit;
            $baris[] = [tgl($b->tanggal), $b->nomor, $b->keterangan, (int) $b->debit, (int) $b->kredit, $saldo];
        }

        return ['judul' => "Buku Besar $kode {$akun->nama}", 'sub' => "Periode {$r->label}", 'kolom' => ['Tanggal', 'No. jurnal', 'Keterangan', '>Debit', '>Kredit', '>Saldo'], 'bobot' => [1.2, 1.5, 2.8, 1.3, 1.3, 1.4], 'baris' => [...$baris, ['_' => 'total', '', '', 'TOTAL MUTASI DAN SALDO AKHIR', $d, $k, $saldo]]];
    }

    private function neracaSaldo(Rentang $r): array
    {
        $m = $this->saldoAkun($r->dari, $r->sampai);
        $baris = $this->saldoAkun(null, $r->sampai)->filter(fn ($a) => $a->debit || $a->kredit)->map(fn ($a) => [$a->kode, $a->nama, $m[$a->kode]->debit, $m[$a->kode]->kredit, max(0, $a->debit - $a->kredit), max(0, $a->kredit - $a->debit)])->values()->all();

        return ['judul' => 'Neraca Saldo', 'sub' => "Periode {$r->label}", 'kolom' => ['Kode', 'Nama akun', '>Mutasi debit', '>Mutasi kredit', '>Saldo debit', '>Saldo kredit'], 'bobot' => [0.8, 2.6, 1.4, 1.4, 1.4, 1.4],
            'baris' => [...$baris, ['_' => 'total', '', 'TOTAL', ...array_map(fn ($i) => (int) array_sum(array_column($baris, $i)), [2, 3, 4, 5])]]];
    }

    private function kartu(Rentang $r, int $id): array
    {
        $a = Anggota::with('unit')->find($id) ?? throw new Ditolak('Pilih anggota untuk melihat kartunya.');
        $saldo = (int) TransaksiSimpanan::where('anggota_id', $id)->where('tanggal', '<', $r->dari)->sum(DB::raw("IF(arah = 'masuk', nominal, -nominal)"));
        $baris = [['_' => 'sub', '', '', 'Saldo awal sebelum '.tgl($r->dari), '', '', $saldo]];
        [$m, $k] = [0, 0];
        $daftar = TransaksiSimpanan::with('jenis')->where('anggota_id', $id)->whereBetween('tanggal', [$r->dari, $r->sampai])->orderBy('tanggal')->orderBy('id')->get();
        foreach ($daftar as $t) {
            [$x, $y] = $t->arah === 'masuk' ? [$t->nominal, 0] : [0, $t->nominal];
            $m += $x;
            $k += $y;
            $saldo += $x - $y;
            $baris[] = [tgl($t->tanggal), $t->jenis->nama, $t->keterangan ?: ($x ? 'Setoran' : 'Penarikan'), $x, $y, $saldo];
        }
        if ($daftar->isEmpty()) {
            $baris[] = ['-', '-', 'Tidak ada mutasi simpanan pada periode ini', 0, 0, $saldo];
        }

        return ['judul' => "Kartu Anggota {$a->nomor} {$a->nama}", 'sub' => "Periode {$r->label}. Jenis {$a->jenis}, unit kerja ".($a->unit->nama ?? '-').", status {$a->status}", 'kolom' => ['Tanggal', 'Jenis', 'Keterangan', '>Setoran', '>Penarikan', '>Saldo'], 'bobot' => [1.2, 1.6, 2.4, 1.3, 1.3, 1.3],
            'baris' => [...$baris, ['_' => 'total', '', '', 'TOTAL MUTASI DAN SALDO AKHIR PERIODE', $m, $k, $saldo]]];
    }

    /**
     * Sisa pokok setiap pinjaman atau talangan pada tanggal tertentu: sisa hari ini ditambah pokok yang dibayar sesudahnya.
     * Tanggal jurnal pencairan dan pembaliknya yang dipakai, sehingga jumlahnya selalu sama dengan buku besar tanggal itu.
     */
    private function sisaPer(string $t, string $tabel, string $sisa, string $penuh): Builder
    {
        $b = DB::table("pembayaran_$tabel")->where('tanggal', '>', $t)->groupBy("{$tabel}_id")->selectRaw("{$tabel}_id as id, SUM(pokok) as n");

        return DB::table("$tabel as p")->join('jurnal as jc', 'jc.id', '=', 'p.jurnal_cair_id')->leftJoin('jurnal as jb', 'jb.membalik_id', '=', 'jc.id')->leftJoinSub($b, 'b', 'b.id', '=', 'p.id')
            ->where('jc.tanggal', '<=', $t)->where(fn ($q) => $q->whereNull('jb.id')->orWhere('jb.tanggal', '>', $t))
            ->whereRaw("IF(p.status = 'Dibatalkan', $penuh, $sisa) + COALESCE(b.n, 0) <> 0")->selectRaw("p.id, p.nomor, p.anggota_id, IF(p.status = 'Dibatalkan', $penuh, $sisa) + COALESCE(b.n, 0) as sisa");
    }

    private function pinjamanPer(string $t): Builder
    {
        return $this->sisaPer($t, 'pinjaman', 'p.sisa_pokok', 'p.pokok');
    }

    private function talanganPer(string $t): Builder
    {
        return $this->sisaPer($t, 'talangan', 'p.nominal - p.pokok_dibayar', 'p.nominal');
    }

    private function perAnggota(Builder $q): Collection
    {
        return $q->get()->groupBy('anggota_id')->map(fn ($x) => (int) $x->sum('sisa'));
    }

    private function rekap(Rentang $r): array
    {
        $jenis = JenisSimpanan::orderBy('id')->get();
        $utama = $jenis->take(4);
        $n = DB::table('transaksi_simpanan')->where('tanggal', '<=', $r->sampai)->groupBy('anggota_id', 'jenis_simpanan_id')->selectRaw("anggota_id, jenis_simpanan_id, SUM(IF(arah = 'masuk', nominal, -nominal)) as n")->get()->groupBy('anggota_id');
        $pinjam = $this->perAnggota($this->pinjamanPer($r->sampai));
        $talang = $this->perAnggota($this->talanganPer($r->sampai));
        $no = 0;
        $baris = [];
        foreach (Anggota::whereIn('status', ['Aktif', 'Keluar'])->where('tanggal_masuk', '<=', $r->sampai)->orderBy('nomor')->get() as $a) {
            $s = ($n[$a->id] ?? collect())->pluck('n', 'jenis_simpanan_id')->map(fn ($v) => (int) $v);
            $v = $utama->map(fn ($j) => $s[$j->id] ?? 0)->all();
            $v = [...$v, $s->sum() - array_sum($v), $pinjam[$a->id] ?? 0, $talang[$a->id] ?? 0];
            if ($a->status === 'Aktif' || array_filter($v)) {
                $baris[] = [(string) ++$no, $a->nomor, $a->nama, ...$v];
            }
        }
        $kolom = ['^No', 'No. Ang', 'Nama anggota', ...$utama->map(fn ($j) => ">{$j->nama}")->all(), '>Tab. lain', '>Sisa pinjaman', '>Sisa talangan'];

        return ['judul' => 'Rekap Simpanan dan Pinjaman Anggota', 'sub' => 'Posisi per '.tgl($r->sampai, 'j F Y'), 'kolom' => $kolom, 'bobot' => [0.5, 1.3, 1.9, ...array_fill(0, count($kolom) - 3, 1.1)], 'lebar' => true,
            'baris' => [...$baris, ['_' => 'total', '', '', 'TOTAL REKAP', ...array_map(fn ($i) => (int) array_sum(array_column($baris, $i)), range(3, count($kolom) - 1))]]];
    }

    private function umur(Rentang $r): array
    {
        $acuan = Carbon::parse($r->sampai);
        $daftar = [];
        $nama = Anggota::pluck('nama', 'id');
        // Angsuran yang baru dibayar sesudah tanggal acuan masih dihitung terbuka pada tanggal itu.
        $tempo = DB::table('jadwal_angsuran as j')->leftJoin('pembayaran_pinjaman as b', 'b.id', '=', 'j.pembayaran_id')->where(fn ($q) => $q->where('j.status', 'belum')->orWhere('b.tanggal', '>', $r->sampai))
            ->groupBy('j.pinjaman_id')->selectRaw('j.pinjaman_id, MIN(j.jatuh_tempo) as t')->pluck('t', 'pinjaman_id');
        foreach ($this->pinjamanPer($r->sampai)->get() as $p) {
            $daftar[] = [$p->nomor, $nama[$p->anggota_id], 'Pinjaman', $tempo[$p->id] ?? $r->sampai, (int) $p->sisa];
        }
        foreach ($this->talanganPer($r->sampai)->addSelect('p.jatuh_tempo')->get() as $t) {
            $daftar[] = [$t->nomor, $nama[$t->anggota_id], 'Talangan', $t->jatuh_tempo, (int) $t->sisa];
        }
        $baris = $kelompok = [];
        foreach ($daftar as [$nomor, $nama, $jenis, $tempo, $sisa]) {
            $h = max(0, (int) Carbon::parse($tempo)->diffInDays($acuan, false));
            $u = $h === 0 ? 'Lancar' : ($h <= 30 ? '1-30' : ($h <= 60 ? '31-60' : ($h <= 90 ? '61-90' : '> 90')));
            $kelompok[$u] = ($kelompok[$u] ?? 0) + $sisa;
            $baris[] = [$nomor, $nama, $jenis, tgl($tempo), "$h hari", $u, $sisa, $h];
        }
        usort($baris, fn ($a, $b) => $b[7] <=> $a[7] ?: strcmp($a[1], $b[1]));
        $baris = array_map(fn ($b) => array_slice($b, 0, 7), $baris);
        $kolom = ['Nomor', 'Nama anggota', '^Jenis', 'Jatuh tempo', '>Lewat', '^Kelompok umur', '>Sisa pokok'];
        foreach (['Lancar', '1-30', '31-60', '61-90', '> 90'] as $u) {
            if ($kelompok[$u] ?? 0) {
                $baris[] = ['_' => 'sub', '', '', '', '', '', $u, $kelompok[$u]];
            }
        }

        return ['judul' => 'Laporan Umur Tunggakan Pinjaman', 'sub' => 'Per tanggal acuan '.tgl($r->sampai, 'j F Y'), 'kolom' => $kolom, 'bobot' => [1.75, 1.9, 1, 1.25, 0.9, 1.25, 1.4], 'baris' => [...($baris ?: $this->kosong($kolom, 'Tidak ada pinjaman berjalan')), ['_' => 'total', '', '', '', '', '', 'TOTAL PIUTANG', array_sum($kelompok)]]];
    }

    private function masukKeluar(Rentang $r): array
    {
        $kolom = ['No. anggota', 'Nama', '^Jenis', 'Tanggal', 'Status / hak bersih'];
        $masuk = Anggota::where('status', '<>', 'Calon')->whereBetween('tanggal_masuk', [$r->dari, $r->sampai])->orderBy('tanggal_masuk')->get()->map(fn ($a) => [$a->nomor, $a->nama, $a->jenis, tgl($a->tanggal_masuk), $a->status])->all();
        $keluar = AnggotaKeluar::with('anggota')->whereNotIn('status', ['Ditolak', 'Dibatalkan'])->whereBetween('tanggal_keluar', [$r->dari, $r->sampai])->orderBy('tanggal_keluar')->get()->map(fn ($k) => [$k->anggota->nomor, $k->anggota->nama, $k->anggota->jenis, tgl($k->tanggal_keluar), "{$k->status} (".rp($k->bersih).')'])->all();

        return ['judul' => 'Laporan Anggota Masuk dan Keluar', 'sub' => "Periode {$r->label}", 'kolom' => $kolom, 'bobot' => [1.3, 2.3, 1, 1.4, 1.9], 'baris' => [
            ['_' => 'kepala', '', 'ANGGOTA MASUK', '', '', ''], ...($masuk ?: $this->kosong($kolom, 'Tidak ada anggota masuk periode ini')), ['_' => 'kepala', '', 'ANGGOTA KELUAR', '', '', ''], ...($keluar ?: $this->kosong($kolom, 'Tidak ada anggota keluar periode ini'))]];
    }

    private function shu(Rentang $r, int $tahun, bool $saring): array
    {
        $kolom = ['^No', 'No. anggota', 'Nama anggota', '>Modal', '>Jasa', '>SHU bulat', '^Status'];
        $no = 0;
        $baris = ShuRincian::with('anggota')->where('tahun', $tahun)->when($saring, fn ($q) => $q->whereBetween('tanggal_bayar', [$r->dari, $r->sampai]))->get()->sortBy('anggota.nama')
            ->map(function ($x) use (&$no) {
                return [(string) ++$no, $x->anggota->nomor, $x->anggota->nama, $x->modal, $x->jasa, $x->nominal, $x->tanggal_bayar ? 'Dibayar ('.tgl($x->tanggal_bayar).')' : 'Belum dibayar'];
            })->values()->all();

        return ['judul' => "Daftar Pembagian SHU Tahun $tahun", 'sub' => $saring ? "Rincian SHU anggota Aktif, tanggal bayar {$r->label}" : 'Rincian SHU anggota Aktif berdasarkan modal dan jasa', 'kolom' => $kolom, 'bobot' => [0.6, 1.3, 2.1, 1.3, 1.3, 1.3, 1.4],
            'baris' => [...($baris ?: $this->kosong($kolom, $saring ? "Tidak ada pembayaran SHU tahun $tahun pada periode ini" : "Belum ada rincian SHU tahun $tahun", 2)), ['_' => 'total', '', '', 'TOTAL SHU ANGGOTA', ...array_map(fn ($i) => (int) array_sum(array_column($baris, $i)), [3, 4, 5]), '']]];
    }

    private function pencairan(Rentang $r): array
    {
        $kolom = ['Tanggal', 'Jenis tabungan', '^Jumlah', '>Total nominal', '^Status', 'Diajukan oleh'];
        $baris = Pencairan::with('jenis', 'pembuat')->withCount('item')->whereBetween('tanggal', [$r->dari, $r->sampai])->orderBy('tanggal')->orderBy('id')->get()->map(fn ($p) => [tgl($p->tanggal), $p->jenis->nama, "{$p->item_count} anggota", $p->total, $p->status, $p->pembuat->name])->all();

        return ['judul' => 'Daftar Pencairan Tabungan', 'sub' => "Periode {$r->label}", 'kolom' => $kolom, 'bobot' => [1.3, 1.8, 1.1, 1.4, 1.1, 1.5], 'baris' => [...($baris ?: $this->kosong($kolom, 'Belum ada pengajuan pencairan pada periode ini')), ['_' => 'total', '', '', 'TOTAL PENCAIRAN', (int) array_sum(array_column($baris, 3)), '', '']]];
    }

    private function buktiKas(Rentang $r): array
    {
        $kolom = ['Tanggal', 'Jenis', 'Kategori', 'Keterangan', '>Nominal', '^Status'];
        $baris = TransaksiKas::with('debit', 'kredit')->whereBetween('tanggal', [$r->dari, $r->sampai])->orderBy('tanggal')->orderBy('id')->get()
            ->map(fn ($k) => [tgl($k->tanggal), KasService::TIPE[$k->tipe], in_array($k->tipe, ['penerimaan', 'bunga_bank'], true) ? $k->kredit->nama : $k->debit->nama, $k->keterangan, $k->nominal, $k->status])->all();

        return ['judul' => 'Daftar Bukti Kas dan Bank', 'sub' => "Periode {$r->label}", 'kolom' => $kolom, 'bobot' => [1.2, 1.2, 1.5, 2.5, 1.3, 1], 'baris' => [...($baris ?: $this->kosong($kolom, 'Belum ada transaksi kas atau bank pada periode ini', 3)), ['_' => 'total', '', '', '', 'TOTAL NILAI TRANSAKSI', (int) array_sum(array_column($baris, 4)), '']]];
    }

    private function tunggakanSimpanan(int $id, string $sampai): array
    {
        $sampai = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $sampai) ? $sampai : substr(hari_ini(), 0, 7);
        $s = app(TunggakanService::class);
        $j = $s->aturan()->firstWhere('id', $id) ?? $s->aturan()->first() ?? throw new Ditolak('Tidak ada simpanan bulanan.');
        $no = 0;
        $kolom = ['^No', 'No. anggota', 'Nama anggota', '^Wajib', '^Dibayar', '^Tunggakan', '>Total tunggakan'];
        $baris = $s->hitung($j, $sampai)->filter(fn ($x) => $x['total'] > 0)->map(function ($x) use (&$no) {
            return [(string) ++$no, $x['anggota']->nomor, $x['anggota']->nama, count($x['wajib']).' bulan', count($x['bayar']).' bulan', count($x['tunggak']).' bulan', $x['total']];
        })->values()->all();

        return ['judul' => "Tunggakan {$j->nama}", 'sub' => 'Sampai '.tgl("$sampai-01", 'F Y'), 'kolom' => $kolom, 'bobot' => [0.5, 1.3, 2.4, 1, 1, 1, 1.4], 'baris' => [...($baris ?: $this->kosong($kolom, 'Tidak ada tunggakan', 2)), ['_' => 'total', '', '', 'TOTAL TUNGGAKAN', '', '', '', (int) array_sum(array_column($baris, 6))]]];
    }
}
