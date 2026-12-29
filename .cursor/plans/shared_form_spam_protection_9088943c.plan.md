---
name: Shared form spam protection
overview: Extract honeypot, timing, and per-form rate-limit logic from LandingInquiryForm into a reusable Livewire concern; add baseline input sanitization on all public non-landing forms; audit ContactModal wiring so embedded ContactForm instances receive full protection; extend feature tests. reCAPTCHA fail-closed remains out of scope (CMS review).
todos:
  - id: concern
    content: Add ProtectsFormSubmissions trait (honeypot, timing, per-form rate limit, fake-success helper)
    status: completed
  - id: sanitization
    content: Add shared baseline sanitize helper/trait for non-landing public forms (trim + strip_tags on text fields)
    status: completed
  - id: honeypot-blade
    content: Create x-forms.honeypot and add to all 7 form Blade views
    status: completed
  - id: wire-forms
    content: Use trait + sanitization in all Livewire form submit() methods; refactor LandingInquiryForm
    status: completed
  - id: contact-modal
    content: Audit ContactModal + contact-modal.blade.php wiring (nested ContactForm, wire:key, form names, protection coverage)
    status: completed
  - id: tests
    content: Add FormSpamProtectionTest (honeypot, per-form rate limit, modal quote path); update LandingPageTest + ConstructionConsultationFormTest + sanitization asserts
    status: completed
  - id: docs
    content: Update form-submissions user guide spam section
    status: completed
isProject: false
---

# Shared Livewire form spam protection

## Scope

**In scope**

- **Per-form rate limiting (default):** 5 submissions / minute / IP per logical form key (see rate key rules below). Landing pages keep a dedicated bucket via override.
- **Honeypot enforcement:** hidden `website` field + server-side rejection with fake success (no persistence).
- **Form submission timing:** minimum 2 seconds from load before a “real” submit (unchanged from landing; bypassed under PHPUnit).
- **ContactModal audit/wiring:** verify and fix if needed so every nested [`ContactForm`](app/Livewire/Forms/ContactForm.php) inside [`contact-modal.blade.php`](resources/views/livewire/contact-modal.blade.php) gets honeypot markup and trait logic (`header-contact-modal`, `vapt-pricing-quote`, `pricing-enquire`).
- **Baseline input sanitization** on all **public non-landing** forms: `trim(strip_tags())` on user-editable string fields before validation/persistence (match landing’s [`sanitizeString`](app/Livewire/Forms/LandingInquiryForm.php) behavior). Landing keeps its existing `sanitizeInput()` (may call shared helper internally but no behavior change required).

**Out of scope (tracked separately)**

- reCAPTCHA **fail-closed in production** — implemented in [reCAPTCHA config handling](.cursor/plans/recaptcha_config_handling_346b1c7b.plan.md) (includes `LandingInquiryForm` `withRecaptcha=false` production misconfiguration and integration with this plan).
- Changing validation rules, `LeadService` payloads, notification jobs, or thank-you URL behavior beyond sanitization side effects.

## Current state

| Component | Location | Persistence | Spam protection today |
|-----------|----------|-------------|----------------------|
| Landing inquiries | [`app/Livewire/Forms/LandingInquiryForm.php`](app/Livewire/Forms/LandingInquiryForm.php) | `LeadService` | Honeypot, 2s timing, rate limit 5/min (`landing-inquiry:{ip}`), full `sanitizeInput` |
| Contact + quotes | [`app/Livewire/Forms/ContactForm.php`](app/Livewire/Forms/ContactForm.php) | `LeadService` | reCAPTCHA only |
| Lead CTA | [`app/Livewire/Forms/LeadForm.php`](app/Livewire/Forms/LeadForm.php) | `LeadService` | reCAPTCHA only |
| eBook download | [`app/Livewire/Forms/EbookDownloadForm.php`](app/Livewire/Forms/EbookDownloadForm.php) | `LeadService` + mail job | reCAPTCHA only |
| Case study download | [`app/Livewire/Forms/CaseStudyDownloadForm.php`](app/Livewire/Forms/CaseStudyDownloadForm.php) | `LeadService` + mail job | reCAPTCHA only |
| Construction consultation | [`app/Livewire/Forms/ConstructionConsultationForm.php`](app/Livewire/Forms/ConstructionConsultationForm.php) | `LeadService` | reCAPTCHA only |
| Newsletter inquiry | [`app/Livewire/Forms/NewsletterInquiryForm.php`](app/Livewire/Forms/NewsletterInquiryForm.php) | `LeadService` | reCAPTCHA only |

Quote / pricing flows embed **`ContactForm`** via [`app/Livewire/ContactModal.php`](app/Livewire/ContactModal.php) + [`resources/views/livewire/contact-modal.blade.php`](resources/views/livewire/contact-modal.blade.php) (`wire:key` per variant/service).

Reference implementation to mirror (order and semantics):

```140:167:app/Livewire/Forms/LandingInquiryForm.php
    public function submit(LeadService $leadService, LeadRepository $leads): void
    {
        // ...
        if ($this->isAutomatedSubmission()) {
            // fake success, no DB write
            return;
        }
        $validated = $this->validate();
        if ($this->isRateLimited()) {
            $this->addError('email', 'Too many submissions. Please try again shortly.');
            return;
        }
        RateLimiter::hit($this->rateLimitKey(), 60);
```

```mermaid
sequenceDiagram
    participant Visitor
    participant LivewireForm
    participant Trait as ProtectsFormSubmissions
    participant RateLimiter
    participant LeadService

    Visitor->>LivewireForm: submit
    LivewireForm->>LivewireForm: sanitize text fields non-landing only
    LivewireForm->>Trait: sanitize honeypot field
    Trait-->>LivewireForm: isAutomatedSpam?
    alt honeypot or timing under 2s
        LivewireForm->>Visitor: fake success redirect or submitted UI
    else legitimate
        LivewireForm->>LivewireForm: validate fields and reCAPTCHA
        LivewireForm->>Trait: rate limited for this form key?
        alt over 5 per minute per IP for this form
            LivewireForm->>Visitor: email field error
        else allowed
            Trait->>RateLimiter: hit per-form key 60s decay
            LivewireForm->>LeadService: createLead unchanged
        end
    end
```

## Implementation

### 1. Add shared concern — `ProtectsFormSubmissions`

Create [`app/Livewire/Concerns/ProtectsFormSubmissions.php`](app/Livewire/Concerns/ProtectsFormSubmissions.php) (same boot pattern as [`ProvidesOrganicLeadSource`](app/Livewire/Concerns/ProvidesOrganicLeadSource.php)):

- **Properties:** `public string $website = ''`; `#[Locked] public int $formLoadedAt = 0` (set in `bootProtectsFormSubmissions()` via `time()`).
- **Constants:** max **5** attempts, **60** second decay, minimum **2** seconds on page before submit (skip timing when `app()->runningUnitTests()`).
- **Per-form rate key (default):** `form-submission:{formKey}:{ip}` where `formKey` comes from `$this->formName` when present (all public forms expose `formName`).
- **Landing override:** `LandingInquiryForm::submissionRateLimitKey()` returns `landing-inquiry:{ip}` so existing landing behavior and [`LandingPageTest`](tests/Feature/LandingPageTest.php) rate-limit semantics stay stable (one bucket for all LP inquiries per IP, not per slug).
- **Methods:**
  - `sanitizeSpamProtectionFields()` — `trim(strip_tags())` on `website`
  - `isAutomatedSpamSubmission(): bool` — non-empty `website` OR elapsed &lt; 2s
  - `isSubmissionRateLimited(): bool` / `recordSubmissionRateLimitHit(): void`
  - `rejectSubmissionRateLimit(string $errorField = 'email'): bool` — *"Too many submissions. Please try again shortly."*
  - `respondToAutomatedSpamSubmission(): void` — no lead, no queue, no download URL; thank-you `redirect()` when `publishedThankYouUrl()` exists; else `submitted` + `form-success-revealed`; `resetReCaptcha()` when available

Keep landing-specific **duplicate email** logic (`LeadRepository::hasRecentDuplicate`) in `LandingInquiryForm`.

### 2. Baseline sanitization (non-landing forms)

Add a small shared helper or trait (e.g. [`app/Livewire/Concerns/SanitizesPublicFormInput.php`](app/Livewire/Concerns/SanitizesPublicFormInput.php)) with:

- `protected function sanitizePublicFormString(?string $value): string` — `trim(strip_tags((string) $value))` (same as landing `sanitizeString`)
- Per-component `sanitizeFormInput()` calling it on every user-controlled string property **before** spam checks / validation

| Form | Fields to sanitize |
|------|-------------------|
| `ContactForm` | `name`, `email` (lower after sanitize), `phone`, `company`, `service`, `message` |
| `LeadForm` | `name`, `email`, `company` |
| `EbookDownloadForm` | `name`, `email` |
| `CaseStudyDownloadForm` | `name`, `email` |
| `NewsletterInquiryForm` | `name`, `company`, `email`, `phone`, `industry`, `message` |
| `ConstructionConsultationForm` | `name`, `email`, `phone`, select strings, `message` |

`LandingInquiryForm` — keep existing `sanitizeInput()`; optionally delegate string helper to shared method to avoid duplication.

Add at least one feature test asserting HTML in `name`/`message` is stripped before DB storage (e.g. on `ContactForm`).

### 3. Blade honeypot component

Add [`resources/views/components/forms/honeypot.blade.php`](resources/views/components/forms/honeypot.blade.php) using [`.honeypot-field` CSS](resources/css/components/forms.css).

Include `<x-forms.honeypot :id-prefix="..." />` in all public form views, including nested modal layouts (honeypot lives inside each `ContactForm` instance, not on `ContactModal` itself):

- [`contact-form.blade.php`](resources/views/livewire/forms/contact-form.blade.php) — covers modal, VAPT, home, and contact page layouts
- [`lead-form`](resources/views/livewire/forms/lead-form.blade.php), download forms, [`newsletter-inquiry-form`](resources/views/livewire/forms/newsletter-inquiry-form.blade.php), [`construction-consultation-form`](resources/views/livewire/forms/construction-consultation-form.blade.php)
- Refactor [`landing-inquiry-form.blade.php`](resources/views/livewire/forms/landing-inquiry-form.blade.php) to use the component

### 4. Wire each form’s `submit()` method

**Common pattern** at the start of the persistence path:

1. `sanitizeFormInput()` (non-landing) or existing landing sanitize
2. `sanitizeSpamProtectionFields()`
3. If automated → `respondToAutomatedSpamSubmission()`; return
4. Existing `syncFormSubmissionPageUrl()` / validation unchanged
5. If `rejectSubmissionRateLimit()` → return
6. `recordSubmissionRateLimitHit()`
7. Existing `LeadService::createLead`, jobs, redirects, dispatches unchanged

**Per-form notes:**

| Form | Integration point |
|------|-------------------|
| `LandingInquiryForm` | Trait for spam/rate limit; keep `completeSuccessfully()` + duplicate check; preserve `landing-inquiry:{ip}` key |
| `ContactForm` | Full pattern; reset `website` on success |
| `LeadForm` / downloads / newsletter | Full pattern |
| `ConstructionConsultationForm` | Spam/rate/sanitize only when final persist (`step >= 3`); `formLoadedAt` spans whole wizard |

### 5. ContactModal audit and wiring

[`ContactModal`](app/Livewire/ContactModal.php) does not submit directly; protection is entirely on nested `ContactForm`. Audit checklist:

- Each branch passes a distinct `form-name` (`header-contact-modal`, `vapt-pricing-quote`, `pricing-enquire`) so **per-form rate limits** apply correctly.
- `wire:key="{{ $formKey }}"` forces a fresh child component when variant/service changes so `formLoadedAt` and honeypot state reset (verify on open/close; adjust key or document if Livewire reuse bypasses timing).
- Honeypot renders inside `contact-form` view for `layout="modal"` (no extra modal-only markup required on parent).
- Add/extend test: open modal (`vapt-quote` or `pricing-enquire`), honeypot fill on nested form → no DB row + fake success; optional rate-limit test using `vapt-pricing-quote` key vs `contact` key to prove **independent** buckets.

No PHP changes to `ContactModal` unless audit finds `wire:key` or mount timing gaps.

### 6. Tests

Add [`tests/Feature/FormSpamProtectionTest.php`](tests/Feature/FormSpamProtectionTest.php):

- **Honeypot:** `ContactForm`, `LeadForm`, `EbookDownloadForm` (published asset), modal path via `ContactModal` + nested submit
- **Per-form rate limit:** five submits on `ContactForm` (`form_name=contact`) → sixth blocked; parallel test that `LeadForm` still accepts (different `form-submission:lead:{ip}` key)
- **Sanitization:** strip tags from submitted `name`/`message` on at least one non-landing form

Update [`tests/Feature/LandingPageTest.php`](tests/Feature/LandingPageTest.php): keep `RateLimiter::clear('landing-inquiry:127.0.0.1')` for landing-specific test.

Extend [`tests/Feature/ConstructionConsultationFormTest.php`](tests/Feature/ConstructionConsultationFormTest.php) with honeypot on full 3-step submit.

Existing [`LivewireFormSubmissionTest`](tests/Feature/LivewireFormSubmissionTest.php) success paths should pass (timing bypass in tests).

### 7. Docs

Update [`resources/user-guide/workflows/04-form-submissions.md`](resources/user-guide/workflows/04-form-submissions.md) — spam section: honeypot, timing, per-form rate limits, baseline sanitization; note reCAPTCHA behavior unchanged (optional when keys configured).

## Out of scope

- reCAPTCHA fail-closed in production — see [reCAPTCHA config handling](.cursor/plans/recaptcha_config_handling_346b1c7b.plan.md)