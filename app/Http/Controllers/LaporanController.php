<?php

namespace App\Http\Controllers;

use App\Models\Akun;
use App\Models\Anggota;
use App\Models\CatatanLaporan;
use App\Models\ShuTahunan;
use App\Services\Buku;
use App\Services\Cetak;
use App\Services\LaporanService;
use App\Support\Ditolak;
use App\Support\Rentang;
use Illuminate\Http\Request;

class LaporanController extends Controller
{
    public function __construct(private LaporanService $s, private Cetak $cetak) {}

    private function saring(Request $r): array
    {
        return array_filter($r->validate([
            'mode' => 'nullable|in:bulan,tahun,tanggal', 'bulan' => 'nullable|string|max:7', 'tahun' => 'nullable|integer|between:2000,2100', 'dari' => 'nullable|date_format:Y-m-d', 'sampai' => 'nullable|string|max:10',
            'akun' => 'nullable|string|max:16', 'anggota_id' => 'nullable|integer', 'tahun_shu' => 'nullable|integer|between:2000,2100', 'saring_bayar' => 'nullable|boolean', 'sumber' => 'nullable|string|max:40', 'cari' => 'nullable|string|max:100', 'jenis' => 'nullable|integer',
        ]), fn ($v) => $v !== null && $v !== '');
    }

    private function siapkan(string $jenis, array $f): array
    {
        try {
            return [$this->s->buat($jenis, $f), null];
        } catch (Ditolak $e) {
            return [null, $e->getMessage()];
        }
    }

    public function keuangan(Request $r, string $jenis)
    {
        $f = $this->saring($r);
        [$l, $galat] = $this->siapkan($jenis, $f);

        return view('laporan.keuangan', ['jenis' => $jenis, 'l' => $l, 'galat' => $galat, 'f' => $f, 'rentang' => $galat ? null : Rentang::dari($f), 'sehat' => $l && $jenis === 'posisi-keuangan' ? $this->s->kesehatan(Rentang::dari($f)->sampai) : null, 'boleh' => $r->user()->boleh('laporan.tambah') || $r->user()->boleh('laporan.ubah')]);
    }

    public function simpanCatatan(Request $r, Buku $buku)
    {
        abort_unless($r->user()->boleh('laporan.tambah') || $r->user()->boleh('laporan.ubah'), 403);
        $d = $r->validate(['judul_catatan' => 'required|string|max:200', 'isi' => 'required|string|max:60000']);
        $p = Rentang::dari($this->saring($r));
        CatatanLaporan::updateOrCreate(['periode' => $p->kunci], ['judul' => $d['judul_catatan'], 'isi' => str_replace("\r\n", "\n", $d['isi']), 'user_id' => $r->user()->id]);
        $buku->catat('laporan', "Memperbarui catatan atas laporan keuangan {$p->label}.", $p->kunci);

        return $this->selesai("Catatan atas laporan keuangan {$p->label} tersimpan.");
    }

    public function pendukung(Request $r, string $jenis = 'daftar-jurnal')
    {
        abort_unless(isset(LaporanService::PENDUKUNG[$jenis]), 404);
        $f = $this->saring($r);
        $f += $jenis === 'kartu-anggota' ? ['anggota_id' => Anggota::where('status', 'Aktif')->orderBy('nomor')->value('id') ?? 0] : [];
        [$l, $galat] = $this->siapkan($jenis, $f);

        return view('laporan.pendukung', [
            'jenis' => $jenis, 'l' => $l, 'galat' => $galat, 'f' => $f, 'akun' => $jenis === 'buku-besar' ? Akun::orderBy('kode')->get(['kode', 'nama']) : [], 'anggota' => $jenis === 'kartu-anggota' ? Anggota::where('status', '<>', 'Calon')->orderBy('nomor')->get(['id', 'nama', 'nomor']) : [],
            'tahunShu' => $jenis === 'daftar-shu' ? ShuTahunan::pluck('tahun')->push(now()->year, now()->year - 1)->unique()->sortDesc()->values() : [],
        ]);
    }

    /** Anggota hanya boleh mencetak kartunya sendiri. Laporan lain membutuhkan izin cetak modulnya. */
    private function data(Request $r, string $jenis): array
    {
        $u = $r->user();
        $f = $this->saring($r);
        if ($jenis === 'kartu-anggota') {
            $sendiri = $u->hanyaSendiri();
            abort_unless($u->boleh('keanggotaan_data.cetak') || $u->boleh('laporan.cetak'), 403);
            $f = ($sendiri ? ['anggota_id' => $u->anggota_id ?? abort(403)] : []) + $f + ['mode' => 'tahun'];
        } elseif ($jenis === 'tunggakan-simpanan') {
            abort_unless($u->boleh('simpanan.cetak') && ! $u->hanyaSendiri(), 403);

            return $this->s->buat($jenis, $f, Rentang::dari([]));
        } else {
            abort_unless(isset(LaporanService::PENDUKUNG[$jenis]) || isset(LaporanService::KEUANGAN[$jenis]), 404);
            abort_unless($u->boleh('laporan.cetak') && ! $u->hanyaSendiri(), 403);
        }

        return $this->s->buat($jenis, $f);
    }

    public function pratinjau(Request $r, string $jenis)
    {
        $l = $this->data($r, $jenis);

        return view('cetak.pratinjau', ['l' => $l, 'o' => $this->cetak->opsi($r, $l), 'jenis' => $jenis, 'saring' => $this->saring($r), 'kembali' => url()->previous('/')]);
    }

    public function lembar(Request $r, string $jenis)
    {
        $l = $this->data($r, $jenis);

        return response($this->cetak->html($l, $this->cetak->opsi($r, $l), false));
    }

    public function pdf(Request $r, string $jenis)
    {
        $l = $this->data($r, $jenis);

        return $this->cetak->pdf($l, $this->cetak->opsi($r, $l));
    }

    public function xlsx(Request $r, string $jenis)
    {
        return $this->cetak->xlsx($this->data($r, $jenis));
    }
}
