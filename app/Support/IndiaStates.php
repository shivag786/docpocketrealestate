<?php

namespace App\Support;

/**
 * The Indian states and union territories offered on the member form.
 *
 * A thin reader over config/india.php, so that validation and the <select> can
 * never disagree about what the permitted list is. Two shapes are needed and
 * both come from the same array: `grouped()` for rendering an optgroup, and
 * `all()` for the flat list a Rule::in() check needs.
 */
final class IndiaStates
{
    /**
     * States and union territories, keyed by group heading.
     *
     * @return array<string, list<string>>
     */
    public static function grouped(): array
    {
        /** @var array<string, list<string>> $groups */
        $groups = (array) config('india.states', []);

        return $groups;
    }

    /**
     * Every permitted value, flat.
     *
     * @return list<string>
     */
    public static function all(): array
    {
        return array_values(array_merge(...array_values(self::grouped()) ?: [[]]));
    }

    /**
     * Whether a stored value is still one we offer.
     *
     * Used by the form to decide whether to append a member's existing state as
     * an extra option. A record imported with "Orissa" must still display, and
     * an unrelated edit to their mobile number must not be blocked by a
     * dropdown that cannot represent what is already stored.
     */
    public static function isKnown(?string $state): bool
    {
        return filled($state) && in_array($state, self::all(), true);
    }
}
