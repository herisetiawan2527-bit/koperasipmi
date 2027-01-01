@if ($paginator->hasPages())
<nav class="halaman" aria-label="Halaman"><small>{{ $paginator->firstItem() }} sampai {{ $paginator->lastItem() }} dari {{ $paginator->total() }}</small><div class="aksi">
@if ($paginator->onFirstPage())<span></span>@else<a class="btn garis mini" href="{{ $paginator->previousPageUrl() }}" rel="prev">Sebelumnya</a>@endif
@if ($paginator->hasMorePages())<a class="btn garis mini" href="{{ $paginator->nextPageUrl() }}" rel="next">Berikutnya</a>@endif
</div></nav>
@endif
