// Menyetel ulang sandi Super Admin memakai ADMIN_USERNAME dan ADMIN_PASSWORD di .env.
// Tanpa Node.js, jalankan langsung: docker compose up -d && docker compose exec aplikasi php artisan koperasi:admin --reset
import { spawnSync } from 'node:child_process';

for (const perintah of [['up', '-d', '--wait'], ['exec', 'aplikasi', 'php', 'artisan', 'koperasi:admin', '--reset']]) {
    const { status } = spawnSync('docker', ['compose', ...perintah], { stdio: 'inherit' });
    if (status !== 0) process.exit(status ?? 1);
}
