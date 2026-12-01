@if($paginator->hasPages())
<nav class="provider-pagination" aria-label="Pagination">
    @if($paginator->previousPageUrl())<a class="button button-outline" rel="prev" href="{{ $paginator->previousPageUrl() }}">← Previous</a>@endif
    <span>Page {{ $paginator->currentPage() }} of {{ $paginator->lastPage() }}</span>
    @if($paginator->nextPageUrl())<a class="button button-outline" rel="next" href="{{ $paginator->nextPageUrl() }}">Next →</a>@endif
</nav>
@endif
