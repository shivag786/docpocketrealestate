@php
    /**
     * A ten-digit Indian mobile number.
     *
     * $name      string       field name, also the element id
     * $label     string
     * $value     string|null
     * $required  bool
     * $help      string|null
     *
     * The +91 is a LABEL, not part of the value. Every member is Indian, so a
     * country code stored on every row would be forty thousand copies of a
     * constant — and one that the uniqueness check on `mobile` would then have
     * to see through. The request strips it back off anything pasted in.
     *
     * The counter sits inside the box because that is where the operator is
     * looking. Ten digits typed from memory is exactly the length where people
     * lose count, and "7/10" answers the question without them having to.
     */
    $required ??= false;
    $help ??= null;
    $value = (string) $value;

    // Counted in DIGITS so the server-rendered figure matches the one the
    // script keeps updating. The value itself is printed untouched: a record
    // entered before the ten-digit rule can hold something longer, and
    // trimming it here would hide from the operator what is actually on file.
    $digits = strlen((string) preg_replace('/\D/', '', $value));
@endphp

<label for="{{ $name }}" class="form-label {{ $required ? 'required-mark' : '' }}">
    {{ $label }}
    @unless ($required)<span class="text-muted small">(optional)</span>@endunless
</label>

<div class="input-group member-mobile">
    <span class="input-group-text">+91</span>

    <input type="text"
           id="{{ $name }}"
           name="{{ $name }}"
           value="{{ $value }}"
           class="form-control @error($name) is-invalid @enderror"
           inputmode="numeric"
           autocomplete="off"
           maxlength="10"
           placeholder="10 digits"
           @if ($required) required @endif
           data-mobile>

    {{-- Not inside the <input>, which cannot hold children — laid over its
         right-hand padding, and marked aria-hidden because the same count is
         already conveyed by maxlength to a screen reader. --}}
    <span class="member-mobile-count {{ $digits === 10 ? 'is-complete' : '' }} {{ $digits > 10 ? 'is-over' : '' }}"
          data-mobile-count aria-hidden="true">{{ $digits }}/10</span>
</div>

@error($name)<div class="invalid-feedback d-block">{{ $message }}</div>@enderror

@if ($help)
    <div class="form-text">{{ $help }}</div>
@endif
