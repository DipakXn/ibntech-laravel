<section id="services" class="home-section home-services-tabs" aria-labelledby="home-services-title" data-services-tabs>
    <div class="home-shell">
        <div class="services-tabs__heading">
            <div>
                <span class="services-tabs__eyebrow">Our Services</span>
                <h2 id="home-services-title" class="home-section-title">
                    Our Digital Transformation <span class="accent">Services</span>
                </h2>
            </div>
            <p class="services-tabs__lead">Integrated technology and business solutions to help your organization modernize, secure, and grow.</p>
        </div>

        <div class="services-tabs__container">
            <div class="services-tabs__list" role="tablist" aria-label="Digital transformation services">
                @php $serviceIndex = 0; @endphp
                @foreach ($content['services'] as $service)
                    <button type="button" class="services-tabs__tab" role="tab"
                        id="service-tab-{{ $service['id'] }}"
                        aria-controls="service-{{ $service['id'] }}"
                        aria-selected="{{ $serviceIndex === 0 ? 'true' : 'false' }}"
                        tabindex="{{ $serviceIndex === 0 ? '0' : '-1' }}"
                        data-service-tab="{{ $service['id'] }}">
                        <span class="services-tabs__tab-icon" aria-hidden="true">@include('partials.service-icon', ['iconId' => $service['id']])</span>
                        <span>{{ $service['id'] === 'bpo' ? 'BPO Services' : $service['short'] }}</span>
                    </button>
                    @php $serviceIndex++; @endphp
                @endforeach
            </div>

            <div class="services-tabs__panels">
                @php $serviceIndex = 0; @endphp
                @foreach ($content['services'] as $service)
                    @include('partials.service-card', ['service' => $service, 'serviceNumber' => $serviceIndex])
                    @php $serviceIndex++; @endphp
                @endforeach
            </div>
        </div>
    </div>
</section>
