<div x-data="barisJurnal(@js($awal))" class="grid gap-3">
    <div class="flex items-center justify-between"><b>Baris akun debit dan kredit</b><button type="button" class="btn garis mini" @click="tambah()">Tambah baris</button></div>
    <template x-for="(b, i) in isi" :key="b.k">
        <div class="baris-jurnal">
            <select :name="`baris[${i}][akun]`" x-model="b.akun" aria-label="Akun" required><option value="">Pilih akun</option>@foreach ($akun as [$k, $l])<option value="{{ $k }}" :selected="b.akun === '{{ $k }}'">{{ $l }}</option>@endforeach</select>
            <input :name="`baris[${i}][debit]`" x-model="b.debit" @input="$el.value = b.debit = $el.value.replace(/\D/g, '').replace(/\B(?=(\d{3})+$)/g, '.'); if (b.debit) b.kredit = ''" inputmode="numeric" placeholder="Debit" aria-label="Debit">
            <input :name="`baris[${i}][kredit]`" x-model="b.kredit" @input="$el.value = b.kredit = $el.value.replace(/\D/g, '').replace(/\B(?=(\d{3})+$)/g, '.'); if (b.kredit) b.debit = ''" inputmode="numeric" placeholder="Kredit" aria-label="Kredit">
            <button type="button" class="ikon" aria-label="Hapus baris" @click="buang(i)" :disabled="isi.length < 3"><x-ikon n="sampah"/></button>
        </div>
    </template>
    <div class="rinci"><div><span>Total debit</span><span class="angka" x-text="rp(jumlah('debit'))"></span></div><div><span>Total kredit</span><span class="angka" x-text="rp(jumlah('kredit'))"></span></div><div class="total"><span>Keseimbangan</span><span x-text="selisih ? 'Selisih ' + rp(selisih) : (jumlah('debit') ? 'Seimbang' : 'Belum diisi')"></span></div></div>
</div>
