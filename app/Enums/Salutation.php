<?php

namespace App\Enums;

/**
 * The honorific printed before a member's name.
 *
 * An enum rather than free text: this appears on the welcome letter and the ID
 * card immediately before the name, and "MR"/"Mr"/"Mr." typed by three
 * different operators would print three different ways on documents that are
 * supposed to look identical.
 *
 * Optional on a member — an operator who does not know, or a record entered
 * before this field existed, leaves it blank and the name prints on its own.
 */
enum Salutation: string
{
    case Mr = 'Mr.';
    case Mrs = 'Mrs.';
    case Ms = 'Ms.';
    case Dr = 'Dr.';

    public function label(): string
    {
        return $this->value;
    }

    /**
     * The gender this honorific implies, or null where it implies nothing.
     *
     * Used only to PRE-FILL the gender field on the form. It is never applied
     * server-side: "Dr." says nothing about gender, and an operator must always
     * be able to overrule the guess.
     */
    public function impliedGender(): ?Gender
    {
        return match ($this) {
            self::Mr => Gender::Male,
            self::Mrs, self::Ms => Gender::Female,
            self::Dr => null,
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
