@props(['idPrefix' => 'form'])

<div class="honeypot-field" aria-hidden="true">
    <label for="{{ $idPrefix }}-website">Website</label>
    <input
        id="{{ $idPrefix }}-website"
        type="text"
        name="website"
        wire:model="website"
        tabindex="-1"
        autocomplete="off"
    >
</div>