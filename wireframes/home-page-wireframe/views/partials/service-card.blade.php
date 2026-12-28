<div id="service-{{ $service['id'] }}" class="services-tabs__panel" role="tabpanel"
    aria-labelledby="service-tab-{{ $service['id'] }}" tabindex="0"
    data-service-panel="{{ $service['id'] }}" @if ($serviceNumber !== 0) hidden @endif>
    <div class="services-tabs__overview">
        <div>
            <h3>{{ $service['title'] }}</h3>
            <p>{{ $service['description'] }}</p>
        </div>
        <a href="#home-form" class="services-tabs__discuss" data-select-service="{{ $service['title'] }}">
            Discuss Your Needs <span aria-hidden="true">→</span>
        </a>
    </div>

    <ul class="services-tabs__items" aria-label="{{ $service['title'] }} solutions">
        @foreach ($service['items'] as $item)
            <li>
                <a href="{{ $siteUrl . $item['path'] }}">
                    @if (count($service['items']) === 1)
                        <span class="services-tabs__featured-icon" aria-hidden="true">@include('partials.service-icon', ['iconId' => $service['id']])</span>
                    @endif
                    <span class="services-tabs__item-title">{{ $item['title'] }}</span>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
                </a>
            </li>
        @endforeach
    </ul>
</div>
