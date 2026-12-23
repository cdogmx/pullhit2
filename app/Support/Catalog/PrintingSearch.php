<?php

namespace App\Support\Catalog;

use App\Models\CatalogItem;
use App\Models\Vertical;
use Illuminate\Database\Eloquent\Builder;

/**
 * Lets a search word match what sets one Topps printing apart: its parallel
 * ("aqua", "x-fractor"), its insert ("epic mickey") or its print run ("/199").
 *
 * None of that is in the card's name, so "mickey mouse aqua" found nothing
 * though the page lists the card as "Mickey Mouse (Aqua Refractor)". Shared by
 * browse, the type-ahead and the marketplace picker, which each match a query
 * word by word.
 */
class PrintingSearch
{
    /**
     * Names inside a parallel's name that are not the card's. Every character
     * comes in "Mickey Mouse Red and Black", so matching on these would answer
     * "mickey mouse" with a thousand cards of everyone else. Its colours still
     * find it.
     */
    private const DESIGNS = ['mickeymouse', 'toystory3'];

    /**
     * Add the printing as another place this word may match. Call it inside the
     * word's own where-group.
     *
     * @param  Builder<CatalogItem>  $word
     */
    public static function orMatches(Builder $word, string $token): void
    {
        $token = mb_strtolower($token);
        // "x-fractor", "xfractor" and "X-Fractor" are one word to a reader.
        $bare = str_replace([' ', '-'], '', $token);

        if ($bare === '') {
            return;
        }

        $word->orWhere(function (Builder $w) use ($token, $bare): void {
            $parallel = "REPLACE(REPLACE(LOWER({$w->getGrammar()->wrap('attributes->parallel')}), ' ', ''), '-', '')";

            foreach (self::DESIGNS as $design) {
                $parallel = "REPLACE({$parallel}, '{$design}', '')";
            }

            // Collectibles only, and first: the parallel is not an indexed
            // column, so this keeps it to the few rows that can have one.
            $w->whereIn('vertical_id', Vertical::query()->select('id')->where('slug', 'collectibles'))
                ->where(function (Builder $p) use ($token, $bare, $parallel): void {
                    $p->whereRaw("{$parallel} LIKE ?", ["%{$bare}%"])
                        ->orWhere('rarity', 'like', "%{$token}%");

                    // "/199" is how a run is written; a bare 199 is a card number.
                    if (preg_match('~^/(\d{1,5})$~', $token, $m)) {
                        $p->orWhere('attributes->print_run', (int) $m[1]);
                    }
                });
        });
    }
}
