@props([
    'title' => 'Submission successful',
    'message' => 'Your form has been submitted. Thank you for reaching out!',
])

<div
    {{ $attributes->class(['form-success', 'contact-form__success'])->merge([
        'data-form-success' => true,
        'tabindex' => '-1',
    ]) }}
    role="status"
    aria-live="polite"
    x-data
    x-init="$nextTick(() => window.revealFormSuccess?.($el))"
>
    <span class="form-success__icon" aria-hidden="true">
        <x-forms.success-check-icon />
    </span>
    <div class="form-success__body">
        <p class="form-success__title">{{ $title }}</p>
        @if ($slot->isNotEmpty())
            <div class="form-success__message">{{ $slot }}</div>
        @elseif ($message !== '')
            <div class="form-success__message">{{ $message }}</div>
        @endif
        @isset($actions)
            <div class="form-success__actions">
                {{ $actions }}
            </div>
        @endisset
    </div>
</div>