<section class="home-hero" aria-labelledby="home-hero-title" data-home-hero>
    <div class="home-hero__media" aria-hidden="true">
        <canvas class="home-hero__streams" data-hero-streams></canvas>
        <div class="home-hero__spotlight"></div>
    </div>

    <div class="home-shell home-hero__layout">
        <div class="home-hero__copy">
            <div class="home-hero__badge">Your Digital Transformation Partner Since 1999</div>
            <h1 id="home-hero-title">
                <span>Transform Your Business.</span>
                <span class="home-hero__highlight">Secure Every Step.</span>
            </h1>
            <div class="home-hero__expertise">
                <span>Powered by</span>
                <strong data-hero-keyword aria-hidden="true">Cybersecurity</strong>
                <span class="sr-only">Cybersecurity, Cloud, AI Automation, SAP, and Enterprise Outsourcing</span>
                <button type="button" class="home-hero__pause" data-hero-pause aria-label="Pause hero animations" aria-pressed="false">
                    <svg class="home-hero__pause-icon" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M7 5h4v14H7zM13 5h4v14h-4z"/></svg>
                    <svg class="home-hero__play-icon" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="m8 5 11 7-11 7z"/></svg>
                </button>
            </div>
            <p class="home-hero__description">
                IBN Technologies helps enterprises modernize with secure cloud infrastructure, AI-powered automation, and expert outsourcing, from planning through ongoing support.
            </p>
            <div class="home-hero__actions">
                <a href="#services" class="home-hero__button home-hero__button--primary">Explore Our Solutions</a>
                <a href="#home-form" class="home-hero__button home-hero__button--secondary">Talk to a Digital Transformation Expert</a>
            </div>
            <div class="home-hero__trust">
                <ul class="home-hero__credentials" aria-label="Experience and certifications">
                    <li><strong>Since 1999</strong></li>
                    <li>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 12 2 2 4-4"/><circle cx="12" cy="12" r="9"/></svg>
                        ISO Certified
                    </li>
                </ul>
                <ul class="home-hero__partners" aria-label="Recognized partners">
                    <li>AWS Partner</li>
                    <li>Microsoft Gold</li>
                    <li>DSCI Member</li>
                </ul>
            </div>
        </div>

        <div class="home-hero__visual">
            @include('partials.hero-network')
        </div>

    </div>
</section>
