{{-- System Configuration sub-navigation. --}}
@php
    $tabs = [
        ['admin.system-config.index', 'Settings'],
        ['admin.system-config.history', 'History'],
        ['admin.system-config.backups', 'Backup & Restore'],
        ['admin.system-config.audit', 'Audit Log'],
    ];
@endphp
<div class="mb-5">
    <nav class="inline-flex max-w-full overflow-x-auto whitespace-nowrap gap-1 text-sm bg-ink-50 rounded-lg p-1">
        @foreach($tabs as [$route, $label])
            <a href="{{ route($route) }}"
               class="px-3 py-1.5 rounded-md {{ request()->routeIs($route) || request()->routeIs($route.'.*') ? 'bg-white shadow-sm text-gold-800 font-medium' : 'text-ink-700/60 hover:text-ink-700' }}">{{ $label }}</a>
        @endforeach
    </nav>
</div>
