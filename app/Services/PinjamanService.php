<?php

namespace App\Services;

use App\Models\Anggota;
use App\Models\Jurnal;
use App\Models\PembayaranPinjaman;
use App\Models\Pinjaman;
use App\Models\Topup;
use App\Support\Ditolak;
use App\Support\Hitung;
use App\Support\KodeAkun;
use Illuminate\Support\Facades\DB;

class PinjamanService
{
    private const TERBUKA = ['Diajukan', 'Disetujui', 'Berjalan'];

    public function __construct(private Buku $buku, private Aturan $aturan) {}

    private function periksaPokokTenor(int $pokok, int $tenor): void
    {
        $maks = $this->aturan->get('pinjaman_maks');
        $tenorMaks = $this->aturan->get('tenor_maks');
        Ditolak::bila($pokok < 100_000, 'Pinjaman paling sedikit '.rp(100_000).'.');
        Ditolak::bila($pokok > $maks, 'Pinjaman paling banyak '.rp($maks).'.');
        $tenorMin = $this->aturan->get('tenor_min');
        Ditolak::bila($tenor < $tenorMin || $tenor > $tenorMaks, "Tenor harus $tenorMin sampai $tenorMaks bulan.");
    }

    private function peminjam(int $id): Anggota
    {
        $a = $this->buku->anggotaAktif($id);
        Ditolak::bila($a->jenis === 'Penabung', "{$a->nama} adalah Penabung, jadi tidak bisa meminjam.");

        return $a;
    }

    private function buat(Anggota $a, int $pokok, int $tenor, string $tanggal, string $akun, ?string $keperluan, array $tambahan = []): Pinjaman
    {
        // Koreksi pinjaman lama membawa jasa dan pembulatannya sendiri, supaya tidak ikut aturan yang berubah kemudian.
        $jasa = $tambahan['jasa_persen'] ?? $this->aturan->get('jasa_pinjaman');
        $bulat = (int) ($tambahan['bulat'] ?? $this->aturan->get('bulat_pokok'));
        $h = Hitung::angsuran($pokok, $tenor, $jasa, $bulat);

        return Pinjaman::create([
            'nomor' => $this->buku->nomor('PJM', $tanggal), 'anggota_id' => $a->id, 'pokok' => $pokok, 'tenor' => $tenor, 'jasa_persen' => $jasa, 'bulat' => $bulat,
            'pokok_bulanan' => $h['pokok_bulanan'], 'jasa_bulanan' => $h['jasa_bulanan'], 'sisa_pokok' => $pokok, 'tanggal_ajukan' => $tanggal,
            'akun_kode' => $akun, 'keperluan' => mb_substr((string) $keperluan, 0, 300), 'dibuat_oleh' => $this->buku->pelaku()->id, ...$tambahan,
        ]);
    }

    /** @param array{jasa_persen?:float,bulat?:int} $ketentuan ketentuan asal, hanya untuk koreksi */
    public function ajukan(int $anggotaId, int $pokok, int $tenor, ?string $tanggal, ?string $akun, ?string $keperluan, array $ketentuan = []): Pinjaman
    {
        return $this->buku->transaksi(function () use ($anggotaId, $pokok, $tenor, $tanggal, $akun, $keperluan, $ketentuan) {
            $a = $this->peminjam($anggotaId);
            $this->periksaPokokTenor($pokok, $tenor);
            Ditolak::bila($a->pinjaman()->whereIn('status', self::TERBUKA)->exists(), "{$a->nama} masih punya pinjaman. Gunakan top up untuk menambah pinjaman.");
            $p = $this->buat($a, $pokok, $tenor, $this->buku->tanggal($tanggal, $a->tanggal_masuk, 'tanggal masuk'), $this->buku->akunKas($akun), $keperluan, $ketentuan);
            $this->buku->catat('pinjaman', "Mengajukan pinjaman {$p->nomor} {$a->nama} ".rp($pokok)." selama $tenor bulan.");

            return $p;
        });
    }

    public function putuskan(int $id, bool $setuju, ?string $alasan = null, ?string $tanggal = null): void
    {
        $this->buku->transaksi(function () use ($id, $setuju, $alasan, $tanggal) {
            $p = Pinjaman::findOrFail($id);
            Ditolak::bila($p->status !== 'Diajukan', "Pinjaman ini sudah {$p->status}.");
            $this->buku->pastikanBukanPengaju($p->dibuat_oleh);
            if ($setuju) {
                $this->peminjam($p->anggota_id);
            }
            $p->update([
                'status' => $setuju ? 'Disetujui' : 'Ditolak', 'diputuskan_oleh' => $this->buku->pelaku()->id,
                'tanggal_setuju' => $this->buku->tanggal($tanggal, $p->tanggal_ajukan, 'tanggal pengajuan'), 'alasan_tolak' => $setuju ? null : $this->buku->alasan($alasan),
            ]);
            $this->buku->catat('pinjaman', ($setuju ? 'Menyetujui' : 'Menolak')." pinjaman {$p->nomor}.");
        });
    }

    /** Membatalkan pengajuan yang belum cair. */
    public function tarik(int $id, ?string $alasan): void
    {
        $this->buku->transaksi(function () use ($id, $alasan) {
            $p = Pinjaman::findOrFail($id);
            Ditolak::bila(! in_array($p->status, ['Diajukan', 'Disetujui'], true), "Pinjaman ini sudah {$p->status}.");
            $p->update(['status' => 'Dibatalkan', 'alasan_tolak' => $this->buku->alasan($alasan)]);
            $this->buku->catat('pinjaman', "Membatalkan pengajuan {$p->nomor}.");
        });
    }

    public function cairkan(int $id, ?string $tanggal, ?string $akun): void
    {
        $this->buku->transaksi(function () use ($id, $tanggal, $akun) {
            $p = Pinjaman::findOrFail($id);
            Ditolak::bila($p->status !== 'Disetujui', $p->status === 'Diajukan' ? 'Pinjaman ini belum disetujui Ketua.' : "Pinjaman ini sudah {$p->status}.");
            $a = $this->peminjam($p->anggota_id);
            $tanggal = $this->buku->tanggal($tanggal, $p->tanggal_setuju, 'tanggal persetujuan');
            $akun = $this->buku->akunKas($akun ?: $p->akun_kode);
            $this->buku->pastikanSaldo($akun, $p->pokok);
            $j = $this->buku->jurnal($tanggal, 'pinjaman', "Pencairan pinjaman {$p->nomor}, {$a->nama}", [[KodeAkun::PIUTANG, $p->pokok, 0], [$akun, 0, $p->pokok]]);
            $p->update(['status' => 'Berjalan', 'tanggal_cair' => $tanggal, 'akun_kode' => $akun, 'jurnal_cair_id' => $j->id]);
            $this->susunJadwal($p);
            $this->buku->catat('pinjaman', "Mencairkan {$p->nomor} ".rp($p->pokok).'.');
        });
    }

    public function susunJadwal(Pinjaman $p): void
    {
        $h = Hitung::angsuran($p->pokok, $p->tenor, $p->jasa_persen, $p->bulat);
        DB::table('jadwal_angsuran')->insert(array_map(fn ($j) => [...$j, 'pinjaman_id' => $p->id, 'jatuh_tempo' => Hitung::jatuhTempo($p->tanggal_cair, $j['ke'])], $h['jadwal']));
    }

    private function catatBayar(Pinjaman $p, string $jenis, int $ke, int $pokok, int $jasa, string $tanggal, ?string $akun, int $jurnalId, ?int $membalik = null, string $keterangan = ''): PembayaranPinjaman
    {
        return PembayaranPinjaman::create([
            'pinjaman_id' => $p->id, 'anggota_id' => $p->anggota_id, 'jenis' => $jenis, 'ke' => $ke, 'pokok' => $pokok, 'jasa' => $jasa,
            'tanggal' => $tanggal, 'akun_kode' => $akun, 'jurnal_id' => $jurnalId, 'membalik_id' => $membalik, 'keterangan' => mb_substr($keterangan, 0, 300), 'user_id' => $this->buku->pelaku()->id,
        ]);
    }

    /**
     * Membayar angsuran berikutnya untuk satu atau banyak pinjaman.
     *
     * @param  array<int,int>  $item  [pinjaman_id => angsuran ke]
     */
    public function angsur(array $item, ?string $tanggal, ?string $akun, ?string $keterangan = null): int
    {
        return $this->buku->transaksi(function () use ($item, $tanggal, $akun, $keterangan) {
            Ditolak::bila(! $item, 'Pilih angsuran yang dibayar.');
            $tanggal = $this->buku->tanggal($tanggal);
            $akun = $this->buku->akunKas($akun);
            $total = 0;
            foreach ($item as $id => $ke) {
                $p = Pinjaman::with('anggota')->findOrFail($id);
                Ditolak::bila($p->status !== 'Berjalan', "Pinjaman {$p->nomor} sudah {$p->status}.");
                $this->buku->anggotaAktif($p->anggota_id);
                Ditolak::bila($tanggal < $p->tanggal_cair, "Tanggal bayar sebelum pinjaman {$p->nomor} cair.");
                $akhir = $p->pembayaran()->whereNull('membalik_id')->whereDoesntHave('pembalik')->max('tanggal');
                Ditolak::bila($akhir && $tanggal < $akhir, "Angsuran {$p->anggota->nama} sebelumnya dibayar ".tgl($akhir).'. Pakai tanggal itu atau sesudahnya.');
                $j = $p->jadwal()->where('status', 'belum')->first();
                Ditolak::bila(! $j || $j->ke !== (int) $ke, "Angsuran {$p->anggota->nama} harus dibayar urut. Berikutnya angsuran ke-".($j->ke ?? '-').'.');
                $jurnal = $this->buku->jurnal($tanggal, 'angsuran', "Angsuran ke-{$j->ke} {$p->nomor}, {$p->anggota->nama}", [[$akun, $j->pokok + $j->jasa, 0], [KodeAkun::PIUTANG, 0, $j->pokok], [KodeAkun::JASA, 0, $j->jasa]]);
                $b = $this->catatBayar($p, 'angsuran', $j->ke, $j->pokok, $j->jasa, $tanggal, $akun, $jurnal->id, null, (string) $keterangan);
                $j->update(['status' => 'lunas', 'pembayaran_id' => $b->id]);
                $sisa = $p->sisa_pokok - $j->pokok;
                $p->update(['sisa_pokok' => $sisa, 'angsuran_dibayar' => $j->ke, ...($sisa === 0 ? ['status' => 'Lunas', 'cara_lunas' => 'angsuran', 'tanggal_lunas' => $tanggal] : [])]);
                $total += $j->pokok + $j->jasa;
            }
            $this->buku->catat('pinjaman', count($item).' angsuran diterima sebesar '.rp($total).'.');

            return $total;
        });
    }

    /**
     * Nilai pelunasan hari itu beserta jumlah angsuran yang sudah lewat jatuh tempo ("telat").
     * Pelunasan dipercepat menolak tunggakan; top up hanya memberi peringatan dan Ketua yang memutuskan.
     */
    public function hitungPelunasan(Pinjaman $p, string $tanggal, bool $tolakTelat = true): array
    {
        Ditolak::bila($p->status !== 'Berjalan', "Pinjaman {$p->nomor} sudah {$p->status}.");
        $telat = $p->jadwal()->where('status', 'belum')->where('jatuh_tempo', '<', $tanggal)->count();
        Ditolak::bila($tolakTelat && $telat > 0, "Masih ada $telat angsuran menunggak. Bayar dulu angsuran itu di menu Angsuran.");

        return [...Hitung::pelunasan($p->sisa_pokok, $p->jasa_bulanan, $p->tenor, $p->angsuran_dibayar), 'telat' => $telat];
    }

    /** Menutup pinjaman dan sisa jadwalnya; dipakai pelunasan, top up, dan anggota keluar. */
    public function tutup(Pinjaman $p, string $cara, int $jasa, string $tanggal, ?string $akun, int $jurnalId, string $keterangan = ''): void
    {
        $jenis = ['dipercepat' => 'pelunasan', 'topup' => 'topup', 'keluar' => 'keluar'][$cara];
        $b = $this->catatBayar($p, $jenis, 0, $p->sisa_pokok, $jasa, $tanggal, $akun, $jurnalId, null, $keterangan);
        $p->jadwal()->where('status', 'belum')->update(['status' => 'ditutup', 'pembayaran_id' => $b->id]);
        $p->update(['sisa_pokok' => 0, 'status' => 'Lunas', 'cara_lunas' => $cara, 'tanggal_lunas' => $tanggal]);
    }

    public function lunasi(int $id, ?string $tanggal, ?string $akun, ?string $keterangan = null): int
    {
        return $this->buku->transaksi(function () use ($id, $tanggal, $akun, $keterangan) {
            $p = Pinjaman::with('anggota')->findOrFail($id);
            $this->buku->anggotaAktif($p->anggota_id);
            $tanggal = $this->buku->tanggal($tanggal, $p->pembayaran()->max('tanggal') ?? $p->tanggal_cair, 'pembayaran terakhir');
            $akun = $this->buku->akunKas($akun);
            $h = $this->hitungPelunasan($p, $tanggal);
            Ditolak::bila($this->topupTerbuka($p->anggota_id), 'Ada pengajuan top up yang belum diputuskan untuk pinjaman ini.');
            $j = $this->buku->jurnal($tanggal, 'pelunasan', "Pelunasan {$p->nomor}, {$p->anggota->nama}", [[$akun, $h['total'], 0], [KodeAkun::PIUTANG, 0, $h['pokok']], [KodeAkun::JASA, 0, $h['jasa']]]);
            $this->tutup($p, 'dipercepat', $h['jasa'], $tanggal, $akun, $j->id, (string) $keterangan);
            $this->buku->catat('pinjaman', "Pelunasan dipercepat {$p->nomor} ".rp($h['total']).'.');

            return $h['total'];
        });
    }

    public function batalkanBayar(int $id, ?string $alasan): void
    {
        $this->buku->transaksi(function () use ($id, $alasan) {
            $alasan = $this->buku->alasan($alasan);
            $b = PembayaranPinjaman::with('pinjaman')->findOrFail($id);
            $p = $b->pinjaman;
            Ditolak::bila($b->membalik_id || ! in_array($b->jenis, ['angsuran', 'pelunasan'], true), 'Pembayaran ini tidak bisa dibatalkan dari sini.');
            Ditolak::bila(PembayaranPinjaman::where('membalik_id', $id)->exists(), 'Pembayaran ini sudah pernah dibatalkan.');
            $this->buku->anggotaAktif($p->anggota_id);
            $terakhir = $p->pembayaran()->whereNull('membalik_id')->whereDoesntHave('pembalik')->max('id');
            Ditolak::bila($terakhir !== $b->id, 'Batalkan dulu pembayaran yang lebih baru, mulai dari yang terakhir.');
            Ditolak::bila($p->status === 'Lunas' && Pinjaman::where('anggota_id', $p->anggota_id)->whereIn('status', self::TERBUKA)->exists(), 'Anggota sudah punya pinjaman baru, jadi pinjaman ini tidak bisa dibuka lagi.');
            Ditolak::bila($this->topupTerbuka($p->anggota_id), 'Ada pengajuan top up yang belum diputuskan untuk pinjaman ini.');
            $jurnal = $this->buku->balik($b->jurnal()->firstOrFail(), $alasan);
            $this->catatBayar($p, $b->jenis, $b->ke, -$b->pokok, -$b->jasa, $jurnal->tanggal, $b->akun_kode, $jurnal->id, $b->id);
            $p->jadwal()->where('pembayaran_id', $b->id)->update(['status' => 'belum', 'pembayaran_id' => null]);
            $p->update([
                'status' => 'Berjalan', 'cara_lunas' => null, 'tanggal_lunas' => null, 'sisa_pokok' => $p->sisa_pokok + $b->pokok,
                'angsuran_dibayar' => $p->jadwal()->where('status', 'lunas')->count(),
            ]);
            $this->buku->catat('pinjaman', "Membatalkan pembayaran {$p->nomor}: $alasan");
        });
    }

    /** Pencairan yang salah dapat dibatalkan selama belum ada pembayaran. */
    public function batalkanCair(int $id, ?string $alasan): void
    {
        $this->buku->transaksi(function () use ($id, $alasan) {
            $alasan = $this->buku->alasan($alasan);
            $p = Pinjaman::findOrFail($id);
            $this->buku->anggotaAktif($p->anggota_id);
            Ditolak::bila($p->status !== 'Berjalan' || ! $p->jurnal_cair_id, 'Pencairan pinjaman ini tidak bisa dibatalkan.');
            Ditolak::bila(Topup::where('pinjaman_baru_id', $id)->exists(), 'Pinjaman hasil top up tidak bisa dibatalkan dari sini.');
            Ditolak::bila($this->topupTerbuka($p->anggota_id), 'Ada pengajuan top up yang belum diputuskan untuk pinjaman ini.');
            Ditolak::bila($p->sisa_pokok !== $p->pokok, 'Batalkan dulu semua pembayaran pinjaman ini.');
            $this->buku->balik(Jurnal::findOrFail($p->jurnal_cair_id), $alasan);
            $p->jadwal()->delete();
            $p->update(['status' => 'Dibatalkan', 'sisa_pokok' => 0, 'alasan_tolak' => $alasan]);
            $this->buku->catat('pinjaman', "Membatalkan pencairan {$p->nomor}: $alasan");
        });
    }

    // --- Top up ---------------------------------------------------------------------

    private function topupTerbuka(int $anggotaId): bool
    {
        return Topup::where('anggota_id', $anggotaId)->whereIn('status', ['Diajukan', 'Diperiksa'])->exists();
    }

    public function hitungTopup(Pinjaman $lama, int $pokok, int $tenor, string $tanggal): array
    {
        $this->periksaPokokTenor($pokok, $tenor);
        $h = $this->hitungPelunasan($lama, $tanggal, false);
        Ditolak::bila($pokok <= $h['total'], 'Pinjaman baru harus lebih besar dari pelunasan pinjaman lama ('.rp($h['total']).').');

        return ['pokok_awal' => $lama->pokok, 'pelunasan' => $h['total'], 'jasa' => $h['jasa'], 'pokok' => $h['pokok'], 'kali' => $h['kali'], 'telat' => $h['telat'], 'diterima' => $pokok - $h['total']];
    }

    /** Membuat pengajuan top up, atau memperbaiki draf bila $id diisi. Draf belum masuk antrean Ketua. */
    public function ajukanTopup(int $pinjamanId, int $pokok, int $tenor, ?string $tanggal, ?string $akun, ?string $keperluan, bool $draf = false, ?int $id = null): Topup
    {
        return $this->buku->transaksi(function () use ($pinjamanId, $pokok, $tenor, $tanggal, $akun, $keperluan, $draf, $id) {
            $lama = Pinjaman::findOrFail($pinjamanId);
            $a = $this->peminjam($lama->anggota_id);
            Ditolak::bila($lama->status !== 'Berjalan', "Pinjaman {$lama->nomor} sudah {$lama->status}.");
            $tanggal = $this->buku->tanggal($tanggal, $lama->tanggal_cair, 'pinjaman lama cair');
            $t = $id ? Topup::findOrFail($id) : new Topup;
            Ditolak::bila($id && $t->status !== 'Draf', "Top up ini sudah {$t->status}, jadi tidak bisa diubah.");
            Ditolak::bila(Topup::where('anggota_id', $a->id)->whereIn('status', Topup::TERBUKA)->when($id, fn ($q) => $q->where('id', '<>', $id))->exists(), "{$a->nama} masih punya pengajuan top up yang belum selesai.");
            $h = $this->hitungTopup($lama, $pokok, $tenor, $tanggal);
            $t->fill([
                'pinjaman_lama_id' => $lama->id, 'anggota_id' => $a->id, 'pokok' => $pokok, 'tenor' => $tenor, 'pelunasan' => $h['pelunasan'], 'diterima' => $h['diterima'], 'rincian' => $h,
                'akun_kode' => $this->buku->akunKas($akun), 'keperluan' => mb_substr((string) $keperluan, 0, 300), 'tanggal_ajukan' => $tanggal, 'status' => $draf ? 'Draf' : 'Diajukan',
                ...($id ? [] : ['nomor' => $this->buku->nomor('TOP', $tanggal), 'dibuat_oleh' => $this->buku->pelaku()->id]),
            ])->save();
            $this->buku->catat('topup', ($draf ? 'Menyimpan draf' : 'Mengajukan')." top up {$t->nomor} {$a->nama} menjadi ".rp($pokok).'.');

            return $t;
        });
    }

    public function kirimTopup(int $id): void
    {
        $t = Topup::findOrFail($id);
        Ditolak::bila($t->status !== 'Draf', "Top up ini sudah {$t->status}.");
        $this->ajukanTopup($t->pinjaman_lama_id, $t->pokok, $t->tenor, $t->tanggal_ajukan, $t->akun_kode, $t->keperluan, false, $id);
    }

    public function periksaTopup(int $id): void
    {
        $this->buku->transaksi(function () use ($id) {
            $t = Topup::findOrFail($id);
            Ditolak::bila($t->status !== 'Diajukan', "Top up ini sudah {$t->status}.");
            $this->buku->pastikanBukanPengaju($t->dibuat_oleh);
            $t->update(['status' => 'Diperiksa', 'tanggal_periksa' => hari_ini()]);
            $this->buku->catat('topup', "Memeriksa top up {$t->nomor}.");
        });
    }

    /** Persetujuan melunasi pinjaman lama dan mencairkan pinjaman baru sekaligus. Gagal satu langkah berarti batal semua. */
    public function putuskanTopup(int $id, bool $setuju, ?string $alasan = null, ?string $tanggalSetuju = null, ?string $tanggalCair = null, ?string $akun = null, array $ketentuan = []): void
    {
        $this->buku->transaksi(function () use ($id, $setuju, $alasan, $tanggalSetuju, $tanggalCair, $akun, $ketentuan) {
            $t = Topup::findOrFail($id);
            Ditolak::bila(! in_array($t->status, ['Diajukan', 'Diperiksa'], true), $t->status === 'Draf' ? 'Draf ini belum diajukan.' : "Top up ini sudah {$t->status}.");
            $this->buku->pastikanBukanPengaju($t->dibuat_oleh);
            $oleh = $this->buku->pelaku()->id;
            $tanggalSetuju = $this->buku->tanggal($tanggalSetuju, $t->tanggal_ajukan, 'tanggal pengajuan');
            if (! $setuju) {
                $t->update(['status' => 'Ditolak', 'tanggal_setuju' => $tanggalSetuju, 'alasan_tolak' => $this->buku->alasan($alasan), 'diputuskan_oleh' => $oleh]);
                $this->buku->catat('topup', "Menolak top up {$t->nomor}.");

                return;
            }
            $a = $this->peminjam($t->anggota_id);
            $lama = $t->lama;
            $tanggal = $this->buku->tanggal($tanggalCair ?: $tanggalSetuju, max($tanggalSetuju, $lama->pembayaran()->max('tanggal') ?? $lama->tanggal_cair), 'tanggal persetujuan atau pembayaran terakhir');
            $akun = $this->buku->akunKas($akun ?: $t->akun_kode);
            $h = $this->hitungTopup($lama, $t->pokok, $t->tenor, $tanggal);
            $this->buku->pastikanSaldo($akun, $h['diterima']);
            $jurnal = $this->buku->jurnal($tanggal, 'topup', "Top up {$t->nomor}, {$a->nama}", [
                [KodeAkun::PIUTANG, $t->pokok, 0], [KodeAkun::PIUTANG, 0, $h['pokok']], [KodeAkun::JASA, 0, $h['jasa']], [$akun, 0, $h['diterima']],
            ]);
            $this->tutup($lama, 'topup', $h['jasa'], $tanggal, null, $jurnal->id);
            $baru = $this->buat($a, $t->pokok, $t->tenor, $tanggal, $akun, $t->keperluan ?: "Top up {$lama->nomor}", [
                'status' => 'Berjalan', 'tanggal_ajukan' => $t->tanggal_ajukan, 'tanggal_setuju' => $tanggalSetuju, 'tanggal_cair' => $tanggal, 'jurnal_cair_id' => $jurnal->id, 'dibuat_oleh' => $t->dibuat_oleh, 'diputuskan_oleh' => $oleh, ...$ketentuan,
            ]);
            $this->susunJadwal($baru);
            $t->update([
                'status' => 'Selesai', 'pinjaman_baru_id' => $baru->id, 'pelunasan' => $h['pelunasan'], 'diterima' => $h['diterima'], 'rincian' => $h, 'akun_kode' => $akun,
                'tanggal_setuju' => $tanggalSetuju, 'tanggal_cair' => $tanggal, 'diputuskan_oleh' => $oleh,
            ]);
            $this->buku->catat('topup', "Menyetujui top up {$t->nomor}, uang diterima ".rp($h['diterima']).'.');
        });
    }

    public function tarikTopup(int $id, ?string $alasan): void
    {
        $this->buku->transaksi(function () use ($id, $alasan) {
            $t = Topup::findOrFail($id);
            Ditolak::bila(! in_array($t->status, Topup::TERBUKA, true), "Top up ini sudah {$t->status}.");
            $t->update(['status' => 'Dibatalkan', 'alasan_tolak' => $this->buku->alasan($alasan)]);
            $this->buku->catat('topup', "Membatalkan top up {$t->nomor}.");
        });
    }

    /** Membalik top up yang sudah cair: pinjaman baru dibatalkan dan pinjaman lama berjalan lagi seperti semula. */
    public function batalkanTopup(int $id, ?string $alasan): void
    {
        $this->buku->transaksi(function () use ($id, $alasan) {
            $alasan = $this->buku->alasan($alasan);
            $t = Topup::with('lama', 'baru')->findOrFail($id);
            Ditolak::bila($t->status !== 'Selesai', "Top up ini {$t->status}, jadi tidak ada pencairan yang dibatalkan.");
            $this->buku->anggotaAktif($t->anggota_id);
            Ditolak::bila($t->baru->status !== 'Berjalan' || $t->baru->sisa_pokok !== $t->baru->pokok, 'Batalkan dulu semua pembayaran pinjaman hasil top up ini.');
            Ditolak::bila($this->topupTerbuka($t->anggota_id), 'Ada pengajuan top up lain yang belum diputuskan.');
            $jurnal = $this->buku->balik(Jurnal::findOrFail($t->baru->jurnal_cair_id), $alasan);
            $t->baru->jadwal()->delete();
            $t->baru->update(['status' => 'Dibatalkan', 'sisa_pokok' => 0, 'alasan_tolak' => $alasan]);
            $b = $t->lama->pembayaran()->where('jenis', 'topup')->whereNull('membalik_id')->whereDoesntHave('pembalik')->latest('id')->firstOrFail();
            $this->catatBayar($t->lama, 'topup', 0, -$b->pokok, -$b->jasa, $jurnal->tanggal, null, $jurnal->id, $b->id);
            $t->lama->jadwal()->where('pembayaran_id', $b->id)->update(['status' => 'belum', 'pembayaran_id' => null]);
            $t->lama->update(['status' => 'Berjalan', 'cara_lunas' => null, 'tanggal_lunas' => null, 'sisa_pokok' => $b->pokok]);
            $t->update(['status' => 'Dibatalkan', 'alasan_tolak' => $alasan]);
            $this->buku->catat('topup', "Membatalkan top up {$t->nomor}: $alasan");
        });
    }
}
