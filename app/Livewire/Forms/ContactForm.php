<?php

namespace App\Livewire\Forms;

use App\Livewire\Concerns\CapturesFormSubmissionPageUrl;
use App\Livewire\Concerns\HasReCaptcha;
use App\Livewire\Concerns\ProtectsFormSubmissions;
use App\Livewire\Concerns\ProvidesOrganicLeadSource;
use App\Services\LeadService;
use App\Support\PathPageUrl;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Throwable;

class ContactForm extends Component
{
    use CapturesFormSubmissionPageUrl;
    use HasReCaptcha;
    use ProtectsFormSubmissions;
    use ProvidesOrganicLeadSource;

    public string $formName = 'contact';

    public string $pageUrl = '';

    public string $idPrefix = 'contact';

    public string $name = '';

    public string $email = '';

    public ?string $phone = null;

    public ?string $company = null;

    public ?string $service = null;

    public string $message = '';

    public bool $acceptedTerms = true;

    public bool $submitted = false;

    public bool $showCompany = true;

    public bool $showService = false;

    /** @var 'default'|'home'|'modal'|'vapt'|'trial' */
    public string $layout = 'default';

    public ?string $submitError = null;

    public string $submitLabel = 'Submit';

    public string $servicePlaceholder = 'Select Service';

    public string $messagePlaceholder = 'Tell us how we can help';

    public string $companyPlaceholder = 'Company';

    public ?int $messageRows = null;

    public ?string $thankYouUrl = null;

    /**
     * @var list<string>
     */
    public array $serviceOptions = [
        'Cybersecurity',
        'Cloud',
        'Finance & Accounting',
        'Automation',
        'BPO',
        'Other',
    ];

    /**
     * @param  list<string>|null  $serviceOptions
     */
    public function mount(
        bool $showCompany = true,
        bool $showService = false,
        string $layout = 'default',
        string $formName = 'contact',
        string $idPrefix = 'contact',
        ?array $serviceOptions = null,
        string $submitLabel = 'Submit',
        string $servicePlaceholder = 'Select Service',
        string $messagePlaceholder = 'Tell us how we can help',
        string $companyPlaceholder = 'Company',
        ?string $initialService = null,
        ?int $messageRows = null,
        ?string $thankYouUrl = null,
    ): void {
        $this->showCompany = $showCompany;
        $this->showService = $showService;
        $this->layout = in_array($layout, ['default', 'home', 'modal', 'vapt', 'trial'], true) ? $layout : 'default';
        $this->formName = $formName;
        $this->idPrefix = $idPrefix;
        $this->submitLabel = $submitLabel !== '' ? $submitLabel : 'Submit';
        $this->servicePlaceholder = $servicePlaceholder !== '' ? $servicePlaceholder : 'Select Service';
        $this->messagePlaceholder = $messagePlaceholder !== '' ? $messagePlaceholder : 'Tell us how we can help';
        $this->companyPlaceholder = $companyPlaceholder !== '' ? $companyPlaceholder : 'Company';
        $this->messageRows = $messageRows !== null && $messageRows > 0 ? $messageRows : null;
        if (is_string($thankYouUrl) && trim($thankYouUrl) !== '') {
            $this->thankYouUrl = trim($thankYouUrl);
        }
        if (is_array($serviceOptions) && $serviceOptions !== []) {
            $this->serviceOptions = array_values(array_filter(
                $serviceOptions,
                static fn (mixed $option): bool => is_string($option) && $option !== ''
            ));
        }
        if (is_string($initialService) && $initialService !== '') {
            $this->service = $initialService;
        }
        $this->syncFormSubmissionPageUrl();
    }

    public function publishedThankYouUrl(): ?string
    {
        if (! is_string($this->thankYouUrl) || trim($this->thankYouUrl) === '') {
            return null;
        }

        return PathPageUrl::withTrailingSlash(url(trim($this->thankYouUrl)));
    }

    public function isCompactLayout(): bool
    {
        return in_array($this->layout, ['home', 'modal'], true);
    }

    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:180'],
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^\+[1-9]\d{6,14}$/'],
            'company' => ['nullable', 'string', 'max:120'],
            'service' => [$this->showService ? 'required' : 'nullable', 'string', 'max:120'],
            'message' => ['required', 'string', 'min:10'],
            'acceptedTerms' => ['accepted'],
            'formName' => ['required', 'string', 'max:100'],
            'pageUrl' => ['required', 'url', 'max:2048'],
            ...$this->getReCaptchaRules(),
        ];
    }

    public function submit(LeadService $leadService): void
    {
        $this->submitted = false;
        $this->submitError = null;

        try {
            $this->sanitizeFormInput();

            if ($this->isAutomatedSpamSubmission()) {
                $this->respondToAutomatedSpamSubmission();

                return;
            }

            $this->syncFormSubmissionPageUrl();

            $validated = $this->validate();

            if ($this->rejectSubmissionRateLimit()) {
                return;
            }

            $this->recordSubmissionRateLimitHit();

            unset($validated['acceptedTerms'], $validated['recaptchaToken']);

            if (! $this->showCompany) {
                $validated['company'] = null;
            }

            if (! $this->showService) {
                $validated['service'] = is_string($this->service) && $this->service !== ''
                    ? $this->service
                    : null;
            }

            $leadPayload = [
                ...$validated,
                'form_name' => $validated['formName'],
                'page_url' => $validated['pageUrl'],
            ];

            if ($this->formName === 'pricing-enquire' && filled($leadPayload['service'] ?? null)) {
                $leadPayload['package_selected'] = $leadPayload['service'];
            }

            $leadService->createLead($leadPayload, 'contact');

            $thankYouUrl = $this->publishedThankYouUrl();

            if ($thankYouUrl) {
                $this->redirect($thankYouUrl);

                return;
            }

            $this->reset(['name', 'email', 'phone', 'company', 'service', 'message', 'website']);
            $this->acceptedTerms = true;
            $this->syncFormSubmissionPageUrl();
            $this->resetReCaptcha();
            $this->submitted = true;
            $this->dispatch('contact-form-submitted');
            $this->dispatch('form-success-revealed');
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            report($exception);
            $this->submitError = 'Something went wrong while sending your message. Please try again.';
        }
    }

    protected function sanitizeFormInput(): void
    {
        $this->name = $this->sanitizePublicFormString($this->name);
        $this->email = strtolower($this->sanitizePublicFormString($this->email));
        $this->phone = $this->phone !== null ? $this->sanitizePublicFormString($this->phone) : null;
        $this->company = $this->company !== null ? $this->sanitizePublicFormString($this->company) : null;
        $this->service = $this->service !== null ? $this->sanitizePublicFormString($this->service) : null;
        $this->message = $this->sanitizePublicFormString($this->message);
        $this->sanitizeSpamProtectionFields();
    }

    public function render()
    {
        return view('livewire.forms.contact-form');
    }
}
