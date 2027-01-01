<?php

namespace Tests\Feature;

use App\Models\JenisSimpanan;
use App\Models\Pinjaman;
use App\Models\ShuTahunan;
use App\Services\Aturan;
use App\Services\Buku;
use App\Services\ContohService;
use App\Services\KasService;
use App\Services\KoreksiService;
use App\Services\LacakService;
use App\Services\LaporanService;
use App\Services\PinjamanService;
use App\Services\ResetService;
use App\Services\ShuService;
use App\Services\SimpananService;
use App\Services\TunggakanService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Kasus di pinggir aturan: pergantian tahun, laporan tanggal lampau, koreksi sesudah aturan berubah, dan relasi antartabel. */
class AuditTest extends TestCase
{
    private function dana(string $tanggal = '2025-01-02'): void
    {
        $this->sebagai('super_admin');
        app(KasService::class)->catat('penerimaan', $tanggal, '1102', '3201', 100_000_000, 'Dana awal');
    }

    private function cocokPada(string $tanggal): void
    {
        $k = app(LaporanService::class)->kesehatan($tanggal);
        $this->assertSame([$k['aset'], $k['buku']], [$k['pasiva'], $k['kartu']], $tanggal);
    }

    public function test_laporan_tanggal_lampau_tetap_sama_dengan_buku_besar(): void
    {
        $this->dana();
        $p = $this->pinjam($this->anggota('Budi'), 6_000_000, 6, '2026-10-05');
        $this->angsur($p, 1);
        $b = $this->pinjam($this->anggota('Wati'), 2_000_000, 10, '2026-11-20');
        $s = app(KasService::class);
        $s->tutupBuku('2026-11', null);
        // Dibatalkan sesudah bulannya ditutup, jadi jurnal baliknya jatuh di Desember.
        app(PinjamanService::class)->batalkanCair($b->id, 'Salah orang');
        foreach (['2026-10-31', '2026-11-30', '2026-12-31'] as $t) {
            $this->cocokPada($t);
            $umur = app(LaporanService::class)->buat('umur-tunggakan', ['mode' => 'bulan', 'bulan' => substr($t, 0, 7)]);
            $this->assertSame(app(Buku::class)->saldo('1201', $t), last(last($umur['baris'])), $t);
        }
        $this->bukuCocok();
    }

    public function test_koreksi_memakai_ketentuan_pinjaman_asal(): void
    {
        $this->dana();
        $p = $this->pinjam($this->anggota('Budi'), 6_000_000, 6, '2026-10-05');
        app(Aturan::class)->simpan('aturan', ['jasa_pinjaman' => 2, 'bulat_pokok' => 1000]);
        $this->sebagai('super_admin');
        app(KoreksiService::class)->ubah('pinjaman', $p->id, ['nominal' => 7_000_000, 'tenor' => 7, 'tanggal' => '2026-10-05', 'tanggal_cair' => '2026-10-05', 'akun' => '1102'], 'Salah ketik');
        $baru = Pinjaman::sole();
        $this->assertEquals([$p->nomor, 1, 100, 70_000, 'Berjalan'], [$baru->nomor, $baru->jasa_persen, $baru->bulat, $baru->jasa_bulanan, $baru->status]);
        $this->bukuCocok();
    }

    public function test_hapus_top_up_berantai_ditolak_dengan_jelas(): void
    {
        $this->dana();
        $s = app(PinjamanService::class);
        $p = $this->pinjam($this->anggota('Budi'), 6_000_000, 12, '2026-10-05');
        $this->sebagai('petugas');
        $t = $s->ajukanTopup($p->id, 12_000_000, 12, '2026-10-20', '1102', '');
        $this->sebagai('ketua');
        $s->putuskanTopup($t->id, true, null, '2026-10-20', '2026-10-20');
        $this->sebagai('petugas');
        $u = $s->ajukanTopup($t->fresh()->pinjaman_baru_id, 20_000_000, 12, '2026-11-10', '1102', '');
        $s->tarikTopup($u->id, 'Tidak jadi');
        $this->sebagai('super_admin');
        $k = app(KoreksiService::class);
        $this->ditolak('/lebih baru dulu/', fn () => $k->hapus('topup', $t->id, 'Salah input'));
        $k->hapus('topup', $u->id, 'Salah input');
        $k->hapus('topup', $t->id, 'Salah input');
        $this->assertSame(['Berjalan', 6_000_000], array_values($p->fresh()->only('status', 'sisa_pokok')));
        $this->bukuCocok();
    }

    public function test_angsuran_tidak_boleh_mundur_dari_pembayaran_terakhir(): void
    {
        $this->dana();
        $p = $this->pinjam($this->anggota('Budi'), 6_000_000, 6, '2026-08-05');
        $s = app(PinjamanService::class);
        $s->angsur([$p->id => 1], '2026-10-10', '1102');
        $this->ditolak('/sesudahnya/', fn () => $s->angsur([$p->id => 2], '2026-09-10', '1102'));
        $s->angsur([$p->id => 2], '2026-10-10', '1102');
        $this->bukuCocok();
    }

    public function test_bulan_sebagai_penabung_tidak_dihitung_menunggak(): void
    {
        $this->dana('2026-01-02');
        $a = $this->anggota('Budi', masuk: '2026-01-05');
        $this->setor($a, 'pokok', 100_000, '2026-01-10');
        $s = app(SimpananService::class);
        $s->jadiPenabung($a->id, '2026-02-10', 'Cuti panjang', 'cair', '1102', null);
        $s->jadiAktif($a->id, '2026-11-03', 'Kembali bekerja');
        $x = app(TunggakanService::class)->hitung(JenisSimpanan::where('kode', 'pokok')->sole(), '2026-12')->sole();
        $this->assertSame(['2026-11', '2026-12'], $x['tunggak']);
        $this->assertSame(200_000, $x['total']);
    }

    public function test_pergantian_tahun_dan_tutup_buku(): void
    {
        $this->dana();
        $s = app(ShuService::class);
        $a = $this->anggota('Budi');
        $this->setor($a, 'pokok', 100_000, '2025-01-05');
        $this->setor($a, 'hari_raya', 300_000, '2026-11-05');
        $this->angsur($this->pinjam($a, 6_000_000, 6, '2026-05-05'), 6);
        $this->travelTo('2027-01-04 09:00:00');
        // Januari: yang dikerjakan adalah SHU tahun buku yang baru selesai.
        $this->assertSame(2026, $s->tahunKerja());
        $this->sebagai('petugas');
        $c = app(SimpananService::class)->ajukanPencairan($this->jenis('hari_raya'), [$a->id => 100_000], '2026-12-30', '1102', '');
        $this->ditolak('/pencairan tabungan/', fn () => app(KasService::class)->tutupBuku('2026-12', null));
        $this->sebagai('super_admin');
        $s->simpanDraf(2026);
        $this->ditolak('/menunggu keputusan/', fn () => $s->sahkan(2026, '2027-01-04', ''));
        app(SimpananService::class)->putuskanPencairan($c->id, true);
        $s->sahkan(2026, '2027-01-04', 'RAT');
        $this->assertSame(2027, $s->tahunKerja());
        $this->assertSame([2026 => ShuTahunan::find(2026)->rincian->sole()->nominal], $s->belumDibayar($a->id)->all());
        $this->cocokPada('2027-01-31');
        $this->bukuCocok();
    }

    public function test_data_contoh_sehat_di_bulan_mana_pun(): void
    {
        foreach (['2027-01-01', '2027-04-15', '2026-07-02', '2028-02-29'] as $t) {
            $this->travelTo("$t 08:00:00");
            $this->sebagai('super_admin');
            app(ContohService::class)->isi();
            $this->bukuCocok();
            $this->cocokPada($t);
            $this->assertSame(0, DB::table('transaksi_simpanan')->where('tanggal', '>', $t)->count());
            app(ResetService::class)->jalankan(true);
        }
    }

    public function test_reset_menyimpan_nominal_tabungan_per_anggota(): void
    {
        $this->sebagai('super_admin');
        $a = $this->anggota('Budi');
        DB::table('nominal_anggota')->insert(['anggota_id' => $a->id, 'jenis_simpanan_id' => $this->jenis('hari_raya'), 'nominal' => 75_000]);
        $this->setor($a, 'hari_raya', 75_000, '2026-12-01');
        $this->sebagai('super_admin');
        app(ResetService::class)->jalankan(false);
        $this->assertSame(1, DB::table('nominal_anggota')->count());
    }

    public function test_database_menolak_relasi_dan_nilai_yang_salah(): void
    {
        $this->dana();
        $p = $this->pinjam($this->anggota('Budi'), 6_000_000, 6, '2026-10-05');
        foreach ([
            fn () => DB::table('pinjaman')->where('id', $p->id)->update(['akun_kode' => '9999']),
            fn () => DB::table('pinjaman')->where('id', $p->id)->update(['sisa_pokok' => 6_000_001]),
            fn () => DB::table('anggota')->where('id', $p->anggota_id)->delete(),
            fn () => DB::table('jurnal')->where('id', $p->jurnal_cair_id)->delete(),
            fn () => DB::table('akun')->where('kode', '1201')->delete(),
            fn () => DB::table('jurnal_baris')->where('jurnal_id', $p->jurnal_cair_id)->update(['debit' => 5]),
        ] as $i => $rusak) {
            try {
                DB::transaction($rusak);
                $this->fail("Perubahan ke-$i seharusnya ditolak database.");
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_tanggal_ngawur_di_alamat_tidak_merusak_halaman(): void
    {
        $this->dana();
        $p = $this->pinjam($this->anggota('Budi'), 6_000_000, 6, '2026-10-05');
        $u = $this->sebagai('super_admin');
        $this->actingAs($u);
        foreach (['/?waktu=rentang&dari=2026-99-99', '/laporan/posisi-keuangan?mode=tanggal&dari=2026-01-01&sampai=bukan', "/hitung/topup?pinjaman_id={$p->id}&tanggal=bukan", '/kas/jurnal-umum?bulan=2026-99', '/kas/jurnal-umum?tab=lacak&bulan=2026-99', '/simpanan/setoran?tanggal=2026-99-99'] as $url) {
            $this->assertLessThan(500, $this->get($url)->status(), $url);
        }
        app(PinjamanService::class)->lunasi($p->id, '2026-10-06', '1102');
        $this->assertSame('Pelunasan dipercepat', app(LacakService::class)->cari('angsuran')[1][0]->keterangan);
    }
}
