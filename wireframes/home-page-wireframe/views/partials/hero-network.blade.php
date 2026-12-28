@php
    // Service colors from the original homepage Core Strengths and SAP Services page.
    $heroPlatformServices = [
        [
            'id' => 'cybersecurity',
            'label' => 'Cybersecurity Services',
            'description' => 'Protecting your digital assets',
            'color' => '#2f6fdb',
        ],
        [
            'id' => 'cloud',
            'label' => 'Cloud Services',
            'description' => 'Scalable cloud solutions',
            'color' => '#4faaf5',
        ],
        [
            'id' => 'ai',
            'label' => 'AI Consulting & Development',
            'description' => 'AI Strategy & Solutions',
            'color' => '#5c90c8',
        ],
        [
            'id' => 'sap',
            'label' => 'SAP Services',
            'description' => 'SAP solutions & support',
            'color' => '#4caf50',
        ],
        [
            'id' => 'finance',
            'label' => 'Finance & Accounting',
            'description' => 'Expert financial management',
            'color' => '#168322',
        ],
        [
            'id' => 'bpo',
            'label' => 'BPO Services',
            'description' => 'Outsourcing for efficiency',
            'color' => '#7261d5',
        ],
    ];
@endphp
<nav class="home-hero__platform home-hero__layer" aria-labelledby="home-hero-platform-title">
    <div class="home-hero__platform-header">
        <span class="home-hero__platform-title" id="home-hero-platform-title">
            <span class="home-hero__platform-dot" aria-hidden="true"></span>
            Integrated Digital Platform
        </span>
        <span class="home-hero__platform-brand" aria-hidden="true">IBN</span>
    </div>

    <svg class="home-hero__network home-hero__illustration" data-hero-hub viewBox="0 0 520 112" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false">
        <defs>
            <radialGradient id="wf-modern-glow">
                <stop stop-color="#4caf50" stop-opacity=".25"/>
                <stop offset="1" stop-color="#4caf50" stop-opacity="0"/>
            </radialGradient>
        </defs>
        <ellipse cx="260" cy="48" rx="220" ry="50" fill="url(#wf-modern-glow)"/>
        <ellipse cx="260" cy="46" rx="190" ry="30" stroke="#fff" stroke-opacity=".1"/>
        <ellipse cx="260" cy="46" rx="120" ry="36" stroke="#fff" stroke-opacity=".13" stroke-dasharray="3 6"/>
        <path class="home-hero__connection" d="M260 84V98H130V112M260 98H390V112" stroke="#fff" stroke-opacity=".3" stroke-width="1.5" stroke-linejoin="round"/>
        <circle cx="260" cy="46" r="36" fill="#fff"/>
        <circle cx="260" cy="46" r="42" stroke="#4caf50" stroke-opacity=".65" stroke-width="1.5"/>
        <g transform="translate(237 24) scale(1.9)" fill="none" stroke="#2e2e80" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
            <path d="M17.5 17H7.5a5 5 0 1 1 1.1-9.88A6.5 6.5 0 0 1 21 9.5"/>
            <path d="M17 11.5 22 13.5V17c0 3-2.2 4.7-5 6-2.8-1.3-5-3-5-6v-3.5l5-2Z" fill="#fff" stroke="#3d9140"/>
            <path d="m14.8 17 1.5 1.5 2.8-3" stroke="#3d9140"/>
        </g>
        <g class="home-hero__mesh" fill="#a5d6a7">
            <circle data-hero-node cx="70" cy="46" r="3.5"/>
            <circle data-hero-node cx="140" cy="46" r="3.5"/>
            <circle data-hero-node cx="380" cy="46" r="3.5"/>
            <circle data-hero-node cx="450" cy="46" r="3.5"/>
            <circle data-hero-node cx="260" cy="98" r="3.5"/>
        </g>
        <g class="home-hero__pointer-links" stroke="#c8e6c9" stroke-width="1.3" fill="none"></g>
    </svg>

    <ul class="home-hero__platform-list">
        @foreach ($heroPlatformServices as $platformService)
            <li>
                <a href="#service-{{ $platformService['id'] }}" class="home-hero__platform-service"
                    data-hero-service="{{ $platformService['id'] }}"
                    data-hero-satellite="{{ $platformService['id'] }}"
                    style="--service-color: {{ $platformService['color'] }};">
                    <span class="home-hero__platform-icon" aria-hidden="true">
                        @include('partials.service-icon', ['iconId' => $platformService['id']])
                    </span>
                    <span class="home-hero__platform-copy">
                        <span class="home-hero__platform-name">{{ $platformService['label'] }}</span>
                        <span class="home-hero__platform-description">{{ $platformService['description'] }}</span>
                    </span>
                </a>
            </li>
        @endforeach
    </ul>
</nav>
