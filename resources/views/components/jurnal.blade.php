@props(['id'])
@if ($id && auth()->user()->boleh('kas_bank.lihat'))<button type="button" class="ikon" title="Lihat jurnal" aria-label="Lihat jurnal" data-jendela="{{ url("jurnal/$id") }}"><x-ikon n="mata"/></button>@endif
