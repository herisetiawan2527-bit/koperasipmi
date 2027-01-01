<?php

namespace App\Services;

use App\Models\Jurnal;
use App\Models\PembayaranPinjaman;
use App\Models\PembayaranTalangan;
use App\Models\Pencairan;
use App\Models\Pinjaman;
use App\Models\Rekonsiliasi;
use App\Models\Talangan;
use App\Models\Topup;
use App\Models\TransaksiKas;
use App\Models\TransaksiSimpanan;
use App\Support\Ditolak;
use Illuminate\Support\Facades\DB;

/**
 * Ubah dan Hapus permanen, khusus Super Admin. Setiap penghapusan lebih dulu melewati pembatalan biasa,
 * sehingga saldo, jadwal, dan status pulih dengan aturan yang sama, lalu pasangan jurnal yang sudah
 * bersaldo nol dibuang. Alasan selalu tersimpan di log aktivitas.
 */
class KoreksiService
{
    public const JENIS = [
        'simpanan' => 'Setoran simpanan', 'pencairan' => 'Pencairan tabungan', 'pinjaman' => 'Pinjaman', 'bayar-pinjaman' => 'Pembayaran pinjaman', 'topup' => 'Top up',
        'talangan' => 'Talangan', 'bayar-talangan' => 'Pembayaran talangan', 'kas' => 'Transaksi kas dan bank', 'rekonsiliasi' => 'Pencocokan saldo', 'jurnal' => 'Jurnal umum',
    ];

    public function __construct(
        private Buku $buku, private SimpananService $simpanan, private PinjamanService $pinjaman, private TalanganService $talangan, private KasService $kas,
    ) {}

    public function hapus(string $jenis, int $id, ?string $alasan): void
    {
        $this->buku->transaksi(function () use ($jenis, $id, $alasan) {
            $this->pastikanAdmin();
            $alasan = $this->buku->alasan($alasan);
            $nama = $this->buang($jenis, $id, $alasan);
            $this->buku->catat('koreksi', 'Menghapus '.mb_strtolower(self::JENIS[$jenis])." $nama: $alasan", $nama, $alasan);
        });
    }

    /** @param array<string,mixed> $n nilai baru dari formulir */
    public function ubah(string $jenis, int $id, array $n, ?string $alasan): void
    {
        $this->buku->transaksi(function () use ($jenis, $id, $n, $alasan) {
            $this->pastikanAdmin();
            $alasan = $this->buku->alasan($alasan);
            $nama = $this->{'ubah'.str_replace('-', '', ucwords($jenis, '-'))}($id, $n, $alasan);
            $this->buku->catat('koreksi', 'Mengubah '.mb_strtolower(self::JENIS[$jenis])." $nama: $alasan", $nama, $alasan);
        });
    }

    private function pastikanAdmin(): void
    {
        Ditolak::bila(! $this->buku->pelaku()->superAdmin(), 'Hanya Super Admin yang bisa mengubah atau menghapus transaksi.');
    }

    // --- Hapus ------------------------------------------------------------------------

    private function buang(string $jenis, int $id, string $alasan): string
    {
        return $this->{'buang'.str_replace('-', '', ucwords($jenis, '-'))}($id, $alasan);
    }

    /** Membuang jurnal asal beserta pembaliknya. Jumlah keduanya nol, jadi saldo tidak berubah. */
    private function buangJurnalPasangan(int|array|null $jurnalId): void
    {
        foreach (array_filter((array) $jurnalId) as $id) {
            $asal = Jurnal::findOrFail($id);
            $balik = Jurnal::where('membalik_id', $id)->first();
            Ditolak::bila(! $balik, "Jurnal {$asal->nomor} belum dibatalkan, jadi tidak bisa dihapus.");
            $this->buku->pastikanPeriode($asal->tanggal);
            $this->buku->pastikanPeriode($balik->tanggal);
            $balik->delete();
            $asal->delete();
        }
    }

    private function buangSimpanan(int $id, string $alasan): string
    {
        $t = TransaksiSimpanan::with('anggota', 'jenis')->findOrFail($id);
        Ditolak::bila($t->sumber !== 'setoran', 'Hanya setoran yang bisa diubah atau dihapus dari sini.');
        if (! $t->pembalik()->exists()) {
            $this->simpanan->batalkanSetoran($id, $alasan);
        }
        TransaksiSimpanan::where('membalik_id', $id)->delete();
        $t->delete();
        $this->buangJurnalPasangan($t->jurnal_id);

        return "{$t->jenis->nama} {$t->anggota->nama} ".rp($t->nominal);
    }

    private function buangPencairan(int $id, string $alasan): string
    {
        $p = Pencairan::findOrFail($id);
        if ($p->status === 'Selesai') {
            $this->simpanan->batalkanPencairan($id, $alasan);
        }
        if ($p->jurnal_id) {
            $asal = TransaksiSimpanan::where('jurnal_id', $p->jurnal_id)->pluck('id');
            TransaksiSimpanan::whereIn('membalik_id', $asal)->delete();
            TransaksiSimpanan::whereIn('id', $asal)->delete();
        }
        DB::table('pencairan_item')->where('pencairan_id', $id)->delete();
        $p->delete();
        $this->buangJurnalPasangan($p->jurnal_id);

        return $p->nomor;
    }

    private function buangPinjaman(int $id, string $alasan): string
    {
        $p = Pinjaman::findOrFail($id);
        Ditolak::bila(Topup::where('pinjaman_lama_id', $id)->orWhere('pinjaman_baru_id', $id)->exists(), 'Pinjaman ini terkait top up. Hapus top up itu lebih dulu dari menu Top up.');
        Ditolak::bila($p->jurnal_cair_id && Jurnal::where(['id' => $p->jurnal_cair_id, 'sumber' => 'saldo_awal'])->exists(), 'Pinjaman ini berasal dari saldo awal. Batalkan dari menu Impor saldo awal.');
        Ditolak::bila($p->cara_lunas === 'keluar', 'Pinjaman ini ditutup saat anggota keluar, jadi tidak bisa dihapus.');
        $bayar = $p->pembayaran()->whereNull('membalik_id')->whereDoesntHave('pembalik')->reorder('id', 'desc')->pluck('id');
        foreach ($bayar as $b) {
            $this->pinjaman->batalkanBayar($b, $alasan);
        }
        if ($p->fresh()->status === 'Berjalan') {
            $this->pinjaman->batalkanCair($id, $alasan);
        }
        $jurnal = PembayaranPinjaman::where('pinjaman_id', $id)->whereNull('membalik_id')->pluck('jurnal_id')->all();
        $p->jadwal()->delete();
        PembayaranPinjaman::where('pinjaman_id', $id)->whereNotNull('membalik_id')->delete();
        PembayaranPinjaman::where('pinjaman_id', $id)->delete();
        $p->delete();
        $this->buangJurnalPasangan([...$jurnal, $p->jurnal_cair_id]);

        return $p->nomor;
    }

    private function buangBayarPinjaman(int $id, string $alasan): string
    {
        $b = PembayaranPinjaman::with('pinjaman')->findOrFail($id);
        if (! $b->pembalik()->exists()) {
            $this->pinjaman->batalkanBayar($id, $alasan);
        }
        PembayaranPinjaman::where('membalik_id', $id)->delete();
        $b->delete();
        $this->buangJurnalPasangan($b->jurnal_id);

        return $b->pinjaman->nomor.($b->ke ? " ke-{$b->ke}" : '');
    }

    private function buangTopup(int $id, string $alasan): string
    {
        $t = Topup::with('baru')->findOrFail($id);
        Ditolak::bila($t->pinjaman_baru_id && Topup::where('pinjaman_lama_id', $t->pinjaman_baru_id)->exists(), 'Pinjaman hasil top up ini dipakai pengajuan top up berikutnya. Hapus top up yang lebih baru dulu.');
        if ($t->status === 'Selesai') {
            $this->pinjaman->batalkanTopup($id, $alasan);
        }
        $t->delete();
        if ($t->baru) {
            $jurnal = $t->baru->jurnal_cair_id;
            $asal = PembayaranPinjaman::where('jurnal_id', $jurnal)->pluck('id');
            PembayaranPinjaman::whereIn('membalik_id', $asal)->delete();
            PembayaranPinjaman::whereIn('id', $asal)->delete();
            $t->baru->jadwal()->delete();
            // Angsuran pinjaman baru yang pernah dibayar lalu dibatalkan ikut dibuang.
            $bayar = PembayaranPinjaman::where('pinjaman_id', $t->baru->id)->whereNull('membalik_id')->pluck('jurnal_id')->all();
            PembayaranPinjaman::where('pinjaman_id', $t->baru->id)->whereNotNull('membalik_id')->delete();
            PembayaranPinjaman::where('pinjaman_id', $t->baru->id)->delete();
            $t->baru->delete();
            $this->buangJurnalPasangan([...$bayar, $jurnal]);
        }

        return $t->nomor;
    }

    private function buangTalangan(int $id, string $alasan): string
    {
        $t = Talangan::findOrFail($id);
        foreach ($t->pembayaran()->whereNull('membalik_id')->whereDoesntHave('pembalik')->reorder('id', 'desc')->pluck('id') as $b) {
            $this->talangan->batalkanBayar($b, $alasan);
        }
        if ($t->fresh()->status === 'Berjalan') {
            $this->talangan->batalkanCair($id, $alasan);
        }
        $jurnal = PembayaranTalangan::where('talangan_id', $id)->whereNull('membalik_id')->pluck('jurnal_id')->all();
        PembayaranTalangan::where('talangan_id', $id)->whereNotNull('membalik_id')->delete();
        PembayaranTalangan::where('talangan_id', $id)->delete();
        $t->delete();
        $this->buangJurnalPasangan([...$jurnal, $t->jurnal_cair_id]);

        return $t->nomor;
    }

    private function buangBayarTalangan(int $id, string $alasan): string
    {
        $b = PembayaranTalangan::with('talangan')->findOrFail($id);
        if (! $b->pembalik()->exists()) {
            $this->talangan->batalkanBayar($id, $alasan);
        }
        PembayaranTalangan::where('membalik_id', $id)->delete();
        $b->delete();
        $this->buangJurnalPasangan($b->jurnal_id);

        return $b->talangan->nomor;
    }

    private function buangKas(int $id, string $alasan): string
    {
        $t = TransaksiKas::findOrFail($id);
        if ($t->status === 'Selesai') {
            $this->kas->batalkan($id, $alasan);
        }
        $t->delete();
        $this->buangJurnalPasangan($t->jurnal_id);

        return $t->nomor;
    }

    private function buangRekonsiliasi(int $id, string $alasan): string
    {
        $r = Rekonsiliasi::findOrFail($id);
        $r->delete();

        return tgl($r->tanggal);
    }

    private function buangJurnal(int $id, string $alasan): string
    {
        $j = Jurnal::findOrFail($id);
        Ditolak::bila($j->sumber !== 'umum', 'Jurnal otomatis diubah atau dihapus dari menu asalnya, supaya kartu anggota ikut berubah.');
        if (! $j->pembalik()->exists()) {
            $this->kas->batalkanJurnal($id, $alasan);
        }
        $this->buangJurnalPasangan($id);

        return $j->nomor;
    }

    // --- Ubah -------------------------------------------------------------------------

    private function ubahSimpanan(int $id, array $n, string $alasan): string
    {
        $t = TransaksiSimpanan::findOrFail($id);
        Ditolak::bila($t->pembalik()->exists(), 'Setoran ini sudah dibatalkan, jadi tidak bisa diubah.');
        $periode = substr((string) strrchr((string) $t->kunci_setoran, ':'), 1);
        $nama = $this->buangSimpanan($id, $alasan);
        $this->simpanan->setor($t->jenis_simpanan_id, [$t->anggota_id => $n['nominal']], $n['tanggal'], $periode === 'sekali' ? null : $periode, $n['akun'], $n['keterangan'] ?? null);

        return $nama;
    }

    private function ubahPencairan(int $id, array $n, string $alasan): string
    {
        $p = Pencairan::with('item')->findOrFail($id);
        Ditolak::bila(! in_array($p->status, ['Diajukan', 'Selesai'], true), "Pencairan ini sudah {$p->status}.");
        $item = $p->item->pluck('nominal', 'anggota_id')->all();
        $this->buangPencairan($id, $alasan);
        $baru = $this->simpanan->ajukanPencairan($p->jenis_simpanan_id, $item, $n['tanggal'], $n['akun'], $n['keterangan'] ?? null);
        if ($p->status === 'Selesai') {
            $this->simpanan->putuskanPencairan($baru->id, true);
        }
        Pencairan::whereKey($baru->id)->update(['nomor' => $p->nomor, 'dibuat_oleh' => $p->dibuat_oleh]);

        return $p->nomor;
    }

    private function ubahPinjaman(int $id, array $n, string $alasan): string
    {
        $p = Pinjaman::findOrFail($id);
        $status = $p->status;
        Ditolak::bila(! in_array($status, ['Diajukan', 'Disetujui', 'Berjalan'], true), "Pinjaman ini sudah $status.");
        Ditolak::bila($p->sisa_pokok !== $p->pokok || $p->angsuran_dibayar > 0, 'Pinjaman ini sudah pernah diangsur. Hapus dulu pembayarannya, atau perbaiki pembayaran itu di menu Angsuran.');
        $this->buangPinjaman($id, $alasan);
        $baru = $this->pinjaman->ajukan($p->anggota_id, $n['nominal'], (int) $n['tenor'], $n['tanggal'], $n['akun'], $n['keterangan'] ?? null, $p->only(['jasa_persen', 'bulat']));
        if ($status !== 'Diajukan') {
            $this->pinjaman->putuskan($baru->id, true, null, max($n['tanggal'], $p->tanggal_setuju));
        }
        if ($status === 'Berjalan') {
            $this->pinjaman->cairkan($baru->id, $n['tanggal_cair'] ?: $p->tanggal_cair, $n['akun']);
        }
        Pinjaman::whereKey($baru->id)->update(['nomor' => $p->nomor, 'dibuat_oleh' => $p->dibuat_oleh]);

        return $p->nomor;
    }

    private function ubahBayarPinjaman(int $id, array $n, string $alasan): string
    {
        $b = PembayaranPinjaman::findOrFail($id);
        Ditolak::bila($b->pembalik()->exists(), 'Pembayaran ini sudah dibatalkan, jadi tidak bisa diubah.');
        $nama = $this->buangBayarPinjaman($id, $alasan);
        $b->jenis === 'pelunasan' ? $this->pinjaman->lunasi($b->pinjaman_id, $n['tanggal'], $n['akun'], $n['keterangan'] ?? null)
            : $this->pinjaman->angsur([$b->pinjaman_id => $b->ke], $n['tanggal'], $n['akun'], $n['keterangan'] ?? null);

        return $nama;
    }

    private function ubahTopup(int $id, array $n, string $alasan): string
    {
        $t = Topup::with('baru')->findOrFail($id);
        Ditolak::bila(! in_array($t->status, [...Topup::TERBUKA, 'Selesai'], true), "Top up ini sudah {$t->status}.");
        $nama = $this->buangTopup($id, $alasan);
        $baru = $this->pinjaman->ajukanTopup($t->pinjaman_lama_id, $n['nominal'], (int) $n['tenor'], $n['tanggal'], $n['akun'], $n['keterangan'] ?? null, $t->status === 'Draf');
        if ($t->status === 'Selesai') {
            $this->pinjaman->putuskanTopup($baru->id, true, null, max($n['tanggal'], $t->tanggal_setuju), $n['tanggal_cair'] ?: $t->tanggal_cair, $n['akun'], $t->baru->only(['jasa_persen', 'bulat']));
            Pinjaman::whereKey($baru->fresh()->pinjaman_baru_id)->update(['nomor' => $t->baru->nomor]);
        }
        Topup::whereKey($baru->id)->update(['nomor' => $t->nomor, 'dibuat_oleh' => $t->dibuat_oleh]);

        return $nama;
    }

    private function ubahTalangan(int $id, array $n, string $alasan): string
    {
        $t = Talangan::findOrFail($id);
        $status = $t->status;
        Ditolak::bila(! in_array($status, ['Diajukan', 'Disetujui', 'Berjalan'], true), "Talangan ini sudah $status.");
        Ditolak::bila($t->pokok_dibayar + $t->jasa_dibayar > 0, 'Talangan ini sudah pernah dibayar. Hapus dulu pembayarannya.');
        $this->buangTalangan($id, $alasan);
        $baru = $this->talangan->ajukan($t->anggota_id, $n['nominal'], $n['tanggal'], $n['akun'], $n['keterangan'] ?: $t->keperluan, $t->metode, $t->rencana_potongan, $t->catatan, $t->only(['jasa_persen', 'hari']));
        if ($status !== 'Diajukan') {
            $this->talangan->putuskan($baru->id, true, null, max($n['tanggal'], $t->tanggal_setuju));
        }
        if ($status === 'Berjalan') {
            $this->talangan->cairkan($baru->id, $n['tanggal_cair'] ?: $t->tanggal_cair, $n['akun']);
        }
        Talangan::whereKey($baru->id)->update(['nomor' => $t->nomor, 'dibuat_oleh' => $t->dibuat_oleh]);

        return $t->nomor;
    }

    private function ubahBayarTalangan(int $id, array $n, string $alasan): string
    {
        $b = PembayaranTalangan::findOrFail($id);
        Ditolak::bila($b->pembalik()->exists(), 'Pembayaran ini sudah dibatalkan, jadi tidak bisa diubah.');
        $nama = $this->buangBayarTalangan($id, $alasan);
        $this->talangan->bayar($b->talangan_id, $n['pokok'], $n['jasa'], $n['tanggal'], $n['akun'], $n['keterangan'] ?? null);

        return $nama;
    }

    private function ubahKas(int $id, array $n, string $alasan): string
    {
        $t = TransaksiKas::findOrFail($id);
        Ditolak::bila(! in_array($t->status, ['Diajukan', 'Selesai'], true), "Transaksi ini sudah {$t->status}.");
        $this->buangKas($id, $alasan);
        $baru = $this->kas->catat($t->tipe, $n['tanggal'], $n['akun'] ?? null, $n['lawan'] ?? null, $n['nominal'], $n['keterangan'], $t->bukti);
        if ($t->status === 'Selesai' && $baru->status === 'Diajukan') {
            $this->kas->putuskan($baru->id, true);
        }
        TransaksiKas::whereKey($baru->id)->update(['nomor' => $t->nomor, 'dibuat_oleh' => $t->dibuat_oleh]);

        return $t->nomor;
    }

    private function ubahRekonsiliasi(int $id, array $n, string $alasan): string
    {
        $r = Rekonsiliasi::findOrFail($id);
        $baru = $this->kas->rekonsiliasi($n['tanggal'], $n['kas'], $n['bank'], $n['keterangan'] ?? null);
        $r->update($baru->only(['tanggal', 'kas_buku', 'kas_fisik', 'bank_buku', 'bank_koran', 'catatan']));
        $baru->delete();

        return tgl($r->tanggal);
    }

    private function ubahJurnal(int $id, array $n, string $alasan): string
    {
        Ditolak::bila(Jurnal::where('membalik_id', $id)->exists(), 'Jurnal ini sudah dibatalkan, jadi tidak bisa diubah.');
        $nama = $this->buangJurnal($id, $alasan);
        $this->kas->jurnalUmum($n['tanggal'], $n['keterangan'], $n['referensi'] ?? null, $n['baris']);

        return $nama;
    }
}
