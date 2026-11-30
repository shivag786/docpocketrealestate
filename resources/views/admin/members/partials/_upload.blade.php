@php
    /**
     * One KYC document field: choose an image, see it before saving, replace
     * it, or mark the stored one for removal.
     *
     * $kind    string        'aadhaar_file' | 'pan_file'  (matches MemberMediaService::KINDS)
     * $label   string
     * $help    string|null
     * $member  Member|null
     *
     * IMAGES ONLY (client-confirmed 2026-09-02). The preview is the point of
     * the widget — a KYC scan is photographed on a phone and is upside-down or
     * half-cropped often enough that an operator who cannot see it before
     * saving finds out weeks later, when somebody needs the document. A PDF
     * cannot be previewed here, so it is not accepted.
     *
     * Whatever is chosen is re-encoded to WebP under a random filename on the
     * server (MemberMediaService); the widget says so rather than leaving the
     * operator to wonder where their .jpg went.
     */
    $help ??= null;
    $member ??= null;

    $mimes = (array) config('members.uploads.document.mimes', ['jpg', 'jpeg', 'png', 'webp']);
    $accept = collect($mimes)->map(fn ($ext) => '.'.$ext)->implode(',');
    // What this SERVER will accept, not merely what config asks for. On a
    // default php.ini `upload_max_filesize` is 2M, and a form promising 8 MB
    // there is a form that throws away a phone photo of an Aadhaar card with
    // "failed to upload". See App\Support\UploadLimit.
    $maxKb = \App\Support\UploadLimit::effectiveKb(
        (int) config('members.uploads.document.max_kb', 8192)
    );
    $maxLabel = \App\Support\UploadLimit::label($maxKb);

    $stored = $member && app(\App\Services\MemberMediaService::class)->has($member, $kind)
        ? route('admin.members.media', ['member' => $member, 'kind' => $kind])
        : null;
@endphp

<div class="member-upload"
     data-upload
     data-kind="{{ $kind }}"
     data-max-kb="{{ $maxKb }}"
     data-max-label="{{ $maxLabel }}"
     data-max-dimension="{{ config('members.uploads.store.max_dimension', 2000) }}">
    <label for="{{ $kind }}" class="form-label">
        {{ $label }} <span class="text-muted small">(optional)</span>
    </label>

    <div class="member-upload-drop @error($kind) is-invalid @enderror" data-upload-drop>
        {{-- Covers the tile so the whole area is the click target. Kept visible
             to assistive tech (opacity, not display:none) so it can still take
             keyboard focus. --}}
        <input type="file"
               id="{{ $kind }}"
               name="{{ $kind }}"
               class="member-upload-input"
               accept="{{ $accept }},image/*"
               data-upload-input>

        {{-- Shown until a file is chosen, and again after one is cleared. --}}
        <div class="member-upload-idle {{ $stored ? 'd-none' : '' }}" data-upload-idle>
            <i class="bi bi-cloud-arrow-up"></i>
            <div class="fw-semibold small">Tap to upload, or drop an image here</div>
            <div class="member-upload-hint">
                {{ strtoupper(implode(' / ', $mimes)) }} &middot; any size &mdash; large photos are shrunk for you
            </div>
        </div>

        {{-- The chosen or stored image. --}}
        <div class="member-upload-preview {{ $stored ? '' : 'd-none' }}" data-upload-shell>
            <div class="member-upload-thumb">
                <img src="{{ $stored }}" alt="" data-upload-preview class="{{ $stored ? '' : 'd-none' }}">
            </div>

            <div class="member-upload-meta">
                <div class="member-upload-name" data-upload-filename>
                    {{ $stored ? 'Uploaded document' : '' }}
                </div>
                <div class="member-upload-hint" data-upload-filesize>
                    @if ($stored)
                        <a href="{{ $stored }}" target="_blank" rel="noopener">Open full size</a>
                    @endif
                </div>
            </div>

            <button type="button" class="btn btn-sm btn-outline-danger member-upload-clear"
                    data-upload-clear title="Remove this document" aria-label="Remove this document">
                <i class="bi bi-trash"></i>
            </button>
        </div>
    </div>

    {{-- Explicit removal. An empty file input already means "keep what is
         stored", so clearing a document has to be said out loud. --}}
    <input type="hidden" name="remove_{{ $kind }}" value="0" data-upload-remove>

    @error($kind)<div class="invalid-feedback d-block">{{ $message }}</div>@enderror

    @if ($help)
        <div class="form-text">{{ $help }}</div>
    @endif
</div>
