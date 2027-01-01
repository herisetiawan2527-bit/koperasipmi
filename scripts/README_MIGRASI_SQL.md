# Memindahkan data lama

Data dari aplikasi sebelumnya dimasukkan sebagai saldo awal lewat berkas Excel. Tidak perlu koneksi ke Firebase.

1. Tentukan tanggal saldo awal, misalnya 31 Desember. Pastikan pembukuan lama sudah final sampai tanggal itu.
2. Masuk sebagai Super Admin, buka Pengaturan > Impor saldo awal, lalu unduh templat Excel.
3. Isi lembar Anggota, Pinjaman, Talangan, dan Saldo Akun. Lembar Petunjuk menjelaskan setiap kolom.
4. Unggah berkasnya. Aplikasi memeriksa semua baris dan menampilkan seluruh kesalahan sekaligus tanpa menyimpan apa pun.
5. Bila sudah cocok, simpan. Semua data masuk dalam satu transaksi, atau tidak sama sekali.
6. Buka Laporan > Posisi keuangan dan bandingkan dengan neraca lama.

Pemeriksaan sebelum disimpan:

- Jumlah debit sama dengan kredit.
- Akun 1201 sama dengan jumlah sisa pinjaman, dan akun 1203 sama dengan jumlah sisa talangan.
- Setiap akun simpanan dan tabungan sama dengan jumlah saldo per anggota.
- Tidak ada nama atau nomor ganda, dan Penabung tidak punya simpanan pokok, wajib, atau pinjaman.

Bila sisa pokok di catatan lama berbeda dari jadwal hasil hitungan, sisa itu dibagi rata ke angsuran yang belum dibayar.

Impor bisa dibatalkan dari halaman yang sama selama belum ada transaksi lain. Berkas Excel memuat data pribadi anggota, jadi jangan disimpan di repo ini.
