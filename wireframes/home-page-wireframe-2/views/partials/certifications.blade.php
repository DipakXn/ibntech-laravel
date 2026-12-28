<section class="home-section home-section--lavender" aria-labelledby="home-certifications-title">
    <div class="home-shell">
        <div class="text-center">
            <h2 id="home-certifications-title" class="home-section-title">
                <span class="accent">Certified for Excellence,</span> Committed to Compliance
            </h2>
            <p class="home-section-lead mx-auto max-w-3xl">
                From ISO to PCI DSS, our credentials reflect our dedication to secure, scalable, and compliant service delivery.
            </p>
        </div>

        <div class="home-certs__badges">
            @foreach ($content['certificates'] as $certificate)
                <div class="wf-cert-badge">
                    <i class="fa-solid fa-certificate" aria-hidden="true"></i>
                    <span>{{ $certificate }}</span>
                </div>
            @endforeach
        </div>

        <div class="home-certs__divider">
            <span class="home-pill home-pill--grad">Certified Security Experts</span>
        </div>

        <div class="home-security-certs">
            @foreach ($content['securityExperts'] as $certificate)
                <article class="home-card home-cert-card">
                    <div class="wf-expert-badge">
                        <i class="fa-solid fa-award" aria-hidden="true"></i>
                        <span>{{ $certificate }}</span>
                    </div>
                </article>
            @endforeach
        </div>

    </div>
</section>
