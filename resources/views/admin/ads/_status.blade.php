{{-- A campaign's, ad set's or ad's delivery state as a small chip. --}}
@php
    [$label, $cls] = match ($s ?? null) {
        'ACTIVE' => ['Running', 'bg-green-50 text-green-700'],
        'PAUSED' => ['Paused', 'bg-ink-100 text-ink-700/70'],
        'CAMPAIGN_PAUSED' => ['Campaign paused', 'bg-ink-100 text-ink-700/70'],
        'ADSET_PAUSED' => ['Ad set paused', 'bg-ink-100 text-ink-700/70'],
        'DISAPPROVED' => ['Rejected', 'bg-red-50 text-red-700'],
        'WITH_ISSUES' => ['Has issues', 'bg-red-50 text-red-700'],
        'PENDING_REVIEW', 'IN_PROCESS', 'PREAPPROVED' => ['In review', 'bg-amber-50 text-amber-800'],
        'PENDING_BILLING_INFO' => ['Billing needed', 'bg-red-50 text-red-700'],
        null => ['Not listed', 'bg-ink-100 text-ink-700/60'],
        default => [ucfirst(strtolower(str_replace('_', ' ', $s))), 'bg-ink-100 text-ink-700/70'],
    };
@endphp
<span class="inline-flex shrink-0 items-center gap-1 rounded-full px-1.5 py-0.5 text-[10px] font-medium {{ $cls }}">
    @if(($s ?? null) === 'ACTIVE')<span class="h-1.5 w-1.5 rounded-full bg-green-600" aria-hidden="true"></span>@endif{{ $label }}
</span>
