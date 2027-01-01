<?php

namespace Tests\Feature;

use App\Models\Anggota;
use App\Models\Jurnal;
use App\Models\Pinjaman;
use App\Models\SaldoAwal;
use App\Models\Talangan;
use App\Services\Cadangan;
use App\Services\ImporService;
use App\Services\PinjamanService;
use Illuminate\Support\Facades\DB;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

class ImporTest extends TestCase
{
    private function file(array $ubah = []): string
    {
        $isi = app(ImporService::class)->templat();
        $isi['Anggota'][] = ['Budi', 'A-01', 'Aktif', 'UDD PMI Kabupaten Banyumas', '2020-01-05', 1_200_000, 10_000, 300_000, 0];
        $isi['Anggota'][] = ['Dewi', '', 'Penabung', '', '05/02/2021', 0, 0, 500_000, 0];
        $isi['Pinjaman'][] = ['budi ', '', 36_000_000, 36, '2026-02-10', 10, 25_500_000];
        $isi['Talangan'][] = ['Budi', 'A-01', 700_000, '2026-12-20', 500_000, 'Berobat'];
        $saldo = array_replace(['1102' => 10_010_000, '1201' => 25_500_000, '1203' => 500_000, '3101' => -1_200_000, '3102' => -10_000, '2101' => -800_000, '3201' => -34_000_000], $ubah);
        foreach ($isi['Saldo Akun'] as $i => &$b) {
            if ($i && isset($saldo[$b[0]])) {
                [$b[2], $b[3]] = [max(0, $saldo[$b[0]]), max(0, -$saldo[$b[0]])];
            }
        }
        unset($b);
        $f = tempnam(sys_get_temp_dir(), 'uji');
        $w = new Writer;
        $w->openToFile($f);
        $n = 0;
        foreach ($isi as $nama => $baris) {
            ($n++ ? $w->addNewSheetAndMakeItCurrent() : $w->getCurrentSheet())->setName($nama);
            foreach ($baris as $b) {
                $w->addRow(Row::fromValues($b));
            }
        }
        $w->close();

        return $f;
    }

    public function test_saldo_awal_masuk_dibatalkan_dan_diulang(): void
    {
        $s = app(ImporService::class);
        $this->sebagai('super_admin');
        $h = $s->impor($this->file(['1201' => 25_000_000, '2101' => -900_000]), '2026-12-31');
        $this->assertCount(3, $h['galat'], implode("\n", $h['galat']));
        $this->assertSame([0, 0], [Anggota::count(), Jurnal::count()]);

        $this->assertSame([], $s->impor($this->file(), '2026-12-31')['galat']);
        $this->bukuCocok();
        $p = Pinjaman::sole();
        // Sisa pokok di catatan lama berbeda dari jadwal, jadi dibagi rata ke 26 angsuran yang belum dibayar.
        $this->assertEquals([10, 26, 25_500_000], [$p->angsuran_dibayar, $p->jadwal()->where('status', 'belum')->count(), $p->jadwal()->where('status', 'belum')->sum('pokok')]);
        $this->assertSame(500_000, ($t = Talangan::sole())->nominal - $t->pokok_dibayar);
        $this->ditolak('/sudah pernah/', fn () => $s->impor($this->file(), '2026-12-31'));

        $s->batalkan(SaldoAwal::sole()->id, 'Uji ulang');
        $this->bukuCocok();
        $s->impor($this->file(), '2026-12-31');
        $this->bukuCocok();
        $this->assertSame(2, Anggota::count());
        $p = Pinjaman::where('status', 'Berjalan')->sole();
        app(PinjamanService::class)->angsur([$p->id => 11], '2026-12-31', '1102');
        $this->bukuCocok();
        $this->ditolak('/sesudah saldo awal/', fn () => $s->batalkan(SaldoAwal::latest('id')->first()->id, 'Terlambat'));
    }

    public function test_cadangan_bisa_dipulihkan_utuh(): void
    {
        $this->sebagai('super_admin');
        app(ImporService::class)->impor($this->file(), '2026-12-31');
        $sql = '';
        app(Cadangan::class)->tulis(function (string $s) use (&$sql) {
            $sql .= $s;
        });
        $c = config('database.connections.'.config('database.default'));
        $pdo = new \PDO("mysql:host={$c['host']};port={$c['port']}", $c['username'], $c['password'], [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('DROP DATABASE IF EXISTS koperasi_pulih_uji; CREATE DATABASE koperasi_pulih_uji CHARACTER SET utf8mb4');
        $pulih = new \PDO("mysql:host={$c['host']};port={$c['port']};dbname=koperasi_pulih_uji;charset=utf8mb4", $c['username'], $c['password'], [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
        $st = $pulih->query($sql);
        while ($st->nextRowset()) {
        }
        foreach (['jurnal', 'jurnal_baris', 'anggota', 'pinjaman', 'jadwal_angsuran', 'transaksi_simpanan', 'peran', 'saldo_awal'] as $t) {
            $this->assertEquals(DB::table($t)->orderBy('id')->get()->map(fn ($r) => json_encode($r)), collect($pulih->query("SELECT * FROM $t ORDER BY id")->fetchAll(\PDO::FETCH_ASSOC))->map(fn ($r) => json_encode($r)), $t);
        }
    }
}
