<?php

namespace App\Services;

use App\Http\Controllers\AnggotaController;
use App\Models\Akun;
use App\Models\Anggota;
use App\Models\JenisSimpanan;
use App\Models\Jurnal;
use App\Models\Pinjaman;
use App\Models\SaldoAwal;
use App\Models\Talangan;
use App\Models\TransaksiSimpanan;
use App\Models\UnitKerja;
use App\Support\Ditolak;
use App\Support\Hitung;
use App\Support\KodeAkun;
use DateTimeInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use OpenSpout\Reader\XLSX\Reader;
use Throwable;

/** Saldo awal dari Excel: lembar Anggota, Pinjaman, Talangan, dan Saldo Akun. Semua masuk, atau tidak sama sekali. */
class ImporService
{
    public function __construct(private Buku $buku, private Aturan $aturan, private SimpananService $simpanan, private PinjamanService $pinjaman) {}

    /** Nama kolom sama dengan templat lama, jadi file yang sudah diisi tetap bisa dipakai. */
    private static function kolom(JenisSimpanan $j): string
    {
        return ($j->kategori === 'ekuitas' ? 'simpanan_' : 'tabungan_').$j->kode;
    }

    private function jenis(): Collection
    {
        return JenisSimpanan::where('aktif', true)->orderBy('id')->get();
    }

    public function templat(): array
    {
        $jenis = $this->jenis();
        $kini = hari_ini();

        return [
            'Anggota' => [['nama', 'nomor_anggota', 'jenis', 'unit_kerja', 'tanggal_masuk', ...$jenis->map(self::kolom(...))], ['Contoh Anggota Aktif', '', 'Aktif', 'Markas PMI', $kini, ...$jenis->map(fn () => 0)]],
            'Pinjaman' => [['nama', 'nomor_anggota', 'pokok_awal', 'tenor', 'tanggal_cair', 'angsuran_dibayar', 'sisa_pokok'], ['Contoh Anggota Aktif', '', 0, 12, $kini, 0, 0]],
            'Talangan' => [['nama', 'nomor_anggota', 'nominal', 'tanggal_cair', 'sisa_pokok', 'keperluan'], ['Contoh Anggota Aktif', '', 0, $kini, 0, '']],
            'Saldo Akun' => [['kode_akun', 'nama_akun', 'debit', 'kredit'], ...Akun::where('aktif', true)->orderBy('kode')->get()->map(fn ($a) => [$a->kode, $a->nama, 0, 0])->all()],
            'Petunjuk' => [
                ['Panduan impor saldo awal'], ['Hapus baris "Contoh Anggota Aktif" di lembar Anggota, Pinjaman, dan Talangan sebelum mengunggah.'],
                ['1. Lembar Anggota: kolom wajib hanya nama. nomor_anggota boleh dikosongkan dan akan dibuat otomatis (KOP-TAHUN-0001).'],
                ...$jenis->map(fn ($j) => ['    '.self::kolom($j)." adalah saldo {$j->nama}, akun {$j->akun_kode}."])->all(),
                ['2. Lembar Pinjaman: isi nama yang sama persis dengan lembar Anggota. Bila ada nama yang sama, isi juga nomor_anggota.'],
                ['3. Lembar Talangan boleh dikosongkan bila tidak ada talangan berjalan.'],
                ['4. Lembar Saldo Akun: jumlah debit harus sama dengan kredit. Akun '.KodeAkun::PIUTANG.' sama dengan jumlah sisa pinjaman, akun '.KodeAkun::PIUTANG_TALANGAN.' sama dengan jumlah sisa talangan, dan akun simpanan sama dengan jumlah per anggota.'],
            ],
        ];
    }

    /** @return array<string,array<int,array<string,mixed>>> */
    public function baca(string $file): array
    {
        $hasil = [];
        try {
            $r = new Reader;
            $r->open($file);
            foreach ($r->getSheetIterator() as $lembar) {
                $judul = null;
                $baris = [];
                foreach ($lembar->getRowIterator() as $n => $row) {
                    $sel = array_map(fn ($v) => $v instanceof DateTimeInterface ? $v->format('Y-m-d') : $v, $row->toArray());
                    if (! array_filter($sel, fn ($v) => $v !== '' && $v !== null)) {
                        continue;
                    }
                    if ($judul === null) {
                        $judul = array_map(fn ($v) => str_replace(' ', '_', mb_strtolower(trim((string) $v))), $sel);
                        continue;
                    }
                    $isi = ['_baris' => $n];
                    foreach ($judul as $i => $k) {
                        $isi[$k] = $sel[$i] ?? null;
                    }
                    if (($isi['nama'] ?? '') !== 'Contoh Anggota Aktif') {
                        $baris[] = $isi;
                    }
                }
                $hasil[mb_strtolower(trim($lembar->getName()))] = $baris;
            }
            $r->close();
        } catch (Throwable) {
            throw new Ditolak('File tidak bisa dibaca. Pakai file .xlsx dari templat.');
        }
        foreach (['anggota', 'pinjaman', 'saldo akun'] as $l) {
            Ditolak::bila(! array_key_exists($l, $hasil), 'Lembar "'.ucwords($l).'" tidak ditemukan. Pakai templat yang disediakan.');
        }

        return $hasil + ['talangan' => []];
    }

    private function tgl(mixed $v): ?string
    {
        $v = trim((string) $v);
        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'j/n/Y'] as $f) {
            $d = date_create_immutable_from_format("!$f", $v);
            if ($d && $d->format($f) === $v) {
                return $d->format('Y-m-d');
            }
        }

        return null;
    }

    private function uang(mixed $v): int
    {
        return is_int($v) || is_float($v) ? (int) round($v) : (str_starts_with(trim((string) $v), '-') ? -1 : 1) * angka($v);
    }

    private static function kunci(string $nama): string
    {
        return mb_strtolower(preg_replace('/\s+/', ' ', trim($nama)));
    }

    /** Memeriksa isi file dan mengembalikan semua kesalahan sekaligus agar bisa diperbaiki satu kali jalan. */
    public function periksa(array $data, string $tanggal): array
    {
        $galat = [];
        $jenis = $this->jenis();
        $anggota = $pinjaman = $talangan = $saldo = $perNomor = $perNama = [];
        $jumlah = array_fill_keys($jenis->pluck('akun_kode')->all(), 0);

        foreach ($data['anggota'] as $i => $r) {
            $b = "Lembar Anggota baris {$r['_baris']}";
            $nomor = trim((string) ($r['nomor_anggota'] ?? ''));
            $nama = trim((string) ($r['nama'] ?? ''));
            $j = ucfirst(mb_strtolower(trim((string) ($r['jenis'] ?? '')))) ?: 'Aktif';
            $masuk = trim((string) ($r['tanggal_masuk'] ?? '')) === '' ? $tanggal : $this->tgl($r['tanggal_masuk']);
            if ($nomor !== '') {
                if (! preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{1,31}$/', $nomor)) {
                    $galat[] = "$b: nomor anggota tidak valid.";
                }
                if (isset($perNomor[mb_strtolower($nomor)])) {
                    $galat[] = "$b: nomor $nomor dipakai dua kali.";
                }
                $perNomor[mb_strtolower($nomor)] = $i;
            }
            if (mb_strlen($nama) < 2) {
                $galat[] = "$b: nama kosong.";
            }
            $perNama[self::kunci($nama)][] = $i;
            if (! in_array($j, ['Aktif', 'Penabung'], true)) {
                $galat[] = "$b: jenis harus Aktif atau Penabung.";
            }
            if (! $masuk || $masuk > $tanggal) {
                $galat[] = "$b: tanggal masuk salah atau sesudah tanggal saldo awal.";
            }
            $s = [];
            foreach ($jenis as $js) {
                $n = $this->uang($r[self::kolom($js)] ?? $r[str_replace(' ', '_', mb_strtolower($js->nama))] ?? 0);
                if ($n < 0 || ($n > 0 && $j === 'Penabung' && $js->hanya_aktif)) {
                    $galat[] = "$b: {$js->nama} tidak valid".($j === 'Penabung' ? ' untuk Penabung.' : '.');
                }
                if ($n > 0) {
                    $s[$js->id] = $n;
                    $jumlah[$js->akun_kode] += $n;
                }
            }
            $anggota[$i] = ['nomor' => $nomor, 'nama' => $nama, 'jenis' => $j, 'unit' => trim((string) ($r['unit_kerja'] ?? '')), 'telepon' => mb_substr(trim((string) ($r['telepon'] ?? '')), 0, 30), 'alamat' => mb_substr(trim((string) ($r['alamat'] ?? '')), 0, 300), 'masuk' => $masuk, 'simpanan' => $s];
        }
        foreach ($perNama as $daftar) {
            if (count($daftar) > 1 && array_filter($daftar, fn ($i) => $anggota[$i]['nomor'] === '')) {
                $galat[] = "Nama {$anggota[$daftar[0]]['nama']} ada lebih dari satu. Isi nomor_anggota untuk membedakannya.";
            }
        }
        $pemilik = function (array $r, string $b) use (&$galat, $anggota, $perNomor, $perNama): ?int {
            $nomor = mb_strtolower(trim((string) ($r['nomor_anggota'] ?? '')));
            $nama = trim((string) ($r['nama'] ?? ''));
            $cocok = $nomor !== '' ? array_filter([$perNomor[$nomor] ?? null], fn ($v) => $v !== null) : ($perNama[self::kunci($nama)] ?? []);
            if (count($cocok) !== 1) {
                $galat[] = "$b: ".($nomor ?: $nama ?: 'anggota').($cocok ? ' cocok dengan lebih dari satu anggota. Isi nomor_anggota.' : ' tidak ada di lembar Anggota.');

                return null;
            }
            $i = reset($cocok);
            if ($anggota[$i]['jenis'] === 'Penabung') {
                $galat[] = "$b: Penabung tidak boleh punya pinjaman atau talangan.";
            }

            return $i;
        };
        $piutang = $sisaTalangan = 0;
        foreach ($data['pinjaman'] as $r) {
            $b = "Lembar Pinjaman baris {$r['_baris']}";
            $p = ['pokok' => $this->uang($r['pokok_awal'] ?? $r['pokok'] ?? 0), 'tenor' => $this->uang($r['tenor'] ?? 0), 'cair' => $this->tgl($r['tanggal_cair'] ?? null), 'dibayar' => $this->uang($r['angsuran_dibayar'] ?? 0), 'sisa' => $this->uang($r['sisa_pokok'] ?? 0)];
            if ($p['sisa'] === 0) {
                continue; // sudah lunas sebelum saldo awal
            }
            $i = $pemilik($r, $b);
            if ($i !== null && isset($pinjaman[$i])) {
                $galat[] = "$b: satu anggota hanya boleh punya satu pinjaman berjalan.";
            }
            if (! $p['cair'] || $p['cair'] > $tanggal) {
                $galat[] = "$b: tanggal cair kosong, salah, atau sesudah tanggal saldo awal.";
            }
            if ($p['pokok'] <= 0 || $p['tenor'] < 1 || $p['tenor'] > 600 || $p['dibayar'] < 0 || $p['dibayar'] >= $p['tenor'] || $p['sisa'] < 0 || $p['sisa'] > $p['pokok']) {
                $galat[] = "$b: pokok awal, tenor, angsuran dibayar, atau sisa pokok tidak masuk akal.";
            }
            $piutang += $p['sisa'];
            $pinjaman[$i ?? -count($pinjaman) - 1] = $p + ['nama' => $i === null ? '' : $anggota[$i]['nama']];
        }
        foreach ($data['talangan'] ?? [] as $r) {
            $b = "Lembar Talangan baris {$r['_baris']}";
            $t = ['nominal' => $this->uang($r['nominal'] ?? 0), 'cair' => $this->tgl($r['tanggal_cair'] ?? null), 'sisa' => $this->uang($r['sisa_pokok'] ?? 0), 'keperluan' => trim((string) ($r['keperluan'] ?? '')) ?: 'Saldo awal'];
            if ($t['sisa'] === 0) {
                continue;
            }
            $i = $pemilik($r, $b);
            if ($i !== null && isset($talangan[$i])) {
                $galat[] = "$b: satu anggota hanya boleh punya satu talangan berjalan.";
            }
            if (! $t['cair'] || $t['cair'] > $tanggal || $t['sisa'] < 0 || $t['sisa'] > $t['nominal']) {
                $galat[] = "$b: nominal, tanggal cair, atau sisa pokok tidak masuk akal.";
            }
            $sisaTalangan += $t['sisa'];
            $talangan[$i ?? -count($talangan) - 1] = $t;
        }
        $d = $k = 0;
        $bersih = [];
        $akun = Akun::pluck('kelompok', 'kode');
        foreach ($data['saldo akun'] as $r) {
            $kode = trim((string) ($r['kode_akun'] ?? $r['kode'] ?? ''));
            [$db, $kr] = [$this->uang($r['debit'] ?? 0), $this->uang($r['kredit'] ?? 0)];
            if (! isset($akun[$kode])) {
                $galat[] = "Lembar Saldo Akun baris {$r['_baris']}: kode $kode tidak dikenal.";
            }
            if ($db < 0 || $kr < 0) {
                $galat[] = "Lembar Saldo Akun baris {$r['_baris']}: nilai tidak boleh minus.";
            }
            $d += $db;
            $k += $kr;
            $bersih[$kode] = ($bersih[$kode] ?? 0) + $db - $kr;
            if ($db || $kr) {
                $saldo[] = [$kode, $db, $kr];
            }
        }
        if ($d !== $k || $d === 0) {
            $galat[] = 'Saldo Akun tidak seimbang: debit '.rp($d).', kredit '.rp($k).'.';
        }
        foreach ([[KodeAkun::PIUTANG, $piutang, 'pinjaman'], [KodeAkun::PIUTANG_TALANGAN, $sisaTalangan, 'talangan']] as [$kode, $n, $nama]) {
            if (($bersih[$kode] ?? 0) !== $n) {
                $galat[] = "Saldo piutang $nama, akun $kode (".rp($bersih[$kode] ?? 0).") tidak sama dengan jumlah sisa $nama (".rp($n).').';
            }
        }
        $simpananBuku = 0;
        foreach ($jenis as $js) {
            $simpananBuku += $buku = -($bersih[$js->akun_kode] ?? 0);
            if ($buku !== $jumlah[$js->akun_kode]) {
                $galat[] = "Saldo {$js->nama}, akun {$js->akun_kode} (".rp($buku).') tidak sama dengan jumlah rincian anggota ('.rp($jumlah[$js->akun_kode]).').';
            }
        }

        return ['galat' => $galat, 'anggota' => $anggota, 'pinjaman' => $pinjaman, 'talangan' => $talangan, 'saldo' => $saldo, 'total' => $d, 'kredit' => $k, 'piutang' => $piutang + $sisaTalangan,
            'piutang_buku' => ($bersih[KodeAkun::PIUTANG] ?? 0) + ($bersih[KodeAkun::PIUTANG_TALANGAN] ?? 0), 'simpanan' => array_sum($jumlah), 'simpanan_buku' => $simpananBuku];
    }

    public function impor(string|array $sumber, string $tanggal): array
    {
        $tanggal = $this->buku->tanggal($tanggal);
        $data = is_array($sumber) ? $sumber : $this->baca($sumber);

        return $this->buku->transaksi(function () use ($data, $tanggal) {
            Ditolak::bila(SaldoAwal::where('dibatalkan', false)->exists(), 'Saldo awal sudah pernah dimasukkan. Batalkan dulu bila ingin mengulang.');
            $h = $this->periksa($data, $tanggal);
            if ($h['galat']) {
                return $h;
            }
            $u = $this->buku->pelaku();
            $jurnal = $this->buku->jurnal($tanggal, 'saldo_awal', 'Saldo awal per '.tgl($tanggal), $h['saldo']);
            $jenis = JenisSimpanan::get()->keyBy('id');
            $akun = KodeAkun::BANK;
            foreach ($h['anggota'] as $i => $r) {
                // Mengulang impor setelah dibatalkan memakai data anggota yang sudah ada, bukan membuat anggota kedua.
                $lama = $r['nomor'] !== '' ? Anggota::where('nomor', $r['nomor'])->first() : (($n = Anggota::where('nama', $r['nama'])->get())->count() === 1 ? $n[0] : null);
                $a = $lama ?? new Anggota(['nomor' => $r['nomor'] ?: AnggotaController::nomorBaru(), 'dibuat_oleh' => $u->id]);
                $a->fill(['nama' => $r['nama'], 'jenis' => $r['jenis'], 'status' => 'Aktif', 'tanggal_masuk' => $r['masuk'], 'tanggal_keluar' => null, ...array_filter(['telepon' => $r['telepon'], 'alamat' => $r['alamat']])]);
                if ($r['unit'] !== '') {
                    $a->unit_kerja_id = UnitKerja::firstOrCreate(['nama' => $r['unit']])->id;
                }
                $a->save();
                foreach ($r['simpanan'] as $id => $n) {
                    $sekali = $jenis[$id]->frekuensi === 'sekali';
                    $this->simpanan->catat($a, $jenis[$id], 'masuk', $n, $tanggal, $jurnal, 'saldo_awal', $akun, 'Saldo awal', $sekali ? "{$a->id}:$id:sekali" : null);
                }
                if ($p = $h['pinjaman'][$i] ?? null) {
                    $this->pinjamanLama($a, $p, $jurnal, $akun);
                }
                if ($t = $h['talangan'][$i] ?? null) {
                    $hari = (int) $this->aturan->get('talangan_hari');
                    Talangan::create(['nomor' => $this->buku->nomor('TLG', $t['cair']), 'anggota_id' => $a->id, 'nominal' => $t['nominal'], 'jasa_persen' => $this->aturan->get('jasa_talangan'), 'hari' => $hari, 'status' => 'Berjalan',
                        'keperluan' => mb_substr($t['keperluan'], 0, 200), 'pokok_dibayar' => $t['nominal'] - $t['sisa'], 'tanggal_ajukan' => $t['cair'], 'tanggal_setuju' => $t['cair'], 'tanggal_cair' => $t['cair'],
                        'jatuh_tempo' => Carbon::parse($t['cair'])->addDays($hari)->toDateString(), 'akun_kode' => $akun, 'jurnal_cair_id' => $jurnal->id, 'dibuat_oleh' => $u->id]);
                }
            }
            SaldoAwal::create(['tanggal' => $tanggal, 'jurnal_id' => $jurnal->id, 'user_id' => $u->id, 'ringkasan' => ['anggota' => count($h['anggota']), 'pinjaman' => count($h['pinjaman']), 'talangan' => count($h['talangan']), 'total' => $h['total'], 'piutang' => $h['piutang'], 'simpanan' => $h['simpanan']]]);
            $this->buku->catat('pengaturan', 'Memasukkan saldo awal per '.tgl($tanggal).': '.count($h['anggota']).' anggota.');

            return $h;
        });
    }

    /** Bila sisa pokok di catatan lama berbeda dari jadwal hasil hitungan, sisa itu dibagi rata ke angsuran yang belum dibayar. */
    private function pinjamanLama(Anggota $a, array $p, Jurnal $jurnal, string $akun): void
    {
        $jasa = $this->aturan->get('jasa_pinjaman');
        $bulat = (int) $this->aturan->get('bulat_pokok');
        $hit = Hitung::angsuran($p['pokok'], $p['tenor'], $jasa, $bulat);
        $pj = Pinjaman::create([
            'nomor' => $this->buku->nomor('PJM', $p['cair']), 'anggota_id' => $a->id, 'pokok' => $p['pokok'], 'tenor' => $p['tenor'], 'jasa_persen' => $jasa, 'bulat' => $bulat,
            'pokok_bulanan' => $hit['pokok_bulanan'], 'jasa_bulanan' => $hit['jasa_bulanan'], 'status' => 'Berjalan', 'angsuran_dibayar' => $p['dibayar'], 'sisa_pokok' => $p['sisa'],
            'tanggal_ajukan' => $p['cair'], 'tanggal_setuju' => $p['cair'], 'tanggal_cair' => $p['cair'], 'akun_kode' => $akun, 'keperluan' => 'Saldo awal', 'jurnal_cair_id' => $jurnal->id, 'dibuat_oleh' => $jurnal->user_id,
        ]);
        $this->pinjaman->susunJadwal($pj);
        $pj->jadwal()->where('ke', '<=', $p['dibayar'])->update(['status' => 'lunas']);
        if ((int) $pj->jadwal()->where('status', 'belum')->sum('pokok') === $p['sisa']) {
            return;
        }
        $bagi = Hitung::angsuran($p['sisa'], $p['tenor'] - $p['dibayar'], 0, $bulat);
        $pj->update(['pokok_bulanan' => $bagi['pokok_bulanan']]);
        foreach ($bagi['jadwal'] as $j) {
            $pj->jadwal()->where('ke', $p['dibayar'] + $j['ke'])->update(['pokok' => $j['pokok'], 'sisa_sesudah' => $j['sisa_sesudah']]);
        }
    }

    public function batalkan(int $id, ?string $alasan): void
    {
        $this->buku->transaksi(function () use ($id, $alasan) {
            $alasan = $this->buku->alasan($alasan);
            $s = SaldoAwal::findOrFail($id);
            Ditolak::bila($s->dibatalkan, 'Saldo awal ini sudah dibatalkan.');
            Ditolak::bila(Jurnal::where('id', '>', $s->jurnal_id)->exists(), 'Sudah ada transaksi sesudah saldo awal. Batalkan lewat koreksi masing-masing transaksi.');
            $j = Jurnal::findOrFail($s->jurnal_id);
            $balik = $this->buku->jurnal($s->tanggal, 'saldo_awal', "Pembatalan saldo awal: $alasan", $j->baris->map(fn ($b) => [$b->akun_kode, $b->kredit, $b->debit])->all(), $j);
            foreach (TransaksiSimpanan::with('anggota', 'jenis')->where('jurnal_id', $j->id)->get() as $t) {
                $t->update(['kunci_setoran' => null]);
                $this->simpanan->catat($t->anggota, $t->jenis, 'keluar', $t->nominal, $s->tanggal, $balik, 'pembatalan', $t->akun_lawan, 'Pembatalan saldo awal', null, $t->id);
            }
            $ids = Pinjaman::where('jurnal_cair_id', $j->id)->pluck('id');
            DB::table('jadwal_angsuran')->whereIn('pinjaman_id', $ids)->delete();
            Pinjaman::whereIn('id', $ids)->update(['status' => 'Dibatalkan', 'sisa_pokok' => 0, 'alasan_tolak' => 'Saldo awal dibatalkan']);
            Talangan::where('jurnal_cair_id', $j->id)->get()->each(fn ($t) => $t->update(['status' => 'Dibatalkan', 'pokok_dibayar' => $t->nominal, 'alasan_tolak' => 'Saldo awal dibatalkan']));
            $s->update(['dibatalkan' => true, 'alasan_batal' => $alasan]);
            $this->buku->catat('pengaturan', "Membatalkan saldo awal: $alasan");
        });
    }
}
