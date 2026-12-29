<?php

namespace App\Livewire\Forms;

use App\Livewire\Concerns\HasReCaptcha;
use App\Livewire\Concerns\ProtectsFormSubmissions;
use App\Livewire\Concerns\ProvidesOrganicLeadSource;
use App\Services\LeadService;
use Livewire\Component;

class LeadForm extends Component
{
    use HasReCaptcha;
    use ProtectsFormSubmissions;
    use ProvidesOrganicLeadSource;
    public string $formName = 'lead';
    public string $pageUrl = '';
    public string $name = '';
    public string $email = '';
    public ?string $company = null;
    public bool $submitted = false;

    public function mount(): void
    {
        $this->pageUrl = url()->current();
    }

    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:180'],
            'company' => ['nullable', 'string', 'max:120'],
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

        unset($validated['recaptchaToken']);

        $leadService->createLead([
            ...$validated,
            'form_name' => $validated['formName'],
            'page_url' => $validated['pageUrl'],
        ], 'lead');

        $this->reset(['name', 'email', 'company', 'website']);
        $this->formName = 'lead';
        $this->pageUrl = url()->current();
        $this->resetReCaptcha();
        $this->submitted = true;
        $this->dispatch('form-success-revealed');
    }

    protected function sanitizeFormInput(): void
    {
        $this->name = $this->sanitizePublicFormString($this->name);
        $this->email = strtolower($this->sanitizePublicFormString($this->email));
        $this->company = $this->company !== null ? $this->sanitizePublicFormString($this->company) : null;
        $this->sanitizeSpamProtectionFields();
    }

    public function render()
    {
        return view('livewire.forms.lead-form');
    }
}
