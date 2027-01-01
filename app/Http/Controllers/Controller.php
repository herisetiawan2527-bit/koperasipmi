<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

abstract class Controller
{
    /**
     * Potongan HTML untuk jendela dialog.
     *
     * @param  array{judul:string,teks?:string,tombol?:string,isian?:array,ringkas?:array,hitung?:string,bahaya?:bool,tolak?:string}  $isi
     */
    protected function jendela(array $isi): View
    {
        return view('jendela', $isi + ['aksi' => request()->url()]);
    }

    protected function selesai(string $pesan, ?string $ke = null): JsonResponse|RedirectResponse
    {
        session()->flash('pesan', $pesan);

        return request()->expectsJson() ? response()->json(['ke' => $ke]) : ($ke ? redirect($ke) : back());
    }

    /** Jendela keputusan mengirim nilai "putusan" dari tombol yang ditekan. */
    protected function setuju(Request $r): bool
    {
        return $r->validate(['putusan' => 'required|in:setuju,tolak'])['putusan'] === 'setuju';
    }
}
