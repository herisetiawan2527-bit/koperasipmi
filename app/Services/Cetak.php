<?php

namespace App\Services;

use App\Models\Pengurus;
use App\Support\KanvasPdf;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\Response;

/** Mengubah data laporan menjadi pratinjau cetak, PDF, atau Excel. Ketiganya memakai kop, tanda tangan, dan ukuran yang sama. */
class Cetak
{
    /** Lebar dan tinggi kertas dalam milimeter. */
    public const KERTAS = ['A4' => [210, 297], 'F4' => [215, 330]];

    public const MARGIN = ['sempit' => 10, 'normal' => 15, 'lebar' => 22];

    public const HURUF = ['Open Sans' => 'OpenSans', 'Montserrat' => 'Montserrat', 'Roboto' => 'Roboto', 'Arial' => null];

    /** Judul Montserrat, teks Open Sans, tabel dan angka Roboto. */
    public const KOMBINASI = 'Kombinasi';

    public function __construct(private Aturan $aturan) {}

    /** Pilihan pada panel pratinjau, dengan nilai awal dari Pengaturan. */
    public function opsi(Request $r, array $l): array
    {
        $c = $this->aturan->grup('cetak');
        $kop = $this->aturan->grup('kop');
        $pilih = fn (string $k, array $boleh, $bawaan) => in_array($r->input($k), $boleh, true) ? $r->input($k) : $bawaan;
        $margin = $pilih('margin', [...array_keys(self::MARGIN), 'kustom'], 'normal');
        $sisi = [];
        foreach (['atas', 'bawah', 'kiri', 'kanan'] as $s) {
            $sisi[$s] = $margin === 'kustom' ? min(40, max(5, (int) $r->input($s, 15))) : self::MARGIN[$margin];
        }

        return [
            'kertas' => $pilih('kertas', array_keys(self::KERTAS), $c['kertas']), 'arah' => $pilih('arah', ['portrait', 'landscape'], ($l['lebar'] ?? false) ? 'landscape' : $c['arah']), 'margin' => $margin, ...$sisi,
            'huruf' => $pilih('huruf', [self::KOMBINASI, ...array_keys(self::HURUF)], $c['huruf']), 'samakan' => $r->has('huruf') ? $r->boolean('samakan') : true, 'ukuran' => $c['ukuran'], 'setuju' => $r->boolean('setuju') && $r->user()->boleh('laporan.setujui'),
        ];
    }

    public function html(array $l, array $o, bool $pdf): string
    {
        $kop = $this->aturan->grup('kop');
        $logo = $kop['logo'] && Storage::disk('local')->exists($kop['logo']) ? Storage::disk('local')->path($kop['logo']) : public_path('logo.jpg');
        [$w, $h] = $o['arah'] === 'landscape' ? array_reverse(self::KERTAS[$o['kertas']]) : self::KERTAS[$o['kertas']];
        $t = $this->aturan->grup('ttd')[$l['ttd']] ?? config('koperasi.ttd.laporan_keuangan');

        return view('cetak.lembar', [
            'l' => $l, 'o' => $o, 'kop' => $kop, 'pdf' => $pdf, 'logo' => $kop['logo'] === '' ? null : self::gambar($logo), 'ttd' => $t, 'orang' => $this->penandaTangan($t, $l, $o['setuju']), 'w' => $w, 'h' => $h,
            'dasar' => $pdf ? 'file://'.public_path('fonts') : asset('fonts'), 'berkas' => array_filter(self::HURUF),
        ])->render();
    }

    public static function gambar(string $path): string
    {
        return 'data:'.(mime_content_type($path) ?: 'image/png').';base64,'.base64_encode(file_get_contents($path));
    }

    public function pdf(array $l, array $o): Response
    {
        $simpan = storage_path('framework/fonts');
        is_dir($simpan) || mkdir($simpan, 0775, true);
        class_exists(KanvasPdf::class); // Dompdf hanya memakai kelas yang sudah termuat
        $pdf = new Dompdf(new Options(['pdfBackend' => KanvasPdf::class, 'isRemoteEnabled' => false, 'isPhpEnabled' => false, 'defaultFont' => 'Helvetica', 'chroot' => [public_path(), storage_path('app')], 'fontDir' => $simpan, 'fontCache' => $simpan, 'tempDir' => sys_get_temp_dir()]));
        $pdf->loadHtml($this->html($l, $o, true), 'UTF-8');
        [$w, $h] = array_map(fn ($mm) => $mm / 25.4 * 72, self::KERTAS[$o['kertas']]);
        $pdf->setPaper([0, 0, $w, $h], $o['arah']);
        $pdf->render();
        $kanvas = $pdf->getCanvas();
        $huruf = $pdf->getFontMetrics()->getFont($o['huruf'] === self::KOMBINASI ? 'Open Sans' : (self::HURUF[$o['huruf']] ? $o['huruf'] : 'Helvetica')) ?? $pdf->getFontMetrics()->getFont('Helvetica');
        $y = $kanvas->get_height() - 26;
        $kanvas->page_text($o['kiri'] / 25.4 * 72, $y, 'Dokumen ini dicetak pada aplikasi Koperasi PMI, '.now()->translatedFormat('j F Y H.i').' WIB', $huruf, 8, [0.4, 0.4, 0.4]);
        $kanvas->page_text($kanvas->get_width() - $o['kanan'] / 25.4 * 72 - 82, $y, 'Halaman {PAGE_NUM} dari {PAGE_COUNT}', $huruf, 8, [0.4, 0.4, 0.4]);

        return response($pdf->output(), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.$l['nama'].'.pdf"']);
    }

    /** Pengurus yang masa baktinya mencakup tanggal laporan. Bila tidak ada, dipakai pengurus aktif terbaru. */
    private function penandaTangan(array $t, array $l, bool $setuju): array
    {
        $semua = Pengurus::orderByDesc('aktif')->orderByDesc('mulai')->get();

        return array_map(function ($k) use ($semua, $l, $t, $setuju) {
            if ($k['sumber'] === 'manual') {
                return [...$k, 'gambar' => null];
            }
            $jabatan = $semua->filter(fn ($p) => mb_strtolower(trim($p->jabatan)) === mb_strtolower(trim($k['jabatan'])));
            $p = $jabatan->first(fn ($p) => $p->mulai <= $l['tanggal'] && $p->selesai >= $l['tanggal']) ?? $jabatan->first();
            $gambar = $setuju && $t['gambar'] && $p?->ttd && Storage::disk('local')->exists($p->ttd) ? self::gambar(Storage::disk('local')->path($p->ttd)) : null;

            return [...$k, 'nama' => $p->nama ?? '', 'gambar' => $gambar];
        }, array_slice($t['kolom'], 0, 4));
    }

    /** Teks berawalan =, +, -, atau @ tidak boleh berubah menjadi rumus Excel. Tanda "-" tunggal aman. */
    public static function aman(mixed $v): mixed
    {
        return is_string($v) && $v !== '-' && preg_match('/^[=+\-@]/', $v) ? "'$v" : $v;
    }

    public function xlsx(array $l): Response
    {
        $file = tempnam(sys_get_temp_dir(), 'xls');
        $w = new Writer;
        $w->openToFile($file);
        $tebal = (new Style)->withFontBold(true);
        foreach (array_filter(array_column(array_slice($this->aturan->grup('kop')['baris'], 0, 2), 0)) as $k) {
            $w->addRow(Row::fromValuesWithStyle([$k], $tebal));
        }
        $w->addRow(Row::fromValuesWithStyle([$l['judul']], $tebal));
        $w->addRow(Row::fromValues([$l['sub']]));
        $w->addRow(Row::fromValues(['']));
        foreach (isset($l['teks']) ? explode("\n", $l['teks']) : [] as $t) {
            $w->addRow(Row::fromValues([self::aman($t)]));
        }
        if ($l['kolom']) {
            $w->addRow(Row::fromValuesWithStyle(array_map(fn ($k) => ltrim($k, '>^'), $l['kolom']), $tebal));
        }
        foreach ($l['baris'] as $b) {
            $gaya = $b['_'] ?? null;
            unset($b['_']);
            $sel = array_map(self::aman(...), array_values($b));
            $w->addRow($gaya ? Row::fromValuesWithStyle($sel, $tebal) : Row::fromValues($sel));
        }
        $w->close();

        return response()->download($file, $l['nama'].'.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])->deleteFileAfterSend();
    }
}
