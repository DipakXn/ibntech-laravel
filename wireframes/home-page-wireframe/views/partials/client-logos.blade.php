<section class="home-clients" aria-label="Our clients">
    <div class="home-shell">
        <div class="home-clients__divider">
            <span class="home-pill home-pill--green">Our Clients</span>
        </div>
    </div>
    <div class="home-marquee">
        <div class="home-marquee__track">
            @foreach ([false, true] as $duplicate)
                <div class="home-marquee__group" @if ($duplicate) aria-hidden="true" @endif>
                    @foreach ($content['clients'] as $client)
                        <div class="home-logo-chip"><span class="wf-logo-text">{{ $client }}</span></div>
                    @endforeach
                </div>
            @endforeach
        </div>
    </div>
</section>
