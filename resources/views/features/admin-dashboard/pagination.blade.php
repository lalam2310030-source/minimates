<div class="admin-pagination">
    <span>{{ $paginator->total() }} records @if($paginator->total()) · {{ $paginator->firstItem() }}–{{ $paginator->lastItem() }} @endif</span>
    @if($paginator->hasPages())<nav aria-label="{{ $label ?? 'Pagination' }}">@if($paginator->previousPageUrl())<a class="admin-button secondary" rel="prev" href="{{ $paginator->previousPageUrl() }}">Previous</a>@endif<span>Page {{ $paginator->currentPage() }} of {{ $paginator->lastPage() }}</span>@if($paginator->nextPageUrl())<a class="admin-button secondary" rel="next" href="{{ $paginator->nextPageUrl() }}">Next</a>@endif</nav>@endif
</div>
