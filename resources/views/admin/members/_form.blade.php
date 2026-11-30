@php
    use App\Enums\BloodGroup;
    use App\Enums\Gender;
    use App\Enums\NomineeRelation;
    use App\Enums\RelationType;
    use App\Enums\Salutation;
    use App\Support\IndiaStates;

    /**
     * Shared by create and edit.
     *
     * $member           Member|null
     * $statuses         array<string,string>
     * $sponsor          Member|null   pre-selected sponsor
     * $canChangeSponsor bool
     *
     * The form is a set of collapsible sections rather than one long page.
     * Registration now captures six groups of facts, and an operator correcting
     * a nominee's age should not have to scroll past KYC to reach it. On CREATE
     * the first sections are open, because that is data entry; on EDIT
     * everything starts closed except the section the operator asked for,
     * because that is correction.
     */
    $member ??= null;
    $sponsor ??= $member?->sponsor;
    $canChangeSponsor ??= true;
    $bloodGroups ??= BloodGroup::options();
    $designations ??= \App\Models\CompanySetting::current()->designationOptions();
    $defaultDesignation = config('company.designations.default', 'Sales Advisor');

    $isEdit = $member !== null;

    /**
     * Leaving the sponsor blank places the member directly under the Company
     * Club, which is a system entity with no member row. "Root member" was the
     * old wording for the same thing.
     */
    $clubName = \App\Models\CompanyClubSetting::current()->name();

    /**
     * A member's stored state is offered even when it is no longer on the
     * list — an imported "Orissa" must still display, and UpdateMemberRequest
     * permits it for the same reason.
     */
    $stateGroups = IndiaStates::grouped();
    $extraStates = collect([$member?->permanent_state, $member?->current_state])
        ->filter()
        ->reject(fn ($s) => IndiaStates::isKnown($s))
        ->unique()
        ->values();

    /**
     * Which sections carry a validation error, so they can be forced open on
     * the server rather than waiting for JavaScript. A form that comes back
     * with an error hidden inside a collapsed panel is a form that looks like
     * it silently failed.
     */
    $errorsIn = fn (array $fields) => collect($fields)->contains(fn ($f) => $errors->has($f));

    $sections = [
        /**
         * CLIENT REQUEST (2026-09-02): the sponsor is chosen BEFORE the name.
         *
         * It matches how a registration actually arrives — the operator is
         * handed a form that names the introducing member, and the sponsor is
         * the one field with consequences beyond this record: it decides where
         * the member sits in the network and therefore who earns from their
         * sales. Deciding it first, rather than after six sections of typing,
         * is also the only point at which it is free to change.
         */
        'sponsor' => [
            'title' => 'Sponsor',
            'icon' => 'bi-diagram-2',
            'summary' => 'Who introduced this member. Choose this first.',
            'fields' => ['sponsor_id'],
        ],
        'identity' => [
            'title' => 'Personal details',
            'icon' => 'bi-person-vcard',
            'summary' => 'Name, father / spouse, date of birth and gender.',
            'fields' => ['salutation', 'name', 'gender', 'dob', 'age', 'relation_type', 'relative_name', 'blood_group'],
        ],
        'contact' => [
            'title' => 'Contact',
            'icon' => 'bi-telephone',
            'summary' => 'How the office reaches this member.',
            'fields' => ['mobile', 'alternate_mobile', 'email'],
        ],
        'membership' => [
            'title' => 'Membership',
            'icon' => 'bi-award',
            'summary' => 'Designation, joining date and status.',
            'fields' => ['designation', 'joining_date', 'status'],
        ],
        'kyc' => [
            'title' => 'Photo & KYC',
            'icon' => 'bi-shield-check',
            'summary' => 'Passport photo, Aadhaar and PAN. Every field optional.',
            'fields' => ['photo', 'aadhaar_number', 'pan_number', 'aadhaar_file', 'pan_file'],
        ],
        'address' => [
            'title' => 'Address',
            'icon' => 'bi-geo-alt',
            'summary' => 'Permanent and current address.',
            'fields' => [
                'address', 'permanent_city', 'permanent_state', 'permanent_pincode',
                'current_address', 'current_city', 'current_state', 'current_pincode',
            ],
        ],
        'nominee' => [
            'title' => 'Nominee',
            'icon' => 'bi-people',
            'summary' => 'Who to contact on the member’s behalf.',
            'fields' => [
                'nominee_name', 'nominee_relation', 'nominee_relation_other',
                'nominee_age', 'nominee_gender', 'nominee_mobile',
            ],
        ],
    ];

    // Open by default: on create, the sections an operator fills in order; on
    // edit, nothing — until an error forces one open.
    $openByDefault = $isEdit ? [] : ['sponsor', 'identity', 'contact', 'membership'];

    $isOpen = fn (string $key) => $errorsIn($sections[$key]['fields'])
        || in_array($key, $openByDefault, true);

    // A section is open if IT has an error; but if any section errored, the
    // defaults are dropped so the operator's eye lands on the problem.
    $anyError = collect($sections)->contains(fn ($s) => $errorsIn($s['fields']));

    if ($anyError) {
        $isOpen = fn (string $key) => $errorsIn($sections[$key]['fields']);
    }

    /**
     * Client-confirmed 2026-09-02: the title starts on "Mr.".
     *
     * On CREATE only. Defaulting it on edit as well would quietly stamp "Mr."
     * onto every member registered before this field existed, the first time
     * anybody corrected their mobile number — including the women. A blank
     * stays blank until somebody chooses.
     */
    $defaultSalutation = $isEdit ? null : Salutation::Mr->value;

    /**
     * Which relationship the dropdown opens on.
     *
     * Client-confirmed 2026-09-02: "Son of", because it is the overwhelmingly
     * common case on registration paperwork. Used ONLY where the member has no
     * relationship of their own, so an existing W/o is never overwritten by a
     * default.
     */
    $defaultRelationType = RelationType::Son->value;

    /**
     * The relationships offered, plus whatever this member already holds.
     *
     * "Father of" and "Mother of" were withdrawn from the list on 2026-09-02 —
     * the field records how the MEMBER is identified on their paperwork, so
     * those two only ever read backwards. Appending the member's own value
     * keeps a record that holds a withdrawn relationship displayable and
     * saveable, so an unrelated edit to their mobile number is not blocked by
     * a field the operator never touched. Same reasoning as the designation
     * list and the state dropdown.
     */
    $relationTypes = RelationType::selectable();

    if ($member?->relation_type !== null && ! array_key_exists($member->relation_type->value, $relationTypes)) {
        $relationTypes[$member->relation_type->value] = $member->relation_type->label()
            .' ('.$member->relation_type->short().')';
    }

    // Whether the free-text relationship box starts visible. Decided here and
    // not left to JavaScript, so a form returning with an error in that box
    // shows the box AND the message together.
    $showNomineeOther = old('nominee_relation', $member?->nominee_relation?->value)
        === NomineeRelation::Other->value;

    // What this server will really accept. Shown only when PHP is the
    // tighter constraint, because otherwise it is not news.
    $uploadLimitKb = \App\Support\UploadLimit::effectiveKb(
        (int) config('members.uploads.document.max_kb', 8192)
    );
    $uploadLimitLabel = \App\Support\UploadLimit::label($uploadLimitKb);
    $serverConstrained = \App\Support\UploadLimit::isServerConstrained(
        (int) config('members.uploads.document.max_kb', 8192)
    );

    $photoRatio = (array) config('members.uploads.photo.aspect', [35, 45]);
    $storedPhoto = $member && app(\App\Services\MemberMediaService::class)->has($member, 'photo')
        ? route('admin.members.media', ['member' => $member, 'kind' => 'photo'])
        : null;
@endphp

<div class="member-form" data-member-form>

    {{-- Section rail. Sticky on wide screens so the shape of the form stays
         visible while an operator works down it; a plain row on mobile. --}}
    <div class="member-form-rail" role="navigation" aria-label="Form sections">
        <div class="member-form-rail-inner">
            @foreach ($sections as $key => $section)
                <button type="button"
                        class="member-rail-item {{ $errorsIn($section['fields']) ? 'has-error' : '' }}"
                        data-rail-target="section-{{ $key }}">
                    <i class="bi {{ $section['icon'] }}"></i>
                    <span>{{ $section['title'] }}</span>
                    <span class="member-rail-dot" data-rail-dot="section-{{ $key }}"></span>
                </button>
            @endforeach

            <div class="member-rail-actions">
                <button type="button" class="btn btn-sm btn-link p-0" data-sections-toggle="open">Expand all</button>
                <span class="text-muted">&middot;</span>
                <button type="button" class="btn btn-sm btn-link p-0" data-sections-toggle="close">Collapse all</button>
            </div>
        </div>
    </div>

    <div class="member-form-body">
        <div class="member-sections" id="member-sections">

            {{-- ========================== SPONSOR ==========================
                 First, at the client's request (2026-09-02). It is the field
                 with consequences beyond this record — it decides where the
                 member sits in the network, and therefore who earns from their
                 sales — and it is only free to change before any sale exists.

                 The AJAX picker's markup and ids are UNCHANGED:
                 resources/js/sponsor-picker.js binds to them by id, and moving
                 the block must not quietly break the network tree. --}}
            @include('admin.members.partials._section', [
                'key' => 'sponsor',
                'section' => $sections['sponsor'],
                'open' => $isOpen('sponsor'),
                'errorCount' => collect($sections['sponsor']['fields'])->filter(fn ($f) => $errors->has($f))->count(),
            ])
            <div id="section-sponsor" class="member-section-body-wrap collapse {{ $isOpen('sponsor') ? 'show' : '' }}"
                 aria-labelledby="heading-sponsor">
                <div class="member-section-body">
                    <div class="row g-3">
                        <div class="col-12 col-lg-7">
                            @if (! $canChangeSponsor)
                                <div class="alert alert-warning small d-flex gap-2 mb-3">
                                    <i class="bi bi-lock mt-1"></i>
                                    <div>
                                        The sponsor is locked because sales have been recorded against
                                        this member. Changing it would alter rewards that were
                                        already calculated.
                                    </div>
                                </div>
                            @endif

                            <input type="hidden" id="sponsor_id" name="sponsor_id"
                                   value="{{ old('sponsor_id', $sponsor?->id) }}">

                            <div data-sponsor-picker
                                 data-search-url="{{ route('admin.members.search-sponsors') }}"
                                 @if ($member) data-exclude="{{ $member->id }}" @endif
                                 @if (! $canChangeSponsor) data-locked="1" @endif>

                                <div class="mb-2 @error('sponsor_id') is-invalid @enderror">
                                    <label for="sponsor-search" class="form-label">Search for the introducing member</label>
                                    <div class="input-group">
                                        <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                                        <input type="search"
                                               id="sponsor-search"
                                               class="form-control"
                                               placeholder="Member ID, name or mobile"
                                               autocomplete="off"
                                               @disabled(! $canChangeSponsor)
                                               data-sponsor-search>
                                    </div>
                                    <div class="form-text">
                                        Leave empty to place this member directly under {{ $clubName }}.
                                    </div>
                                </div>

                                @error('sponsor_id')
                                    <div class="alert alert-danger py-2 small">{{ $message }}</div>
                                @enderror

                                <div class="list-group list-group-flush d-none" data-sponsor-results></div>

                                <div class="mt-2 {{ $sponsor ? '' : 'd-none' }}" data-sponsor-selected>
                                    <div class="border rounded p-2 d-flex justify-content-between align-items-center bg-light">
                                        <div>
                                            <div class="small text-muted">Selected sponsor</div>
                                            <div class="fw-semibold" data-sponsor-name>{{ $sponsor?->name }}</div>
                                            <div class="small text-muted" data-sponsor-code>{{ $sponsor?->member_code }}</div>
                                        </div>
                                        @if ($canChangeSponsor)
                                            <button type="button" class="btn btn-sm btn-outline-danger" data-sponsor-clear title="Remove sponsor">
                                                <i class="bi bi-x-lg"></i>
                                            </button>
                                        @endif
                                    </div>
                                </div>

                                <div class="mt-2 {{ $sponsor ? 'd-none' : '' }}" data-sponsor-empty>
                                    <div class="border rounded border-dashed p-2 text-center text-muted small">
                                        No sponsor selected &mdash; this member will sit directly under
                                        <strong>{{ $clubName }}</strong>.
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- ========================== PERSONAL ========================== --}}
            @include('admin.members.partials._section', [
                'key' => 'identity',
                'section' => $sections['identity'],
                'open' => $isOpen('identity'),
                'errorCount' => collect($sections['identity']['fields'])->filter(fn ($f) => $errors->has($f))->count(),
            ])
            <div id="section-identity" class="member-section-body-wrap collapse {{ $isOpen('identity') ? 'show' : '' }}"
                 aria-labelledby="heading-identity">
                <div class="member-section-body">
                    <div class="row g-3">
                        <div class="col-6 col-md-2">
                            <label for="salutation" class="form-label">Title</label>
                            <select id="salutation" name="salutation"
                                    class="form-select @error('salutation') is-invalid @enderror"
                                    data-salutation>
                                <option value="">&mdash;</option>
                                @foreach (Salutation::options() as $value => $label)
                                    <option value="{{ $value }}" @selected(old('salutation', $member?->salutation?->value ?? $defaultSalutation) === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                            @error('salutation')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        <div class="col-12 col-md-10">
                            <label for="name" class="form-label required-mark">Full name</label>
                            <input type="text"
                                   id="name"
                                   name="name"
                                   value="{{ old('name', $member?->name) }}"
                                   class="form-control @error('name') is-invalid @enderror"
                                   required
                                   @unless($isEdit) autofocus @endunless>
                            @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        {{--
                            CLIENT REQUEST (2026-09-02): no separate
                            "Relationship" field — the relationship lives
                            inside Father / Spouse Name.

                            Folded into one input group rather than dropped,
                            because the two halves are one fact and neither is
                            printable alone: the welcome letter and the ID card
                            print "S/O Ram Kumar Sharma", and a bare name
                            cannot say whether that is a father or a husband.
                            The select is the prefix an operator would write by
                            hand in front of the name anyway.

                            The field names are unchanged, so validation, the
                            model and the documents are untouched.
                        --}}
                        <div class="col-12 col-md-8">
                            <label for="relative_name" class="form-label">Father / Spouse Name</label>

                            {{--
                                CLIENT REQUEST (2026-09-02): the relationship
                                is a visible dropdown again, starting on
                                "Son of".

                                Attached to the name rather than given its own
                                form column, because the two halves are one
                                fact and neither prints alone: the welcome
                                letter and the ID card print "S/O Ram Kumar
                                Sharma", and a bare name cannot say whether
                                that is a father or a husband.

                                The default applies only where the member has
                                no relationship of their own. A record already
                                holding "W/o" opens on W/o — forcing s/o here
                                would rewrite a wife as a son the next time
                                somebody corrected that member's mobile number.
                            --}}
                            <div class="input-group">
                                <select id="relation_type"
                                        name="relation_type"
                                        class="form-select flex-grow-0 w-auto @error('relation_type') is-invalid @enderror"
                                        aria-label="Relationship to the person named">
                                    <option value="">&mdash;</option>
                                    @foreach ($relationTypes as $value => $label)
                                        <option value="{{ $value }}"
                                            @selected(old('relation_type', $member?->relation_type?->value ?? $defaultRelationType) === $value)>
                                            {{ $label }}
                                        </option>
                                    @endforeach
                                </select>

                                <input type="text"
                                       id="relative_name"
                                       name="relative_name"
                                       value="{{ old('relative_name', $member?->relative_name) }}"
                                       class="form-control @error('relative_name') is-invalid @enderror"
                                       placeholder="e.g. Ram Kumar Sharma">
                            </div>

                            @error('relation_type')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                            @error('relative_name')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>

                        <div class="col-12 col-md-4">
                            <label for="gender" class="form-label">Gender</label>
                            <select id="gender" name="gender"
                                    class="form-select @error('gender') is-invalid @enderror"
                                    data-gender>
                                <option value="">&mdash; Not recorded &mdash;</option>
                                @foreach (Gender::options() as $value => $label)
                                    <option value="{{ $value }}" @selected(old('gender', $member?->gender?->value) === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                            @error('gender')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        <div class="col-8 col-md-4">
                            <label for="dob" class="form-label">Date of birth</label>
                            <input type="date"
                                   id="dob"
                                   name="dob"
                                   value="{{ old('dob', $member?->dob?->format('Y-m-d')) }}"
                                   max="{{ now()->subDay()->format('Y-m-d') }}"
                                   class="form-control @error('dob') is-invalid @enderror"
                                   data-dob>
                            @error('dob')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        <div class="col-4 col-md-2">
                            <label for="age" class="form-label">Age</label>
                            <input type="number"
                                   id="age"
                                   name="age"
                                   value="{{ old('age', $member?->age) }}"
                                   min="{{ config('members.profile.min_age', 18) }}"
                                   max="{{ config('members.profile.max_age', 120) }}"
                                   class="form-control @error('age') is-invalid @enderror"
                                   data-age>
                            @error('age')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        <div class="col-12 col-md-2">
                            <label for="blood_group" class="form-label">Blood group</label>
                            <select id="blood_group" name="blood_group"
                                    class="form-select @error('blood_group') is-invalid @enderror">
                                <option value="">&mdash;</option>
                                @foreach ($bloodGroups as $value => $label)
                                    <option value="{{ $value }}" @selected(old('blood_group', $member?->blood_group?->value) === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                            @error('blood_group')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        <div class="col-12">
                            {{-- Filled by JS from the date of birth, and the
                                 reason the Age box goes read-only. Said out
                                 loud so nobody thinks the field is broken. --}}
                            <div class="form-text mt-0" data-age-note>
                                Enter a date of birth and the age is worked out for you; leave it blank
                                to record an approximate age instead.
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- ========================== CONTACT ========================== --}}
            @include('admin.members.partials._section', [
                'key' => 'contact',
                'section' => $sections['contact'],
                'open' => $isOpen('contact'),
                'errorCount' => collect($sections['contact']['fields'])->filter(fn ($f) => $errors->has($f))->count(),
            ])
            <div id="section-contact" class="member-section-body-wrap collapse {{ $isOpen('contact') ? 'show' : '' }}"
                 aria-labelledby="heading-contact">
                <div class="member-section-body">
                    <div class="row g-3">
                        <div class="col-12 col-md-4">
                            @include('admin.members.partials._mobile', [
                                'name' => 'mobile',
                                'label' => 'Mobile',
                                'value' => old('mobile', $member?->mobile),
                                'required' => true,
                            ])
                        </div>

                        <div class="col-12 col-md-4">
                            @include('admin.members.partials._mobile', [
                                'name' => 'alternate_mobile',
                                'label' => 'Alternate mobile',
                                'value' => old('alternate_mobile', $member?->alternate_mobile),
                            ])
                        </div>

                        <div class="col-12 col-md-4">
                            <label for="email" class="form-label">Email <span class="text-muted small">(optional)</span></label>
                            <input type="email"
                                   id="email"
                                   name="email"
                                   value="{{ old('email', $member?->email) }}"
                                   class="form-control @error('email') is-invalid @enderror">
                            @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    </div>
                </div>
            </div>

            {{-- ========================= MEMBERSHIP ========================= --}}
            @include('admin.members.partials._section', [
                'key' => 'membership',
                'section' => $sections['membership'],
                'open' => $isOpen('membership'),
                'errorCount' => collect($sections['membership']['fields'])->filter(fn ($f) => $errors->has($f))->count(),
            ])
            <div id="section-membership" class="member-section-body-wrap collapse {{ $isOpen('membership') ? 'show' : '' }}"
                 aria-labelledby="heading-membership">
                <div class="member-section-body">
                    <div class="row g-3">
                        <div class="col-12 col-md-4">
                            <label for="designation" class="form-label required-mark">Designation</label>
                            <select id="designation" name="designation"
                                    class="form-select @error('designation') is-invalid @enderror" required>
                                @foreach ($designations as $option)
                                    <option value="{{ $option }}"
                                        @selected(old('designation', $member?->designation ?? $defaultDesignation) === $option)>
                                        {{ $option }}
                                    </option>
                                @endforeach
                            </select>
                            @error('designation')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            <div class="form-text">
                                Printed on the welcome letter and the ID card. The list is
                                maintained under Administration &rsaquo; Settings.
                            </div>
                        </div>

                        <div class="col-6 col-md-4">
                            <label for="joining_date" class="form-label required-mark">Joining date</label>
                            <input type="date"
                                   id="joining_date"
                                   name="joining_date"
                                   value="{{ old('joining_date', $member?->joining_date?->format('Y-m-d') ?? now()->format('Y-m-d')) }}"
                                   max="{{ now()->format('Y-m-d') }}"
                                   class="form-control @error('joining_date') is-invalid @enderror"
                                   required>
                            @error('joining_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        <div class="col-6 col-md-4">
                            <label for="status" class="form-label required-mark">Status</label>
                            <select id="status" name="status"
                                    class="form-select @error('status') is-invalid @enderror" required>
                                @foreach ($statuses as $value => $label)
                                    <option value="{{ $value }}" @selected(old('status', $member?->status?->value ?? 'active') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                            @error('status')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                    </div>
                </div>
            </div>

            {{-- ========================= PHOTO & KYC ========================= --}}
            @include('admin.members.partials._section', [
                'key' => 'kyc',
                'section' => $sections['kyc'],
                'open' => $isOpen('kyc'),
                'errorCount' => collect($sections['kyc']['fields'])->filter(fn ($f) => $errors->has($f))->count(),
            ])
            <div id="section-kyc" class="member-section-body-wrap collapse {{ $isOpen('kyc') ? 'show' : '' }}"
                 aria-labelledby="heading-kyc">
                <div class="member-section-body">
                    <div class="alert alert-light border small d-flex gap-2">
                        <i class="bi bi-shield-lock mt-1"></i>
                        <div>
                            Identity documents are stored privately and are only visible to
                            signed-in staff — they are never served from a public URL. Each
                            upload is renamed and re-saved as a WebP image, which also strips
                            the location data a phone photo carries.
                            Every field in this section is optional.

                            @if ($serverConstrained)
                                {{-- Said out loud, because it is not a setting
                                     an admin can change from this application:
                                     it is php.ini on the server. Without this
                                     the limit looks arbitrary. --}}
                                <div class="mt-2 text-warning-emphasis">
                                    <i class="bi bi-exclamation-triangle me-1"></i>
                                    This server currently accepts uploads up to
                                    <strong>{{ $uploadLimitLabel }}</strong> — large photos are
                                    shrunk in your browser first, so this rarely matters. Raising it
                                    means changing <code>upload_max_filesize</code> and
                                    <code>post_max_size</code> in php.ini.
                                </div>
                            @endif
                        </div>
                    </div>

                    <div class="row g-4">
                        {{-- Passport photo, with the crop step. --}}
                        <div class="col-12 col-lg-4">
                            <label class="form-label">Passport photo <span class="text-muted small">(optional)</span></label>

                            <div class="member-photo" data-photo
                                 data-aspect-w="{{ $photoRatio[0] ?? 35 }}"
                                 data-aspect-h="{{ $photoRatio[1] ?? 45 }}"
                                 data-output-width="{{ config('members.uploads.photo.output_width', 700) }}">

                                <div class="member-photo-frame" data-photo-frame
                                     style="--photo-ratio: {{ ($photoRatio[0] ?? 35) / ($photoRatio[1] ?? 45) }}">
                                    <img src="{{ $storedPhoto }}" alt=""
                                         class="{{ $storedPhoto ? '' : 'd-none' }}" data-photo-preview>

                                    <div class="member-photo-empty {{ $storedPhoto ? 'd-none' : '' }}" data-photo-empty>
                                        <i class="bi bi-person-bounding-box"></i>
                                        <span>No photo</span>
                                    </div>
                                </div>

                                <div class="d-flex gap-2 mt-2">
                                    <button type="button" class="btn btn-sm btn-outline-primary flex-grow-1" data-photo-choose>
                                        <i class="bi bi-upload me-1"></i>{{ $storedPhoto ? 'Replace' : 'Upload' }}
                                    </button>
                                    <button type="button" class="btn btn-sm btn-outline-secondary {{ $storedPhoto ? '' : 'd-none' }}"
                                            data-photo-recrop title="Re-crop">
                                        <i class="bi bi-crop"></i>
                                    </button>
                                    <button type="button" class="btn btn-sm btn-outline-danger {{ $storedPhoto ? '' : 'd-none' }}"
                                            data-photo-clear title="Remove photo">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </div>

                                {{-- The real upload. JS replaces its contents
                                     with the cropped JPEG, so what the operator
                                     approved on screen is exactly what is
                                     stored — no server-side re-crop that could
                                     disagree with the preview. --}}
                                <input type="file" id="photo" name="photo" class="d-none"
                                       accept="image/*" data-photo-input>
                                <input type="hidden" name="remove_photo" value="0" data-photo-remove>

                                @error('photo')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror

                                <div class="form-text">
                                    Cropped to {{ $photoRatio[0] ?? 35 }}&times;{{ $photoRatio[1] ?? 45 }}mm,
                                    the standard ID-card size.
                                </div>
                            </div>
                        </div>

                        <div class="col-12 col-lg-8">
                            <div class="row g-3">
                                <div class="col-12 col-md-6">
                                    <label for="aadhaar_number" class="form-label">
                                        Aadhaar number <span class="text-muted small">(optional)</span>
                                    </label>
                                    <input type="text"
                                           id="aadhaar_number"
                                           name="aadhaar_number"
                                           value="{{ old('aadhaar_number', $member?->formattedAadhaar()) }}"
                                           class="form-control font-monospace @error('aadhaar_number') is-invalid @enderror"
                                           inputmode="numeric"
                                           autocomplete="off"
                                           placeholder="1234 5678 9012"
                                           data-aadhaar>
                                    @error('aadhaar_number')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    <div class="form-text">12 digits. Spacing is added as you type and ignored when saved.</div>
                                </div>

                                <div class="col-12 col-md-6">
                                    <label for="pan_number" class="form-label">
                                        PAN <span class="text-muted small">(optional)</span>
                                    </label>
                                    <input type="text"
                                           id="pan_number"
                                           name="pan_number"
                                           value="{{ old('pan_number', $member?->pan_number) }}"
                                           class="form-control font-monospace text-uppercase @error('pan_number') is-invalid @enderror"
                                           maxlength="10"
                                           autocomplete="off"
                                           placeholder="ABCDE1234F"
                                           data-pan>
                                    @error('pan_number')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    <div class="form-text">Five letters, four digits, one letter.</div>
                                </div>

                                <div class="col-12 col-sm-6">
                                    @include('admin.members.partials._upload', [
                                        'kind' => 'aadhaar_file',
                                        'label' => 'Aadhaar card scan',
                                        'member' => $member,
                                    ])
                                </div>

                                <div class="col-12 col-sm-6">
                                    @include('admin.members.partials._upload', [
                                        'kind' => 'pan_file',
                                        'label' => 'PAN card scan',
                                        'member' => $member,
                                    ])
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- ========================== ADDRESS ========================== --}}
            @include('admin.members.partials._section', [
                'key' => 'address',
                'section' => $sections['address'],
                'open' => $isOpen('address'),
                'errorCount' => collect($sections['address']['fields'])->filter(fn ($f) => $errors->has($f))->count(),
            ])
            <div id="section-address" class="member-section-body-wrap collapse {{ $isOpen('address') ? 'show' : '' }}"
                 aria-labelledby="heading-address">
                <div class="member-section-body">
                    <div class="row g-4">
                        <div class="col-12 col-lg-6">
                            <div class="member-address-block">
                                <div class="member-address-title">
                                    <i class="bi bi-house-door me-1"></i>Permanent address
                                </div>

                                <div class="row g-3">
                                    <div class="col-12">
                                        <label for="address" class="form-label">Street / house</label>
                                        <textarea id="address" name="address" rows="3"
                                                  class="form-control @error('address') is-invalid @enderror"
                                                  data-perm="address">{{ old('address', $member?->address) }}</textarea>
                                        @error('address')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    </div>

                                    <div class="col-12">
                                        <label for="permanent_state" class="form-label">State / UT</label>
                                        <select id="permanent_state" name="permanent_state"
                                                class="form-select @error('permanent_state') is-invalid @enderror"
                                                data-perm="permanent_state">
                                            <option value="">&mdash; Not recorded &mdash;</option>
                                            @foreach ($stateGroups as $groupLabel => $states)
                                                <optgroup label="{{ $groupLabel }}">
                                                    @foreach ($states as $state)
                                                        <option value="{{ $state }}" @selected(old('permanent_state', $member?->permanent_state) === $state)>{{ $state }}</option>
                                                    @endforeach
                                                </optgroup>
                                            @endforeach
                                            @if ($extraStates->isNotEmpty())
                                                <optgroup label="Already on this record">
                                                    @foreach ($extraStates as $state)
                                                        <option value="{{ $state }}" @selected(old('permanent_state', $member?->permanent_state) === $state)>{{ $state }}</option>
                                                    @endforeach
                                                </optgroup>
                                            @endif
                                        </select>
                                        @error('permanent_state')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    </div>

                                    <div class="col-12 col-sm-7">
                                        <label for="permanent_city" class="form-label">City / district</label>
                                        <input type="text" id="permanent_city" name="permanent_city"
                                               value="{{ old('permanent_city', $member?->permanent_city) }}"
                                               class="form-control @error('permanent_city') is-invalid @enderror"
                                               data-perm="permanent_city">
                                        @error('permanent_city')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    </div>

                                    <div class="col-12 col-sm-5">
                                        <label for="permanent_pincode" class="form-label">PIN code</label>
                                        <input type="text" id="permanent_pincode" name="permanent_pincode"
                                               value="{{ old('permanent_pincode', $member?->permanent_pincode) }}"
                                               class="form-control @error('permanent_pincode') is-invalid @enderror"
                                               inputmode="numeric" maxlength="6"
                                               data-perm="permanent_pincode" data-digits="6">
                                        @error('permanent_pincode')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="col-12 col-lg-6">
                            <div class="member-address-block" data-current-block>
                                <div class="member-address-title d-flex justify-content-between align-items-center flex-wrap gap-2">
                                    <span><i class="bi bi-geo me-1"></i>Current address</span>

                                    <div class="form-check form-switch mb-0">
                                        {{-- The hidden 0 makes an unticked box a
                                             real "false" rather than a missing
                                             key, so unticking it actually
                                             clears the flag on save. --}}
                                        <input type="hidden" name="same_as_permanent" value="0">
                                        <input class="form-check-input" type="checkbox" role="switch"
                                               id="same_as_permanent" name="same_as_permanent" value="1"
                                               @checked(old('same_as_permanent', $member?->same_as_permanent) )
                                               data-same-as-permanent>
                                        <label class="form-check-label small" for="same_as_permanent">
                                            Same as permanent
                                        </label>
                                    </div>
                                </div>

                                <div class="row g-3" data-current-fields>
                                    <div class="col-12">
                                        <label for="current_address" class="form-label">Street / house</label>
                                        <textarea id="current_address" name="current_address" rows="3"
                                                  class="form-control @error('current_address') is-invalid @enderror"
                                                  data-curr="address">{{ old('current_address', $member?->current_address) }}</textarea>
                                        @error('current_address')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    </div>

                                    <div class="col-12">
                                        <label for="current_state" class="form-label">State / UT</label>
                                        <select id="current_state" name="current_state"
                                                class="form-select @error('current_state') is-invalid @enderror"
                                                data-curr="permanent_state">
                                            <option value="">&mdash; Not recorded &mdash;</option>
                                            @foreach ($stateGroups as $groupLabel => $states)
                                                <optgroup label="{{ $groupLabel }}">
                                                    @foreach ($states as $state)
                                                        <option value="{{ $state }}" @selected(old('current_state', $member?->current_state) === $state)>{{ $state }}</option>
                                                    @endforeach
                                                </optgroup>
                                            @endforeach
                                            @if ($extraStates->isNotEmpty())
                                                <optgroup label="Already on this record">
                                                    @foreach ($extraStates as $state)
                                                        <option value="{{ $state }}" @selected(old('current_state', $member?->current_state) === $state)>{{ $state }}</option>
                                                    @endforeach
                                                </optgroup>
                                            @endif
                                        </select>
                                        @error('current_state')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    </div>

                                    <div class="col-12 col-sm-7">
                                        <label for="current_city" class="form-label">City / district</label>
                                        <input type="text" id="current_city" name="current_city"
                                               value="{{ old('current_city', $member?->current_city) }}"
                                               class="form-control @error('current_city') is-invalid @enderror"
                                               data-curr="permanent_city">
                                        @error('current_city')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    </div>

                                    <div class="col-12 col-sm-5">
                                        <label for="current_pincode" class="form-label">PIN code</label>
                                        <input type="text" id="current_pincode" name="current_pincode"
                                               value="{{ old('current_pincode', $member?->current_pincode) }}"
                                               class="form-control @error('current_pincode') is-invalid @enderror"
                                               inputmode="numeric" maxlength="6"
                                               data-curr="permanent_pincode" data-digits="6">
                                        @error('current_pincode')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    </div>
                                </div>

                                {{-- Replaces the fields while the switch is on,
                                     so the screen shows the address that will
                                     actually be used instead of empty boxes. --}}
                                <div class="member-address-mirror d-none" data-current-mirror>
                                    <i class="bi bi-arrow-return-left me-1"></i>
                                    Uses the permanent address:
                                    <span class="fw-semibold" data-mirror-text>&mdash;</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- ========================== NOMINEE ========================== --}}
            @include('admin.members.partials._section', [
                'key' => 'nominee',
                'section' => $sections['nominee'],
                'open' => $isOpen('nominee'),
                'errorCount' => collect($sections['nominee']['fields'])->filter(fn ($f) => $errors->has($f))->count(),
            ])
            <div id="section-nominee" class="member-section-body-wrap collapse {{ $isOpen('nominee') ? 'show' : '' }}"
                 aria-labelledby="heading-nominee">
                <div class="member-section-body">
                    <div class="row g-3">
                        <div class="col-12 col-md-5">
                            <label for="nominee_name" class="form-label">
                                Nominee’s name <span class="text-muted small">(optional)</span>
                            </label>
                            <input type="text" id="nominee_name" name="nominee_name"
                                   value="{{ old('nominee_name', $member?->nominee_name) }}"
                                   class="form-control @error('nominee_name') is-invalid @enderror"
                                   data-nominee-name>
                            @error('nominee_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        <div class="col-12 col-md-3">
                            <label for="nominee_relation" class="form-label">Relationship</label>
                            <select id="nominee_relation" name="nominee_relation"
                                    class="form-select @error('nominee_relation') is-invalid @enderror"
                                    data-nominee-relation
                                    data-other-value="{{ NomineeRelation::Other->value }}">
                                <option value="">&mdash;</option>
                                @foreach (NomineeRelation::options() as $value => $label)
                                    <option value="{{ $value }}" @selected(old('nominee_relation', $member?->nominee_relation?->value) === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                            @error('nominee_relation')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        {{-- Appears only for "Other", and takes the caret with
                             it: the operator picked Other because they had
                             something specific to type, so the next keystroke
                             should land here without another click. --}}
                        <div class="col-12 col-md-4 {{ $showNomineeOther ? '' : 'd-none' }}" data-nominee-other-wrap>
                            <label for="nominee_relation_other" class="form-label required-mark">
                                Relationship (please state)
                            </label>
                            <input type="text"
                                   id="nominee_relation_other"
                                   name="nominee_relation_other"
                                   value="{{ old('nominee_relation_other', $member?->nominee_relation_other) }}"
                                   class="form-control @error('nominee_relation_other') is-invalid @enderror"
                                   maxlength="100"
                                   placeholder="e.g. Nephew, Family friend"
                                   data-nominee-other>
                            @error('nominee_relation_other')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        <div class="col-4 col-md-2">
                            <label for="nominee_age" class="form-label">Age</label>
                            <input type="number" id="nominee_age" name="nominee_age"
                                   value="{{ old('nominee_age', $member?->nominee_age) }}"
                                   min="{{ config('members.profile.nominee_min_age', 1) }}"
                                   max="{{ config('members.profile.nominee_max_age', 120) }}"
                                   class="form-control @error('nominee_age') is-invalid @enderror">
                            @error('nominee_age')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        <div class="col-8 col-md-2">
                            <label for="nominee_gender" class="form-label">Gender</label>
                            <select id="nominee_gender" name="nominee_gender"
                                    class="form-select @error('nominee_gender') is-invalid @enderror">
                                <option value="">&mdash;</option>
                                @foreach (Gender::options() as $value => $label)
                                    <option value="{{ $value }}" @selected(old('nominee_gender', $member?->nominee_gender?->value) === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                            @error('nominee_gender')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        <div class="col-12 col-md-4">
                            @include('admin.members.partials._mobile', [
                                'name' => 'nominee_mobile',
                                'label' => 'Nominee’s mobile',
                                'value' => old('nominee_mobile', $member?->nominee_mobile),
                                'help' => 'A second number the office can reach in an emergency.',
                            ])
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

{{-- The crop dialog. One per page, reused by the photo widget; kept outside the
     accordion so a collapsed section cannot hide it. --}}
@include('admin.members.partials._cropper')
