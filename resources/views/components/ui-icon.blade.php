@props(['name'])
<svg {{ $attributes->merge(['class' => 'ui-icon']) }} viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
    @switch($name)
        @case('events') <rect x="3" y="4.5" width="18" height="16" rx="2.5"/><path d="M3 9.5h18M8 2.5v4M16 2.5v4M7.5 13.5h2m2.5 0h2m2.5 0h.5M7.5 17h2m2.5 0h2"/> @break
        @case('help') <circle cx="12" cy="12" r="9.5"/><path d="M9.3 9.3a2.8 2.8 0 1 1 3.9 2.6c-.8.3-1.2 1-1.2 1.8v.6M12 17.2h.01"/> @break
        @case('account') <circle cx="12" cy="8" r="4"/><path d="M4 21v-1a6 6 0 0 1 6-6h4a6 6 0 0 1 6 6v1"/> @break
        @case('upload') <path d="M12 15V4m-4.5 4.5L12 4l4.5 4.5M4 15v3.5A2.5 2.5 0 0 0 6.5 21h11a2.5 2.5 0 0 0 2.5-2.5V15"/> @break
        @case('download') <path d="M12 4v11m-4.5-4.5L12 15l4.5-4.5M4 15v3.5A2.5 2.5 0 0 0 6.5 21h11a2.5 2.5 0 0 0 2.5-2.5V15"/> @break
        @case('file') <path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5M9 13h6M9 17h6"/> @break
        @case('phone') <path d="M5 4h3.5l1.7 4.3-2.2 1.4a11 11 0 0 0 6.3 6.3l1.4-2.2L20 15.5V19a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2Z"/> @break
        @case('qr') <rect x="3.5" y="3.5" width="6.5" height="6.5" rx="1"/><rect x="14" y="3.5" width="6.5" height="6.5" rx="1"/><rect x="3.5" y="14" width="6.5" height="6.5" rx="1"/><path d="M14 14h2.5v2.5H14zM18 18h2.5v2.5H18zM18 14h2.5M14 18v2.5"/> @break
        @case('minus') <path d="M5 12h14"/> @break
        @case('plus') <path d="M12 5v14M5 12h14"/> @break
        @case('search') <circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/> @break
        @case('calendar') <rect x="3.5" y="5" width="17" height="15.5" rx="2"/><path d="M3.5 10h17M8 3v4M16 3v4"/> @break
        @case('clock') <circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/> @break
        @case('pin') <path d="M12 21s-6.5-6.2-6.5-11.2a6.5 6.5 0 0 1 13 0C18.5 14.8 12 21 12 21Z"/><circle cx="12" cy="9.8" r="2.3"/> @break
        @case('more') <circle cx="12" cy="5" r="1.4" fill="currentColor" stroke="none"/><circle cx="12" cy="12" r="1.4" fill="currentColor" stroke="none"/><circle cx="12" cy="19" r="1.4" fill="currentColor" stroke="none"/> @break
        @case('chevron') <path d="m9 5 7 7-7 7"/> @break
        @case('back') <path d="M20 12H4m7-7-7 7 7 7"/> @break
        @case('arrow') <path d="M5 12h14m-6-6 6 6-6 6"/> @break
        @case('image') <rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="8.5" cy="9.5" r="1.8"/><path d="m21 16-5-5-9 9"/> @break
        @case('guests') <circle cx="12" cy="7.5" r="3.5"/><path d="M5.5 20v-1.5a6.5 6.5 0 0 1 13 0V20M4.5 5a3 3 0 0 0 0 5.6M19.5 5a3 3 0 0 1 0 5.6M2 17v-.6a4.5 4.5 0 0 1 2.4-4M22 17v-.6a4.5 4.5 0 0 0-2.4-4"/> @break
        @case('send') <path d="m21.5 2.5-7 19-4-8.5-8.5-4 19.5-6.5ZM10.5 13 21.5 2.5"/> @break
        @case('entries') <rect x="3.5" y="5" width="17" height="15.5" rx="2"/><path d="M3.5 10h17M8 3v4M16 3v4M8.5 15l2.2 2.2 4.8-4.7"/> @break
        @case('settings') <circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1Z"/> @break
        @case('close') <path d="m6 6 12 12M18 6 6 18"/> @break
        @case('alert') <circle cx="12" cy="12" r="9.5"/><path d="M12 7.5v5.5M12 16.5h.01"/> @break
        @case('check') <path d="m5 12.5 4.5 4.5L19 7.5"/> @break
        @case('edit') <path d="M13 4H5a2 2 0 0 0-2 2v13a2 2 0 0 0 2 2h13a2 2 0 0 0 2-2v-8M10 14l1-4 8-8 3 3-8 8-4 1Z"/> @break
        @case('trash') <path d="M4 7h16M10 11v6M14 11v6M6 7l1 12a2 2 0 0 0 2 2h6a2 2 0 0 0 2-2l1-12M9 7V4h6v3"/> @break
        @case('weddings') <circle cx="8" cy="15" r="5"/><circle cx="16" cy="15" r="5"/><path d="m8 9-3-4 3-3 3 3-3 4m8 0 3-4-3-3-3 3 3 4"/> @break
        @case('corporate') <rect x="2" y="7" width="20" height="14" rx="2"/><path d="M8 7V3h8v4M2 12l10 3 10-3m-10 1v3"/> @break
        @case('anniversary') <path d="M12 21C8 18 2 13 2 7a5 5 0 0 1 10-1 5 5 0 0 1 10 1c0 6-6 11-10 14Z"/> @break
        @case('kitchen') <path d="M2 20h20M4 17a8 8 0 1 1 16 0H4Zm8-12V3m-1 0h2"/> @break
        @case('send_offs') <path d="M2 11 6 5l5 2 3-2 5 1 3 6-6 7-3 2-7-5-4-5Zm9-4-3 4 2 2 4-3 5 5m-8 0 4 4m-8-3 3 3"/> @break
        @case('logout') <path d="M15 4h3a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-3M10 17l5-5-5-5M15 12H4"/> @break
    @endswitch
</svg>
