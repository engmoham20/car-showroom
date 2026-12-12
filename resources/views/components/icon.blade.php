@props(['name'])
<svg {{ $attributes->merge(['class' => 'h-5 w-5']) }} xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor" aria-hidden="true">
    @switch($name)
        @case('menu')
            <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5M3.75 17.25h16.5" />
            @break
        @case('moon')
            <path stroke-linecap="round" stroke-linejoin="round" d="M21.75 15.0A9.75 9.75 0 0 1 9 2.25a9.75 9.75 0 1 0 12.75 12.75Z" />
            @break
        @case('home')
            <path stroke-linecap="round" stroke-linejoin="round" d="m2.25 12 8.955-8.955a1.125 1.125 0 0 1 1.59 0L21.75 12M4.5 9.75V20.25h5.25v-5.25h4.5v5.25h5.25V9.75" />
            @break
        @case('users')
            <path stroke-linecap="round" stroke-linejoin="round" d="M15 19.13a9 9 0 0 0-12-2.4M15 19.13V19a6 6 0 0 0-12 0v.13M12 7.5a3 3 0 1 1-6 0 3 3 0 0 1 6 0Zm9 11.63v-.13a5 5 0 0 0-3-4.6m-1-7.4a3 3 0 1 1 0 5.8" />
            @break
        @case('shield')
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 3 4.5 6v5.25c0 4.6 3.1 8.1 7.5 9.75 4.4-1.65 7.5-5.15 7.5-9.75V6L12 3Z" />
            @break
        @case('list')
            <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 6.75h12M8.25 12h12M8.25 17.25h12M3.75 6.75h.01M3.75 12h.01M3.75 17.25h.01" />
            @break
        @case('user')
            <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.5 20.1a7.5 7.5 0 0 1 15 0" />
            @break
        @case('cash')
            <path stroke-linecap="round" stroke-linejoin="round" d="M3 7.5h18v9H3v-9ZM12 10.5a1.5 1.5 0 1 0 0 3 1.5 1.5 0 0 0 0-3ZM6 12h.01M18 12h.01" />
            @break
        @case('book')
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 6.04v13.5M12 6.04C10.8 5 9.2 4.5 7.5 4.5S4.2 5 3 6.04v13.5c1.2-1.04 2.8-1.54 4.5-1.54s3.3.5 4.5 1.54m0-13.5C13.2 5 14.8 4.5 16.5 4.5s3.3.5 4.5 1.54v13.5c-1.2-1.04-2.8-1.54-4.5-1.54s-3.3.5-4.5 1.54" />
            @break
        @case('scale')
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v18M6 21h12M5 7.5h14M5 7.5l-3 7a3.5 3.5 0 0 0 6 0l-3-7Zm14 0-3 7a3.5 3.5 0 0 0 6 0l-3-7Z" />
            @break
        @case('car')
            <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 15.75V12l1.8-4.5A1.5 1.5 0 0 1 7.7 6.5h8.6a1.5 1.5 0 0 1 1.4 1L19.5 12v3.75M3.75 15.75h16.5M6.75 15.75v1.5M17.25 15.75v1.5M7.5 12.75h.01M16.5 12.75h.01" />
            @break
        @case('tag')
            <path stroke-linecap="round" stroke-linejoin="round" d="M9.57 3H5.25A2.25 2.25 0 0 0 3 5.25v4.32c0 .6.24 1.17.66 1.59l9.6 9.6a2.25 2.25 0 0 0 3.18 0l4.32-4.32a2.25 2.25 0 0 0 0-3.18l-9.6-9.6A2.25 2.25 0 0 0 9.57 3ZM6 6h.01" />
            @break
        @case('receipt')
            <path stroke-linecap="round" stroke-linejoin="round" d="M6 3h12v18l-3-1.5L12 21l-3-1.5L6 21V3ZM9 8h6M9 12h6M9 16h3" />
            @break
        @case('sliders')
            <path stroke-linecap="round" stroke-linejoin="round" d="M4 7h10M18 7h2M4 17h2M10 17h10M14 5v4M6 15v4" />
            @break
        @case('key')
            <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 5.25a3 3 0 0 1 3 3m3 0a6 6 0 0 1-7.03 5.91c-.64-.1-1.34.03-1.8.5l-2.67 2.67H8.25v2.25H6v2.25H2.25v-2.8c0-.4.16-.78.44-1.06l6.44-6.44c.47-.47.6-1.17.5-1.8A6 6 0 1 1 21.75 8.25Z" />
            @break
        @case('id')
            <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 5.25h16.5v13.5H3.75V5.25ZM8.25 11.25a1.5 1.5 0 1 0 0-3 1.5 1.5 0 0 0 0 3ZM5.5 15.75a2.75 2.75 0 0 1 5.5 0M13.5 9.75h4.5M13.5 13.5h4.5" />
            @break
        @case('wallet')
            <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 7.5h15a1.5 1.5 0 0 1 1.5 1.5v9a1.5 1.5 0 0 1-1.5 1.5h-15A1.5 1.5 0 0 1 2.25 18V6.75A1.5 1.5 0 0 1 3.75 5.25H17.25M16.5 13.5h.01" />
            @break
        @case('wrench')
            <path stroke-linecap="round" stroke-linejoin="round" d="M21 6.75a4.5 4.5 0 0 1-6.1 4.2L7.5 18.3a1.9 1.9 0 0 1-2.7-2.7l7.35-7.4A4.5 4.5 0 0 1 17.25 2.25l-2.7 2.7.45 2.05 2.05.45 2.7-2.7c.1.5.25 1.2.25 2Z" />
            @break
        @case('chart')
            <path stroke-linecap="round" stroke-linejoin="round" d="M4 20h16M7 16V9M12 16V5M17 16v-4" />
            @break
    @endswitch
</svg>
