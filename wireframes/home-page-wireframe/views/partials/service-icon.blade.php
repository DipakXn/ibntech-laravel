@php
    $sharedServiceIcons = [
        'cybersecurity' => [
            'color' => '#2f6fdb',
            'paths' => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10Z"/><path d="m9 12 2 2 4-4"/>',
        ],
        'cloud' => [
            'color' => '#4faaf5',
            'paths' => '<path d="M17.5 19H9a7 7 0 1 1 6.71-9h1.79a4.5 4.5 0 1 1 0 9Z"/>',
        ],
        'ai' => [
            'color' => '#5c90c8',
            'paths' => '<rect x="5" y="5" width="14" height="14" rx="2"/><path d="M9 2v3m6-3v3M9 19v3m6-3v3M2 9h3m-3 6h3m14-6h3m-3 6h3M9 15l3-6 3 6m-5-2h4"/>',
        ],
        'sap' => [
            'color' => '#4caf50',
            'paths' => '<path d="m12 2 9 5-9 5-9-5 9-5Z"/><path d="m3 12 9 5 9-5M3 17l9 5 9-5"/>',
        ],
        'finance' => [
            'color' => '#168322',
            'paths' => '<rect x="4" y="2" width="16" height="20" rx="2"/><path d="M8 6h8M8 11h.01M12 11h.01M16 11h.01M8 15h.01M12 15h.01M16 15h.01M8 18h8"/>',
        ],
        'bpo' => [
            'color' => '#7261d5',
            'paths' => '<path d="M3 21h18M5 21V8l7-5 7 5v13M9 21v-5h6v5M9 10h.01M15 10h.01"/>',
        ],
    ];
    $sharedServiceIcon = $sharedServiceIcons[$iconId];
@endphp
@if (!empty($plainIcon))
<svg class="site-footer__link-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false">{!! $sharedServiceIcon['paths'] !!}</svg>
@else
<svg viewBox="0 0 40 40" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false">
    <rect width="40" height="40" rx="10" fill="{{ $sharedServiceIcon['color'] }}"/>
    <g transform="translate(8 8)" fill="none" stroke="#fff" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">{!! $sharedServiceIcon['paths'] !!}</g>
</svg>
@endif
