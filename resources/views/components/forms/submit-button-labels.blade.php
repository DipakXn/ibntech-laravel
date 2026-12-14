@props([
    'label' => 'Submit',
    'target' => 'submit',
])

<span wire:loading.remove wire:target="{{ $target }}">{{ $label }}</span>
<span wire:loading wire:target="{{ $target }}" class="form-submit-loading">
    <i class="fa-solid fa-spinner fa-spin" aria-hidden="true"></i>
    Submitting...
</span>