<?php

namespace Tests\Unit;

use App\Livewire\Forms\LandingInquiryForm;
use Livewire\Livewire;
use Tests\TestCase;

class LandingInquiryFormReCaptchaGatingTest extends TestCase
{
    public function test_it_does_not_apply_recaptcha_when_opted_out_in_local(): void
    {
        $this->app['env'] = 'local';
        config([
            'services.recaptcha.site_key' => null,
            'services.recaptcha.secret_key' => null,
        ]);

        Livewire::test(LandingInquiryForm::class, [
            'landingPageSlug' => 'test-slug',
            'landingPageTitle' => 'Test',
            'withRecaptcha' => false,
        ])
            ->assertSet('withRecaptcha', false)
            ->tap(function ($component): void {
                $this->assertFalse($component->instance()->shouldApplyReCaptchaValidation());
                $this->assertFalse($component->instance()->showsRecaptchaWidget());
            });
    }

    public function test_it_enforces_recaptcha_in_production_when_misconfigured_even_if_opted_out(): void
    {
        $this->app['env'] = 'production';
        config([
            'services.recaptcha.site_key' => null,
            'services.recaptcha.secret_key' => null,
        ]);

        Livewire::test(LandingInquiryForm::class, [
            'landingPageSlug' => 'test-slug',
            'landingPageTitle' => 'Test',
            'withRecaptcha' => false,
        ])->tap(function ($component): void {
            $this->assertTrue($component->instance()->shouldApplyReCaptchaValidation());
            $this->assertFalse($component->instance()->showsRecaptchaWidget());
        });
    }

    public function test_it_shows_widget_when_opted_in_and_configured(): void
    {
        $this->app['env'] = 'production';
        config([
            'services.recaptcha.site_key' => 'site-key',
            'services.recaptcha.secret_key' => 'secret-key',
        ]);

        Livewire::test(LandingInquiryForm::class, [
            'landingPageSlug' => 'test-slug',
            'landingPageTitle' => 'Test',
            'withRecaptcha' => true,
        ])->tap(function ($component): void {
            $this->assertTrue($component->instance()->shouldApplyReCaptchaValidation());
            $this->assertTrue($component->instance()->showsRecaptchaWidget());
        });
    }
}