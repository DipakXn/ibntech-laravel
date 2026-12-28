<form class="contact-form contact-form--compact" data-preview-form>
    <div class="contact-form__row">
        <div class="contact-form__field">
            <label class="sr-only" for="{{ $formId }}-name">Full Name</label>
            <input id="{{ $formId }}-name" name="name" type="text" placeholder="Full Name" autocomplete="name" required>
        </div>
        <div class="contact-form__field">
            <label class="sr-only" for="{{ $formId }}-email">Business Email</label>
            <input id="{{ $formId }}-email" name="email" type="email" placeholder="Business Email" autocomplete="email" required>
        </div>
    </div>
    <div class="contact-form__row">
        <div class="contact-form__field">
            <label class="sr-only" for="{{ $formId }}-phone">Contact Number</label>
            <input id="{{ $formId }}-phone" name="phone" type="tel" placeholder="Contact Number" autocomplete="tel">
        </div>
        <div class="contact-form__field">
            <label class="sr-only" for="{{ $formId }}-service">Select Service</label>
            <select id="{{ $formId }}-service" name="service">
                <option value="">Select Service</option>
                @foreach ($content['services'] as $service)
                    <option value="{{ $service['title'] }}">{{ $service['title'] }}</option>
                @endforeach
                <option value="Other">Other</option>
            </select>
        </div>
    </div>
    <div class="contact-form__field">
        <label class="sr-only" for="{{ $formId }}-company">Company</label>
        <input id="{{ $formId }}-company" name="company" type="text" placeholder="Company" autocomplete="organization">
    </div>
    <div class="contact-form__field contact-form__field--message">
        <label class="sr-only" for="{{ $formId }}-message">Tell us how we can help</label>
        <textarea id="{{ $formId }}-message" name="message" rows="2" placeholder="Tell us how we can help"></textarea>
    </div>
    <label class="contact-form__terms">
        <input type="checkbox" name="terms" required>
        <span>
            By using our services, you agree to our
            <a href="{{ $siteUrl }}/terms-of-use/">Terms &amp; Conditions</a>
            and
            <a href="{{ $siteUrl }}/privacy-policy/">Privacy Policy</a>.
            <span class="consent-tooltip">
                <button type="button" class="consent-tooltip__trigger" aria-label="Messaging consent details" aria-expanded="false" aria-controls="{{ $formId }}-consent">
                    <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20Zm1 15h-2v-6h2v6Zm0-8h-2V7h2v2Z"/></svg>
                </button>
                <span id="{{ $formId }}-consent" class="consent-tooltip__content" role="tooltip">
                    By checking this box you agree to receive recurring messages from IBN TECHNOLOGIES LTD. Reply STOP to opt out. Reply HELP for help. Message and data rates may apply.
                </span>
            </span>
        </span>
    </label>
    <p class="contact-form__success" data-form-status role="status" hidden>Preview only. Your details have not been sent.</p>
    <button type="submit" class="contact-form__submit">Submit</button>
</form>
