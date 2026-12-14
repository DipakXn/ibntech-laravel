<?php

namespace App\Livewire\Forms;

use App\Livewire\Concerns\HasReCaptcha;
use App\Livewire\Concerns\ProtectsFormSubmissions;
use App\Livewire\Concerns\ProvidesOrganicLeadSource;
use App\Services\LeadService;
use Livewire\Component;

class NewsletterInquiryForm extends Component
{
    use HasReCaptcha;
    use ProtectsFormSubmissions;
    use ProvidesOrganicLeadSource;
    public string $formName = 'newsletter_inquiry';
    public string $pageUrl = '';
    public string $name = '';
    public ?string $company = null;
    public string $email = '';
    public ?string $phone = null;
    public string $industry = '';
    public string $message = '';
    public bool $acceptedTerms = true;
    public bool $submitted = false;

    public function mount(): void
    {
        $this->pageUrl = url()->current();
    }

    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'company' => ['nullable', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:180'],
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^\+[1-9]\d{6,14}$/'],
            'industry' => ['required', 'string', 'max:120'],
            'message' => ['required', 'string', 'min:10'],
            'acceptedTerms' => ['accepted'],
            'formName' => ['required', 'string', 'max:100'],
            'pageUrl' => ['required', 'url', 'max:2048'],
            ...$this->getReCaptchaRules(),
        ];
    }

    public function submit(LeadService $leadService): void
    {
        $this->sanitizeFormInput();

        if ($this->isAutomatedSpamSubmission()) {
            $this->respondToAutomatedSpamSubmission();

            return;
        }

        $validated = $this->validate();

        if ($this->rejectSubmissionRateLimit()) {
            return;
        }

        $this->recordSubmissionRateLimitHit();

        unset($validated['acceptedTerms']);
        unset($validated['recaptchaToken']);

        $leadService->createLead([
            ...$validated,
            'form_name' => $validated['formName'],
            'page_url' => $validated['pageUrl'],
        ], 'newsletter_inquiry');

        $this->reset(['name', 'company', 'email', 'phone', 'industry', 'message', 'website']);
        $this->acceptedTerms = true;
        $this->formName = 'newsletter_inquiry';
        $this->pageUrl = url()->current();
        $this->resetReCaptcha();
        $this->submitted = true;
        $this->dispatch('form-success-revealed');
    }

    protected function sanitizeFormInput(): void
    {
        $this->name = $this->sanitizePublicFormString($this->name);
        $this->company = $this->company !== null ? $this->sanitizePublicFormString($this->company) : null;
        $this->email = strtolower($this->sanitizePublicFormString($this->email));
        $this->phone = $this->phone !== null ? $this->sanitizePublicFormString($this->phone) : null;
        $this->industry = $this->sanitizePublicFormString($this->industry);
        $this->message = $this->sanitizePublicFormString($this->message);
        $this->sanitizeSpamProtectionFields();
    }

    public function render()
    {
        return view('livewire.forms.newsletter-inquiry-form');
    }
}
