<?php

namespace App\Enums;

/**
 * A member's gender, and a nominee's.
 *
 * `Other` is present because the field is printed on documents and stored
 * against a real person; a two-value list would force operators to record
 * something untrue. It is optional everywhere, so "not recorded" remains a
 * distinct and honest state from "other".
 */
enum Gender: string
{
    case Male = 'male';
    case Female = 'female';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Male => 'Male',
            self::Female => 'Female',
            self::Other => 'Other',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Male => 'bi-gender-male',
            self::Female => 'bi-gender-female',
            self::Other => 'bi-gender-ambiguous',
        };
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
