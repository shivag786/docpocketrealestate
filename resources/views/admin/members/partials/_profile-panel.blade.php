@php
    /**
     * KYC, addresses and nominee, as shown on a member's profile.
     *
     * $member Member
     *
     * Every value here is optional on the record, so every one of them renders
     * an explicit "Not recorded" rather than an empty cell. A blank next to a
     * label reads as a page that failed to load; the words say the field is
     * genuinely empty and can be filled in.
     */
    $media = app(\App\Services\MemberMediaService::class);

    $permanent = $member->permanentAddress();
    $current = $member->currentAddress();

    $none = '<span class="text-muted">Not recorded</span>';
@endphp

<div class="row g-3 mt-0">

    {{-- ---------------------------- KYC ---------------------------- --}}
    <div class="col-12 col-lg-4">
        <div class="card h-100">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <strong>Photo &amp; KYC</strong>
                @if ($member->hasKyc())
                    <span class="badge text-bg-success-subtle text-success border border-success-subtle">On file</span>
                @else
                    <span class="badge text-bg-light border">Not on file</span>
                @endif
            </div>

            <div class="card-body">
                <div class="d-flex gap-3">
                    <div class="flex-shrink-0" style="width: 92px">
                        @if ($media->has($member, 'photo'))
                            <a href="{{ route('admin.members.media', ['member' => $member, 'kind' => 'photo']) }}"
                               target="_blank" rel="noopener" title="Open full size">
                                <img src="{{ route('admin.members.media', ['member' => $member, 'kind' => 'photo']) }}"
                                     alt="Passport photo of {{ $member->name }}"
                                     class="img-fluid rounded border">
                            </a>
                        @else
                            <div class="border rounded d-flex flex-column align-items-center justify-content-center text-muted bg-light"
                                 style="aspect-ratio: 35/45">
                                <i class="bi bi-person-bounding-box fs-4"></i>
                                <span style="font-size:.7rem">No photo</span>
                            </div>
                        @endif
                    </div>

                    <ul class="list-unstyled small mb-0 flex-grow-1">
                        <li class="mb-2">
                            <div class="text-muted">Aadhaar</div>
                            <div class="font-monospace">{!! $member->formattedAadhaar() ?: $none !!}</div>
                            @if ($media->has($member, 'aadhaar_file'))
                                <a href="{{ route('admin.members.media', ['member' => $member, 'kind' => 'aadhaar_file']) }}"
                                   target="_blank" rel="noopener" class="small">
                                    <i class="bi bi-paperclip"></i> View scan
                                </a>
                            @endif
                        </li>
                        <li>
                            <div class="text-muted">PAN</div>
                            <div class="font-monospace">{!! $member->pan_number ?: $none !!}</div>
                            @if ($media->has($member, 'pan_file'))
                                <a href="{{ route('admin.members.media', ['member' => $member, 'kind' => 'pan_file']) }}"
                                   target="_blank" rel="noopener" class="small">
                                    <i class="bi bi-paperclip"></i> View scan
                                </a>
                            @endif
                        </li>
                    </ul>
                </div>
            </div>
        </div>
    </div>

    {{-- -------------------------- Addresses -------------------------- --}}
    <div class="col-12 col-lg-4">
        <div class="card h-100">
            <div class="card-header bg-white"><strong>Address</strong></div>
            <div class="card-body small">
                <div class="text-muted mb-1">Permanent</div>
                <div class="mb-3">{!! $permanent['text'] ?: $none !!}</div>

                <div class="text-muted mb-1">
                    Current
                    @if ($member->same_as_permanent)
                        {{-- Says WHY the two match, so nobody reads it as a
                             duplicate entry that could drift apart. --}}
                        <span class="badge text-bg-light border ms-1">same as permanent</span>
                    @endif
                </div>
                <div>{!! $current['text'] ?: $none !!}</div>
            </div>
        </div>
    </div>

    {{-- --------------------------- Nominee --------------------------- --}}
    <div class="col-12 col-lg-4">
        <div class="card h-100">
            <div class="card-header bg-white"><strong>Nominee</strong></div>
            <div class="card-body small">
                @if ($member->hasNominee())
                    <div class="fw-semibold">{{ $member->nominee_name }}</div>
                    <div class="text-muted mb-2">
                        {{ $member->nomineeRelationLabel() ?? 'Relationship not recorded' }}
                        @if ($member->nominee_age)
                            &middot; {{ $member->nominee_age }} yrs
                        @endif
                        @if ($member->nominee_gender)
                            &middot; {{ $member->nominee_gender->label() }}
                        @endif
                    </div>

                    <div class="text-muted">Contact</div>
                    <div>{!! $member->nominee_mobile ? '+91 '.e($member->nominee_mobile) : $none !!}</div>
                @else
                    <div class="text-muted">
                        No nominee recorded.
                        <a href="{{ route('admin.members.edit', $member) }}">Add one</a>.
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>
