<?php

namespace App\Enums;

/**
 * How a member is identified against a relative — the "S/o", "W/o" line that
 * Indian registry paperwork, address proofs and sale deeds all carry.
 *
 * Stored as a pair with `relative_name`: the type alone means nothing, and a
 * name alone cannot be printed. Both are optional, and the screens treat a
 * half-filled pair as incomplete rather than guessing the missing half.
 */
enum RelationType: string
{
    case Son = 's/o';
    case Daughter = 'd/o';
    case Wife = 'w/o';
    case Husband = 'h/o';
    case Father = 'f/o';
    case Mother = 'm/o';
    case Care = 'c/o';

    /** The short form printed on documents, e.g. "S/o". */
    public function short(): string
    {
        return strtoupper($this->value);
    }

    /** The long form shown on screen, e.g. "Son of". */
    public function label(): string
    {
        return match ($this) {
            self::Son => 'Son of',
            self::Daughter => 'Daughter of',
            self::Wife => 'Wife of',
            self::Husband => 'Husband of',
            self::Father => 'Father of',
            self::Mother => 'Mother of',
            self::Care => 'Care of',
        };
    }

    /**
     * Every case, including the ones the form no longer offers.
     *
     * Validation and any screen DISPLAYING a stored value uses this, so a
     * record holding a withdrawn relationship still reads back correctly.
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $case) => [$case->value => $case->label().' ('.$case->short().')'])
            ->all();
    }

    /**
     * The relationships the registration form offers.
     *
     * CLIENT REQUEST (2026-09-02): "Father of" and "Mother of" are not shown.
     * The field records how the MEMBER is identified on their paperwork —
     * "S/o Ram Kumar" — so the ones that read the other way round were only
     * ever going to be picked by mistake.
     *
     * They remain CASES rather than being deleted. No member currently holds
     * one, but a value that ever reaches the column has to stay castable, and
     * deleting a case is how a restored backup or an import turns into a
     * fatal error on somebody's profile. The form appends a member's own value
     * when it is not on this list, exactly as it does for a designation an
     * admin has since removed.
     *
     * @return array<string, string>
     */
    public static function selectable(): array
    {
        $hidden = [self::Father, self::Mother];

        return collect(self::cases())
            ->reject(fn (self $case) => in_array($case, $hidden, true))
            ->mapWithKeys(fn (self $case) => [$case->value => $case->label().' ('.$case->short().')'])
            ->all();
    }
}
