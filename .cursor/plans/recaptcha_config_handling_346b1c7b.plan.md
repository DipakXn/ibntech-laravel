---
name: reCAPTCHA config handling
overview: Fix production fail-closed reCAPTCHA configuration via ReCaptchaRuleResolver and HasReCaptcha; close the LandingInquiryForm withRecaptcha=false bypass in misconfigured production; align tests and docs with the completed shared form spam protection (honeypot, timing, rate limits).
todos:
  - id: resolver
    content: Add App\Support\ReCaptcha\ReCaptchaRuleResolver (configured / non-prod skip / production fail-closed)
    status: completed
  - id: not-configured-rule
    content: Add App\Rules\ReCaptchaNotConfigured (Log::warning without secrets, safe $fail message)
    status: completed
  - id: has-recaptcha
    content: Wire HasReCaptcha::getReCaptchaRules() to resolver; keep PHPUnit/testing exemption
    status: completed
  - id: landing-inquiry
    content: LandingInquiryForm + blade — apply fail-closed rules when production keys missing even if withRecaptcha=false; keep opt-in widget when keys present
    status: completed
  - id: spam-integration
    content: Verify ProtectsFormSubmissions ordering with reCAPTCHA; extend tests/docs with shared spam protection plan
    status: completed
  - id: tests
    content: Unit tests (resolver, not-configured rule, landing rule gating) + run ReCaptcha / landing / FormSpamProtection filters
    status: completed
isProject: false
---

# Fix reCAPTCHA configuration handling

## Current behavior

[`HasReCaptcha::getReCaptchaRules()`](app/Livewire/Concerns/HasReCaptcha.php) returns **no rules** when either `services.recaptcha.site_key` or `services.recaptcha.secret_key` is empty (lines 27–29), in **every** environment including production. PHPUnit runs always short-circuit earlier (lines 18–24), so this production gap is untested today.

Six Livewire forms always merge `getReCaptchaRules()` ([`ContactForm`](app/Livewire/Forms/ContactForm.php), [`LeadForm`](app/Livewire/Forms/LeadForm.php), download forms, newsletter, construction consultation). [`LandingInquiryForm`](app/Livewire/Forms/LandingInquiryForm.php) only merges rules when `withRecaptcha` is true (line 125); the Blade view only renders `<x-forms.recaptcha>` in that case (line 114). **Most landing embeds use the default `withRecaptcha=false`** ([`campaign.blade.php`](resources/views/landing-pages/partials/campaign.blade.php), VAPT, cloud consulting, etc.); only [`construction-engineering-services.blade.php`](resources/views/landing-pages/construction-engineering-services.blade.php) passes `:with-recaptcha="true"`.

Shared spam protection ([`ProtectsFormSubmissions`](app/Livewire/Concerns/ProtectsFormSubmissions.php)) is already implemented per [shared form spam protection plan](.cursor/plans/shared_form_spam_protection_9088943c.plan.md) (honeypot, 2s timing, per-form rate limits, fake success). That plan previously deferred reCAPTCHA fail-closed; this work completes that item and ties the two layers together.

## Target behavior

### Core resolver (all HasReCaptcha forms)

```mermaid
flowchart TD
    start[getReCaptchaRules called]
    testExempt{PHPUnit / testing env?}
    configured{both site_key and secret_key filled?}
    prod{APP_ENV production?}
    skip[Return empty rules]
    verify[required + ReCaptcha rule]
    failClosed[required + ReCaptchaNotConfigured rule]

    start --> testExempt
    testExempt -->|yes| skip
    testExempt -->|no| configured
    configured -->|yes| verify
    configured -->|no| prod
    prod -->|yes| failClosed
    prod -->|no| skip
```

Per your choice: **only `production` fails closed** when keys are missing; `local`, `staging`, and other non-production envs continue to skip reCAPTCHA without keys.

| Environment | Keys missing | Keys present |
|-------------|--------------|--------------|
| `testing` / PHPUnit | skip (trait guard) | skip (trait guard) |
| non-`production` | skip | validate |
| `production` | **fail submission** + log warning | validate |

User-facing failure reuses generic verification copy (no “misconfigured” leakage). Server log names missing env vars only (`RECAPTCHA_SITE_KEY` / `RECAPTCHA_SECRET_KEY`), never values.

### LandingInquiryForm `withRecaptcha=false` (in scope)

| Scenario | Widget shown | Validation |
|----------|--------------|------------|
| non-production, `withRecaptcha=false` | No | No reCAPTCHA rules (unchanged) |
| non-production, `withRecaptcha=true` | If keys configured | Rules per resolver |
| production, keys configured, `withRecaptcha=false` | No | No reCAPTCHA rules (honeypot / rate limit only — unchanged product choice) |
| production, keys configured, `withRecaptcha=true` | Yes | Full reCAPTCHA rules |
| production, **keys missing**, any `withRecaptcha` | No | **Fail closed** — must not bypass resolver |

Today, the last row is the bug: `withRecaptcha=false` skips `getReCaptchaRules()` entirely, so misconfigured production still accepts landing inquiries protected only by spam controls.

**Fix:** Add a small gate (e.g. `shouldApplyReCaptchaValidation(): bool` on `LandingInquiryForm`, or `ReCaptchaRuleResolver::requiresProductionEnforcement(): bool` meaning `app()->isProduction() && ! $this->isConfigured()`):

```php
// rules()
...(($this->withRecaptcha || $resolver->requiresProductionEnforcement())
    ? $this->getReCaptchaRules()
    : []),
```

Mirror the same condition for `unset($validated['recaptchaToken'])` and `resetReCaptcha()` branches so behavior stays consistent.

**Blade:** Keep widget opt-in — `@if($withRecaptcha && $resolver->isConfigured())` (expose via computed property or `@php` in component) so production misconfiguration fails validation without rendering a broken empty sitekey widget.

### Shared form spam protection (in scope)

Spam protection is **not** reimplemented; this plan **integrates** with the completed work:

```mermaid
sequenceDiagram
    participant Visitor
    participant Form as LivewireForm
    participant Spam as ProtectsFormSubmissions
    participant Rules as ReCaptchaRuleResolver

    Visitor->>Form: submit
    Form->>Form: sanitize input
    Form->>Spam: honeypot / timing check
    alt automated spam
        Spam->>Form: respondToAutomatedSpamSubmission
        Form->>Form: resetReCaptcha if trait present
    else legitimate
        Form->>Form: validate including reCAPTCHA rules
        Note over Rules: production missing keys fail closed
        Form->>Spam: rate limit
        Form->>Form: persist lead
    end
```

- **Ordering:** Unchanged — spam checks run **before** `validate()` on all forms including [`LandingInquiryForm::submit()`](app/Livewire/Forms/LandingInquiryForm.php) (sanitize → automated spam → validate → rate limit → persist).
- **`respondToAutomatedSpamSubmission()`:** Already calls `resetReCaptcha()` when available ([`ProtectsFormSubmissions`](app/Livewire/Concerns/ProtectsFormSubmissions.php) lines 89–91); no change required unless new validation errors need recaptcha reset (only on real failed submits today).
- **Cross-plan:** Update [shared form spam protection plan](.cursor/plans/shared_form_spam_protection_9088943c.plan.md) “Out of scope” bullet for reCAPTCHA to point at this plan (documentation only).
- **Tests:** Keep existing [`FormSpamProtectionTest`](tests/Feature/FormSpamProtectionTest.php) green; add focused cases below so spam + reCAPTCHA policies do not regress each other.

## Implementation

### 1. `App\Support\ReCaptcha\ReCaptchaRuleResolver`

New class under `App\Support\ReCaptcha\` (same pattern as [`App\Support\Sitemap\*`](app/Support/Sitemap/SitemapEligibility.php)):

- `isConfigured(): bool` — both keys `filled()`.
- `requiresProductionEnforcement(): bool` — `app()->isProduction() && ! $this->isConfigured()` (used by landing gate).
- `rules(): array` — flowchart above via `app()->isProduction()`.
- Configured → `['recaptchaToken' => ['required', new ReCaptcha()]]`.
- Misconfigured production → `['recaptchaToken' => ['required', new ReCaptchaNotConfigured()]]`.

### 2. `App\Rules\ReCaptchaNotConfigured`

- `Log::warning(...)` with `missing_env: ['RECAPTCHA_SITE_KEY', ...]` — **no secret values**.
- `$fail('The reCAPTCHA verification failed. Please try again.')`.

### 3. Update [`HasReCaptcha`](app/Livewire/Concerns/HasReCaptcha.php)

Keep PHPUnit / `testing` exemption. Delegate to `app(ReCaptchaRuleResolver::class)->rules()`.

### 4. Update [`LandingInquiryForm`](app/Livewire/Forms/LandingInquiryForm.php) + [`landing-inquiry-form.blade.php`](resources/views/livewire/forms/landing-inquiry-form.blade.php)

- Rule merge and token unset / `resetReCaptcha()` use `withRecaptcha || requiresProductionEnforcement()`.
- Optional: `public function showsRecaptchaWidget(): bool` for Blade (`withRecaptcha && isConfigured()`).

### 5. Tests

**Unit**

- [`tests/Unit/ReCaptchaRuleResolverTest.php`](tests/Unit/ReCaptchaRuleResolverTest.php) — env + config matrix (production / local / staging; missing / present keys); `requiresProductionEnforcement()`.
- [`tests/Unit/ReCaptchaNotConfiguredRuleTest.php`](tests/Unit/ReCaptchaNotConfiguredRuleTest.php) — `Log::fake()`, safe messages, no secrets in context.
- **`tests/Unit/LandingInquiryFormReCaptchaGatingTest.php`** (or similar) — instantiate resolver with mocked app env/config; assert landing merge condition without relying on `getReCaptchaRules()` PHPUnit skip (test the gate logic directly).

**Feature**

- Keep [`tests/Feature/ReCaptchaRuleTest.php`](tests/Feature/ReCaptchaRuleTest.php).
- Keep [`tests/Feature/FormSpamProtectionTest.php`](tests/Feature/FormSpamProtectionTest.php) passing (honeypot fake-success paths must not require `recaptchaToken` under `APP_ENV=testing`).
- Optional: [`tests/Feature/LandingPageTest.php`](tests/Feature/LandingPageTest.php) note — landing rate limit tests unaffected; add comment or case that default LP embed does not require token in testing env.

### 6. Docs

Update [`resources/user-guide/workflows/04-form-submissions.md`](resources/user-guide/workflows/04-form-submissions.md) and [`resources/user-guide/configuration/04-environment-reference.md`](resources/user-guide/configuration/04-environment-reference.md):

- reCAPTCHA: non-production may skip when keys empty; **production requires both keys or all forms that call the resolver fail**; landing pages without the widget still fail closed if production keys are missing.
- Spam section: cross-link honeypot / timing / rate limits (already documented); clarify layer order (spam checks before reCAPTCHA validation).

## Out of scope (unchanged)

- reCAPTCHA v3 score/action, cookie-consent script loading.
- Forcing `withRecaptcha=true` on every landing template when keys are **configured** (opt-in widget remains).
- Changing honeypot, timing, or rate-limit constants (owned by spam protection plan).

## Verification

```bash
php artisan test --filter ReCaptcha
php artisan test tests/Feature/FormSpamProtectionTest.php
php artisan test tests/Feature/LandingPageTest.php
```