<?php

namespace App\Support\Catalog;

/**
 * Builds a human display name that distinguishes printings of the same card —
 * "Charizard (1st Edition)", "Charizard (Shadowless)", "Pikachu (Reverse Holo)",
 * "Charizard (Black Dot Error)", "Mickey Mouse (Gold Refractor)". The bare card name alone can't tell three
 * printings apart now that editions/variants are modeled.
 */
final class CardDisplayName
{
    /** Tags that are acronyms rather than words — RGB is never "Rgb". */
    private const ACRONYMS = ['rgb'];

    /**
     * @param  array<string, mixed>  $attributes
     */
    public static function for(string $name, array $attributes): string
    {
        $bits = [];

        $edition = $attributes['edition'] ?? null;
        $finish = $attributes['finish'] ?? null;

        if ($edition === 'first_edition') {
            $bits[] = '1st Edition';
        } elseif ($edition === 'shadowless') {
            $bits[] = 'Shadowless';
        } elseif ($edition === 'unlimited' && empty($finish)) {
            // Only worth saying "Unlimited" to disambiguate the base from its
            // 1st Edition / Shadowless siblings — not on top of an error tag.
            $bits[] = 'Unlimited';
        }

        if (($attributes['variant'] ?? null) === 'reverse_holo') {
            $bits[] = 'Reverse Holo';
        }

        if (! empty($finish)) {
            $bits[] = self::finishLabel((string) $finish);
        }

        // Retailer / prerelease stamp promo (GameStop, EB Games, …).
        if (! empty($attributes['stamp'])) {
            $bits[] = (new StampMatcher)->label((string) $attributes['stamp']);
        }

        // A Topps parallel already is a person's word for the printing ("Gold
        // Refractor"), so it is used as written.
        if (! empty($attributes['parallel'])) {
            $bits[] = (string) $attributes['parallel'];
        }

        return $bits === [] ? $name : $name.' ('.implode(', ', $bits).')';
    }

    /**
     * A finish tag as a person reads it: "alternate_art" → "Alternate Art".
     *
     * Public because the eBay search term is built from the same tag and used to
     * title-case it separately. Two copies of one transformation is how a card
     * page ends up advertising a printing under a name no search looks for.
     */
    public static function finishLabel(string $finish): string
    {
        // Year ranges: 1999_2000 → 1999-2000.
        if (preg_match('/^(\d{4})_(\d{4})$/', $finish, $m)) {
            return "{$m[1]}-{$m[2]}";
        }

        return implode(' ', array_map(
            fn (string $word): string => in_array($word, self::ACRONYMS, true)
                ? mb_strtoupper($word)
                : ucfirst($word),
            explode(' ', str_replace('_', ' ', $finish)),
        ));
    }
}
