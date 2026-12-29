{{-- JSON-LD is validated and re-encoded in SeoService::current() before render. --}}
@if(!empty($seo['json_ld']))
    <script type="application/ld+json">{!! $seo['json_ld'] !!}</script>
@endif

@if(!empty($seo['custom_head_code']))
    {!! $seo['custom_head_code'] !!}
@endif