<?php

namespace App\Services;

use App\Http\Controllers\AnggotaController;
use App\Models\Anggota;
use App\Models\UnitKerja;
use App\Support\Ditolak;
use DateTimeInterface;
use OpenSpout\Reader\CSV\Options;
use OpenSpout\Reader\CSV\Reader as Csv;
use OpenSpout\Reader\XLSX\Reader as Xlsx;
use Throwable;

/** Impor daftar anggota lama tanpa saldo, dari Excel atau CSV. Diperiksa dulu, baru disimpan. */
class ImporAnggota
{
    public const KOLOM = ['Nomor Anggota', 'Nama', 'Jenis', 'Unit Kerja', 'Telepon', 'Alamat', 'Tanggal Masuk', 'Status'];

    public function __construct(private Buku $buku) {}

    private function baca(string $file, string $jenis): array
    {
        $baris = [];
        try {
            $r = strtolower($jenis) === 'csv' ? new Csv(new Options(FIELD_DELIMITER: substr_count((string) fgets(fopen($file, 'r')), ';') > 0 ? ';' : ',')) : new Xlsx;
            $r->open($file);
            foreach ($r->getSheetIterator() as $lembar) {
                $judul = null;
                foreach ($lembar->getRowIterator() as $n => $row) {
                    $sel = $row->toArray();
                    if (! array_filter($sel, fn ($v) => $v !== '' && $v !== null)) {
                        continue;
                    }
                    if ($judul === null) {
                        $judul = array_map(fn ($v) => trim(preg_replace('/[^a-z]+/', ' ', mb_strtolower((string) $v))), $sel);
                        continue;
                    }
                    $isi = ['_n' => $n];
                    foreach ($judul as $i => $k) {
                        $isi[$k] = $sel[$i] ?? null;
                    }
                    $baris[] = $isi;
                }
                break;
            }
            $r->close();
        } catch (Throwable) {
            throw new Ditolak('File tidak bisa dibaca. Pakai file .xlsx atau .csv dari templat.');
        }
        Ditolak::bila(! $baris || ! array_key_exists('nama', $baris[0]), 'Kolom "Nama" tidak ditemukan. Pakai templat yang disediakan.');
        Ditolak::bila(count($baris) > 5000, 'Paling banyak 5.000 baris untuk satu kali impor.');

        return $baris;
    }

    /** @param array{jenis:string,status:string,unit:?int,masuk:string} $bawaan */
    public function periksa(string $file, string $jenis, array $bawaan): array
    {
        $ada = Anggota::pluck('nama', 'nomor')->mapWithKeys(fn ($n, $k) => [mb_strtolower($k) => mb_strtolower($n)])->all();
        $nama = array_flip($ada);
        $unit = UnitKerja::pluck('id', 'nama')->mapWithKeys(fn ($id, $n) => [mb_strtolower($n) => $id])->all();
        $hasil = $dilihat = [];
        foreach ($this->baca($file, $jenis) as $b) {
            $s = fn (string ...$k) => trim((string) collect($k)->map(fn ($k) => is_object($b[$k] ?? null) ? '' : ($b[$k] ?? ''))->first(fn ($v) => $v !== '', ''));
            $r = [
                'n' => $b['_n'], 'nomor' => $s('nomor anggota', 'no anggota', 'nomor'), 'nama' => $s('nama', 'nama anggota', 'nama lengkap'), 'jenis' => ucfirst(mb_strtolower($s('jenis') ?: $bawaan['jenis'])),
                'unit' => $s('unit kerja', 'unit'), 'telepon' => mb_substr($s('telepon', 'no telepon', 'hp'), 0, 30), 'alamat' => mb_substr($s('alamat'), 0, 300),
                'status' => ucfirst(mb_strtolower($s('status') ?: $bawaan['status'])), 'pesan' => [], 'hasil' => 'valid',
            ];
            $masuk = $b['tanggal masuk'] ?? $b['tgl masuk'] ?? null;
            $r['masuk'] = $masuk === null || $masuk === '' ? $bawaan['masuk'] : $this->tanggal($masuk);
            if (mb_strlen($r['nama']) < 2) {
                $r['pesan'][] = 'Nama kosong.';
            }
            if (! in_array($r['jenis'], ['Aktif', 'Penabung'], true)) {
                $r['pesan'][] = 'Jenis harus Aktif atau Penabung.';
            }
            if (! in_array($r['status'], ['Aktif', 'Calon'], true)) {
                $r['pesan'][] = 'Status harus Aktif atau Calon.';
            }
            if (! $r['masuk'] || $r['masuk'] > hari_ini()) {
                $r['pesan'][] = 'Tanggal masuk tidak valid.';
            }
            if ($r['nomor'] !== '' && ! preg_match('/^[A-Za-z0-9][A-Za-z0-9._\/-]{0,31}$/', $r['nomor'])) {
                $r['pesan'][] = 'Nomor anggota tidak valid.';
            }
            if ($r['unit'] === '' && ! $bawaan['unit']) {
                $r['pesan'][] = 'Unit kerja kosong dan tidak ada unit bawaan.';
            }
            $r['unit_id'] = $r['unit'] === '' ? ($bawaan['unit'] ?? null) : ($unit[mb_strtolower($r['unit'])] ?? null);
            if ($r['pesan']) {
                $r['hasil'] = 'error';
            } elseif ($r['nomor'] !== '' && (isset($ada[mb_strtolower($r['nomor'])]) || isset($dilihat[mb_strtolower($r['nomor'])]))) {
                [$r['hasil'], $r['pesan']] = ['duplikat', ['Nomor anggota sudah dipakai, baris ini dilewati.']];
            } elseif (isset($nama[mb_strtolower($r['nama'])])) {
                $r['pesan'][] = 'Nama serupa sudah ada.';
            }
            $dilihat[mb_strtolower($r['nomor'])] = true;
            $hasil[] = $r;
        }

        return $hasil;
    }

    private function tanggal(mixed $v): ?string
    {
        if ($v instanceof DateTimeInterface) {
            return $v->format('Y-m-d');
        }
        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'j/n/Y'] as $f) {
            $d = date_create_immutable_from_format("!$f", trim((string) $v));
            if ($d && $d->format($f) === trim((string) $v)) {
                return $d->format('Y-m-d');
            }
        }

        return null;
    }

    public function simpan(array $hasil): int
    {
        Ditolak::bila((bool) collect($hasil)->firstWhere('hasil', 'error'), 'Masih ada baris yang keliru. Perbaiki file lalu unggah ulang.');
        $siap = collect($hasil)->where('hasil', 'valid');
        Ditolak::bila($siap->isEmpty(), 'Tidak ada baris yang bisa disimpan.');

        return $this->buku->transaksi(function () use ($siap) {
            foreach ($siap as $r) {
                Ditolak::bila($r['nomor'] !== '' && Anggota::where('nomor', $r['nomor'])->exists(), "Nomor {$r['nomor']} baru saja dipakai. Periksa ulang filenya.");
                Anggota::create([
                    'nomor' => $r['nomor'] ?: AnggotaController::nomorBaru(), 'nama' => $r['nama'], 'jenis' => $r['jenis'], 'status' => $r['status'], 'telepon' => $r['telepon'], 'alamat' => $r['alamat'], 'tanggal_masuk' => $r['masuk'],
                    'unit_kerja_id' => $r['unit_id'] ?? UnitKerja::firstOrCreate(['nama' => $r['unit']])->id, 'dibuat_oleh' => $this->buku->pelaku()->id,
                ]);
            }
            $this->buku->catat('anggota', "Mengimpor {$siap->count()} anggota dari file.");

            return $siap->count();
        });
    }
}
