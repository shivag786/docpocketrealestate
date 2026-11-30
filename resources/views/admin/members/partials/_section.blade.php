@php
    /**
     * The clickable header of one form section.
     *
     * $key         string  matches the id of the collapse element that follows
     * $section     array{title:string, icon:string, summary:string, fields:array}
     * $open        bool
     * $errorCount  int
     *
     * Rendered as a sibling of its body rather than wrapped around it, so that
     * the body can stay a plain Bootstrap collapse. The joined "card" look
     * comes from the toggle's own `.collapsed` class, which Bootstrap maintains
     * — no wrapper element and no :has() needed.
     */
    $errorCount ??= 0;
    $open ??= false;
@endphp

<button type="button"
        id="heading-{{ $key }}"
        class="member-section-toggle {{ $open ? '' : 'collapsed' }} {{ $errorCount ? 'has-error' : '' }}"
        data-bs-toggle="collapse"
        data-bs-target="#section-{{ $key }}"
        data-section-toggle="section-{{ $key }}"
        aria-expanded="{{ $open ? 'true' : 'false' }}"
        aria-controls="section-{{ $key }}">

    <span class="member-section-icon"><i class="bi {{ $section['icon'] }}"></i></span>

    <span class="member-section-titles">
        <span class="member-section-title">{{ $section['title'] }}</span>
        <span class="member-section-summary">{{ $section['summary'] }}</span>
    </span>

    @if ($errorCount)
        {{-- The count, not just a mark: an operator who collapses a section
             again should still be able to see there are two things wrong in
             it without reopening. --}}
        <span class="badge text-bg-danger me-2">
            {{ $errorCount }} {{ \Illuminate\Support\Str::plural('issue', $errorCount) }}
        </span>
    @endif

    <span class="member-section-chevron"><i class="bi bi-chevron-down"></i></span>
</button>
