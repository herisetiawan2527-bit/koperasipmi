<?php

namespace App\Http\Controllers;

use App\Models\Akun;
use App\Models\Jurnal;
use App\Services\KasService;
use App\Services\LacakService;
use App\Support\Isian;
use App\Support\Sumber;
use Illuminate\Http\Request;

class JurnalController extends Controller
{
    public function __construct(private KasService $s) {}

    public function index(Request $r, LacakService $lacak)
    {
        $tab = $r->input('tab') === 'lacak' ? 'lacak' : 'jurnal';
        $cari = trim((string) $r->input('cari'));
        if ($tab === 'lacak') {
            [$n, $baris] = $lacak->cari((string) $r->input('modul'), $cari, (string) $r->input('bulan'));

            return view('kas.jurnal', ['tab' => $tab, 'jumlah' => $n, 'baris' => $baris, 'banyakJurnal' => Jurnal::count()]);
        }
        $bulan = $r->boolean('semua') ? null : (preg_match('/^\d{4}-\d{2}$/', (string) $r->input('bulan')) ? $r->input('bulan') : substr(hari_ini(), 0, 7));
        $q = Jurnal::query()->when($bulan, fn ($q) => $q->whereBetween('tanggal', ["$bulan-01", date('Y-m-t', strtotime("$bulan-01"))]))->when($r->input('sumber'), fn ($q, $s) => $q->where('sumber', $s))
            ->when($cari !== '', fn ($q) => $q->where(fn ($q) => $q->where('nomor', 'like', "%$cari%")->orWhere('keterangan', 'like', "%$cari%")->orWhere('referensi', 'like', "%$cari%")
                ->orWhereHas('baris', fn ($q) => $q->where('akun_kode', 'like', "$cari%")->orWhereHas('akun', fn ($q) => $q->where('nama', 'like', "%$cari%")))));
        $jumlah = \Illuminate\Support\Facades\DB::table('jurnal_baris')->whereIn('jurnal_id', (clone $q)->select('id'))->selectRaw('COALESCE(SUM(debit), 0) as d, COALESCE(SUM(kredit), 0) as k')->first();

        return view('kas.jurnal', ['tab' => $tab, 'bulan' => $bulan, 'banyakJurnal' => $n = (clone $q)->count(), 'kpi' => [['Jumlah entri', number_format($n, 0, ',', '.')], ['Total debit', rp($jumlah->d)], ['Total kredit', rp($jumlah->k)], ['Keseimbangan', (int) $jumlah->d === (int) $jumlah->k ? 'Seimbang' : 'Tidak seimbang']],
            'daftar' => $q->with('baris.akun')->withExists('pembalik')->latest('tanggal')->latest('id')->paginate(25)->withQueryString()]);
    }

    /** Rincian satu jurnal, dipakai dari semua menu. */
    public function lihat(Jurnal $jurnal)
    {
        $jurnal->load('baris.akun', 'user', 'pembalik');

        return $this->jendela(['baca' => true, 'judul' => "Jurnal {$jurnal->nomor}", 'teks' => $jurnal->keterangan, 'sisip' => ['kas.rincian-jurnal', ['j' => $jurnal, 'asal' => $jurnal->membalik_id ? Jurnal::find($jurnal->membalik_id)?->nomor : null]]]);
    }

    public static function akun(): array
    {
        return Akun::where('aktif', true)->whereNotIn('kode', KasService::terkunci(true))->orderBy('kode')->get()->map(fn ($a) => [$a->kode, "{$a->kode} - {$a->nama}"])->all();
    }

    public static function baris(Request $r): array
    {
        return array_map(fn ($b) => [(string) ($b['akun'] ?? ''), angka($b['debit'] ?? ''), angka($b['kredit'] ?? '')], array_values((array) $r->input('baris', [])));
    }

    public static function sisip(?Jurnal $j = null): array
    {
        return ['kas.baris-jurnal', ['akun' => self::akun(), 'awal' => $j ? $j->baris->map(fn ($b) => [$b->akun_kode, $b->debit, $b->kredit])->all() : []]];
    }

    public function formTambah()
    {
        return $this->jendela(['judul' => 'Tambah jurnal umum manual', 'teks' => 'Pastikan total debit sama dengan total kredit sebelum menyimpan.', 'tombol' => 'Simpan jurnal', 'kolom' => 'dua', 'isian' => [
            Isian::tanggal(), Isian::teks('keterangan', 'Keterangan', contoh: 'Contoh: penyesuaian beban listrik bulan berjalan'), Isian::teks('referensi', 'Referensi atau no. bukti', wajib: false, contoh: 'Contoh: BKT-012 atau Memo'),
        ], 'sisip' => self::sisip()]);
    }

    public function tambah(Request $r)
    {
        $j = $this->s->jurnalUmum($r->input('tanggal'), $r->input('keterangan'), $r->input('referensi'), self::baris($r));

        return $this->selesai("Jurnal umum {$j->nomor} tersimpan.");
    }

    public function formUbah(Jurnal $jurnal)
    {
        return $this->jendela(['judul' => "Edit atau koreksi jurnal {$jurnal->nomor}", 'teks' => 'Jurnal lama dibalik, lalu dibuat jurnal pengganti, sehingga jejaknya tetap bisa diaudit.', 'tombol' => 'Simpan koreksi', 'kolom' => 'dua', 'isian' => [
            Isian::tanggal('tanggal', 'Tanggal', $jurnal->tanggal), Isian::teks('keterangan', 'Keterangan', $jurnal->keterangan), Isian::teks('referensi', 'Referensi atau no. bukti', $jurnal->referensi, wajib: false), Isian::alasan('Alasan koreksi', 'Contoh: salah pilih kode akun beban'),
        ], 'sisip' => self::sisip($jurnal)]);
    }

    public function ubah(Request $r, Jurnal $jurnal)
    {
        $j = $this->s->koreksiJurnal($jurnal->id, $r->input('tanggal'), $r->input('keterangan'), $r->input('referensi'), self::baris($r), $r->input('alasan'));

        return $this->selesai("Jurnal {$jurnal->nomor} dikoreksi menjadi {$j->nomor} lewat jurnal pembalik.");
    }

    public function formBalik(Jurnal $jurnal)
    {
        return $this->jendela(['judul' => "Batalkan jurnal {$jurnal->nomor}", 'teks' => 'Sistem membuat jurnal pembalik agar saldo tetap seimbang dan tercatat di audit.', 'tombol' => 'Buat jurnal pembalik', 'bahaya' => true, 'pratinjau' => true, 'ringkas' => [['Keterangan', $jurnal->keterangan], ['Tanggal', tgl($jurnal->tanggal)], ['Nominal', rp($jurnal->total), 1]], 'isian' => [Isian::alasan('Alasan pembatalan', 'Contoh: entri ganda atau nominal salah')]]);
    }

    public function balik(Request $r, Jurnal $jurnal)
    {
        $this->s->batalkanJurnal($jurnal->id, $r->input('alasan'));

        return $this->selesai("Jurnal {$jurnal->nomor} dibatalkan dengan jurnal pembalik.");
    }
}
