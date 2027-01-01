# Panduan deployment di server dedicated

## Kebutuhan

| Komponen | Versi |
| --- | --- |
| Docker Engine | Versi yang masih didukung, dengan Docker Compose v2 |
| PHP dan Nginx | PHP 8.4 (sudah ada di dalam image) |
| Database | MariaDB 11.8 LTS, atau MySQL 8.4 |
| Server | Disarankan minimal 2 vCPU, RAM 2 GB, penyimpanan 20 GB |

Setelan database: InnoDB, charset `utf8mb4`, collation `utf8mb4_unicode_ci`, zona waktu `+07:00`, `max_allowed_packet` 64 MB. Docker Compose sudah mengaturnya.

## Variabel `.env`

| Variabel | Wajib | Kegunaan |
| --- | --- | --- |
| `APP_KEY` | Ya | Kunci enkripsi sesi. Jangan diganti setelah aplikasi dipakai |
| `APP_URL` | Ya | Alamat yang dibuka pengguna |
| `ADMIN_USERNAME`, `ADMIN_PASSWORD` | Pertama kali | Super Admin pertama. Kosongkan sandinya setelah berhasil masuk |
| `DB_PASSWORD`, `DB_ROOT_PASSWORD` | Ya | Sandi database |
| `DB_CONNECTION`, `DB_IMAGE`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME` | | Koneksi database |
| `DB_BUFFER_POOL`, `DB_KONEKSI_MAKS` | | Memori dan jumlah koneksi database |
| `APP_PORT`, `TRUSTED_PROXIES`, `SESSION_SECURE_COOKIE` | | Port, reverse proxy, dan HTTPS |
| `PHP_MEMORY_LIMIT`, `PHP_PROSES_MAKS` | | Kapasitas aplikasi |
| `CADANGAN_JAM`, `CADANGAN_SIMPAN_HARI` | | Cadangan otomatis |
| `KOP_*`, `SIMPANAN_*`, `ATURAN_*`, `SHU_*` | | Nilai awal koperasi. Setelah berjalan, ubah dari menu Pengaturan |

Keterangan setiap baris ada di `.env.example`. Setelah mengubah `.env`, jalankan `docker compose up -d`. Sandi database hanya dibaca saat volume database pertama kali dibuat.

## Memakai MySQL 8.4

Sebelum pemasangan pertama, isi `DB_CONNECTION=mysql` dan `DB_IMAGE=mysql:8.4`. Volume MariaDB tidak bisa dibaca MySQL, jadi pindah belakangan dilakukan lewat cadangan `.sql`.

Bila database sudah ada di luar Docker, isi `DB_HOST`, `DB_PORT`, `DB_USERNAME`, dan `DB_PASSWORD` dengan database itu.

## Berkas `.sql`

`database/koperasi_pmi_banyumas.sql` berisi struktur semua tabel, daftar akun, jenis simpanan, unit kerja, dan peran. Tidak ada data anggota maupun akun pengguna di dalamnya.

Dengan Docker Compose berkas ini tidak perlu diimpor, karena tabel dibuat otomatis. Untuk pemasangan manual ke database kosong:

```bash
mariadb -u root -p -e "CREATE DATABASE koperasi CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
mariadb -u root -p koperasi < database/koperasi_pmi_banyumas.sql
```

Berkas ini menghapus tabel bernama sama sebelum membuatnya. Jangan diimpor ke database yang sudah berisi data.

## HTTPS

Pasang reverse proxy (Nginx, Caddy, atau panel server), arahkan ke port aplikasi, lalu isi:

```env
APP_URL=https://koperasi.contoh.id
APP_PORT=127.0.0.1:8080
TRUSTED_PROXIES=*
SESSION_SECURE_COOKIE=true
```

## Cadangan dan pemulihan

Penjadwal membuat cadangan setiap malam di volume `berkas`. Salin juga ke tempat lain secara berkala.

```bash
docker compose exec penjadwal php artisan koperasi:cadangkan
docker compose exec penjadwal ls storage/app/cadangan
docker compose cp penjadwal:/var/www/html/storage/app/cadangan ./cadangan
```

Memulihkan akan mengganti seluruh isi database:

```bash
docker compose stop aplikasi penjadwal
gunzip -c cadangan/koperasi-TANGGAL.sql.gz | docker compose exec -T database sh -c 'mariadb -u"$MYSQL_USER" -p"$MYSQL_PASSWORD" "$MYSQL_DATABASE"'
docker compose up -d
```

Pada MySQL, ganti perintah `mariadb` dengan `mysql`. Logo dan bukti kas tersimpan di volume `berkas`, di luar cadangan `.sql`.

## Pembaruan dan pemeriksaan

```bash
git pull && docker compose up -d --build      # perubahan tabel diterapkan otomatis
docker compose ps                             # aplikasi dan database harus healthy
docker compose logs -f aplikasi
docker compose exec aplikasi php artisan koperasi:periksa
docker compose exec aplikasi php artisan koperasi:admin --reset   # lupa sandi Super Admin
```

Database versi Node.js sebelumnya memakai susunan tabel berbeda. Jangan arahkan versi ini ke database lama. Pakai volume baru, lalu pindahkan datanya lewat Impor saldo awal.
