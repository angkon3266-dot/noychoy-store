{{-- Waiting / Rejected, on both tabs of Orders → Waiting for approval. --}}
<nav class="ho-tabs" id="rejected-orders" aria-label="Held orders">
    <a href="{{ route('admin.orders.held') }}" @if($tab === 'waiting') aria-current="page" @endif>Waiting <span>{{ number_format($waitingCount) }}</span></a>
    <a href="{{ route('admin.orders.held', ['tab' => 'rejected']) }}" @if($tab === 'rejected') aria-current="page" @endif>Rejected <span>{{ number_format($rejectedCount) }}</span></a>
</nav>
