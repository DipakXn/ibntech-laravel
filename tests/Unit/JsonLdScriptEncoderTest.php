<?php

namespace Tests\Unit;

use App\Support\Seo\JsonLdScriptEncoder;
use Tests\TestCase;

class JsonLdScriptEncoderTest extends TestCase
{
    public function test_it_reencodes_valid_json_objects(): void
    {
        $input = '{"@context":"https://schema.org","@type":"FAQPage"}';

        $encoded = JsonLdScriptEncoder::encodeForScript($input);

        $this->assertNotNull($encoded);
        $this->assertSame(
            json_decode($input, true),
            json_decode($encoded, true),
        );
    }

    public function test_it_accepts_json_array_roots(): void
    {
        $input = '[{"@type":"Thing"},{"@type":"Thing"}]';

        $this->assertNotNull(JsonLdScriptEncoder::encodeForScript($input));
        $this->assertTrue(JsonLdScriptEncoder::isValidJsonLd($input));
    }

    public function test_it_hex_escapes_script_breakout_sequences(): void
    {
        $input = '{"x":"</script><script>alert(1)</script>"}';

        $encoded = JsonLdScriptEncoder::encodeForScript($input);

        $this->assertNotNull($encoded);
        $this->assertStringNotContainsString('</script>', $encoded);
        $this->assertMatchesRegularExpression('/\\\\u003[cC]\/script\\\\u003[eE]/', $encoded);
    }

    public function test_it_returns_null_for_invalid_json(): void
    {
        $this->assertNull(JsonLdScriptEncoder::encodeForScript('not-json'));
        $this->assertFalse(JsonLdScriptEncoder::isValidJsonLd('not-json'));
    }

    public function test_it_returns_null_for_scalar_json_roots(): void
    {
        $this->assertNull(JsonLdScriptEncoder::encodeForScript('"just a string"'));
        $this->assertFalse(JsonLdScriptEncoder::isValidJsonLd('"just a string"'));
    }

    public function test_empty_string_encodes_to_null(): void
    {
        $this->assertNull(JsonLdScriptEncoder::encodeForScript(''));
        $this->assertNull(JsonLdScriptEncoder::encodeForScript(null));
        $this->assertTrue(JsonLdScriptEncoder::isValidJsonLd(''));
    }
}