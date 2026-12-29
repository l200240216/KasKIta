@props(['name'])
<svg {{ $attributes->class(['size-4 shrink-0']) }} viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    @switch($name)
        @case('dashboard') <rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/> @break
        @case('users') <circle cx="9" cy="7" r="3"/><path d="M3 20v-2a6 6 0 0 1 12 0v2M16 4a3 3 0 0 1 0 6m1 4a5 5 0 0 1 4 5v1"/> @break
        @case('bill') <rect x="5" y="3" width="14" height="18" rx="2"/><path d="M9 8h6M9 12h6M9 16h4"/> @break
        @case('qris') <rect x="3" y="3" width="6" height="6" rx="1"/><rect x="15" y="3" width="6" height="6" rx="1"/><rect x="3" y="15" width="6" height="6" rx="1"/><path d="M12 3v4m0 5h5m4 0v3m-7 6v-6h4v3h3v3m-9-9H3"/> @break
        @case('payment') <rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20M6 15h4"/> @break
        @case('expense') <rect x="5" y="3" width="14" height="18" rx="2"/><path d="M15 8h-4a2 2 0 0 0 0 4h2a2 2 0 0 1 0 4H9m3-10v12"/> @break
        @case('report') <path d="M4 20V5m0 15h16M8 16v-3m5 3V8m5 8v-5"/> @break
        @case('history') <path d="M3 11a9 9 0 1 1 2.6 6.4M3 4v7h7m2-5v6l4 2"/> @break
        @case('logout') <path d="M10 4H5a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h5m4-12 4 4-4 4m-6-4h10"/> @break
        @case('menu') <path d="M4 6h16M4 12h16M4 18h16"/> @break
        @case('mail') <rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/> @break
        @case('lock') <rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/> @break
        @case('eye') <path d="M2 12s3.6-6 10-6 10 6 10 6-3.6 6-10 6-10-6-10-6Z"/><circle cx="12" cy="12" r="2.5"/> @break
        @case('eye-off') <path d="m3 3 18 18M10 6.2 12 6c6.4 0 10 6 10 6a17 17 0 0 1-3 3.5M6 6.7C3.4 8.9 2 12 2 12s3.6 6 10 6a10 10 0 0 0 4-.8"/> @break
        @case('back') <path d="m10 5-7 7 7 7M3 12h18"/> @break
        @case('arrow') <path d="M4 12h16m-6-6 6 6-6 6"/> @break
        @case('plus') <path d="M12 5v14M5 12h14"/> @break
        @case('wallet') <path d="M19 10V6a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-4"/><path d="M15 9h6v6h-6a3 3 0 0 1 0-6zM16 12h.01"/> @break
        @case('income') <path d="M18 6 6 18M6 9v9h9"/> @break
        @case('outcome') <path d="M6 18 18 6M9 6h9v9"/> @break
        @case('alert') <circle cx="12" cy="12" r="9"/><path d="M12 8v5m0 3h.01"/> @break
        @case('check') <circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 5-6"/> @break
        @case('shield') <path d="m12 3 8 3v6c0 5-4 8-8 10-4-2-8-5-8-10V6l8-3Z"/><path d="m9 12 2 2 4-4"/> @break
        @case('clock') <circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/> @break
        @case('trash') <path d="M4 7h16M9 7V4h6v3m3 0-1 13H7L6 7m4 4v5m4-5v5"/> @break
        @case('user-plus') <circle cx="9" cy="7" r="3"/><path d="M3 20v-2a6 6 0 0 1 12 0v2m3-14v8m-4-4h8"/> @break
        @case('search') <circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 5 5"/> @break
        @case('close') <path d="m6 6 12 12M18 6 6 18"/> @break
        @case('chevron-down') <path d="m6 9 6 6 6-6"/> @break
    @endswitch
</svg>
