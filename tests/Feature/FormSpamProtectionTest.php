<?php

namespace Tests\Feature;

use App\Livewire\ContactModal;
use App\Livewire\Forms\ContactForm;
use App\Livewire\Forms\EbookDownloadForm;
use App\Livewire\Forms\LeadForm;
use App\Models\Ebook;
use App\Models\Lead;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class FormSpamProtectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_contact_form_honeypot_shows_success_without_storing_lead(): void
    {
        Queue::fake();

        Livewire::test(ContactForm::class)
            ->set('name', 'Bot User')
            ->set('email', 'bot-contact@example.com')
            ->set('message', 'This is an automated submission attempt.')
            ->set('acceptedTerms', true)
            ->set('pageUrl', 'https://example.com/contact')
            ->set('website', 'https://spam.example')
            ->call('submit')
            ->assertHasNoErrors()
            ->assertSet('submitted', true);

        $this->assertDatabaseMissing('form_submissions', [
            'email' => 'bot-contact@example.com',
        ]);

        Queue::assertNothingPushed();
    }

    public function test_lead_form_honeypot_shows_success_without_storing_lead(): void
    {
        Queue::fake();

        Livewire::test(LeadForm::class)
            ->set('name', 'Bot User')
            ->set('email', 'bot-lead@example.com')
            ->set('pageUrl', 'https://example.com/services')
            ->set('website', 'https://spam.example')
            ->call('submit')
            ->assertHasNoErrors()
            ->assertSet('submitted', true);

        $this->assertDatabaseMissing('form_submissions', [
            'email' => 'bot-lead@example.com',
        ]);
    }

    public function test_ebook_form_honeypot_shows_success_without_storing_lead_or_download(): void
    {
        Queue::fake();

        $ebook = $this->publishedEbookWithPdf();

        Livewire::test(EbookDownloadForm::class, [
            'ebookSlug' => $ebook->slug,
            'ebookTitle' => $ebook->title,
        ])
            ->set('name', 'Bot User')
            ->set('email', 'bot-ebook@example.com')
            ->set('acceptedTerms', true)
            ->set('pageUrl', 'https://example.com/ebook/sample')
            ->set('website', 'https://spam.example')
            ->call('submit')
            ->assertHasNoErrors()
            ->assertSet('submitted', true)
            ->assertSet('downloadUrl', null);

        $this->assertDatabaseMissing('form_submissions', [
            'email' => 'bot-ebook@example.com',
        ]);
    }

    public function test_vapt_quote_modal_embeds_contact_form_and_honeypot_rejects_spam(): void
    {
        Queue::fake();

        Livewire::test(ContactModal::class)
            ->dispatch('open-contact-modal', service: 'Gold', variant: 'vapt-quote')
            ->assertSet('isOpen', true)
            ->assertSeeLivewire(ContactForm::class);

        Livewire::test(ContactForm::class, [
            'showCompany' => false,
            'showService' => true,
            'formName' => 'vapt-pricing-quote',
            'idPrefix' => 'modal-vapt-quote',
            'layout' => 'modal',
            'serviceOptions' => ['Silver', 'Gold', 'Platinum'],
            'initialService' => 'Gold',
        ])
            ->set('name', 'Bot User')
            ->set('email', 'bot-quote@example.com')
            ->set('service', 'Gold')
            ->set('message', 'Automated quote request attempt with enough text.')
            ->set('acceptedTerms', true)
            ->set('pageUrl', 'https://example.com/vapt-services')
            ->set('website', 'https://spam.example')
            ->call('submit')
            ->assertHasNoErrors()
            ->assertSet('submitted', true);

        $this->assertDatabaseMissing('form_submissions', [
            'email' => 'bot-quote@example.com',
        ]);
    }

    public function test_contact_form_is_rate_limited_per_form_name(): void
    {
        Queue::fake();
        RateLimiter::clear('form-submission:contact:127.0.0.1');

        for ($i = 1; $i <= 5; $i++) {
            Livewire::test(ContactForm::class)
                ->set('name', 'User '.$i)
                ->set('email', 'contact'.$i.'@example.com')
                ->set('message', 'Need help with outsourced bookkeeping services.')
                ->set('acceptedTerms', true)
                ->set('pageUrl', 'https://example.com/contact')
                ->call('submit')
                ->assertHasNoErrors();
        }

        Livewire::test(ContactForm::class)
            ->set('name', 'User Six')
            ->set('email', 'contact6@example.com')
            ->set('message', 'Need help with outsourced bookkeeping services.')
            ->set('acceptedTerms', true)
            ->set('pageUrl', 'https://example.com/contact')
            ->call('submit')
            ->assertHasErrors(['email']);

        $this->assertDatabaseMissing('form_submissions', [
            'email' => 'contact6@example.com',
        ]);
    }

    public function test_lead_form_rate_limit_is_independent_of_contact_form(): void
    {
        Queue::fake();
        RateLimiter::clear('form-submission:contact:127.0.0.1');

        for ($i = 1; $i <= 5; $i++) {
            Livewire::test(ContactForm::class)
                ->set('name', 'User '.$i)
                ->set('email', 'contact'.$i.'@example.com')
                ->set('message', 'Need help with outsourced bookkeeping services.')
                ->set('acceptedTerms', true)
                ->set('pageUrl', 'https://example.com/contact')
                ->call('submit')
                ->assertHasNoErrors();
        }

        Livewire::test(LeadForm::class)
            ->set('name', 'CTA Lead')
            ->set('email', 'still-works@example.com')
            ->set('pageUrl', 'https://example.com/services')
            ->call('submit')
            ->assertHasNoErrors()
            ->assertSet('submitted', true);

        $this->assertDatabaseHas('form_submissions', [
            'email' => 'still-works@example.com',
            'form_name' => 'lead',
        ]);
    }

    public function test_contact_form_strips_html_from_submitted_fields(): void
    {
        Queue::fake();

        Livewire::test(ContactForm::class)
            ->set('name', '<b>Jane</b> Doe')
            ->set('email', 'jane@example.com')
            ->set('message', '<script>x</script>Need help with outsourced bookkeeping services.')
            ->set('acceptedTerms', true)
            ->set('pageUrl', 'https://example.com/contact')
            ->call('submit')
            ->assertHasNoErrors();

        $lead = Lead::query()->where('email', 'jane@example.com')->first();

        $this->assertNotNull($lead);
        $this->assertSame('Jane Doe', $lead->name);
        $this->assertSame('xNeed help with outsourced bookkeeping services.', $lead->message);
    }

    private function publishedEbookWithPdf(): Ebook
    {
        Storage::fake('media');

        $ebook = Ebook::query()->create([
            'title' => 'Cloud Playbook',
            'slug' => 'cloud-playbook',
            'template' => 'default',
            'excerpt' => 'A delivery playbook.',
            'content' => [],
            'status' => 'published',
        ]);

        $ebook
            ->addMedia(UploadedFile::fake()->create('ebook.pdf', 120, 'application/pdf'))
            ->toMediaCollection('download_pdf');

        return $ebook->fresh();
    }
}