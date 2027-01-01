<?php

namespace App\Http\Controllers;

use App\Models\SaldoAwal;
use App\Models\User;
use App\Services\Buku;
use App\Services\Cadangan;
use App\Services\Cetak;
use App\Services\ContohService;
use App\Services\ImporService;
use App\Services\ResetService;
use App\Support\Ditolak;
use App\Support\Isian;
use Illuminate\Http\Request;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;

/** Impor saldo awal, cadangan data, data contoh, dan reset transaksi. Semuanya khusus Super Admin. */
class DataController extends Controller
{
    private function kunci(Request $r): string
    {
        return "impor-saldo-{$r->user()->id}";
    }

    private function halaman(array $isi = [])
    {
        $daftar = SaldoAwal::with('jurnal')->latest('id')->get();

        return view('pengaturan.impor-saldo-awal', $isi + ['h' => null, 'tanggal' => hari_ini(), 'daftar' => $daftar, 'oleh' => User::whereIn('id', $daftar->pluck('user_id'))->pluck('name', 'id')]);
    }

    public function impor()
    {
        return $this->halaman();
    }

    public function periksa(Request $r, ImporService $s, Buku $buku)
    {
        $r->validate(['berkas' => 'required|file|extensions:xlsx|max:'.max(10240, config('koperasi.unggah_maks_kb'))], ['berkas.required' => 'Pilih file Excel dulu.', 'berkas.extensions' => 'Pakai file .xlsx dari templat.']);
        $tanggal = $buku->tanggal($r->input('tanggal'));
        $data = $s->baca($r->file('berkas')->getRealPath());
        $h = $s->periksa($data, $tanggal);
        cache()->put($this->kunci($r), ['data' => $data, 'tanggal' => $tanggal], now()->addMinutes(30));

        return $this->halaman(['h' => $h, 'tanggal' => $tanggal]);
    }

    public function simpan(Request $r, ImporService $s)
    {
        $isi = cache()->get($this->kunci($r));
        Ditolak::bila(! $isi, 'Hasil pemeriksaan sudah kedaluwarsa. Pilih file Excel sekali lagi.');
        $h = $s->impor($isi['data'], $isi['tanggal']);
        Ditolak::bila((bool) $h['galat'], 'Masih ada kesalahan di file: '.($h['galat'][0] ?? ''));
        cache()->forget($this->kunci($r));

        return $this->selesai('Saldo awal per '.tgl($isi['tanggal']).' berhasil diimpor dan dijurnal: '.count($h['anggota']).' anggota dan '.count($h['pinjaman']).' pinjaman.', url('pengaturan/impor-saldo-awal'));
    }

    public function templat(ImporService $s)
    {
        return $this->xlsx($s->templat(), 'Templat_Saldo_Awal_Koperasi_PMI.xlsx');
    }

    /** @param iterable<string,iterable<array>> $lembar */
    private function xlsx(iterable $lembar, string $nama)
    {
        $file = tempnam(sys_get_temp_dir(), 'xls');
        $w = new Writer;
        $w->openToFile($file);
        $n = 0;
        foreach ($lembar as $judul => $baris) {
            ($n++ ? $w->addNewSheetAndMakeItCurrent() : $w->getCurrentSheet())->setName(mb_substr($judul, 0, 31));
            foreach ($baris as $b) {
                $w->addRow(Row::fromValues(array_map(Cetak::aman(...), array_values([...$b]))));
            }
        }
        $w->close();

        return response()->download($file, $nama)->deleteFileAfterSend();
    }

    public function formBatal(SaldoAwal $saldo)
    {
        return $this->jendela(['judul' => 'Batalkan impor saldo awal', 'teks' => 'Pembatalan membuat jurnal balik dan transaksi balik untuk impor tanggal '.tgl($saldo->tanggal).'. Hanya dapat dilakukan jika belum ada transaksi sesudahnya.', 'tombol' => 'Konfirmasi batalkan', 'bahaya' => true, 'isian' => [Isian::alasan('Alasan pembatalan')]]);
    }

    public function batal(Request $r, SaldoAwal $saldo, ImporService $s)
    {
        $s->batalkan($saldo->id, $r->input('alasan'));

        return $this->selesai('Impor saldo awal berhasil dibatalkan melalui transaksi balik.');
    }

    // --- Cadangan ------------------------------------------------------------------------------

    public function cadangan(Cadangan $c)
    {
        return view('pengaturan.cadangan', ['isi' => $c->ringkasan()]);
    }

    public function unduh(string $jenis, Cadangan $c, Buku $buku)
    {
        $nama = 'koperasi-'.now()->format('Ymd-His');
        $buku->catat('pengaturan', "Mengunduh cadangan data dalam bentuk $jenis.", $jenis);
        $tulis = function (string $s) {
            echo $s;
        };

        return match ($jenis) {
            'sql' => response()->streamDownload(fn () => $c->tulis($tulis), "$nama.sql", ['Content-Type' => 'application/sql']),
            'json' => response()->streamDownload(fn () => $c->json($tulis), "$nama.json", ['Content-Type' => 'application/json']),
            'xlsx' => $this->xlsx($c->lembar(), "$nama.xlsx"),
        };
    }

    // --- Data contoh dan reset --------------------------------------------------------------------

    public function formContoh()
    {
        return $this->jendela(['judul' => 'Isi data contoh', 'teks' => 'Aplikasi diisi 12 anggota rekaan dengan simpanan, pinjaman, talangan, kas, dan pengajuan selama satu tahun. Data ini bisa dihapus sekaligus dari dasbor.', 'tombol' => 'Isi data contoh']);
    }

    public function contoh(ContohService $s, Buku $buku)
    {
        $buku->transaksi(function () use ($s, $buku) {
            $s->transaksi($s->anggota());
            $buku->catat('pengaturan', 'Mengisi data contoh.', 'Data contoh');
        });

        return $this->selesai('Data contoh berhasil ditambahkan.');
    }

    public function formHapusContoh(ResetService $s)
    {
        return $this->jendela(['judul' => 'Hapus data contoh', 'teks' => "{$s->banyakContoh()} anggota contoh beserta seluruh transaksi yang ada sekarang akan dihapus permanen. Tindakan ini tidak bisa dibatalkan.", 'tombol' => 'Ya, hapus data contoh', 'bahaya' => true]);
    }

    public function hapusContoh(ResetService $s)
    {
        $n = $s->hapusContoh();

        return $this->selesai("Seluruh data contoh berhasil dihapus ($n baris).");
    }

    public function formReset()
    {
        return $this->jendela(['judul' => 'Reset seluruh transaksi', 'teks' => 'Semua jurnal, simpanan, pinjaman, talangan, kas, SHU, dan tutup buku dihapus permanen, lalu saldo kembali ke Rp0. Pengguna, peran, daftar akun, pengurus, kop, dan log aktivitas tetap ada. Anggota yang sudah keluar kembali berstatus Aktif.',
            'awas' => 'Tidak bisa dibatalkan. Unduh cadangan data dulu bila masih diperlukan.', 'tombol' => 'Reset transaksi', 'bahaya' => true, 'isian' => [Isian::centang('contoh', 'Hapus juga anggota contoh', true), Isian::teks('ketik', 'Ketik RESET untuk melanjutkan', contoh: 'RESET')]]);
    }

    public function reset(Request $r, ResetService $s)
    {
        Ditolak::bila($r->input('ketik') !== 'RESET', 'Ketik RESET dengan huruf besar untuk melanjutkan.');
        $n = $s->jalankan($r->boolean('contoh'));

        return $this->selesai("Reset selesai: $n baris data dihapus. Saldo kembali ke Rp0.");
    }
}
