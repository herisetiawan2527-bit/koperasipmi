import '@fontsource-variable/montserrat';
import '@fontsource-variable/open-sans';
import '@fontsource-variable/roboto';
import Alpine from 'alpinejs';

const token = () => document.querySelector('meta[name=csrf-token]').content;
const ribuan = (n) => Number(n || 0).toLocaleString('id-ID');
const angka = (s) => Number(String(s ?? '').replace(/\D/g, '')) || 0;

/** Permintaan JSON ke server. Sesi yang habis langsung diarahkan ke halaman masuk. */
async function minta(url, opsi = {}) {
    let res;
    try {
        res = await fetch(url, { ...opsi, headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': token(), ...opsi.headers } });
    } catch {
        throw { message: 'Tidak bisa menghubungi server. Periksa koneksi, lalu coba lagi.' };
    }
    if (res.status === 401 || res.status === 419) {
        location.reload();
        return new Promise(() => {});
    }
    if (!res.ok) {
        const isi = await res.json().catch(() => ({}));
        const pesan = { 403: 'Anda tidak punya izin untuk tindakan ini.', 404: 'Data tidak ditemukan.', 413: 'Ukuran file terlalu besar.', 429: 'Terlalu banyak percobaan. Tunggu sebentar.' }[res.status];
        throw { message: isi.errors ? Object.values(isi.errors)[0][0] : res.status === 422 ? isi.message : (pesan ?? 'Server sedang bermasalah. Coba lagi sebentar.'), daftar: isi.daftar };
    }
    return res;
}

/** Satu dialog untuk seluruh aplikasi. Isinya diambil dari alamat pada atribut data-jendela. */
Alpine.data('jendela', () => ({
    memuat: false,
    init() {
        document.addEventListener('click', (e) => {
            const t = e.target.closest('[data-jendela]');
            if (t) {
                e.preventDefault();
                this.buka(t.dataset.jendela);
            }
        });
    },
    async buka(url) {
        if (this.memuat) return;
        this.memuat = true;
        try {
            const html = await (await minta(url, { headers: { Accept: 'text/html, application/json' } })).text();
            this.$refs.isi.innerHTML = html;
            this.$refs.dialog.showModal();
        } catch (g) {
            roti(g.message);
        } finally {
            this.memuat = false;
        }
    },
    tutup() {
        this.$refs.dialog.close();
        this.$refs.isi.innerHTML = '';
    },
}));

/** Formulir yang dikirim tanpa pindah halaman; kesalahan tampil di tempat, keberhasilan memuat ulang data. */
Alpine.data('formulir', (hitung = null, pratinjau = false) => ({
    kirim: false,
    galat: null,
    daftar: [],
    baris: [],
    awas: '',
    petunjuk: '',
    tolak: false,
    jurnal: [],
    saldo: [],
    keliru: '',
    init() {
        this.$nextTick(() => this.muat());
    },
    ubah() {
        this.galat = null;
        clearTimeout(this.jeda);
        this.jeda = setTimeout(() => this.muat(), 350);
    },
    muat() {
        if (hitung) this.hitungUlang();
        if (pratinjau) this.lihatJurnal();
    },
    async hitungUlang() {
        const urut = (this.urut = (this.urut ?? 0) + 1);
        const isi = new URLSearchParams([...new FormData(this.$root)].filter(([, v]) => typeof v === 'string'));
        try {
            const h = await (await minta(`${hitung}?${isi}`)).json();
            if (urut === this.urut) [this.baris, this.awas, this.petunjuk] = [h.baris, h.awas ?? '', ''];
        } catch (g) {
            if (urut === this.urut) [this.baris, this.awas, this.petunjuk] = [[], '', g.message];
        }
    },
    /** Server menjalankan transaksi yang sama lalu membatalkannya, sehingga jurnal di layar pasti sama. */
    async lihatJurnal() {
        const urut = (this.urutJurnal = (this.urutJurnal ?? 0) + 1);
        const kosong = [...this.$root.querySelectorAll('input[type=hidden][name=anggota_id], input[type=hidden][name=pinjaman_id]')].some((i) => !i.value) || (this.$root.querySelector('[name="pilih[]"]') && !this.$root.querySelector('[name="pilih[]"]:checked'));
        if (!this.$root.isConnected || kosong || !this.$root.checkValidity()) {
            [this.jurnal, this.saldo, this.keliru] = [[], [], ''];
            return;
        }
        const data = new FormData(this.$root);
        [...data].forEach(([k, v]) => typeof v !== 'string' && data.delete(k));
        if (this.$root.querySelector('[name=putusan]')) data.append('putusan', 'setuju');
        try {
            const h = await (await minta(this.$root.action, { method: 'POST', body: data, headers: { 'X-Pratinjau': '1' } })).json();
            if (urut === this.urutJurnal) [this.jurnal, this.saldo, this.keliru] = [h.jurnal, h.saldo, ''];
        } catch (g) {
            if (urut === this.urutJurnal) [this.jurnal, this.saldo, this.keliru] = [[], [], g.message];
        }
    },
    async simpan(e) {
        if (this.kirim) return;
        const data = new FormData(this.$root);
        if (e.submitter?.name) data.append(e.submitter.name, e.submitter.value);
        this.kirim = true;
        this.galat = null;
        this.daftar = [];
        try {
            const h = await (await minta(this.$root.action, { method: 'POST', body: data })).json();
            h.ke ? location.assign(h.ke) : location.reload();
        } catch (g) {
            [this.galat, this.daftar, this.kirim] = [g.message, g.daftar ?? [], false];
            this.$nextTick(() => this.$root.querySelector('.galat')?.scrollIntoView({ block: 'nearest' }));
        }
    },
    rp: (n) => 'Rp' + ribuan(n),
}));

/** Baris debit dan kredit pada jurnal umum. */
Alpine.data('barisJurnal', (awal) => ({
    isi: awal,
    kunci: 0,
    init() {
        this.isi = (awal.length ? awal : [['', 0, 0], ['', 0, 0]]).map((b) => ({ k: ++this.kunci, akun: b[0], debit: b[1] ? ribuan(b[1]) : '', kredit: b[2] ? ribuan(b[2]) : '' }));
    },
    tambah() {
        this.isi.push({ k: ++this.kunci, akun: '', debit: '', kredit: '' });
    },
    buang(i) {
        this.isi.splice(i, 1);
        this.$dispatch('input');
    },
    jumlah(sisi) {
        return this.isi.reduce((s, b) => s + angka(b[sisi]), 0);
    },
    get selisih() {
        return Math.abs(this.jumlah('debit') - this.jumlah('kredit'));
    },
    rp: (n) => 'Rp' + ribuan(n),
}));

Alpine.data('pilihAnggota', (awal = null, isiKe = null) => ({
    cari: '',
    id: awal,
    semua: [],
    init() {
        this.semua = JSON.parse(this.$root.dataset.pilihan);
    },
    get hasil() {
        const c = this.cari.trim().toLowerCase();
        return (c ? this.semua.filter((a) => `${a[1]} ${a[2]}`.toLowerCase().includes(c)) : this.semua).slice(0, 30);
    },
    get orang() {
        return this.semua.find((a) => a[0] === this.id);
    },
    pilih(id) {
        const akar = this.$root; // tombol yang diklik hilang dari halaman setelah ini
        this.id = id;
        const tujuan = isiKe && id && akar.closest('form')?.elements[isiKe];
        if (tujuan) tujuan.value = this.orang[1];
        this.$nextTick(() => akar.dispatchEvent(new Event('input', { bubbles: true })));
    },
}));

/** Tabel dengan kotak centang: jumlah terpilih dan totalnya dihitung langsung. */
Alpine.data('massal', () => ({
    metode: 'transfer',
    jumlah: 0,
    total: 0,
    init() {
        this.hitung();
    },
    hitung() {
        const pilih = [...this.$root.querySelectorAll('input[name="pilih[]"]:checked')];
        this.jumlah = pilih.length;
        this.total = pilih.reduce((s, c) => s + angka(c.dataset.nilai ?? this.$root.querySelector(`[name="nominal[${c.value}]"]`)?.value), 0);
    },
    semua(e) {
        this.$root.querySelectorAll('input[name="pilih[]"]:not(:disabled)').forEach((c) => (c.checked = e.target.checked));
        this.hitung();
    },
    rp: (n) => 'Rp' + ribuan(n),
}));

/** Lembar cetak tampil sebagai halaman kertas; lebarnya diperkecil supaya pas di layar. */
Alpine.data('pratinjauCetak', () => ({
    init() {
        addEventListener('resize', () => this.pas());
        this.pas();
    },
    pas() {
        const l = this.$refs.lembar;
        const isi = l.contentDocument?.body;
        if (isi?.children.length) l.style.height = `${Math.max(parseFloat(getComputedStyle(l).minHeight) || 0, isi.scrollHeight)}px`;
        const skala = Math.min(1, l.parentElement.clientWidth / l.offsetWidth);
        l.style.transform = `scale(${skala})`;
        l.style.marginBottom = `${-l.offsetHeight * (1 - skala)}px`;
        l.style.marginRight = `${-l.offsetWidth * (1 - skala)}px`;
    },
    alamat(jenis) {
        const u = new URL(this.$refs.lembar.src);
        return u.pathname.replace(/lembar$/, jenis) + u.search;
    },
    cetak() {
        this.$refs.lembar.contentWindow.print();
    },
}));

/** Pratinjau kop surat yang berubah langsung saat diisi. */
Alpine.data('kop', (isi, logo) => ({
    ...isi,
    logo,
    hapus: false,
    pilihLogo(e) {
        const f = e.target.files[0];
        if (!f) return;
        const baca = new FileReader();
        baca.onload = () => ([this.logo, this.hapus] = [baca.result, false]);
        baca.readAsDataURL(f);
    },
    huruf: (n) => (n === 'Arial' ? 'Arial, Helvetica, sans-serif' : `'${n}', sans-serif`),
}));

/** Blok tanda tangan: satu sampai empat kolom. */
Alpine.data('blokTtd', (kolom) => ({
    jumlah: kolom.length,
    kolom: Array.from({ length: 4 }, (_, i) => kolom[i] ?? { judul: '', jabatan: '', sumber: 'pengurus', rata: 'tengah', nama: '' }),
}));

function roti(teks) {
    const r = document.getElementById('roti');
    if (!r || !teks) return;
    r.textContent = teks;
    r.classList.add('tampil');
    clearTimeout(roti.jeda);
    roti.jeda = setTimeout(() => r.classList.remove('tampil'), 5000);
}

document.addEventListener('input', (e) => {
    if (e.target.dataset?.uang !== undefined) {
        const n = angka(e.target.value);
        e.target.value = e.target.value.trim() === '' ? '' : ribuan(n);
    }
});
/** Menyimpan nominal bulanan khusus satu anggota dari tabel setoran massal. */
document.addEventListener('click', async (e) => {
    const t = e.target.closest('[data-default]');
    if (!t) return;
    const data = new FormData();
    data.append('nominal', t.parentElement.querySelector('input').value);
    try {
        roti((await (await minta(t.dataset.default, { method: 'POST', body: data })).json()).pesan);
    } catch (g) {
        roti(g.message);
    }
});
/** Cari di dalam tabel yang sudah tampil, tanpa memuat ulang halaman. */
document.addEventListener('input', (e) => {
    const t = e.target.dataset?.saring;
    if (t === undefined) return;
    const c = e.target.value.trim().toLowerCase();
    document.querySelectorAll(`${t} tbody tr`).forEach((b) => (b.hidden = c !== '' && !b.textContent.toLowerCase().includes(c)));
});
document.addEventListener('change', (e) => {
    if (e.target.dataset?.kirim !== undefined) e.target.form.requestSubmit();
});

/** Di layar sempit setiap baris tabel menjadi kartu, dengan judul kolom di sebelah nilainya. */
function labelTabel() {
    document.querySelectorAll('table.stack').forEach((t) => {
        const judul = [...t.querySelectorAll('thead th')].map((h) => h.textContent.trim());
        t.querySelectorAll('tbody tr, tfoot tr').forEach((b) => [...b.children].forEach((s, i) => (s.dataset.l = judul[i] ?? '')));
    });
}

async function gambarGrafik() {
    const kanvas = document.querySelectorAll('canvas[data-grafik]');
    if (!kanvas.length) return;
    const { default: Chart } = await import('chart.js/auto');
    await document.fonts.ready;
    Chart.defaults.font = { family: 'Open Sans Variable, sans-serif', size: 14, weight: 500 };
    Chart.defaults.color = '#5d5653';
    const legenda = { position: 'top', align: 'start', labels: { boxWidth: 12, boxHeight: 12 } };
    const tooltip = { callbacks: { label: (c) => ` ${c.dataset.label || c.label}: Rp${ribuan(c.parsed.y ?? c.parsed)}` } };
    kanvas.forEach((k) => {
        const d = JSON.parse(k.dataset.grafik);
        if (d.seri) {
            new Chart(k, {
                type: 'bar',
                data: { labels: d.label.map((l) => l.split(' ')), datasets: d.seri.map(([label, data], i) => ({ label, data, backgroundColor: ['#0b8578', '#f0a13a'][i], borderRadius: 8 })) },
                options: { maintainAspectRatio: false, animation: false, plugins: { legend: legenda, tooltip: { callbacks: { ...tooltip.callbacks, title: ([c]) => d.label[c.dataIndex] } } }, scales: { x: { grid: { display: false }, ticks: { maxRotation: 0, font: { size: 13 } } }, y: { border: { display: false }, grid: { color: '#efe8e6' }, ticks: { maxTicksLimit: 5, callback: (v) => `${ribuan(v / 1e6)} jt` } } } },
            });
        } else {
            new Chart(k, {
                type: 'doughnut',
                data: { labels: d.label, datasets: [{ data: d.nilai, backgroundColor: ['#d3101f', '#2563c9', '#f0a13a', '#0b8578', '#6d4bc3'], borderWidth: 3 }] },
                options: { maintainAspectRatio: false, animation: false, cutout: '66%', plugins: { legend: { ...legenda, position: 'right' }, tooltip: { callbacks: { label: (c) => ` ${c.label}: ${ribuan(c.parsed)} ${d.satuan ?? ''}` } } } },
            });
        }
    });
}

window.Alpine = Alpine;
Alpine.start();
labelTabel();
gambarGrafik();
document.querySelector('.bawah [aria-current]')?.scrollIntoView({ inline: 'center', block: 'nearest' });
roti(document.getElementById('roti')?.dataset.pesan);
