<?php

namespace App\Http\Requests\Concerns;

use App\Enums\Gender;
use App\Enums\NomineeRelation;
use App\Enums\RelationType;
use App\Enums\Salutation;
use App\Models\Member;
use App\Support\IndiaStates;
use App\Support\UploadLimit;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

/**
 * The profile, KYC, address and nominee rules shared by create and update.
 *
 * These are IDENTICAL on both requests — a field that is optional at
 * registration stays optional forever, and a PAN typed wrongly should be
 * rejected the same way whether it is being added or corrected. The only part
 * that legitimately differs is uniqueness, which takes the record being edited
 * as a parameter.
 */
trait ValidatesMemberProfile
{
    /**
     * @param  Member|null  $member  the record being edited, if any
     * @return array<string, array<int, mixed>>
     */
    protected function profileRules(?Member $member = null): array
    {
        $minAge = (int) config('members.profile.min_age', 18);
        $maxAge = (int) config('members.profile.max_age', 120);
        $nomineeMin = (int) config('members.profile.nominee_min_age', 1);
        $nomineeMax = (int) config('members.profile.nominee_max_age', 120);

        // The states a member ALREADY holds are always permitted, even if the
        // list has since changed — an imported record filed under "Orissa"
        // must not block an unrelated correction to that member's mobile
        // number. Exactly the reasoning UpdateMemberRequest applies to a
        // designation an admin has removed.
        $states = array_values(array_unique([
            ...IndiaStates::all(),
            ...array_filter([$member?->permanent_state, $member?->current_state]),
        ]));

        $unique = fn (string $column) => $member === null
            ? Rule::unique('members', $column)
            : Rule::unique('members', $column)->ignore($member->id);

        return [
            // --- Identity ---------------------------------------------
            'salutation' => ['nullable', new Enum(Salutation::class)],
            'gender' => ['nullable', new Enum(Gender::class)],

            // A date of birth in the future is a typo every time. The floor is
            // a sanity bound, not a claim about how long people live.
            'dob' => ['nullable', 'date', 'before:today', 'after:'.now()->subYears($maxAge)->format('Y-m-d')],

            // Only reaches validation when there is NO date of birth — see
            // normalisedProfileInput(), which drops it otherwise. A DOB is the
            // better fact, and the two must never disagree in the database.
            'age' => ['nullable', 'integer', "min:{$minAge}", "max:{$maxAge}"],

            'relation_type' => ['nullable', new Enum(RelationType::class)],
            'relative_name' => ['nullable', 'string', 'max:150', 'required_with:relation_type'],

            // Client-confirmed 2026-09-02: ten digits, nothing else. The +91
            // is shown on the form as a prefix and is NOT stored — every
            // member is Indian, so a country code repeated on 40,000 rows is
            // 40,000 copies of a constant.
            'alternate_mobile' => ['nullable', 'digits:10', 'different:mobile'],

            // --- KYC ---------------------------------------------------
            // Exactly 12 digits. `digits` also rejects letters and spacing, so
            // the normalisation below is what lets an operator paste
            // "1234 5678 9012" straight off a card and still pass.
            'aadhaar_number' => ['nullable', 'digits:12', $unique('aadhaar_number')],

            // The statutory PAN format: five letters, four digits, one letter.
            // Enforced because something that does not match this is not a PAN,
            // it is a mistyped one — and the number exists to be quoted on
            // paperwork that will bounce.
            'pan_number' => [
                'nullable', 'string', 'size:10', 'regex:/^[A-Z]{5}[0-9]{4}[A-Z]$/',
                $unique('pan_number'),
            ],

            'photo' => $this->photoRules(),
            'aadhaar_file' => $this->documentRules(),
            'pan_file' => $this->documentRules(),

            // Explicit removal, because an empty file input already means
            // "keep whatever is there".
            'remove_photo' => ['nullable', 'boolean'],
            'remove_aadhaar_file' => ['nullable', 'boolean'],
            'remove_pan_file' => ['nullable', 'boolean'],

            // --- Permanent address -------------------------------------
            'permanent_city' => ['nullable', 'string', 'max:100'],
            'permanent_state' => ['nullable', 'string', 'max:100', Rule::in($states)],
            'permanent_pincode' => ['nullable', 'digits:6'],

            // --- Current address ---------------------------------------
            'same_as_permanent' => ['nullable', 'boolean'],
            'current_address' => ['nullable', 'string', 'max:1000'],
            'current_city' => ['nullable', 'string', 'max:100'],
            'current_state' => ['nullable', 'string', 'max:100', Rule::in($states)],
            'current_pincode' => ['nullable', 'digits:6'],

            // --- Nominee ------------------------------------------------
            // Each nominee field is optional on its own, but the one that
            // identifies the nominee becomes required ONCE a name is entered:
            // "Sunita, relationship unknown" is not a nomination anyone could
            // act on later.
            'nominee_name' => ['nullable', 'string', 'max:150'],
            'nominee_relation' => ['nullable', new Enum(NomineeRelation::class), 'required_with:nominee_name'],

            // Only meaningful alongside "Other", and required there: an
            // unexplained "Other" is the one answer nobody can act on when a
            // claim is settled. Cleared for every other relationship, so
            // switching from Other to Spouse cannot leave stale text behind.
            'nominee_relation_other' => [
                'nullable', 'string', 'max:100',
                'required_if:nominee_relation,'.NomineeRelation::Other->value,
            ],
            'nominee_age' => ['nullable', 'integer', "min:{$nomineeMin}", "max:{$nomineeMax}"],
            'nominee_gender' => ['nullable', new Enum(Gender::class)],
            'nominee_mobile' => ['nullable', 'digits:10'],
        ];
    }

    /**
     * @return array<int, mixed>
     */
    private function photoRules(): array
    {
        return [
            'nullable', 'image',
            Rule::file()
                ->types((array) config('members.uploads.photo.mimes', ['jpg', 'jpeg', 'png']))
                // The SMALLER of what the business asked for and what this
                // server will actually accept — see UploadLimit. Enforcing the
                // config figure alone would reject a file with a message about
                // a limit that was never the real one.
                ->max(UploadLimit::effectiveKb((int) config('members.uploads.photo.max_kb', 4096))),
        ];
    }

    /**
     * KYC scans are IMAGES ONLY (client-confirmed 2026-09-02).
     *
     * `image` on top of the extension list is deliberate belt-and-braces: the
     * types() check trusts the mime the browser reported, `image` makes PHP
     * look at the bytes. Both matter, because whatever survives this is handed
     * to a decoder.
     *
     * @return array<int, mixed>
     */
    private function documentRules(): array
    {
        return [
            'nullable', 'image',
            Rule::file()
                ->types((array) config('members.uploads.document.mimes', ['jpg', 'jpeg', 'png', 'webp']))
                ->max(UploadLimit::effectiveKb((int) config('members.uploads.document.max_kb', 8192))),
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function profileMessages(): array
    {
        $ceiling = UploadLimit::label(
            UploadLimit::effectiveKb((int) config('members.uploads.document.max_kb', 8192))
        );

        $photoCeiling = UploadLimit::label(
            UploadLimit::effectiveKb((int) config('members.uploads.photo.max_kb', 4096))
        );

        $tooLarge = fn (string $what) => "The {$what} was too large for the server to accept — the limit is {$ceiling}. "
            .'Try again and the picture will be shrunk automatically before it is sent.';

        return [
            'aadhaar_number.digits' => 'The Aadhaar number must be exactly 12 digits.',
            'aadhaar_number.unique' => 'Another member is already registered with this Aadhaar number.',
            'pan_number.regex' => 'A PAN is five letters, then four digits, then one letter — for example ABCDE1234F.',
            'pan_number.size' => 'A PAN is exactly 10 characters.',
            'pan_number.unique' => 'Another member is already registered with this PAN.',
            'dob.before' => 'The date of birth cannot be today or in the future.',
            'dob.after' => 'Check the date of birth — that year looks like a typo.',
            'relative_name.required_with' => 'Enter the relative’s name, or clear the relationship.',
            'nominee_relation.required_with' => 'Choose how the nominee is related to this member.',
            'alternate_mobile.different' => 'The alternate number must differ from the main mobile number.',
            'alternate_mobile.digits' => 'The alternate number must be exactly 10 digits.',
            'nominee_mobile.digits' => 'The nominee’s number must be exactly 10 digits.',
            'nominee_relation_other.required_if' => 'Type the relationship, since it is not on the list.',
            'permanent_pincode.digits' => 'A PIN code is exactly 6 digits.',
            'current_pincode.digits' => 'A PIN code is exactly 6 digits.',
            'permanent_state.in' => 'Choose a state or union territory from the list.',
            'current_state.in' => 'Choose a state or union territory from the list.',
            'photo.image' => 'The passport photo must be an image file.',
            // ":max KB" reads as "8192 KB", which nobody thinks in. The
            // ceiling is stated the way an operator would say it.
            'photo.max' => "The passport photo must be {$photoCeiling} or smaller.",
            'aadhaar_file.max' => "The Aadhaar scan must be {$ceiling} or smaller.",
            'pan_file.max' => "The PAN scan must be {$ceiling} or smaller.",
            'aadhaar_file.image' => 'The Aadhaar scan must be a photo or image — PDFs are not accepted.',
            'pan_file.image' => 'The PAN scan must be a photo or image — PDFs are not accepted.',

            // Laravel's own wording for this is "failed to upload", which is
            // true and useless. PHP discarded the file before the application
            // ever saw it, and the only thing that helps is the real ceiling.
            'photo.uploaded' => $tooLarge('passport photo'),
            'aadhaar_file.uploaded' => $tooLarge('Aadhaar scan'),
            'pan_file.uploaded' => $tooLarge('PAN scan'),
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function profileAttributes(): array
    {
        return [
            'dob' => 'date of birth',
            'relation_type' => 'relationship',
            'relative_name' => 'relative’s name',
            'alternate_mobile' => 'alternate mobile',
            'aadhaar_number' => 'Aadhaar number',
            'pan_number' => 'PAN',
            'aadhaar_file' => 'Aadhaar scan',
            'pan_file' => 'PAN scan',
            'photo' => 'passport photo',
            'permanent_city' => 'permanent city',
            'permanent_state' => 'permanent state',
            'permanent_pincode' => 'permanent PIN code',
            'current_address' => 'current address',
            'current_city' => 'current city',
            'current_state' => 'current state',
            'current_pincode' => 'current PIN code',
            'nominee_name' => 'nominee’s name',
            'nominee_relation' => 'nominee’s relationship',
            'nominee_relation_other' => 'relationship',
            'nominee_age' => 'nominee’s age',
            'nominee_gender' => 'nominee’s gender',
            'nominee_mobile' => 'nominee’s mobile',
        ];
    }

    /**
     * Reduce anything an operator can paste into a phone box to ten digits.
     *
     * Numbers arrive copied out of WhatsApp and spreadsheets as
     * "+91 98765 43210", "091-9876543210" or "9876543210". All three are the
     * same subscriber, and storing them as three different strings would make
     * the mobile uniqueness check meaningless. The +91 shown on the form is a
     * label, not part of the value.
     *
     * Anything that is not one of those recognised shapes is passed through
     * untouched so the `digits:10` rule can reject it and the operator sees
     * what they actually typed in the error.
     */
    private function normaliseMobile(mixed $value): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $value) ?? '';

        // Country code, with or without a 0 in front of it.
        if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            $digits = substr($digits, 2);
        } elseif (strlen($digits) === 13 && str_starts_with($digits, '091')) {
            $digits = substr($digits, 3);
        } elseif (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            // The trunk prefix people still type out of habit.
            $digits = substr($digits, 1);
        }

        return $digits !== '' ? $digits : null;
    }

    /**
     * Normalise the profile half of the submission before any rule runs.
     *
     * Normalising HERE rather than in the service means the value that is
     * validated is the value that is stored: a PAN typed in lower case is
     * checked against the uppercase pattern AND saved uppercase, so the unique
     * index sees one canonical form instead of four.
     *
     * @return array<string, mixed>
     */
    protected function normalisedProfileInput(): array
    {
        $blankToNull = fn (string $key) => trim((string) $this->input($key)) ?: null;

        $aadhaar = preg_replace('/\D/', '', (string) $this->input('aadhaar_number')) ?: null;
        $pan = strtoupper((string) preg_replace('/\s+/', '', (string) $this->input('pan_number'))) ?: null;

        $sameAsPermanent = $this->boolean('same_as_permanent');

        $data = [
            'salutation' => $blankToNull('salutation'),
            'gender' => $blankToNull('gender'),
            'dob' => $blankToNull('dob'),
            'relation_type' => $blankToNull('relation_type'),
            'relative_name' => $blankToNull('relative_name'),
            'mobile' => $this->normaliseMobile($this->input('mobile')),
            'alternate_mobile' => $this->normaliseMobile($this->input('alternate_mobile')),

            'aadhaar_number' => $aadhaar,
            'pan_number' => $pan,

            'permanent_city' => $blankToNull('permanent_city'),
            'permanent_state' => $blankToNull('permanent_state'),
            'permanent_pincode' => $blankToNull('permanent_pincode'),

            'same_as_permanent' => $sameAsPermanent,

            'nominee_name' => $blankToNull('nominee_name'),
            'nominee_relation' => $blankToNull('nominee_relation'),
            'nominee_age' => $blankToNull('nominee_age'),
            'nominee_gender' => $blankToNull('nominee_gender'),
            'nominee_mobile' => $this->normaliseMobile($this->input('nominee_mobile')),
        ];

        // The free-text relationship belongs to "Other" and nowhere else.
        // Cleared here rather than left to the operator, so a nominee changed
        // from Other to Spouse cannot keep "Family friend" hidden behind a
        // field the form no longer shows.
        $data['nominee_relation_other'] = $data['nominee_relation'] === NomineeRelation::Other->value
            ? $blankToNull('nominee_relation_other')
            : null;

        // A date of birth always wins over a typed age. Both boxes are on the
        // form because a DOB is genuinely often unknown, but when one IS given
        // the age box is display-only, and whatever it holds is discarded
        // rather than stored beside a DOB it may not agree with.
        $data['age'] = $data['dob'] !== null ? null : $blankToNull('age');

        // "Same as permanent" is stored as the assertion it is, and the
        // current_* columns are cleared. Copying the permanent address across
        // instead would leave a second copy that a later correction silently
        // leaves behind, with nothing on screen saying which one is stale.
        if ($sameAsPermanent) {
            $data += [
                'current_address' => null,
                'current_city' => null,
                'current_state' => null,
                'current_pincode' => null,
            ];
        } else {
            $data += [
                'current_address' => $blankToNull('current_address'),
                'current_city' => $blankToNull('current_city'),
                'current_state' => $blankToNull('current_state'),
                'current_pincode' => $blankToNull('current_pincode'),
            ];
        }

        return $data;
    }
}
