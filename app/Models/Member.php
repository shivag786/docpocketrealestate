<?php

namespace App\Models;

use App\Enums\BloodGroup;
use App\Enums\Gender;
use App\Enums\MemberStatus;
use App\Enums\NomineeRelation;
use App\Enums\RelationType;
use App\Enums\Salutation;
use Database\Factories\MemberFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;

/**
 * A member of the sales network.
 *
 * Members are records, not users — they never authenticate. All data entry is
 * performed by Admin/Manager staff (docs/02_BUSINESS_RULES.md §7).
 */
#[Fillable([
    // Identity
    'salutation', 'name', 'gender', 'dob', 'age',
    'relation_type', 'relative_name',

    // Contact
    'mobile', 'alternate_mobile', 'email',

    // Company-facing
    'blood_group', 'designation', 'sponsor_id', 'joining_date', 'status',

    // KYC. The three *_path columns are deliberately ABSENT: an uploaded file
    // is written by MemberMediaService, and a fillable path column would let a
    // crafted form point a member's photo at any file already on the disk.
    'aadhaar_number', 'pan_number',

    // Permanent address. `address` is the street line; the rest extend it.
    'address', 'permanent_city', 'permanent_state', 'permanent_pincode',

    // Current address
    'same_as_permanent', 'current_address', 'current_city',
    'current_state', 'current_pincode',

    // Nominee
    'nominee_name', 'nominee_relation', 'nominee_relation_other',
    'nominee_age', 'nominee_gender', 'nominee_mobile',
])]
class Member extends Model
{
    /** @use HasFactory<MemberFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'joining_date' => 'date',
            'dob' => 'date',
            'age' => 'integer',
            'status' => MemberStatus::class,
            'blood_group' => BloodGroup::class,
            'salutation' => Salutation::class,
            'gender' => Gender::class,
            'relation_type' => RelationType::class,
            'same_as_permanent' => 'boolean',
            'nominee_relation' => NomineeRelation::class,
            'nominee_gender' => Gender::class,
            'nominee_age' => 'integer',
        ];
    }

    // -----------------------------------------------------------------
    // Relationships
    // -----------------------------------------------------------------

    /** @return BelongsTo<Member, $this> */
    public function sponsor(): BelongsTo
    {
        return $this->belongsTo(self::class, 'sponsor_id');
    }

    /**
     * Members personally referred by this member (level 1 only).
     *
     * @return HasMany<Member, $this>
     */
    public function directReferrals(): HasMany
    {
        return $this->hasMany(self::class, 'sponsor_id');
    }

    // -----------------------------------------------------------------
    // Scopes
    // -----------------------------------------------------------------

    /** @param  Builder<Member>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('status', MemberStatus::Active);
    }

    /** @param  Builder<Member>  $query */
    public function scopeRoots(Builder $query): void
    {
        $query->whereNull('sponsor_id');
    }

    /**
     * Free-text search across the fields staff actually search by.
     *
     * @param  Builder<Member>  $query
     */
    public function scopeSearch(Builder $query, ?string $term): void
    {
        $term = trim((string) $term);

        if ($term === '') {
            return;
        }

        $query->where(function (Builder $q) use ($term) {
            $q->where('member_code', 'like', "%{$term}%")
                ->orWhere('name', 'like', "%{$term}%")
                ->orWhere('mobile', 'like', "%{$term}%")
                ->orWhere('alternate_mobile', 'like', "%{$term}%")
                ->orWhere('email', 'like', "%{$term}%");

            // Staff search by KYC number when a member turns up without their
            // card. Matched against the NORMALISED term, so a "1234 5678 9012"
            // typed straight off the card still finds the row stored as plain
            // digits, and a PAN typed in lower case still finds the row stored
            // uppercase.
            //
            // Each clause is added only when the term could plausibly BE that
            // kind of value. Searching a name would otherwise run two LIKEs
            // that cannot match anything — "%RAHUL%" against a digits-only
            // column — on every keystroke of every member search.
            $normalised = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $term));

            if (strlen($normalised) >= 4 && ctype_digit($normalised)) {
                $q->orWhere('aadhaar_number', 'like', "%{$normalised}%");
            }

            // A PAN is letters and digits together. Requiring both keeps a
            // plain name and a plain number out of this clause, while a
            // partial "ABCDE12" still finds its member.
            if (strlen($normalised) >= 4
                && ctype_alnum($normalised)
                && preg_match('/[A-Z]/', $normalised)
                && preg_match('/[0-9]/', $normalised)) {
                $q->orWhere('pan_number', 'like', "%{$normalised}%");
            }
        });
    }

    // -----------------------------------------------------------------
    // Domain helpers
    // -----------------------------------------------------------------

    public function isActive(): bool
    {
        return $this->status === MemberStatus::Active;
    }

    public function isRoot(): bool
    {
        return $this->sponsor_id === null;
    }

    /**
     * A member with at least one referred member is a Team Leader.
     *
     * docs/02_BUSINESS_RULES.md §4.
     */
    public function isTeamLeader(): bool
    {
        return $this->directReferrals()->exists();
    }

    /**
     * The name as it should be printed: "Mr. Ram Kumar".
     */
    public function displayName(): string
    {
        return trim(($this->salutation?->value ?? '').' '.$this->name);
    }

    /**
     * The "S/o Ram Kumar" line, or null when either half is missing.
     *
     * A relation type with no name, or a name with no type, is an incomplete
     * entry rather than something to print half of.
     */
    public function relationLine(): ?string
    {
        if ($this->relation_type === null || blank($this->relative_name)) {
            return null;
        }

        return $this->relation_type->short().' '.$this->relative_name;
    }

    /**
     * The member's age today.
     *
     * Derived from the date of birth whenever there is one, because a stored
     * age silently rots — a member registered at 34 is not 34 forever. The
     * stored column is only the answer for members whose DOB was never
     * captured, which the client confirmed is common.
     */
    public function currentAge(): ?int
    {
        if ($this->dob !== null) {
            return $this->dob->age;
        }

        return $this->age;
    }

    /**
     * Aadhaar grouped for reading: "1234 5678 9012".
     *
     * Stored digits-only so the unique index works; grouped only for display,
     * because an operator checking a number against a card reads it in threes.
     */
    public function formattedAadhaar(): ?string
    {
        if (blank($this->aadhaar_number)) {
            return null;
        }

        return trim(chunk_split($this->aadhaar_number, 4, ' '));
    }

    public function hasKyc(): bool
    {
        return filled($this->aadhaar_number) || filled($this->pan_number);
    }

    /**
     * The permanent address as one printable block.
     *
     * @return array{line: ?string, city: ?string, state: ?string, pincode: ?string, text: ?string}
     */
    public function permanentAddress(): array
    {
        return $this->composeAddress(
            $this->address,
            $this->permanent_city,
            $this->permanent_state,
            $this->permanent_pincode,
        );
    }

    /**
     * The current address, resolving the "same as permanent" flag.
     *
     * Resolved HERE rather than duplicated into the current_* columns on save.
     * If the two were copied, correcting the permanent address later would
     * leave the current one pointing at the old house, and nothing on screen
     * would say which of the two was stale.
     *
     * @return array{line: ?string, city: ?string, state: ?string, pincode: ?string, text: ?string}
     */
    public function currentAddress(): array
    {
        if ($this->same_as_permanent) {
            return $this->permanentAddress();
        }

        return $this->composeAddress(
            $this->current_address,
            $this->current_city,
            $this->current_state,
            $this->current_pincode,
        );
    }

    public function hasNominee(): bool
    {
        return filled($this->nominee_name);
    }

    /**
     * The nominee's relationship as it should be read on screen.
     *
     * "Other" is never shown on its own — it is the answer to a question the
     * operator was then asked to explain, and printing the placeholder instead
     * of the explanation would throw away the only useful part.
     */
    public function nomineeRelationLabel(): ?string
    {
        if ($this->nominee_relation === null) {
            return null;
        }

        if ($this->nominee_relation === NomineeRelation::Other) {
            return $this->nominee_relation_other ?: 'Other';
        }

        return $this->nominee_relation->label();
    }

    /**
     * @return array{line: ?string, city: ?string, state: ?string, pincode: ?string, text: ?string}
     */
    private function composeAddress(?string $line, ?string $city, ?string $state, ?string $pincode): array
    {
        $parts = array_values(array_filter([
            $line,
            $city,
            trim(($state ?? '').' '.($pincode ?? '')) ?: null,
        ], fn ($part) => filled($part)));

        return [
            'line' => $line,
            'city' => $city,
            'state' => $state,
            'pincode' => $pincode,
            'text' => $parts === [] ? null : implode(', ', $parts),
        ];
    }

    /**
     * Whether this member's sponsor may still be reassigned.
     *
     * Client-confirmed: a sponsor may be changed only while the member has no
     * sales, because re-parenting rewrites the upline chain and would otherwise
     * change payouts that have already been calculated.
     *
     * PHASE 4/5 EXTENSION POINT — registry_sales and reward_ledger do not exist
     * yet. When they do, add the corresponding existence checks here and
     * nowhere else; every caller already routes through this method.
     */
    public function canChangeSponsor(): bool
    {
        return true;
    }

    /**
     * The sponsor chain above this member, nearest first.
     *
     * Walks upward without recursion so a corrupt cycle cannot hang the request;
     * `max_depth_guard` and the visited-set are safety valves, not business rules.
     * The 5-level upline limit is a separate concern (config/rewards.php).
     *
     * @return Collection<int, Member>
     */
    public function ancestors(?int $limit = null): Collection
    {
        $ancestors = new Collection;
        $visited = [$this->id => true];
        $guard = (int) config('members.sponsor.max_depth_guard', 100);

        // Deliberately walks sponsor_id and re-queries full models rather than
        // traversing the loaded `sponsor` relation. A caller that eager-loads
        // that relation with a partial column list (e.g. "sponsor:id,name")
        // would otherwise silently truncate the chain, because the loaded model
        // has no sponsor_id to continue from. Phases 6 and 7 calculate money
        // from this chain, so it must not depend on how a caller loaded things.
        $nextId = $this->sponsor_id;

        while ($nextId !== null && $guard-- > 0) {
            if (isset($visited[$nextId])) {
                break; // defensive: a cycle should be impossible
            }

            $current = static::query()->find($nextId);

            if ($current === null) {
                break;
            }

            $visited[$nextId] = true;
            $ancestors->push($current);

            if ($limit !== null && $ancestors->count() >= $limit) {
                break;
            }

            $nextId = $current->sponsor_id;
        }

        return $ancestors;
    }

    /**
     * IDs of every member beneath this one, at any depth.
     *
     * Phase 2 needs this only to protect the tree during edits and deletes.
     * Phase 3 replaces it with a lazy-loading tree service, and Phase 7 with a
     * set-based team rollup — neither should call this on large networks.
     *
     * @return array<int, int>
     */
    public function descendantIds(): array
    {
        $collected = [];
        $frontier = [$this->id];
        $guard = (int) config('members.sponsor.max_depth_guard', 100);

        while ($frontier !== [] && $guard-- > 0) {
            $frontier = static::query()
                ->whereIn('sponsor_id', $frontier)
                ->whereNotIn('id', $collected)
                ->pluck('id')
                ->all();

            $collected = array_merge($collected, $frontier);
        }

        return $collected;
    }
}
