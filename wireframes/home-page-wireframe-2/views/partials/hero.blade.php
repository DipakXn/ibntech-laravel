@php
    $heroSlides = $content['heroSlides'];
    $heroSlideCount = count($heroSlides);
@endphp
<section class="home-hero hero-slider" aria-roledescription="carousel" aria-label="IBN Technologies capabilities" data-home-hero data-hero-slider tabindex="0">
    <div class="hero-slider__viewport" id="hero-slider-viewport" data-slider-viewport>
        @foreach ($heroSlides as $index => $slide)
            <div class="hero-slider__slide hero-slider__slide--{{ $slide['service'] }}{{ $index === 0 ? ' is-active' : '' }}" id="hero-slide-{{ $index + 1 }}"
                data-slider-slide role="group" aria-roledescription="slide"
                aria-label="Slide {{ $index + 1 }} of {{ $heroSlideCount }}: {{ $slide['label'] }}"
                @if ($index !== 0) aria-hidden="true" inert @endif>
                <div class="hero-slider__background" aria-hidden="true">
                    <img src="{{ $slide['image'] }}" alt="" width="1024" height="512" draggable="false"
                        @if ($index === 0) fetchpriority="high" @else decoding="async" @endif>
                </div>
                <div class="home-shell home-hero__layout hero-slider__layout">
                    <div class="home-hero__copy">
                        <div class="home-hero__badge">{{ $slide['badge'] }}</div>
                        @if ($index === 0)
                            <h1 id="home-hero-title" class="hero-slider__title">{{ $slide['title'] }} <span class="home-hero__highlight">{{ $slide['highlight'] }}</span></h1>
                        @else
                            <h2 class="hero-slider__title">{{ $slide['title'] }} <span class="home-hero__highlight">{{ $slide['highlight'] }}</span></h2>
                        @endif
                        @if (empty($slide['services']))
                            <ul class="hero-slider__tags" aria-label="Key capabilities">
                                @foreach ($slide['tags'] as $tag)
                                    <li>{{ $tag }}</li>
                                @endforeach
                            </ul>
                        @endif
                        <p class="home-hero__description{{ !empty($slide['services']) ? ' hero-slider__description--services' : '' }}">{{ $slide['description'] }}</p>
                        @if (!empty($slide['services']))
                            <ul class="hero-slider__services" aria-label="Our main services">
                                @foreach ($slide['services'] as $serviceId => $serviceName)
                                    <li>
                                        <a href="#service-{{ $serviceId }}" draggable="false">
                                            <span class="hero-slider__service-icon" aria-hidden="true">@include('partials.service-icon', ['iconId' => $serviceId])</span>
                                            <span>{{ $serviceName }}</span>
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                        <div class="home-hero__actions">
                            <a href="#home-form" class="home-hero__button home-hero__button--primary">Contact Our Expert</a>
                            <a href="{{ $slide['href'] ?? '#service-' . $slide['service'] }}" class="home-hero__button home-hero__button--secondary">{{ $slide['link'] }}</a>
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="home-shell hero-slider__controls-shell">
        <div class="hero-slider__controls">
            <p class="hero-slider__counter" aria-hidden="true"><strong data-slider-current>01</strong><span>/ {{ str_pad((string) $heroSlideCount, 2, '0', STR_PAD_LEFT) }}</span><span class="hero-slider__current-label" data-slider-label>{{ $heroSlides[0]['label'] }}</span></p>
            <div class="hero-slider__navigation">
                <button type="button" class="hero-slider__control" data-slider-prev aria-label="Previous slide" aria-controls="hero-slider-viewport">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>
                </button>
                <div class="hero-slider__dots" role="group" aria-label="Choose slide">
                    @foreach ($heroSlides as $index => $slide)
                        <button type="button" class="hero-slider__dot{{ $index === 0 ? ' is-active' : '' }}" data-slider-dot data-label="{{ $slide['label'] }}"
                            aria-label="Go to slide {{ $index + 1 }}: {{ $slide['label'] }}" aria-controls="hero-slide-{{ $index + 1 }}"
                            @if ($index === 0) aria-current="true" @endif><span></span></button>
                    @endforeach
                </div>
                <button type="button" class="hero-slider__control" data-slider-next aria-label="Next slide" aria-controls="hero-slider-viewport">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
                </button>
                <button type="button" class="hero-slider__control hero-slider__pause" data-slider-pause aria-label="Pause slideshow" aria-pressed="false">
                    <svg class="hero-slider__pause-icon" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M7 5h4v14H7zM13 5h4v14h-4z"/></svg>
                    <svg class="hero-slider__play-icon" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="m8 5 11 7-11 7z"/></svg>
                </button>
            </div>
        </div>
    </div>
</section>
