@php
    $footerServices = [
        'cybersecurity' => 'Cybersecurity Services',
        'cloud' => 'Cloud Services',
        'ai' => 'AI Consulting & Development',
        'sap' => 'SAP Services',
        'finance' => 'Finance & Accounting',
        'bpo' => 'BPO Services',
    ];
    $footerCompany = [
        'about-ibn' => 'About Us',
        'ibn-team' => 'Thought Leadership',
        'current-job-opening' => 'Careers',
        'contact-us' => 'Contact Us',
    ];
    $footerInsights = [
        'case-study' => 'Case Studies',
        'blog' => 'Blogs',
        'whitepapers' => 'White Papers & Reports',
        'faq' => 'FAQs',
    ];
    $footerOffices = [
        [
            'country' => 'United States',
            'name' => 'IBN Technologies LLC.',
            'address' => '66 West Flagler Street Suite 900, Miami, FL 33130',
            'phones' => [
                ['label' => 'Cybersecurity & Cloud', 'number' => '+1-281-544-0740', 'href' => '+12815440740'],
                ['label' => 'Finance & Others', 'number' => '+1-844-644-8440', 'href' => '+18446448440'],
            ],
        ],
        [
            'country' => 'United Kingdom',
            'name' => 'IBN Tech Ltd.',
            'address' => '30 Orange Street, London UK WC2H 7HF',
            'phones' => [
                ['label' => 'Cybersecurity & Cloud', 'number' => '+44-203-769-9111', 'href' => '+442037699111'],
                ['label' => 'Finance & Others', 'number' => '+44-800-041-8618', 'href' => '+448000418618'],
            ],
        ],
        [
            'country' => 'India',
            'name' => 'IBN Technologies Ltd.',
            'address' => 'Kohinoor House, 2nd floor, 691/A/1B, Plot no. 7, Bibwewadi Road, Pune-411037, Maharashtra, India',
            'phones' => [
                ['label' => 'Phone', 'number' => '020-6768-0404', 'href' => '02067680404'],
            ],
        ],
    ];
    $footerLinkIcons = [
        'about-ibn' => '<circle cx="12" cy="12" r="10"/><path d="M12 16v-4m0-4h.01"/>',
        'ibn-team' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/><circle cx="9" cy="7" r="4"/>',
        'current-job-opening' => '<rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16M2 12h20"/>',
        'contact-us' => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
        'case-study' => '<path d="M3 3v18h18"/><path d="m7 15 4-4 3 3 6-7"/>',
        'blog' => '<path d="M12 20h9M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z"/>',
        'whitepapers' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M8 13h8M8 17h8"/>',
        'faq' => '<circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3m0 4h.01"/>',
        'privacy-policy' => '<rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
        'terms-of-use' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6m-9 8 2 2 4-4"/>',
        'cookies-policy' => '<path d="M12 2a10 10 0 1 0 10 10 4 4 0 0 1-5-5 4 4 0 0 1-5-5Z"/><path d="M8.5 8.5h.01M16 15.5h.01M12 12h.01M11 17h.01M7 14h.01"/>',
        'phone' => '<path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.13.96.36 1.9.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.91.34 1.85.57 2.81.7A2 2 0 0 1 22 16.92z"/>',
    ];
    $footerIcon = static function (string $key) use ($footerLinkIcons): string {
        return '<svg class="site-footer__link-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $footerLinkIcons[$key] . '</svg>';
    };
    $footerSocial = [
        ['name' => 'Facebook', 'icon' => 'fa-facebook-f', 'url' => 'https://www.facebook.com/profile.php?id=61590230300944'],
        ['name' => 'LinkedIn', 'icon' => 'fa-linkedin-in', 'url' => 'https://www.linkedin.com/company/ibn-technologies-limited/'],
        ['name' => 'X', 'icon' => 'fa-x-twitter', 'url' => 'https://twitter.com/IBNTechnology/'],
        ['name' => 'Instagram', 'icon' => 'fa-instagram', 'url' => 'https://www.instagram.com/ibntechnologies/'],
        ['name' => 'YouTube', 'icon' => 'fa-youtube', 'url' => 'https://www.youtube.com/@ibn-technologies'],
    ];
@endphp
<footer class="site-footer" role="contentinfo">
    <div class="site-shell">
        <div class="site-footer__grid">
            <div class="site-footer__brand">
                <a class="site-footer__logo" href="#top" aria-label="IBN Technologies — back to top">
                    <span class="ibn-logo" aria-hidden="true"><span>I</span><span>B</span><span>N</span></span>
                </a>
                <p class="site-footer__description">
                    Your digital transformation partner since 1999, delivering secure technology and business solutions.
                </p>
                <a class="site-footer__email" href="mailto:sales@ibntech.com">
                    <i class="fa-solid fa-envelope" aria-hidden="true"></i>
                    <span>sales@ibntech.com</span>
                </a>
                <nav class="site-footer__social-icons" aria-label="Social media">
                    @foreach ($footerSocial as $social)
                        <a href="{{ $social['url'] }}" target="_blank" rel="noopener noreferrer" aria-label="{{ $social['name'] }}">
                            <i class="fa-brands {{ $social['icon'] }}" aria-hidden="true"></i>
                        </a>
                    @endforeach
                </nav>
            </div>

            <nav class="site-footer__column" aria-labelledby="footer-services-heading">
                <h2 id="footer-services-heading" class="site-footer__heading">Services</h2>
                <ul class="site-footer__links">
                    @foreach ($footerServices as $serviceId => $label)
                        <li><a href="#service-{{ $serviceId }}">@include('partials.service-icon', ['iconId' => $serviceId, 'plainIcon' => true])<span>{{ $label }}</span></a></li>
                    @endforeach
                </ul>
            </nav>

            <nav class="site-footer__column" aria-labelledby="footer-company-heading">
                <h2 id="footer-company-heading" class="site-footer__heading">Company</h2>
                <ul class="site-footer__links">
                    @foreach ($footerCompany as $slug => $label)
                        <li><a href="{{ $siteUrl }}/{{ $slug }}/">{!! $footerIcon($slug) !!}<span>{{ $label }}</span></a></li>
                    @endforeach
                </ul>
            </nav>

            <nav class="site-footer__column" aria-labelledby="footer-insights-heading">
                <h2 id="footer-insights-heading" class="site-footer__heading">Insights &amp; Resources</h2>
                <ul class="site-footer__links">
                    @foreach ($footerInsights as $slug => $label)
                        <li><a href="{{ $siteUrl }}/{{ $slug }}/">{!! $footerIcon($slug) !!}<span>{{ $label }}</span></a></li>
                    @endforeach
                </ul>
            </nav>
        </div>

        <section class="site-footer__offices" aria-labelledby="footer-address-heading">
            <h2 id="footer-address-heading" class="sr-only">Our Offices</h2>
            @foreach ($footerOffices as $office)
                <address class="site-footer__office">
                    <div class="site-footer__office-head">
                        <i class="fa-solid fa-location-dot" aria-hidden="true"></i>
                        <strong>{{ $office['country'] }}</strong>
                    </div>
                    <p class="site-footer__office-name">{{ $office['name'] }}</p>
                    <p class="site-footer__address">{{ $office['address'] }}</p>
                    <div class="site-footer__phones">
                        @foreach ($office['phones'] as $phone)
                            <p>
                                <span>{{ $phone['label'] }}:</span>
                                <a href="tel:{{ $phone['href'] }}">{!! $footerIcon('phone') !!}{{ $phone['number'] }}</a>
                            </p>
                        @endforeach
                    </div>
                </address>
            @endforeach
        </section>
    </div>

    <div class="site-footer__bottom">
        <div class="site-shell site-footer__bottom-inner">
            <p class="site-footer__copyright">&copy; {{ date('Y') }} IBN Technologies Ltd. All Rights Reserved.</p>
            <nav class="site-footer__legal" aria-label="Legal">
                <a href="{{ $siteUrl }}/privacy-policy/">{!! $footerIcon('privacy-policy') !!}Privacy Policy</a>
                <a href="{{ $siteUrl }}/terms-of-use/">{!! $footerIcon('terms-of-use') !!}Terms and Conditions</a>
                <a href="{{ $siteUrl }}/cookies-policy/">{!! $footerIcon('cookies-policy') !!}Cookies Policy</a>
            </nav>
            <a class="site-footer__top" href="#top">Back to top <span aria-hidden="true">↑</span></a>
        </div>
    </div>
</footer>
