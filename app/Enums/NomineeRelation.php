<?php

namespace App\Enums;

/**
 * The nominee's relationship to the member.
 *
 * A fixed list rather than free text because this is the field a claim is
 * settled against; "wife", "Wife", "spouse" and "w/f" are the same person and
 * must not be four different values in the ledger.
 *
 * `Other` exists so the list never forces a wrong answer — a nominated friend
 * or a trust is real, and rare enough not to earn its own case.
 */
enum NomineeRelation: string
{
    /*
     * CLIENT REQUEST (2026-09-02): Husband and Wife added.
     *
     * `Spouse` is deliberately KEPT rather than replaced. Members are already
     * nominated under it, and dropping the case would break the cast on every
     * one of those rows — a stored value has to stay readable for as long as
     * it is stored. It also remains the right answer where the office has not
     * been told which of the two applies.
     *
     * Husband and Wife lead the list because they are what an operator is
     * actually told at the counter; Spouse follows as the vaguer fallback.
     */
    case Husband = 'husband';
    case Wife = 'wife';
    case Spouse = 'spouse';
    case Son = 'son';
    case Daughter = 'daughter';
    case Father = 'father';
    case Mother = 'mother';
    case Brother = 'brother';
    case Sister = 'sister';
    case Other = 'other';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $case) => [$case->value => $case->label()])
            ->all();
    }
}
