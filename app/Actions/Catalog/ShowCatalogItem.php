<?php

namespace App\Actions\Catalog;

use App\Models\CatalogItem;

/**
 * Loads a catalog_item for its detail view: core relations plus every printing
 * of the same card (the base_key group, including itself) so the page can list
 * the card's variants. Read-only; shared by the web + API show controllers.
 */
class ShowCatalogItem
{
    public function __invoke(CatalogItem $item): CatalogItem
    {
        // All priced states for this item (raw + graded), with grading company.
        $item->load(['vertical', 'productLine', 'set', 'marketValues.gradingCompany']);

        // Sibling printings, each with its headline value + relations for its
        // canonical URL (so printing links use slugs, not /catalog/{id}).
        $item->setRelation(
            'variants',
            $item->variants()
                ->with(['defaultMarketValue', 'set', 'productLine'])
                ->orderBy('number')
                ->orderBy('id')
                ->get()
                // A collectible runs to thirty parallels. Commonest first: the
                // base card, the unnumbered ones, then down the print runs to
                // the one of one. Cards without parallels keep the order above.
                ->sortBy(fn (CatalogItem $c) => match (true) {
                    empty($c->getAttribute('attributes')['parallel']) => 0,
                    empty($c->getAttribute('attributes')['print_run']) => 1,
                    default => 2 + 1 / (int) $c->getAttribute('attributes')['print_run'],
                })
                ->values(),
        );

        return $item;
    }
}
