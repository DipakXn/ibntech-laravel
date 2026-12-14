<?php

namespace Tests\Unit;

use App\Rules\ReCaptcha;
use App\Rules\ReCaptchaNotConfigured;
use App\Support\ReCaptcha\ReCaptchaRuleResolver;
use Tests\TestCase;

class ReCaptchaRuleResolverTest extends TestCase
{
    private ReCaptchaRuleResolver $resolver;

    protected function setUp(): void
    {
        parent::setUp();
        $this->resolver = new ReCaptchaRuleResolver();
    }

    public function test_it_is_not_configured_when_either_key_is_missing(): void
    {
        config([
            'services.recaptcha.site_key' => '',
            'services.recaptcha.secret_key' => 'secret',
        ]);

        $this->assertFalse($this->resolver->isConfigured());

        config([
            'services.recaptcha.site_key' => 'site',
            'services.recaptcha.secret_key' => null,
        ]);

        $this->assertFalse($this->resolver->isConfigured());
    }

    public function test_it_is_configured_when_both_keys_are_present(): void
    {
        config([
            'services.recaptcha.site_key' => 'site-key',
            'services.recaptcha.secret_key' => 'secret-key',
        ]);

        $this->assertTrue($this->resolver->isConfigured());
    }

    public function test_production_enforcement_when_misconfigured(): void
    {
        $this->app['env'] = 'production';
        config([
            'services.recaptcha.site_key' => null,
            'services.recaptcha.secret_key' => null,
        ]);

        $this->assertTrue($this->resolver->requiresProductionEnforcement());
    }

    public function test_no_production_enforcement_when_configured(): void
    {
        $this->app['env'] = 'production';
        config([
            'services.recaptcha.site_key' => 'site-key',
            'services.recaptcha.secret_key' => 'secret-key',
        ]);

        $this->assertFalse($this->resolver->requiresProductionEnforcement());
    }

    public function test_no_production_enforcement_in_local_when_misconfigured(): void
    {
        $this->app['env'] = 'local';
        config([
            'services.recaptcha.site_key' => null,
            'services.recaptcha.secret_key' => null,
        ]);

        $this->assertFalse($this->resolver->requiresProductionEnforcement());
    }

    public function test_rules_return_recaptcha_verification_when_configured(): void
    {
        $this->app['env'] = 'production';
        config([
            'services.recaptcha.site_key' => 'site-key',
            'services.recaptcha.secret_key' => 'secret-key',
        ]);

        $rules = $this->resolver->rules();

        $this->assertArrayHasKey('recaptchaToken', $rules);
        $this->assertContains('required', $rules['recaptchaToken']);
        $this->assertTrue(collect($rules['recaptchaToken'])->contains(fn (mixed $rule): bool => $rule instanceof ReCaptcha));
    }

    public function test_rules_fail_closed_in_production_when_misconfigured(): void
    {
        $this->app['env'] = 'production';
        config([
            'services.recaptcha.site_key' => null,
            'services.recaptcha.secret_key' => null,
        ]);

        $rules = $this->resolver->rules();

        $this->assertArrayHasKey('recaptchaToken', $rules);
        $this->assertTrue(collect($rules['recaptchaToken'])->contains(fn (mixed $rule): bool => $rule instanceof ReCaptchaNotConfigured));
    }

    public function test_rules_skip_in_local_when_misconfigured(): void
    {
        $this->app['env'] = 'local';
        config([
            'services.recaptcha.site_key' => null,
            'services.recaptcha.secret_key' => null,
        ]);

        $this->assertSame([], $this->resolver->rules());
    }

    public function test_rules_skip_in_staging_when_misconfigured(): void
    {
        $this->app['env'] = 'staging';
        config([
            'services.recaptcha.site_key' => null,
            'services.recaptcha.secret_key' => null,
        ]);

        $this->assertSame([], $this->resolver->rules());
    }
}