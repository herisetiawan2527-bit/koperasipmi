<?php

namespace App\Services;

use App\Models\Jurnal;
use App\Models\PembayaranTalangan;
use App\Models\Talangan;
use App\Support\Ditolak;
use App\Support\Hitung;
use App\Support\KodeAkun;
use Illuminate\Support\Carbon;

class TalanganService
{
    public function __construct(private Buku $buku, private Aturan $aturan) {}

    public function hitung(Talangan $t, string $tanggal): array
    {
        return Hitung::talangan($t->nominal, $t->jasa_persen, $t->jatuh_tempo, $tanggal, $t->pokok_dibayar, $t->jasa_dibayar);
    }

    public function ajukan(int $anggotaId, int $nominal, ?string $tanggal, ?string $akun, ?string $keperluan, string $metode = 'sekaligus_potong_gaji', ?int $potongan = null, ?string $catatan = null, array $ketentuan = []): Talangan
    {
        return $this->buku->transaksi(function () use ($anggotaId, $nominal, $tanggal, $akun, $keperluan, $metode, $potongan, $catatan, $ketentuan) {
            $a = $this->buku->anggotaAktif($anggotaId);
            $maks = $this->aturan->get('talangan_maks');
            Ditolak::bila($nominal < 10_000 || $nominal > $maks, 'Talangan harus antara '.rp(10_000).' dan '.rp($maks).'.');
            Ditolak::bila($a->talangan()->whereIn('status', ['Diajukan', 'Disetujui', 'Berjalan'])->exists(), "{$a->nama} masih memiliki talangan yang belum selesai.");
            Ditolak::bila(! isset(Talangan::METODE[$metode]), 'Pilih metode pengembalian.');
            Ditolak::bila($potongan !== null && $potongan > $nominal, 'Rencana potongan tidak boleh melebihi nominal talangan.');
            $tanggal = $this->buku->tanggal($tanggal, $a->tanggal_masuk, 'tanggal masuk');
            $t = Talangan::create([
                'nomor' => $this->buku->nomor('TLG', $tanggal), 'anggota_id' => $a->id, 'nominal' => $nominal, 'jasa_persen' => $this->aturan->get('jasa_talangan'),
                'hari' => $this->aturan->get('talangan_hari'), 'keperluan' => mb_substr($this->buku->alasan($keperluan), 0, 200), 'tanggal_ajukan' => $tanggal, 'metode' => $metode, 'rencana_potongan' => $metode === 'bertahap' ? ($potongan ?: null) : null, 'catatan' => mb_substr((string) $catatan, 0, 300),
                'akun_kode' => $this->buku->akunKas($akun), 'dibuat_oleh' => $this->buku->pelaku()->id, ...$ketentuan,
            ]);
            $this->buku->catat('talangan', "Mengajukan talangan {$t->nomor} {$a->nama} ".rp($nominal).'.');

            return $t;
        });
    }

    public function verifikasi(int $id): void
    {
        $this->buku->transaksi(function () use ($id) {
            $t = Talangan::findOrFail($id);
            Ditolak::bila($t->status !== 'Diajukan' || $t->tanggal_periksa, 'Talangan ini sudah diverifikasi atau diputuskan.');
            $t->update(['tanggal_periksa' => hari_ini()]);
            $this->buku->catat('talangan', "Memeriksa talangan {$t->nomor}.");
        });
    }

    public function putuskan(int $id, bool $setuju, ?string $alasan = null, ?string $tanggal = null): void
    {
        $this->buku->transaksi(function () use ($id, $setuju, $alasan, $tanggal) {
            $t = Talangan::findOrFail($id);
            Ditolak::bila($t->status !== 'Diajukan', "Talangan ini sudah {$t->status}.");
            $this->buku->pastikanBukanPengaju($t->dibuat_oleh);
            if ($setuju) {
                $this->buku->anggotaAktif($t->anggota_id);
            }
            $t->update([
                'status' => $setuju ? 'Disetujui' : 'Ditolak', 'diputuskan_oleh' => $this->buku->pelaku()->id,
                'tanggal_setuju' => $this->buku->tanggal($tanggal, $t->tanggal_ajukan, 'tanggal pengajuan'), 'alasan_tolak' => $setuju ? null : $this->buku->alasan($alasan),
            ]);
            $this->buku->catat('talangan', ($setuju ? 'Menyetujui' : 'Menolak')." talangan {$t->nomor}.");
        });
    }

    public function tarik(int $id, ?string $alasan): void
    {
        $this->buku->transaksi(function () use ($id, $alasan) {
            $t = Talangan::findOrFail($id);
            Ditolak::bila(! in_array($t->status, ['Diajukan', 'Disetujui'], true), "Talangan ini sudah {$t->status}.");
            $t->update(['status' => 'Dibatalkan', 'alasan_tolak' => $this->buku->alasan($alasan)]);
            $this->buku->catat('talangan', "Membatalkan pengajuan {$t->nomor}.");
        });
    }

    public function cairkan(int $id, ?string $tanggal, ?string $akun): void
    {
        $this->buku->transaksi(function () use ($id, $tanggal, $akun) {
            $t = Talangan::findOrFail($id);
            Ditolak::bila($t->status !== 'Disetujui', $t->status === 'Diajukan' ? 'Talangan ini belum disetujui Ketua.' : "Talangan ini sudah {$t->status}.");
            $a = $this->buku->anggotaAktif($t->anggota_id);
            $tanggal = $this->buku->tanggal($tanggal, $t->tanggal_setuju, 'tanggal persetujuan');
            $akun = $this->buku->akunKas($akun ?: $t->akun_kode);
            $this->buku->pastikanSaldo($akun, $t->nominal);
            $j = $this->buku->jurnal($tanggal, 'talangan', "Pencairan talangan {$t->nomor}, {$a->nama}", [[KodeAkun::PIUTANG_TALANGAN, $t->nominal, 0], [$akun, 0, $t->nominal]]);
            $t->update(['status' => 'Berjalan', 'tanggal_cair' => $tanggal, 'jatuh_tempo' => Carbon::parse($tanggal)->addDays($t->hari)->toDateString(), 'akun_kode' => $akun, 'jurnal_cair_id' => $j->id]);
            $this->buku->catat('talangan', "Mencairkan {$t->nomor} ".rp($t->nominal).'.');
        });
    }

    public function catatBayar(Talangan $t, int $pokok, int $jasa, string $tanggal, ?string $akun, int $jurnalId, ?int $membalik = null, string $keterangan = ''): void
    {
        PembayaranTalangan::create([
            'talangan_id' => $t->id, 'anggota_id' => $t->anggota_id, 'pokok' => $pokok, 'jasa' => $jasa, 'tanggal' => $tanggal,
            'akun_kode' => $akun, 'jurnal_id' => $jurnalId, 'membalik_id' => $membalik, 'keterangan' => mb_substr($keterangan, 0, 300),
            'sisa_sesudah' => $t->nominal - $t->pokok_dibayar - $pokok, 'user_id' => $this->buku->pelaku()->id,
        ]);
    }

    public function bayar(int $id, int $pokok, int $jasa, ?string $tanggal, ?string $akun, ?string $keterangan = null): Talangan
    {
        return $this->buku->transaksi(function () use ($id, $pokok, $jasa, $tanggal, $akun, $keterangan) {
            $t = Talangan::findOrFail($id);
            Ditolak::bila($t->status !== 'Berjalan', "Talangan ini sudah {$t->status}.");
            $a = $this->buku->anggotaAktif($t->anggota_id);
            $tanggal = $this->buku->tanggal($tanggal, $t->pembayaran()->max('tanggal') ?? $t->tanggal_cair, 'transaksi terakhir');
            $akun = $this->buku->akunKas($akun);
            $h = $this->hitung($t, $tanggal);
            Ditolak::bila($pokok < 0 || $jasa < 0 || $pokok + $jasa <= 0, 'Isi nominal pembayaran.');
            Ditolak::bila($pokok > $h['pokok'], 'Pokok yang tersisa hanya '.rp($h['pokok']).'.');
            Ditolak::bila($jasa > $h['jasa'], 'Jasa yang tersisa hanya '.rp($h['jasa']).'.');
            $pokokHabis = $pokok === $h['pokok'];
            Ditolak::bila($pokokHabis && $jasa < $h['jasa'], 'Jasa masih kurang '.rp($h['jasa'] - $jasa).' untuk melunasi talangan ini.');
            $j = $this->buku->jurnal($tanggal, 'bayar_talangan', "Pembayaran talangan {$t->nomor}, {$a->nama}", [[$akun, $pokok + $jasa, 0], [KodeAkun::PIUTANG_TALANGAN, 0, $pokok], [KodeAkun::JASA_TALANGAN, 0, $jasa]]);
            $this->catatBayar($t, $pokok, $jasa, $tanggal, $akun, $j->id, null, (string) $keterangan);
            $t->update(['pokok_dibayar' => $t->pokok_dibayar + $pokok, 'jasa_dibayar' => $t->jasa_dibayar + $jasa, ...($pokokHabis ? ['status' => 'Lunas', 'tanggal_lunas' => $tanggal] : [])]);
            $this->buku->catat('talangan', "Menerima pembayaran {$t->nomor} ".rp($pokok + $jasa).'.');

            return $t;
        });
    }

    public function batalkanBayar(int $id, ?string $alasan): void
    {
        $this->buku->transaksi(function () use ($id, $alasan) {
            $alasan = $this->buku->alasan($alasan);
            $b = PembayaranTalangan::findOrFail($id);
            $t = $b->talangan;
            $this->buku->anggotaAktif($t->anggota_id);
            Ditolak::bila($b->membalik_id || PembayaranTalangan::where('membalik_id', $id)->exists(), 'Pembayaran ini sudah pernah dibatalkan.');
            Ditolak::bila($t->pembayaran()->whereNull('membalik_id')->whereDoesntHave('pembalik')->max('id') !== $b->id, 'Batalkan dulu pembayaran yang lebih baru.');
            Ditolak::bila($t->status === 'Lunas' && Talangan::where('anggota_id', $t->anggota_id)->whereIn('status', ['Diajukan', 'Disetujui', 'Berjalan'])->exists(), 'Anggota sudah punya talangan baru.');
            $j = $this->buku->balik(Jurnal::findOrFail($b->jurnal_id), $alasan);
            $this->catatBayar($t, -$b->pokok, -$b->jasa, $j->tanggal, $b->akun_kode, $j->id, $b->id);
            $t->update(['status' => 'Berjalan', 'tanggal_lunas' => null, 'pokok_dibayar' => $t->pokok_dibayar - $b->pokok, 'jasa_dibayar' => $t->jasa_dibayar - $b->jasa]);
            $this->buku->catat('talangan', "Membatalkan pembayaran {$t->nomor}: $alasan");
        });
    }

    public function batalkanCair(int $id, ?string $alasan): void
    {
        $this->buku->transaksi(function () use ($id, $alasan) {
            $alasan = $this->buku->alasan($alasan);
            $t = Talangan::findOrFail($id);
            $this->buku->anggotaAktif($t->anggota_id);
            Ditolak::bila($t->status !== 'Berjalan', "Talangan ini sudah {$t->status}.");
            Ditolak::bila($t->pokok_dibayar + $t->jasa_dibayar > 0, 'Batalkan dulu semua pembayaran talangan ini.');
            $this->buku->balik(Jurnal::findOrFail($t->jurnal_cair_id), $alasan);
            $t->update(['status' => 'Dibatalkan', 'alasan_tolak' => $alasan]);
            $this->buku->catat('talangan', "Membatalkan pencairan {$t->nomor}: $alasan");
        });
    }
}
