<?php

namespace App\Services;

use App\Models\Akun;
use App\Models\Anggota;
use App\Models\AnggotaKeluar;
use App\Models\JenisSimpanan;
use App\Models\Pinjaman;
use App\Models\Talangan;
use App\Models\Topup;
use App\Models\User;
use App\Support\Ditolak;
use App\Support\Hitung;
use App\Support\KodeAkun;
use Illuminate\Support\Facades\DB;

/** Anggota keluar: diajukan, disetujui Ketua, lalu diselesaikan. Angka dihitung ulang dari pembukuan di setiap tahap. */
class KeluarService
{
    public function __construct(private Buku $buku, private SimpananService $simpanan, private PinjamanService $pinjaman, private TalanganService $talangan, private ShuService $shu) {}

    /** SHU tahun berjalan adalah perkiraan, jadi nilainya dikunci sejak disetujui ($shuTetap). */
    public function hitung(Anggota $a, string $tanggal, int $lain = 0, string $lainKet = '', ?int $shuTetap = null): array
    {
        $saldo = $this->simpanan->saldo($a->id);
        $simpanan = JenisSimpanan::orderBy('id')->get()->filter(fn ($j) => ($saldo[$j->id] ?? 0) > 0)
            ->map(fn ($j) => ['jenis_id' => $j->id, 'nama' => $j->nama, 'akun' => $j->akun_kode, 'nominal' => $saldo[$j->id]])->values()->all();
        $pinjaman = $a->pinjaman()->where('status', 'Berjalan')->get()->map(function ($p) {
            $h = Hitung::pelunasan($p->sisa_pokok, $p->jasa_bulanan, $p->tenor, $p->angsuran_dibayar);

            return ['id' => $p->id, 'nomor' => $p->nomor, 'pokok' => $h['pokok'], 'jasa' => $h['jasa']];
        })->all();
        $talangan = $a->talangan()->where('status', 'Berjalan')->get()->map(function ($t) use ($tanggal) {
            $h = $this->talangan->hitung($t, $tanggal);

            return ['id' => $t->id, 'nomor' => $t->nomor, 'pokok' => $h['pokok'], 'jasa' => $h['jasa']];
        })->all();
        $shu = $shuTetap ?? $this->shu->untukKeluar($a, $tanggal);
        $hak = array_sum(array_column($simpanan, 'nominal')) + $shu;
        $utang = array_merge($pinjaman, $talangan);
        $kewajiban = array_sum(array_column($utang, 'pokok')) + array_sum(array_column($utang, 'jasa')) + $lain;

        return ['simpanan' => $simpanan, 'pinjaman' => $pinjaman, 'talangan' => $talangan, 'lain' => $lain, 'lain_ket' => $lainKet, 'shu' => $shu, 'hak' => $hak, 'kewajiban' => $kewajiban, 'bersih' => $hak - $kewajiban];
    }

    /** Pemeriksaan yang sama dipakai saat pratinjau, pengajuan, persetujuan, dan pembayaran. */
    public function periksa(Anggota $a, string $tanggal): void
    {
        Ditolak::bila($a->status !== 'Aktif', "{$a->nama} sudah berstatus {$a->status}.");
        Ditolak::bila($this->shu->sudahSah((int) substr($tanggal, 0, 4)), 'SHU tahun '.substr($tanggal, 0, 4).' sudah disahkan. Pakai tanggal keluar di tahun berikutnya.');
        $menunggu = ['Diajukan', 'Disetujui'];
        Ditolak::bila($a->pinjaman()->whereIn('status', $menunggu)->exists(), "{$a->nama} masih punya pengajuan pinjaman yang belum selesai.");
        Ditolak::bila($a->talangan()->whereIn('status', $menunggu)->exists(), "{$a->nama} masih punya pengajuan talangan yang belum selesai.");
        Ditolak::bila(Topup::where('anggota_id', $a->id)->whereIn('status', Topup::TERBUKA)->exists(), "{$a->nama} masih punya pengajuan top up yang belum diputuskan.");
        Ditolak::bila(DB::table('pencairan_item as i')->join('pencairan as p', 'p.id', '=', 'i.pencairan_id')->where(['p.status' => 'Diajukan', 'i.anggota_id' => $a->id])->exists(), "{$a->nama} masih punya pengajuan pencairan tabungan.");
        $akhir = max(
            $a->simpanan()->max('tanggal') ?? '', DB::table('pembayaran_pinjaman')->where('anggota_id', $a->id)->max('tanggal') ?? '',
            DB::table('pembayaran_talangan')->where('anggota_id', $a->id)->max('tanggal') ?? '', $a->pinjaman()->max('tanggal_cair') ?? '', $a->talangan()->max('tanggal_cair') ?? '',
        );
        Ditolak::bila($akhir > $tanggal, 'Masih ada transaksi pada '.tgl($akhir).', sesudah tanggal keluar. Pakai tanggal yang sama atau sesudahnya.');
    }

    private function jejak(?array $lama, string $status, string $catatan): array
    {
        return [...($lama ?? []), ['status' => $status, 'catatan' => $catatan, 'oleh' => $this->buku->pelaku()->name, 'waktu' => now()->toDateTimeString()]];
    }

    private function angka(array $h): array
    {
        return ['rincian' => $h, 'shu' => $h['shu'], 'hak' => $h['hak'], 'kewajiban' => $h['kewajiban'], 'bersih' => $h['bersih']];
    }

    public function ajukan(int $anggotaId, ?string $tanggal, ?string $alasan, int $lain = 0, ?string $lainKet = null, ?string $akun = null, ?string $lainAkun = null): AnggotaKeluar
    {
        return $this->buku->transaksi(function () use ($anggotaId, $tanggal, $alasan, $lain, $lainKet, $akun, $lainAkun) {
            $a = $this->buku->anggotaAktif($anggotaId);
            $tanggal = $this->buku->tanggal($tanggal, $a->tanggal_masuk, 'tanggal masuk');
            $alasan = $this->buku->alasan($alasan);
            $this->periksa($a, $tanggal);
            Ditolak::bila($lain < 0, 'Kewajiban lain tidak boleh minus.');
            Ditolak::bila($lain > 0 && mb_strlen(trim((string) $lainKet)) < 3, 'Jelaskan kewajiban lain itu untuk apa.');
            $lainAkun = $lainAkun ?: KodeAkun::PENDAPATAN_LAIN;
            Ditolak::bila($lain > 0 && ! Akun::where(['kode' => $lainAkun, 'kelompok' => 'pendapatan', 'aktif' => true])->whereNotIn('kode', KodeAkun::TERKUNCI)->exists(), 'Akun kewajiban lain harus akun pendapatan yang aktif.');
            $h = [...$this->hitung($a, $tanggal, $lain, (string) $lainKet), 'lain_akun' => $lainAkun];
            $k = AnggotaKeluar::create([
                'nomor' => $this->buku->nomor('KLR', $tanggal), 'anggota_id' => $a->id, 'tanggal_keluar' => $tanggal, 'alasan' => $alasan,
                ...$this->angka([...$h, 'shu_otomatis' => $h['shu']]), 'akun_kode' => $this->buku->akunKas($akun), 'dibuat_oleh' => $this->buku->pelaku()->id,
                'riwayat' => $this->jejak([], 'Diajukan', $alasan),
            ]);
            $this->buku->catat('keluar', "Mengajukan {$a->nama} keluar, hak bersih ".rp($k->bersih).'.');

            return $k;
        });
    }

    /** Ketua boleh mengoreksi SHU berjalan dengan alasan tertulis. */
    public function putuskan(int $id, bool $setuju, ?string $alasan = null, ?int $shu = null, ?string $alasanShu = null, ?string $catatan = null): AnggotaKeluar
    {
        return $this->buku->transaksi(function () use ($id, $setuju, $alasan, $shu, $alasanShu, $catatan) {
            $k = AnggotaKeluar::with('anggota')->findOrFail($id);
            Ditolak::bila($k->status !== 'Diajukan', "Pengajuan ini sudah {$k->status}.");
            $this->buku->pastikanBukanPengaju($k->dibuat_oleh);
            $ubah = ['diputuskan_oleh' => $this->buku->pelaku()->id];
            if ($setuju) {
                $this->periksa($k->anggota, $k->tanggal_keluar);
                $h = $this->hitung($k->anggota, $k->tanggal_keluar, $k->rincian['lain'], $k->rincian['lain_ket']);
                $otomatis = $h['shu'];
                if ($shu !== null && $shu !== $otomatis) {
                    Ditolak::bila($shu < 0 || $k->anggota->jenis === 'Penabung', 'SHU koreksi tidak valid untuk anggota ini.');
                    $alasanShu = $this->buku->alasan($alasanShu);
                    $h = $this->hitung($k->anggota, $k->tanggal_keluar, $k->rincian['lain'], $k->rincian['lain_ket'], $shu);
                } else {
                    $alasanShu = null;
                }
                $h += ['lain_akun' => $k->rincian['lain_akun'] ?? KodeAkun::PENDAPATAN_LAIN, 'shu_otomatis' => $otomatis];
                $ubah += ['status' => 'Disetujui', 'catatan' => null, 'alasan_shu' => $alasanShu, 'riwayat' => $this->jejak($k->riwayat, 'Disetujui', trim((string) $catatan) ?: 'Disetujui Ketua'), ...$this->angka($h)];
            } else {
                $ubah += ['status' => 'Ditolak', 'catatan' => $this->buku->alasan($alasan), 'riwayat' => $this->jejak($k->riwayat, 'Ditolak', $alasan)];
            }
            $k->update($ubah);
            $this->buku->catat('keluar', ($setuju ? 'Menyetujui' : 'Menolak')." {$k->nomor} {$k->anggota->nama}, hak bersih ".rp($k->bersih).'.');

            return $k;
        });
    }

    public function batalkan(int $id, ?string $alasan): void
    {
        $this->buku->transaksi(function () use ($id, $alasan) {
            $k = AnggotaKeluar::with('anggota')->findOrFail($id);
            Ditolak::bila(! in_array($k->status, AnggotaKeluar::TERBUKA, true), "Pengajuan ini sudah {$k->status}.");
            $u = $this->buku->pelaku();
            Ditolak::bila($k->status === 'Disetujui' && ! $u->boleh('keanggotaan_keluar.setujui'), 'Pengajuan yang sudah disetujui hanya bisa dibatalkan Ketua.');
            $k->update(['status' => 'Dibatalkan', 'catatan' => $this->buku->alasan($alasan), 'riwayat' => $this->jejak($k->riwayat, 'Dibatalkan', $alasan)]);
            $this->buku->catat('keluar', "Membatalkan {$k->nomor}. {$k->anggota->nama} tetap menjadi anggota.");
        });
    }

    /** Mengembalikan false bila angka berubah sejak disetujui dan pengajuan dikirim lagi ke Ketua. */
    public function selesaikan(int $id, ?string $tanggal, ?string $akun, bool $kekuranganDiterima = false, ?string $referensi = null, ?string $catatan = null): bool
    {
        return $this->buku->transaksi(function () use ($id, $tanggal, $akun, $kekuranganDiterima, $referensi, $catatan) {
            $k = AnggotaKeluar::with('anggota')->findOrFail($id);
            Ditolak::bila($k->status !== 'Disetujui', $k->status === 'Diajukan' ? 'Pengajuan ini belum disetujui Ketua.' : "Pengajuan ini sudah {$k->status}.");
            $a = $k->anggota;
            $tanggal = $this->buku->tanggal($tanggal, $k->tanggal_keluar, 'tanggal keluar');
            $akun = $this->buku->akunKas($akun ?: $k->akun_kode);
            $this->periksa($a, $k->tanggal_keluar);
            $h = $this->hitung($a, $k->tanggal_keluar, $k->rincian['lain'], $k->rincian['lain_ket'], $k->shu);
            if ($h['hak'] !== $k->hak || $h['kewajiban'] !== $k->kewajiban) {
                $sebab = 'Saldo berubah setelah disetujui. Hak bersih dari '.rp($k->bersih).' menjadi '.rp($h['bersih']).'.';
                $h += ['lain_akun' => $k->rincian['lain_akun'] ?? KodeAkun::PENDAPATAN_LAIN, 'shu_otomatis' => $k->rincian['shu_otomatis'] ?? $k->shu];
                $k->update(['status' => 'Diajukan', 'diputuskan_oleh' => null, 'catatan' => $sebab, 'riwayat' => $this->jejak($k->riwayat, 'Diajukan', $sebab), ...$this->angka($h)]);
                $this->buku->catat('keluar', "{$k->nomor} dikembalikan ke Ketua karena saldo berubah.");

                return false;
            }
            Ditolak::bila($h['bersih'] < 0 && ! $kekuranganDiterima, "{$a->nama} masih kurang ".rp(-$h['bersih']).'. Centang bahwa kekurangan sudah diterima.');
            if ($h['bersih'] > 0) {
                $this->buku->pastikanSaldo($akun, $h['bersih']);
            }

            $jurnal = null;
            if ($h['hak'] > 0 || $h['kewajiban'] > 0) {
                $jenis = JenisSimpanan::whereIn('id', array_column($h['simpanan'], 'jenis_id'))->get()->keyBy('id');
                $jurnal = $this->buku->jurnal($tanggal, 'anggota_keluar', "Penyelesaian anggota keluar {$k->nomor}, {$a->nama}", [
                    ...array_map(fn ($s) => [$jenis[$s['jenis_id']]->akun_kode, $s['nominal'], 0], $h['simpanan']),
                    [KodeAkun::SHU_BERJALAN, $h['shu'], 0], [KodeAkun::PIUTANG, 0, array_sum(array_column($h['pinjaman'], 'pokok'))], [KodeAkun::JASA, 0, array_sum(array_column($h['pinjaman'], 'jasa'))],
                    [KodeAkun::PIUTANG_TALANGAN, 0, array_sum(array_column($h['talangan'], 'pokok'))], [KodeAkun::JASA_TALANGAN, 0, array_sum(array_column($h['talangan'], 'jasa'))],
                    [$k->rincian['lain_akun'] ?? KodeAkun::PENDAPATAN_LAIN, 0, $h['lain']], [$akun, max(0, -$h['bersih']), max(0, $h['bersih'])],
                ], null, $referensi);
                foreach ($h['pinjaman'] as $p) {
                    $this->pinjaman->tutup(Pinjaman::findOrFail($p['id']), 'keluar', $p['jasa'], $tanggal, null, $jurnal->id);
                }
                foreach ($h['talangan'] as $x) {
                    $t = Talangan::findOrFail($x['id']);
                    $this->talangan->catatBayar($t, $x['pokok'], $x['jasa'], $tanggal, null, $jurnal->id);
                    $t->update(['pokok_dibayar' => $t->nominal, 'jasa_dibayar' => $t->jasa_dibayar + $x['jasa'], 'status' => 'Lunas', 'tanggal_lunas' => $tanggal]);
                }
                foreach ($h['simpanan'] as $s) {
                    $this->simpanan->catat($a, $jenis[$s['jenis_id']], 'keluar', $s['nominal'], $tanggal, $jurnal, 'anggota_keluar', $akun, "Penyelesaian keluar {$k->nomor}");
                }
            }
            $a->update(['status' => 'Keluar', 'tanggal_keluar' => $k->tanggal_keluar]);
            // Akun login ikut dinonaktifkan, tetapi Super Admin aktif terakhir dibiarkan agar aplikasi tetap bisa diurus.
            $adminLain = User::where(['peran_id' => 'super_admin', 'aktif' => true])->where(fn ($q) => $q->whereNull('anggota_id')->orWhere('anggota_id', '<>', $a->id))->exists();
            User::where('anggota_id', $a->id)->when(! $adminLain, fn ($q) => $q->where('peran_id', '<>', 'super_admin'))->update(['aktif' => false]);
            $k->update(['status' => 'Selesai', 'akun_kode' => $akun, 'referensi' => mb_substr((string) $referensi, 0, 80) ?: null, 'catatan_bayar' => mb_substr((string) $catatan, 0, 300) ?: null,
                'dibayar_oleh' => $this->buku->pelaku()->id, 'riwayat' => $this->jejak($k->riwayat, 'Selesai', trim((string) $catatan) ?: 'Pembayaran selesai dan jurnal dibuat'), 'tanggal_bayar' => $tanggal, 'jurnal_id' => $jurnal?->id]);
            $this->buku->catat('keluar', "Menyelesaikan {$k->nomor} {$a->nama}, hak bersih ".rp($h['bersih']).'.');

            return true;
        });
    }
}
