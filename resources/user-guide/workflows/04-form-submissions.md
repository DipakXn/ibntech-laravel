---
title: Form submissions
group: Workflows
summary: Where website forms are stored, which form name each one uses, and how to review them.
sort: 40
keywords: lead, submission, contact, newsletter, sales, form_submissions
---

Public forms are Livewire forms. A successful submit writes a row in `form_submissions` and queues an email to the administrator recipient. The panel label for those rows is **Sales → Submissions**. Only administrators can open it.

## Review a submission

1. Open **Sales → Submissions**.
2. Search by name, email, company, message, form, or page URL. Filter by **status** (inbox hides spam by default), **form**, or **submitted** date range.
3. Open a row to view the submission detail: contact fields, form answers, **page URL**, and **submitted** date.
4. Mark junk as **spam** from the row actions, detail page, or bulk actions. Restore spam back to the inbox when needed.
5. **Export CSV** from the list header. The file respects the active search and table filters (status, form, and date).
6. Use the list widgets for recent volume. The dashboard also summarizes submissions from the last seven days for administrators.

**Sales → Old Submissions** is a separate read-only archive of imported historical rows. New website forms do not land there.

## Form names

| Form name | Source |
|---|---|
| `contact` | Contact form |
| `homepage-contact` | Homepage contact |
| `header-contact-modal` | Header contact modal |
| `lead` | Short lead form |
| `newsletter_inquiry` | Newsletter inquiry |
| `ebook_download` | eBook download |
| `case_study_download` | Case study download |
| `pricing-enquire` | Pricing enquiry |
| `free-trial` | Free trial |
| `free-consultation-for-construction` | Construction consultation |
| `free-consultation-for-ipa` | IPA consultation |
| `free-consultation-for-payroll-service` | Payroll consultation |
| `free-consultation-for-tax-return` | Tax return consultation |
| `vapt-services-quote` | VAPT services quote |
| `vapt-pricing-quote` | VAPT pricing quote |
| `general` | General |
| `lp-{slug}` | Inquiry on a landing page |

Landing-page inquiries ignore a duplicate from the same email, form name, and IP for 120 seconds. The visitor still sees the success state, and a second row is not stored.

## Spam checks

Public Livewire forms (contact, lead CTA, downloads, newsletter, construction consultation, landing inquiries, and quote modals) share several server-side checks:

- **Honeypot** — A hidden “website” field must stay empty. Bots that fill it see the normal success state but no row is stored and no notification is queued.
- **Timing** — Submissions within two seconds of the form loading are treated as automated and handled like honeypot hits.
- **Rate limit** — Up to five successful submissions per minute per visitor IP **per form name** (for example `contact` vs `vapt-pricing-quote` vs `lead`). Landing-page inquiries share one bucket per IP (`landing-inquiry`). When limited, the visitor sees “Too many submissions. Please try again shortly.” on the email field.
- **Sanitization** — Text fields are trimmed and stripped of HTML tags before validation and storage on non-landing public forms (landing inquiries use the same approach).

**reCAPTCHA** — Checks run after honeypot and timing (see above) and during field validation. When both `RECAPTCHA_SITE_KEY` and `RECAPTCHA_SECRET_KEY` are set, forms that require reCAPTCHA must pass Google verification. In non-`production` environments, missing keys skip reCAPTCHA so local development can work. In **`production`**, both keys must be set: misconfigured production fails submissions safely (generic error to visitors; a warning is written to application logs naming missing env vars only). Landing-page forms without the widget still enforce this in production when keys are missing; when keys are configured, the widget remains opt-in per landing page.

## If a notification never arrives

The row can exist even when email fails, because mail is queued. Check **SMTP Settings**, then **Queue monitor**, then **Application logs**. Recipient order is in [Mail and notifications](topic:mail-and-notifications).
