<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/** Satu daftar untuk semua transaksi lintas modul, dibaca langsung dari tabel asalnya. */
class LacakService
{
    private function sumber(): array
    {
        return [
            'simpanan' => "SELECT t.tanggal, 'simpanan' AS modul, COALESCE(j.nomor, '-') AS referensi, a.nama AS pihak, CONCAT(s.nama, IF(t.arah = 'masuk', ', setoran', ', pengurangan'), IF(t.keterangan IS NULL OR t.keterangan = '', '', CONCAT(', ', t.keterangan))) AS keterangan, t.nominal,
                CASE WHEN t.membalik_id IS NOT NULL THEN 'Pembatalan' WHEN EXISTS (SELECT 1 FROM transaksi_simpanan b WHERE b.membalik_id = t.id) THEN 'Dibatalkan' ELSE 'Selesai' END AS status, t.jurnal_id, t.id
                FROM transaksi_simpanan t JOIN anggota a ON a.id = t.anggota_id JOIN jenis_simpanan s ON s.id = t.jenis_simpanan_id LEFT JOIN jurnal j ON j.id = t.jurnal_id WHERE t.sumber <> 'pencairan'",
            'pencairan' => "SELECT p.tanggal, 'pencairan', p.nomor, CONCAT((SELECT COUNT(*) FROM pencairan_item i WHERE i.pencairan_id = p.id), ' anggota'), CONCAT('Pencairan ', s.nama), p.total, p.status, p.jurnal_id, p.id FROM pencairan p JOIN jenis_simpanan s ON s.id = p.jenis_simpanan_id",
            'pinjaman' => "SELECT COALESCE(p.tanggal_cair, p.tanggal_ajukan), 'pinjaman', p.nomor, a.nama, CONCAT('Pinjaman ', p.tenor, ' bulan', IF(p.keperluan IS NULL OR p.keperluan = '', '', CONCAT(', ', p.keperluan))), p.pokok, p.status, p.jurnal_cair_id, p.id FROM pinjaman p JOIN anggota a ON a.id = p.anggota_id",
            'angsuran' => "SELECT b.tanggal, 'angsuran', p.nomor, a.nama, CONCAT(IF(b.ke = 0, CASE b.jenis WHEN 'pelunasan' THEN 'Pelunasan dipercepat' WHEN 'topup' THEN 'Pelunasan lewat top up' ELSE 'Pelunasan saat keluar' END, CONCAT('Angsuran ke-', b.ke)), IF(b.keterangan = '', '', CONCAT(', ', b.keterangan))), b.pokok + b.jasa,
                CASE WHEN b.membalik_id IS NOT NULL THEN 'Pembatalan' WHEN EXISTS (SELECT 1 FROM pembayaran_pinjaman c WHERE c.membalik_id = b.id) THEN 'Dibatalkan' ELSE 'Selesai' END, b.jurnal_id, b.id FROM pembayaran_pinjaman b JOIN pinjaman p ON p.id = b.pinjaman_id JOIN anggota a ON a.id = b.anggota_id",
            'talangan' => "SELECT COALESCE(t.tanggal_cair, t.tanggal_ajukan), 'talangan', t.nomor, a.nama, CONCAT('Talangan, ', t.keperluan), t.nominal, t.status, t.jurnal_cair_id, t.id FROM talangan t JOIN anggota a ON a.id = t.anggota_id
                UNION ALL SELECT b.tanggal, 'talangan', t.nomor, a.nama, 'Pembayaran talangan', b.pokok + b.jasa, CASE WHEN b.membalik_id IS NOT NULL THEN 'Pembatalan' WHEN EXISTS (SELECT 1 FROM pembayaran_talangan c WHERE c.membalik_id = b.id) THEN 'Dibatalkan' ELSE 'Selesai' END, b.jurnal_id, b.id
                FROM pembayaran_talangan b JOIN talangan t ON t.id = b.talangan_id JOIN anggota a ON a.id = b.anggota_id",
            'kas' => "SELECT k.tanggal, 'kas', k.nomor, u.name, k.keterangan, k.nominal, k.status, k.jurnal_id, k.id FROM transaksi_kas k JOIN users u ON u.id = k.dibuat_oleh",
            'shu' => "SELECT COALESCE(s.tanggal_sah, DATE(s.created_at)), 'shu', CONCAT('SHU-', s.tahun), 'Koperasi', CONCAT('SHU tahun buku ', s.tahun), CAST(JSON_UNQUOTE(JSON_EXTRACT(s.hasil, '$.bersih')) AS SIGNED), s.status, s.jurnal_id, s.tahun FROM shu_tahunan s",
            'keluar' => "SELECT k.tanggal_keluar, 'keluar', k.nomor, a.nama, CONCAT('Anggota keluar, ', k.alasan), k.bersih, k.status, k.jurnal_id, k.id FROM anggota_keluar k JOIN anggota a ON a.id = k.anggota_id",
        ];
    }

    /** @return array{0:int,1:array} jumlah seluruh hasil dan paling banyak 300 baris terbaru */
    public function cari(string $modul = '', string $cari = '', string $bulan = ''): array
    {
        $s = $this->sumber();
        // Kolom pertama diberi nama agar modul mana pun bisa berdiri sendiri.
        $gabung = "SELECT NULL AS tanggal, '' AS modul, '' AS referensi, '' AS pihak, '' AS keterangan, 0 AS nominal, '' AS status, NULL AS jurnal_id, 0 AS id FROM DUAL WHERE 1 = 0 UNION ALL ".implode(' UNION ALL ', isset($s[$modul]) ? [$s[$modul]] : $s);
        $q = DB::table(DB::raw("($gabung) x"))
            ->when(preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $bulan), fn ($q) => $q->whereBetween('tanggal', ["$bulan-01", date('Y-m-t', strtotime("$bulan-01"))]))
            ->when($cari !== '', fn ($q) => $q->where(fn ($q) => $q->where('pihak', 'like', "%$cari%")->orWhere('referensi', 'like', "%$cari%")->orWhere('keterangan', 'like', "%$cari%")));

        return [(clone $q)->count(), $q->orderByDesc('tanggal')->orderByDesc('id')->limit(300)->get()->all()];
    }
}
