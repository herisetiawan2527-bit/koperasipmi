<?php

namespace App\Support;

use Dompdf\Adapter\CPDF;

/** Kanvas Dompdf yang bisa memuat PNG tanpa ekstensi GD. PNG yang diunggah sudah diratakan oleh Gambar. */
class KanvasPdf extends CPDF
{
    public function image($img, $x, $y, $w, $h, $resolution = 'normal')
    {
        $isi = (string) file_get_contents($img);
        if (! str_starts_with($isi, "\x89PNG")) {
            parent::image($img, $x, $y, $w, $h, $resolution);

            return;
        }
        $this->_pdf->addPngFromBuf($isi, $img, $x, $this->y($y) - $h, $w, $h);
    }
}
