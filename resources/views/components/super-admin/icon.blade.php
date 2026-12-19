@props(['name'])

<svg class="admin-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    @switch($name)
        @case('dashboard')
            <rect x="3.5" y="3.5" width="7" height="7" rx="1.5" /><rect x="13.5" y="3.5" width="7" height="4" rx="1.5" /><rect x="13.5" y="10.5" width="7" height="10" rx="1.5" /><rect x="3.5" y="13.5" width="7" height="7" rx="1.5" />
            @break
        @case('tenants')
            <path d="M4 20.5h16M6.5 20.5V6.8L12 3.5l5.5 3.3v13.7M9 9h.01M15 9h.01M9 12.5h.01M15 12.5h.01M10 20.5v-4h4v4" />
            @break
        @case('users')
            <circle cx="9" cy="8" r="3.5" /><path d="M2.8 20a6.2 6.2 0 0 1 12.4 0M16 5.2a3.5 3.5 0 0 1 0 6.7M17.3 14.2a5.8 5.8 0 0 1 3.9 5.5" />
            @break
        @case('fields')
            <rect x="3.5" y="4" width="17" height="16" rx="2" /><path d="M12 4v16M3.5 12h17M8 9.5h.01M16 14.5h.01" />
            @break
        @case('calendar')
            <rect x="3.5" y="5" width="17" height="16" rx="2" /><path d="M7.5 3v4M16.5 3v4M3.5 9.5h17M8 13h.01M12 13h.01M16 13h.01M8 17h.01M12 17h.01" />
            @break
        @case('payments')
            <rect x="3" y="5" width="18" height="14" rx="2" /><path d="M3 9h18M7 14h4M16 14h.01" />
            @break
        @case('reports')
            <path d="M4 20.5h16M6.5 17V11M12 17V5M17.5 17v-8" />
            @break
        @case('activity')
            <path d="M3 12h4l2.2-6 4.2 12 2.2-6H21" />
            @break
        @case('settings')
            <circle cx="12" cy="12" r="3" /><path d="m19.4 15 .1.1a1.8 1.8 0 1 1-2.5 2.5l-.1-.1a1.8 1.8 0 0 0-3 .9v.2a1.8 1.8 0 1 1-3.6 0v-.2a1.8 1.8 0 0 0-3-.9l-.1.1a1.8 1.8 0 1 1-2.5-2.5l.1-.1a1.8 1.8 0 0 0-.9-3H3.7a1.8 1.8 0 1 1 0-3.6h.2a1.8 1.8 0 0 0 .9-3l-.1-.1a1.8 1.8 0 1 1 2.5-2.5l.1.1a1.8 1.8 0 0 0 3-.9v-.2a1.8 1.8 0 1 1 3.6 0v.2a1.8 1.8 0 0 0 3 .9l.1-.1a1.8 1.8 0 1 1 2.5 2.5l-.1.1a1.8 1.8 0 0 0 .9 3h.2a1.8 1.8 0 1 1 0 3.6h-.2a1.8 1.8 0 0 0-.9 3Z" />
            @break
        @case('logout')
            <path d="M10 17l5-5-5-5M15 12H3.5M13 3.5h5.5a2 2 0 0 1 2 2v13a2 2 0 0 1-2 2H13" />
            @break
        @case('bell')
            <path d="M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4" />
            @break
        @case('menu')
            <path d="M4 6h16M4 12h16M4 18h16" />
            @break
        @case('chevron')
            <path d="m8 10 4 4 4-4" />
            @break
    @endswitch
</svg>
