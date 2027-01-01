<?php

namespace App\Services;

use App\Models\Anggota;
use App\Models\JenisSimpanan;
use App\Models\Jurnal;
use App\Models\Pencairan;
use App\Models\RiwayatJenis;
use App\Models\TransaksiSimpanan;
use App\Support\Ditolak;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class SimpananService
{
    public function __construct(private Buku $buku) {}

    /** Saldo satu anggota per jenis simpanan: [jenis_id => saldo]. */
    public function saldo(int $anggotaId, ?string $sampai = null): Collection
    {
        return TransaksiSimpanan::where('anggota_id', $anggotaId)->when($sampai, fn ($q) => $q->where('tanggal', '<=', $sampai))
            ->groupBy('jenis_simpanan_id')->selectRaw("jenis_simpanan_id, SUM(IF(arah = 'masuk', nominal, -nominal)) as saldo")
            ->pluck('saldo', 'jenis_simpanan_id')->map(fn ($n) => (int) $n);
    }

    public function catat(Anggota $a, JenisSimpanan $j, string $arah, int $nominal, string $tanggal, Jurnal $jurnal, string $sumber, string $lawan, string $keterangan = '', ?string $kunci = null, ?int $membalik = null): TransaksiSimpanan
    {
        return TransaksiSimpanan::create([
            'anggota_id' => $a->id, 'jenis_simpanan_id' => $j->id, 'jurnal_id' => $jurnal->id, 'arah' => $arah, 'nominal' => $nominal, 'tanggal' => $tanggal,
            'sumber' => $sumber, 'akun_lawan' => $lawan, 'keterangan' => mb_substr($keterangan, 0, 300), 'kunci_setoran' => $kunci, 'membalik_id' => $membalik, 'user_id' => $this->buku->pelaku()->id,
        ]);
    }

    /**
     * Setoran satu atau banyak anggota sekaligus. Satu yang gagal membatalkan semuanya.
     *
     * @param  array<int,int>  $setoran  [anggota_id => nominal]
     */
    public function setor(int $jenisId, array $setoran, ?string $tanggal, ?string $periode, ?string $akun, ?string $keterangan = null): int
    {
        return $this->buku->transaksi(function () use ($jenisId, $setoran, $tanggal, $periode, $akun, $keterangan) {
            $tanggal = $this->buku->tanggal($tanggal);
            $periode = $periode ?: substr($tanggal, 0, 7);
            Ditolak::bila(! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $periode), 'Periode setoran tidak valid.');
            $akun = $this->buku->akunKas($akun);
            $jenis = JenisSimpanan::findOrFail($jenisId);
            Ditolak::bila(! $jenis->aktif, "{$jenis->nama} sudah tidak dipakai.");
            $setoran = array_filter(array_map(angka(...), $setoran));
            Ditolak::bila(! $setoran, 'Pilih anggota dan isi nominal setoran.');
            $total = 0;
            foreach ($setoran as $id => $nominal) {
                $a = $this->buku->anggotaAktif($id);
                Ditolak::bila($a->jenis === 'Penabung' && ($jenis->kategori === 'ekuitas' || $jenis->hanya_aktif), "{$a->nama} adalah Penabung, jadi tidak menyetor {$jenis->nama}.");
                Ditolak::bila($tanggal < $a->tanggal_masuk, "Tanggal setoran sebelum {$a->nama} masuk koperasi.");
                $sekali = $jenis->frekuensi === 'sekali';
                $kunci = "{$a->id}:{$jenis->id}:".($sekali ? 'sekali' : $periode);
                Ditolak::bila(TransaksiSimpanan::where('kunci_setoran', $kunci)->exists(), "{$a->nama} sudah menyetor {$jenis->nama}".($sekali ? '.' : ' untuk '.tgl("$periode-01", 'F Y').'.'));
                $ket = trim((string) $keterangan) ?: $jenis->nama.($sekali ? '' : ' '.tgl("$periode-01", 'F Y'));
                $jurnal = $this->buku->jurnal($tanggal, 'simpanan', "Setoran {$jenis->nama} ".($sekali ? '' : tgl("$periode-01", 'F Y').' ')."{$a->nama}", [[$akun, $nominal, 0], [$jenis->akun_kode, 0, $nominal]]);
                $this->catat($a, $jenis, 'masuk', $nominal, $tanggal, $jurnal, 'setoran', $akun, $ket, $kunci);
                $total += $nominal;
            }
            $this->buku->catat('simpanan', count($setoran)." setoran {$jenis->nama} sebesar ".rp($total).'.');

            return $total;
        });
    }

    public function batalkanSetoran(int $id, ?string $alasan): void
    {
        $this->buku->transaksi(function () use ($id, $alasan) {
            $alasan = $this->buku->alasan($alasan);
            $t = TransaksiSimpanan::findOrFail($id);
            Ditolak::bila($t->sumber !== 'setoran', 'Hanya setoran yang bisa dibatalkan dari sini.');
            $a = $this->buku->anggotaAktif($t->anggota_id);
            Ditolak::bila(TransaksiSimpanan::where('membalik_id', $id)->exists(), 'Setoran ini sudah pernah dibatalkan.');
            Ditolak::bila(($this->saldo($a->id)[$t->jenis_simpanan_id] ?? 0) < $t->nominal, 'Saldo simpanan sudah dipakai, jadi setoran ini tidak bisa dibatalkan.');
            $jurnal = $this->buku->balik($t->jurnal, $alasan);
            $t->update(['kunci_setoran' => null]);
            $this->catat($a, $t->jenis, 'keluar', $t->nominal, $jurnal->tanggal, $jurnal, 'pembatalan', $t->akun_lawan, "Pembatalan: $alasan", null, $t->id);
            $this->buku->catat('simpanan', "Membatalkan setoran {$t->jenis->nama} {$a->nama} ".rp($t->nominal).": $alasan");
        });
    }

    /** @param array<int,int> $item [anggota_id => nominal] */
    public function ajukanPencairan(int $jenisId, array $item, ?string $tanggal, ?string $akun, ?string $keterangan): Pencairan
    {
        return $this->buku->transaksi(function () use ($jenisId, $item, $tanggal, $akun, $keterangan) {
            $tanggal = $this->buku->tanggal($tanggal);
            $this->buku->pastikanPeriode($tanggal);
            $jenis = JenisSimpanan::findOrFail($jenisId);
            Ditolak::bila($jenis->kategori !== 'kewajiban', "{$jenis->nama} hanya bisa diambil saat anggota keluar atau menjadi Penabung.");
            $item = array_filter(array_map(angka(...), $item));
            Ditolak::bila(! $item, 'Pilih anggota dan isi nominal pencairan.');
            foreach ($item as $id => $nominal) {
                $this->periksaPencairan($this->buku->anggotaAktif($id), $jenis, $nominal);
            }
            $p = Pencairan::create([
                'nomor' => $this->buku->nomor('CAIR', $tanggal), 'jenis_simpanan_id' => $jenis->id, 'akun_kode' => $this->buku->akunKas($akun), 'tanggal' => $tanggal,
                'total' => array_sum($item), 'keterangan' => mb_substr((string) $keterangan, 0, 300), 'dibuat_oleh' => $this->buku->pelaku()->id,
            ]);
            DB::table('pencairan_item')->insert(array_map(fn ($id, $n) => ['pencairan_id' => $p->id, 'anggota_id' => $id, 'nominal' => $n], array_keys($item), $item));
            $this->buku->catat('simpanan', "Mengajukan pencairan {$p->nomor} ".rp($p->total).'.');

            return $p;
        });
    }

    private function periksaPencairan(Anggota $a, JenisSimpanan $j, int $nominal, ?int $kecuali = null): void
    {
        $saldo = $this->saldo($a->id)[$j->id] ?? 0;
        $tertahan = (int) DB::table('pencairan_item as i')->join('pencairan as p', 'p.id', '=', 'i.pencairan_id')
            ->where(['p.status' => 'Diajukan', 'p.jenis_simpanan_id' => $j->id, 'i.anggota_id' => $a->id])->when($kecuali, fn ($q) => $q->where('p.id', '<>', $kecuali))->sum('i.nominal');
        Ditolak::bila($saldo - $tertahan < $nominal, "Saldo {$j->nama} {$a->nama} yang bisa dicairkan hanya ".rp($saldo - $tertahan).'.');
    }

    public function putuskanPencairan(int $id, bool $setuju, ?string $alasan = null): void
    {
        $this->buku->transaksi(function () use ($id, $setuju, $alasan) {
            $p = Pencairan::with('jenis', 'item')->findOrFail($id);
            Ditolak::bila($p->status !== 'Diajukan', "Pencairan ini sudah {$p->status}.");
            $this->buku->pastikanBukanPengaju($p->dibuat_oleh);
            $ubah = ['status' => $setuju ? 'Selesai' : 'Ditolak', 'diputuskan_oleh' => $this->buku->pelaku()->id];
            if ($setuju) {
                $this->buku->pastikanSaldo($p->akun_kode, $p->total);
                $jurnal = $this->buku->jurnal($p->tanggal, 'pencairan', "Pencairan {$p->jenis->nama} {$p->nomor}", [[$p->jenis->akun_kode, $p->total, 0], [$p->akun_kode, 0, $p->total]]);
                foreach ($p->item as $i) {
                    $a = $this->buku->anggotaAktif($i->anggota_id);
                    $this->periksaPencairan($a, $p->jenis, $i->nominal, $p->id);
                    $this->catat($a, $p->jenis, 'keluar', $i->nominal, $p->tanggal, $jurnal, 'pencairan', $p->akun_kode, "Pencairan {$p->nomor}");
                }
                $ubah['jurnal_id'] = $jurnal->id;
            } else {
                $ubah['alasan_tolak'] = $this->buku->alasan($alasan);
            }
            $p->update($ubah);
            $this->buku->catat('simpanan', ($setuju ? 'Menyetujui' : 'Menolak')." pencairan {$p->nomor}.");
        });
    }

    /** Membalik pencairan yang sudah dibayarkan; saldo tabungan setiap anggota kembali. */
    public function batalkanPencairan(int $id, ?string $alasan): void
    {
        $this->buku->transaksi(function () use ($id, $alasan) {
            $alasan = $this->buku->alasan($alasan);
            $p = Pencairan::with('jenis', 'item')->findOrFail($id);
            Ditolak::bila(! in_array($p->status, ['Diajukan', 'Selesai'], true), "Pencairan ini sudah {$p->status}.");
            if ($p->status === 'Selesai') {
                $asal = Jurnal::findOrFail($p->jurnal_id);
                $jurnal = $this->buku->balik($asal, $alasan);
                foreach (TransaksiSimpanan::where(['jurnal_id' => $asal->id, 'sumber' => 'pencairan'])->get() as $t) {
                    $this->catat($this->buku->anggotaAktif($t->anggota_id), $p->jenis, 'masuk', $t->nominal, $jurnal->tanggal, $jurnal, 'pembatalan', $p->akun_kode, "Pembatalan {$p->nomor}: $alasan", null, $t->id);
                }
            }
            $p->update(['status' => 'Dibatalkan', 'alasan_tolak' => $alasan]);
            $this->buku->catat('simpanan', "Membatalkan pencairan {$p->nomor}: $alasan");
        });
    }

    /** Anggota Aktif menjadi Penabung: simpanan pokok dan wajib dikembalikan tunai atau dipindah ke tabungan. */
    public function jadiPenabung(int $anggotaId, ?string $tanggal, ?string $alasan, string $metode, ?string $akun, ?int $tabunganId): void
    {
        $this->buku->transaksi(function () use ($anggotaId, $tanggal, $alasan, $metode, $akun, $tabunganId) {
            $a = $this->buku->anggotaAktif($anggotaId);
            $tanggal = $this->buku->tanggal($tanggal, $a->tanggal_masuk, 'tanggal masuk');
            $alasan = $this->buku->alasan($alasan);
            Ditolak::bila($a->jenis !== 'Aktif', "{$a->nama} sudah menjadi Penabung.");
            $this->pastikanTanpaPinjaman($a);
            $akhir = TransaksiSimpanan::where('anggota_id', $a->id)->max('tanggal');
            Ditolak::bila($akhir && $akhir > $tanggal, 'Ada simpanan sesudah tanggal ini. Pilih tanggal '.tgl($akhir).' atau sesudahnya.');
            $saldo = $this->saldo($a->id);
            $ekuitas = JenisSimpanan::where('kategori', 'ekuitas')->get()->filter(fn ($j) => ($saldo[$j->id] ?? 0) > 0);
            $total = $ekuitas->sum(fn ($j) => $saldo[$j->id]);
            if ($total > 0) {
                $tujuan = null;
                if ($metode === 'tabungan') {
                    $tujuan = JenisSimpanan::where('kategori', 'kewajiban')->find($tabunganId) ?? throw new Ditolak('Pilih tabungan tujuan.');
                    $lawan = $tujuan->akun_kode;
                } else {
                    $lawan = $this->buku->akunKas($akun);
                    $this->buku->pastikanSaldo($lawan, $total);
                }
                $jurnal = $this->buku->jurnal($tanggal, 'ubah_jenis', "Pengembalian simpanan {$a->nama} menjadi Penabung", [
                    ...$ekuitas->map(fn ($j) => [$j->akun_kode, $saldo[$j->id], 0])->values(), [$lawan, 0, $total],
                ]);
                foreach ($ekuitas as $j) {
                    $this->catat($a, $j, 'keluar', $saldo[$j->id], $tanggal, $jurnal, 'ubah_jenis', $lawan, 'Menjadi Penabung');
                }
                if ($tujuan) {
                    $this->catat($a, $tujuan, 'masuk', $total, $tanggal, $jurnal, 'ubah_jenis', $lawan, 'Pindahan simpanan pokok dan wajib');
                }
            }
            // Setoran "sekali" harus bisa disetor lagi bila kelak kembali menjadi Aktif.
            TransaksiSimpanan::where('anggota_id', $a->id)->whereIn('jenis_simpanan_id', $ekuitas->pluck('id'))->where('kunci_setoran', 'like', '%:sekali')->update(['kunci_setoran' => null]);
            $this->catatJenis($a, 'Penabung', $tanggal, $alasan);
        });
    }

    public function jadiAktif(int $anggotaId, ?string $tanggal, ?string $alasan): void
    {
        $this->buku->transaksi(function () use ($anggotaId, $tanggal, $alasan) {
            $a = $this->buku->anggotaAktif($anggotaId);
            Ditolak::bila($a->jenis !== 'Penabung', "{$a->nama} sudah menjadi anggota Aktif.");
            $this->catatJenis($a, 'Aktif', $this->buku->tanggal($tanggal, $a->tanggal_masuk, 'tanggal masuk'), $this->buku->alasan($alasan));
        });
    }

    private function catatJenis(Anggota $a, string $baru, string $tanggal, string $alasan): void
    {
        $this->buku->pastikanPeriode($tanggal);
        $akhir = RiwayatJenis::where('anggota_id', $a->id)->max('tanggal');
        Ditolak::bila($akhir && $akhir > $tanggal, 'Perubahan jenis terakhir terjadi sesudah tanggal ini.');
        RiwayatJenis::create(['anggota_id' => $a->id, 'jenis_lama' => $a->jenis, 'jenis_baru' => $baru, 'tanggal' => $tanggal, 'alasan' => $alasan, 'user_id' => $this->buku->pelaku()->id]);
        $a->update(['jenis' => $baru]);
        $this->buku->catat('anggota', "{$a->nama} menjadi $baru: $alasan");
    }

    public function pastikanTanpaPinjaman(Anggota $a): void
    {
        Ditolak::bila($a->pinjaman()->whereIn('status', ['Diajukan', 'Disetujui', 'Berjalan'])->exists(), "{$a->nama} masih punya pinjaman atau pengajuan pinjaman.");
        Ditolak::bila($a->talangan()->whereIn('status', ['Diajukan', 'Disetujui', 'Berjalan'])->exists(), "{$a->nama} masih punya talangan atau pengajuan talangan.");
    }
}
