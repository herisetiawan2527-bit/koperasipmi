#!/bin/sh
# Dijalankan setiap kontainer mulai, sebelum aplikasi menerima pengunjung.
cd /var/www/html || exit 1

php artisan optimize --quiet || exit 1

# Hanya kontainer aplikasi yang menyiapkan database. Penjadwal menunggu aplikasi siap.
case "$DOCKER_CMD" in /init*)
    php artisan migrate --force || exit 1
    php artisan db:seed --force || exit 1
    php artisan koperasi:admin || echo "Aplikasi tetap berjalan, tetapi belum ada Super Admin. Isi .env, lalu jalankan docker compose up -d."
    ;;
esac
