@props(['name'])
<svg {{ $attributes }} viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    @switch($name)
        @case('edit') <path d="M13 4H5a2 2 0 0 0-2 2v13a2 2 0 0 0 2 2h13a2 2 0 0 0 2-2v-8M10 14l1-4 8-8 3 3-8 8-4 1Z"/> @break
        @case('guests') <circle cx="12" cy="7" r="4"/><path d="M5 21v-3a7 7 0 0 1 14 0v3H5ZM5 4a3 3 0 0 0 0 6m14-6a3 3 0 0 1 0 6M3 13a5 5 0 0 0-2 4v2m20-6a5 5 0 0 1 2 4v2"/> @break
        @case('send') <path d="m22 2-7 20-4-9-9-4 20-7ZM11 13 22 2"/> @break
        @case('account') <circle cx="9" cy="6" r="4"/><path d="M2 21v-2a6 6 0 0 1 6-6h2a6 6 0 0 1 6 6v2H2Zm14-10h6m-3-3v6"/> @break
        @case('qr') <path d="M2 2h7v7H2zm13 0h7v7h-7zM2 15h7v7H2zm13 0h3v3h-3zm7 0v4m0 3h-4m-3-1v1M5 5h1m12 0h1M5 18h1"/> @break
        @case('weddings') <circle cx="8" cy="15" r="5"/><circle cx="16" cy="15" r="5"/><path d="m8 9-3-4 3-3 3 3-3 4m8 0 3-4-3-3-3 3 3 4"/> @break
        @case('send_offs') <path d="M2 11 6 5l5 2 3-2 5 1 3 6-6 7-3 2-7-5-4-5Zm9-4-3 4 2 2 4-3 5 5m-8 0 4 4m-8-3 3 3"/> @break
        @case('kitchen') <path d="M2 20h20M4 17a8 8 0 1 1 16 0H4Zm8-12V3m-1 0h2"/> @break
        @case('corporate') @case('events') <rect x="2" y="7" width="20" height="14" rx="2"/><path d="M8 7V3h8v4M2 12l10 3 10-3m-10 1v3"/> @break
        @case('anniversary') <path d="M12 21C8 18 2 13 2 7a5 5 0 0 1 10-1 5 5 0 0 1 10 1c0 6-6 11-10 14Z"/> @break
        @case('rsvp') <path d="M3 4h18v14H9l-6 4V4Zm5 7 3 3 5-6"/> @break
        @case('download') <path d="M12 3v12m-5-5 5 5 5-5M3 16v5h18v-5"/> @break
        @case('upload') <path d="M12 16V3M7 8l5-5 5 5M3 16v5h18v-5"/> @break
        @case('play') <circle cx="12" cy="12" r="10"/><path d="m10 8 6 4-6 4V8Z" fill="currentColor" stroke="none"/> @break
        @case('globe') <circle cx="12" cy="12" r="10"/><ellipse cx="12" cy="12" rx="4" ry="10"/><path d="M2 12h20M4 7h16M4 17h16"/> @break
        @case('menu') <path d="M3 6h18M3 12h18M3 18h18"/> @break
        @case('close') <path d="m5 5 14 14M19 5 5 19"/> @break
        @case('prev') <path d="m15 5-7 7 7 7"/> @break
        @case('next') <path d="m9 5 7 7-7 7"/> @break
    @endswitch
</svg>