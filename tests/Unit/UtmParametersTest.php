<?php

namespace Tests\Unit;

use App\Support\UtmParameters;
use Tests\TestCase;

class UtmParametersTest extends TestCase
{
    public function test_from_query_sanitizes_and_keeps_the_five_supported_keys(): void
    {
        $parameters = UtmParameters::fromQuery([
            'utm_source' => '  Google  ',
            'utm_medium' => "cpc\n",
            'utm_campaign' => str_repeat('a', 300),
            'utm_term' => '',
            'utm_content' => ['ignored'],
            'gclid' => 'not-a-utm',
        ]);

        $this->assertSame('Google', $parameters['utm_source']);
        $this->assertSame('cpc', $parameters['utm_medium']);
        $this->assertSame(str_repeat('a', 255), $parameters['utm_campaign']);
        $this->assertNull($parameters['utm_term']);
        $this->assertNull($parameters['utm_content']);
        $this->assertTrue(UtmParameters::hasAny($parameters));
    }

    public function test_from_url_reads_query_parameters_and_ignores_fragments(): void
    {
        $parameters = UtmParameters::fromUrl('https://www.ibntech.com/contact/?utm_source=linkedin&utm_campaign=q1-audit#form');

        $this->assertSame('linkedin', $parameters['utm_source']);
        $this->assertSame('q1-audit', $parameters['utm_campaign']);
        $this->assertNull($parameters['utm_medium']);
        $this->assertTrue(UtmParameters::hasAny($parameters));
    }

    public function test_empty_query_is_not_treated_as_a_campaign_hit(): void
    {
        $this->assertFalse(UtmParameters::hasAny(UtmParameters::fromQuery([
            'utm_source' => '   ',
            'page' => '2',
        ])));
        $this->assertFalse(UtmParameters::hasAny(UtmParameters::fromUrl('https://www.ibntech.com/about-us/')));
    }
}
