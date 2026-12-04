@if($rows->hasPages())
<nav class="pagination" aria-label="Page navigation">
    <span class="muted">Showing {{ $rows->firstItem() }}–{{ $rows->lastItem() }} of {{ $rows->total() }}</span>
    <div class="actions">
        @if($rows->previousPageUrl())<a href="{{ $rows->previousPageUrl() }}" rel="prev">Previous</a>@endif
        <span aria-current="page">Page {{ $rows->currentPage() }} of {{ $rows->lastPage() }}</span>
        @if($rows->nextPageUrl())<a href="{{ $rows->nextPageUrl() }}" rel="next">Next</a>@endif
    </div>
</nav>
@endif
