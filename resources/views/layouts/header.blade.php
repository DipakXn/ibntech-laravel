{{-- Fully custom IBNTech header (static menu; page URLs to be wired later). --}}
<header class="site-ibn-header" id="site-header">
    <div class="site-ibn-topbar">
        <div class="site-ibn-topbar__inner">
            <div class="site-ibn-topbar__badge">SINCE 1999 | ISO 9001:2015 | 20000-1:2018 | 27001:2022</div>

            <div class="site-ibn-topbar__contacts">
                <div class="site-ibn-topbar__phones">
                    <a href="tel:+18446448440">
                        <i class="fa-solid fa-phone-volume" aria-hidden="true"></i>
                        USA: +1-844-644-8440
                    </a>
                    <a href="tel:+448000418618">
                        <i class="fa-solid fa-phone-volume" aria-hidden="true"></i>
                        UK: +44-800-041-8618
                    </a>
                </div>

                <a class="site-ibn-topbar__email" href="mailto:sales@ibntech.com">
                    <i class="fa-regular fa-envelope" aria-hidden="true"></i>
                    sales@ibntech.com
                </a>
            </div>
        </div>
    </div>

    <div class="site-ibn-navbar">
        @include('partials.site-navbar')
    </div>

    <button type="button" class="site-ibn-nav-backdrop" hidden aria-label="Close menu"></button>
</header>

@include('partials.site-search-modal')
