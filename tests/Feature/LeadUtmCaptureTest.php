<?php

namespace Tests\Feature;

use App\Filament\Resources\Leads\Pages\EditLead;
use App\Filament\Resources\Leads\Pages\ListLeads;
use App\Filament\Resources\Leads\Pages\ViewLead;
use App\Livewire\Forms\ContactForm;
use App\Livewire\Forms\LandingInquiryForm;
use App\Models\LandingPage;
use App\Models\Lead;
use App\Models\Page;
use App\Models\User;
use App\Services\LeadService;
use App\Services\Leads\SubmissionCsvExporter;
use App\Support\LeadSource;
use App\Support\UtmParameters;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

class LeadUtmCaptureTest extends TestCase
{
    use RefreshDatabase;

    private const CHROME = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36';

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_public_get_with_utm_stores_last_touch_values_in_the_session(): void
    {
        $this->createPublishedPage();

        $this->browser()->get('/about-us/?utm_source=google&utm_medium=cpc&utm_campaign=spring-audit&utm_term=vapt&utm_content=hero')
            ->assertOk();

        $this->assertSame([
            'utm_source' => 'google',
            'utm_medium' => 'cpc',
            'utm_campaign' => 'spring-audit',
            'utm_term' => 'vapt',
            'utm_content' => 'hero',
        ], session(UtmParameters::SESSION_KEY));
    }

    public function test_later_get_without_utm_keeps_the_previous_campaign_and_a_new_campaign_replaces_it(): void
    {
        $this->createPublishedPage();

        $this->browser()->get('/about-us/?utm_source=google&utm_medium=cpc&utm_campaign=spring-audit')
            ->assertOk();

        $this->browser()->get('/about-us/?utm_source=')->assertOk();

        $this->assertSame('google', session(UtmParameters::SESSION_KEY)['utm_source']);
        $this->assertSame('spring-audit', session(UtmParameters::SESSION_KEY)['utm_campaign']);

        $this->browser()->get('/about-us/')->assertOk();

        $this->assertSame('google', session(UtmParameters::SESSION_KEY)['utm_source']);

        $this->browser()->get('/about-us/?utm_source=linkedin&utm_campaign=retargeting')->assertOk();

        $this->assertSame([
            'utm_source' => 'linkedin',
            'utm_medium' => null,
            'utm_campaign' => 'retargeting',
            'utm_term' => null,
            'utm_content' => null,
        ], session(UtmParameters::SESSION_KEY));
    }

    public function test_admin_requests_do_not_overwrite_captured_utm_values(): void
    {
        $this->createPublishedPage();
        $admin = User::factory()->create(['role' => User::ROLE_ADMINISTRATOR]);

        $this->browser()->get('/about-us/?utm_source=google&utm_campaign=spring-audit')->assertOk();

        $this->actingAs($admin)
            ->browser()
            ->get('/admin?utm_source=internal&utm_campaign=should-not-store');

        $this->assertSame('google', session(UtmParameters::SESSION_KEY)['utm_source']);
        $this->assertSame('spring-audit', session(UtmParameters::SESSION_KEY)['utm_campaign']);
    }

    public function test_create_lead_stores_session_utm_and_keeps_organic_lead_source(): void
    {
        Queue::fake();

        $this->withSession([
            UtmParameters::SESSION_KEY => [
                'utm_source' => 'google',
                'utm_medium' => 'cpc',
                'utm_campaign' => 'spring-audit',
                'utm_term' => 'vapt',
                'utm_content' => 'hero',
            ],
        ]);

        $lead = app(LeadService::class)->createLead([
            'name' => 'Jane Doe',
            'email' => 'utm-session@example.com',
            'form_name' => 'contact',
            'page_url' => 'https://example.com/contact/',
            'utm_source' => 'tampered',
            'message' => 'Need a security review.',
        ]);

        $fresh = $lead->fresh();

        $this->assertSame('google', $fresh->utm_source);
        $this->assertSame('cpc', $fresh->utm_medium);
        $this->assertSame('spring-audit', $fresh->utm_campaign);
        $this->assertSame('vapt', $fresh->utm_term);
        $this->assertSame('hero', $fresh->utm_content);
        $this->assertSame(LeadSource::ORGANIC_SEO, data_get($fresh->payload, 'lead_source'));
        $this->assertNull(data_get($fresh->payload, 'utm_source'));
    }

    public function test_create_lead_falls_back_to_utm_on_the_page_url_when_the_session_is_empty(): void
    {
        Queue::fake();

        $lead = app(LeadService::class)->createLead([
            'name' => 'Jane Doe',
            'email' => 'utm-page-url@example.com',
            'form_name' => 'contact',
            'page_url' => 'https://example.com/contact/?utm_source=newsletter&utm_medium=email&utm_campaign=april',
        ]);

        $fresh = $lead->fresh();

        $this->assertSame('newsletter', $fresh->utm_source);
        $this->assertSame('email', $fresh->utm_medium);
        $this->assertSame('april', $fresh->utm_campaign);
        $this->assertSame(LeadSource::ORGANIC_SEO, $fresh->lead_source);
    }

    public function test_contact_form_persists_captured_utm_after_the_visitor_leaves_the_campaign_url(): void
    {
        Queue::fake();
        $this->createPublishedPage();

        $this->browser()->get('/about-us/?utm_source=google&utm_medium=cpc&utm_campaign=spring-audit')->assertOk();
        $this->browser()->get('/about-us/')->assertOk();

        Livewire::test(ContactForm::class)
            ->set('name', 'Jane Doe')
            ->set('email', 'utm-contact@example.com')
            ->set('message', 'Please contact me about managed security.')
            ->set('acceptedTerms', true)
            ->set('pageUrl', 'https://example.com/about-us/')
            ->call('submit')
            ->assertHasNoErrors();

        $lead = Lead::query()->where('email', 'utm-contact@example.com')->first();

        $this->assertNotNull($lead);
        $this->assertSame('google', $lead->utm_source);
        $this->assertSame('cpc', $lead->utm_medium);
        $this->assertSame('spring-audit', $lead->utm_campaign);
        $this->assertSame(LeadSource::ORGANIC_SEO, data_get($lead->payload, 'lead_source'));
    }

    public function test_landing_inquiry_stores_utm_without_recording_organic_lead_source(): void
    {
        Queue::fake();

        LandingPage::query()->create([
            'title' => 'VAPT Audit Services',
            'slug' => 'vapt-audit-services',
            'template' => 'vapt-audit-services',
            'status' => 'published',
            'published_at' => now(),
        ]);

        $this->withSession([
            UtmParameters::SESSION_KEY => [
                'utm_source' => 'bing',
                'utm_medium' => 'cpc',
                'utm_campaign' => 'vapt-lp',
                'utm_term' => null,
                'utm_content' => null,
            ],
        ]);

        Livewire::test(LandingInquiryForm::class, [
            'landingPageSlug' => 'vapt-audit-services',
            'landingPageTitle' => 'VAPT Audit Services',
        ])
            ->set('name', 'Jane Doe')
            ->set('email', 'utm-landing@example.com')
            ->set('phone', '+14155550123')
            ->set('company', 'Acme Inc')
            ->set('message', 'Need a VAPT audit for our applications.')
            ->set('acceptedTerms', true)
            ->set('pageUrl', 'http://localhost/lp/vapt-audit-services/')
            ->call('submit')
            ->assertHasNoErrors();

        $lead = Lead::query()->where('email', 'utm-landing@example.com')->first();

        $this->assertNotNull($lead);
        $this->assertSame('bing', $lead->utm_source);
        $this->assertSame('vapt-lp', $lead->utm_campaign);
        $this->assertNull(data_get($lead->payload, 'lead_source'));
    }

    public function test_admin_dashboard_and_csv_include_utm_fields(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMINISTRATOR]);

        $lead = Lead::query()->create([
            'name' => 'Campaign Lead',
            'email' => 'campaign@example.com',
            'form_name' => 'contact',
            'page_url' => 'https://example.com/contact/',
            'utm_source' => 'google',
            'utm_medium' => 'cpc',
            'utm_campaign' => 'spring-audit',
            'utm_term' => 'vapt',
            'utm_content' => 'hero',
            'payload' => [
                'lead_source' => LeadSource::ORGANIC_SEO,
            ],
        ]);

        $other = Lead::query()->create([
            'name' => 'Organic Lead',
            'email' => 'organic-utm@example.com',
            'form_name' => 'contact',
            'payload' => [
                'lead_source' => LeadSource::ORGANIC_SEO,
            ],
        ]);

        $this->actingAs($admin);

        Livewire::test(ListLeads::class)
            ->assertOk()
            ->assertSee('UTM source')
            ->assertSee('google')
            ->assertSee('spring-audit')
            ->searchTable('spring-audit')
            ->assertCanSeeTableRecords([$lead])
            ->assertCanNotSeeTableRecords([$other]);

        Livewire::test(ListLeads::class)
            ->filterTable('utm_source', 'google')
            ->assertCanSeeTableRecords([$lead])
            ->assertCanNotSeeTableRecords([$other]);

        Livewire::test(ViewLead::class, ['record' => $lead->getRouteKey()])
            ->assertOk()
            ->assertSee('Campaign')
            ->assertSee('google')
            ->assertSee('cpc')
            ->assertSee('spring-audit')
            ->assertSee('vapt')
            ->assertSee('hero')
            ->assertSee(LeadSource::ORGANIC_SEO);

        Livewire::test(EditLead::class, ['record' => $lead->getRouteKey()])
            ->assertOk()
            ->assertSee('UTM source')
            ->assertSee('google')
            ->assertSee('spring-audit');

        $response = app(SubmissionCsvExporter::class)->download(Lead::query()->whereKey($lead->getKey()));
        $contents = $this->readStreamedResponse($response);

        $this->assertStringContainsString('UTM source', $contents);
        $this->assertStringContainsString('UTM medium', $contents);
        $this->assertStringContainsString('UTM campaign', $contents);
        $this->assertStringContainsString('UTM term', $contents);
        $this->assertStringContainsString('UTM content', $contents);
        $this->assertStringContainsString('google', $contents);
        $this->assertStringContainsString('spring-audit', $contents);
        $this->assertStringContainsString(LeadSource::ORGANIC_SEO, $contents);
    }

    private function browser(): static
    {
        return $this->withHeaders(['User-Agent' => self::CHROME]);
    }

    private function createPublishedPage(): Page
    {
        return Page::query()->create([
            'title' => 'About us',
            'slug' => 'about-us',
            'template' => 'about',
            'status' => 'published',
            'published_at' => now(),
        ]);
    }

    private function readStreamedResponse(\Symfony\Component\HttpFoundation\StreamedResponse $response): string
    {
        ob_start();
        $response->sendContent();

        return (string) ob_get_clean();
    }
}
