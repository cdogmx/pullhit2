<?php

namespace App\Actions\Catalog;

use App\Enums\ItemType;
use App\Models\CatalogItem;
use App\Models\ProductLine;
use App\Models\Set;
use App\Models\Vertical;
use App\Support\Catalog\ItemIdentity;
use App\Support\Verticals\VerticalRegistry;
use Illuminate\Support\Str;

/**
 * Build a Topps-style collectibles set from its published checklist and odds.
 *
 * Topps releases every product as two documents: a checklist (card number,
 * subject, property) and an odds sheet (the parallels, and how often each falls
 * per box type). Between them they describe the whole set, so this takes both as
 * one structured file and creates a row per PRINTING — the base card plus every
 * parallel of it.
 *
 * That is deliberately a lot of rows. 2026 Disney Chrome is 200 base subjects
 * against 29 base parallels alone, so the set runs to thousands. The alternative
 * — create base cards and let parallels appear as people scan them — leaves a
 * collector unable to log the Gold Refractor they are holding, which is the
 * thing this catalog is for.
 *
 * The insert name is stored as `rarity`. It is the closest the schema has to a
 * subset, and it is how these are actually spoken about: a card is "an Iconic
 * Moments" the way a Pokémon card is "a Holo Rare".
 */
class ImportToppsSet
{
    public function __construct(
        protected VerticalRegistry $registry,
        protected ItemIdentity $identity,
    ) {}

    /**
     * @param  array<string, mixed>  $data  the checklist + odds, already parsed
     * @return array{set: string, cards: int, printings: int}
     */
    public function __invoke(array $data, bool $withParallels = true): array
    {
        $vertical = Vertical::firstOrCreate(
            ['slug' => 'collectibles'],
            ['name' => 'Collectibles'],
        );

        $line = ProductLine::firstOrCreate(
            ['vertical_id' => $vertical->id, 'slug' => Str::slug($data['brand'])],
            ['name' => $data['brand']],
        );

        $set = Set::firstOrCreate(
            ['product_line_id' => $line->id, 'slug' => $data['set']['slug']],
            [
                'name' => $data['set']['name'],
                'language' => $data['set']['language'] ?? 'en',
                'released_at' => $data['set']['released_at'] ?? null,
            ],
        );

        $rows = $this->rows($data, $withParallels);

        $this->write($vertical, $line, $set, $rows);

        return [
            'set' => $set->name,
            'cards' => array_sum(array_map(fn ($s) => count($s['cards'] ?? []), $data['subsets'] ?? [])),
            'printings' => count($rows),
        ];
    }

    /**
     * Save the rows a few hundred at a time.
     *
     * Row by row through CreateCatalogItem this was three or more round trips a
     * printing, and a set is thousands of printings: hours against the live
     * database. The identities are the same ones it computes, so either way of
     * writing finds the other's rows.
     *
     * An existing row has only its facets refreshed. Its address, image, prices
     * and everything people have attached to it stay as they are.
     *
     * @param  list<array<string, mixed>>  $rows
     */
    protected function write(Vertical $vertical, ProductLine $line, Set $set, array $rows): void
    {
        $taken = CatalogItem::where('set_id', $set->id)->whereNotNull('slug')->pluck('slug')->flip()->all();
        $now = now();

        foreach (array_chunk($rows, 500) as $chunk) {
            $existing = CatalogItem::whereIn('identity_hash', array_column($chunk, 'identity_hash'))
                ->get(['id', 'identity_hash', 'attributes'])
                ->keyBy('identity_hash');
            $save = [];

            foreach ($chunk as $row) {
                $held = $existing->get($row['identity_hash']);

                // Loose, because JSON columns do not keep their keys in order.
                if ($held && $held->getAttribute('attributes') == $row['attributes']) {
                    continue;
                }

                $slug = null;

                if (! $held) {
                    $slug = self::freeSlug($row, $taken);
                    $taken[$slug] = true;
                }

                $save[] = [
                    'vertical_id' => $vertical->id,
                    'product_line_id' => $line->id,
                    'set_id' => $set->id,
                    'item_type' => ItemType::Single->value,
                    'name' => $row['name'],
                    'number' => $row['number'],
                    'slug' => $slug,
                    'attributes' => json_encode($row['attributes'], JSON_THROW_ON_ERROR),
                    'identity_hash' => $row['identity_hash'],
                    'base_key' => $row['base_key'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            if ($save !== []) {
                CatalogItem::query()->toBase()->upsert($save, ['identity_hash'], ['attributes', 'updated_at']);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, true|int>  $taken  slugs already used in this set
     */
    private static function freeSlug(array $row, array $taken): string
    {
        $base = (new CatalogItem)->forceFill([
            'name' => $row['name'], 'number' => $row['number'], 'attributes' => $row['attributes'],
        ])->slugBase();

        for ($slug = $base, $n = 2; isset($taken[$slug]); $n++) {
            $slug = "{$base}-{$n}";
        }

        return $slug;
    }

    /**
     * Every printing in the file, with the identity CreateCatalogItem would give it.
     *
     * @param  array<string, mixed>  $data
     * @return list<array{subset: string, name: string, number: string, attributes: array<string, mixed>, identity_hash: string, base_key: string}>
     */
    protected function rows(array $data, bool $withParallels): array
    {
        $rows = [];

        foreach ($data['subsets'] ?? [] as $subset) {
            foreach ($subset['cards'] ?? [] as $card) {
                foreach (self::treatments($subset, $withParallels) as $parallel) {
                    $attributes = $this->registry->validate('collectibles', ItemType::Single->value, $this->attributes(
                        $data['brand'], $data['set']['language'] ?? 'en', $subset, $card, $parallel,
                    ));

                    $rows[] = [
                        'subset' => $subset['name'],
                        'name' => $card['name'],
                        'number' => (string) $card['number'],
                        'attributes' => $attributes,
                        ...$this->identity->for(
                            verticalSlug: 'collectibles',
                            productLineSlug: Str::slug($data['brand']),
                            setKey: $data['set']['slug'],
                            itemType: ItemType::Single->value,
                            name: $card['name'],
                            number: (string) $card['number'],
                            attributes: $attributes,
                        ),
                    ];
                }
            }
        }

        return $rows;
    }

    /**
     * What the import would do, insert by insert, without writing anything.
     *
     * Identities are worked out the way CreateCatalogItem does, so "exists" means
     * that row would be updated in place. A set that is already live should come
     * back with only its additions as new; anything else is a changed name or
     * number about to create a second copy of a card.
     *
     * @param  array<string, mixed>  $data
     * @return array{subsets: list<array{name: string, cards: int, new: int, existing: int}>, duplicates: list<string>}
     */
    public function preview(array $data, bool $withParallels = true): array
    {
        $rows = $this->rows($data, $withParallels);
        $seen = [];
        $duplicates = [];

        foreach ($rows as $row) {
            if (isset($seen[$row['identity_hash']])) {
                $duplicates[] = trim("{$row['number']} {$row['name']} ".($row['attributes']['parallel'] ?? ''))
                    ." ({$seen[$row['identity_hash']]} and {$row['subset']})";
            }

            $seen[$row['identity_hash']] = $row['subset'];
        }

        $held = [];

        foreach (array_chunk(array_keys($seen), 1000) as $chunk) {
            $held += CatalogItem::whereIn('identity_hash', $chunk)->pluck('id', 'identity_hash')->all();
        }

        $subsets = array_map(function (array $subset) use ($seen, $held) {
            $hashes = array_keys($seen, $subset['name'], true);
            $existing = count(array_intersect_key(array_flip($hashes), $held));

            return [
                'name' => $subset['name'],
                'cards' => count($subset['cards'] ?? []),
                'new' => count($hashes) - $existing,
                'existing' => $existing,
            ];
        }, $data['subsets'] ?? []);

        return ['subsets' => $subsets, 'duplicates' => $duplicates];
    }

    /**
     * The printings each card of this insert comes in; null is the plain one.
     *
     * Null rather than "Base" so the base card carries no parallel at all — an
     * absent facet and one set to a placeholder hash differently, and the
     * placeholder would strand it.
     *
     * Some inserts have no plain version: the least of a Goofy Movie autograph is
     * the Gold Refractor. Those get no base row, since it would be a card nobody
     * can own, and base-only creates the first (commonest) parallel instead so
     * the card is still there to find.
     *
     * @param  array<string, mixed>  $subset
     * @return list<array<string, mixed>|null>
     */
    public static function treatments(array $subset, bool $withParallels = true): array
    {
        $parallels = array_values($subset['parallels'] ?? []);

        if (! empty($subset['no_base']) && $parallels !== []) {
            return $withParallels ? $parallels : [$parallels[0]];
        }

        return $withParallels ? [null, ...$parallels] : [null];
    }

    /**
     * The facets of one row: this card in this printing.
     *
     * @param  array<string, mixed>  $subset
     * @param  array<string, mixed>  $card
     * @param  array<string, mixed>|null  $parallel  null for the base printing
     * @return array<string, mixed>
     */
    protected function attributes(string $brand, ?string $language, array $subset, array $card, ?array $parallel): array
    {
        // An insert's plain version can be numbered too: a 2025 Scorched is /20
        // before any parallel of it.
        $run = $parallel === null ? ($subset['print_run'] ?? null) : ($parallel['print_run'] ?? null);

        return array_filter([
            'language' => $language ?: 'en',
            'parallel' => $parallel['name'] ?? null,
            // Serial-numbered parallels print a stated run ("/199" on the card).
            // Unnumbered ones carry none at all rather than a 0, which would read
            // as a one-of-none.
            'print_run' => $run === null ? null : (int) $run,
            'manufacturer' => $brand,
            'franchise' => $card['franchise'] ?? null,
            // The insert this card belongs to. Absent on the base set, where
            // "Base" would be noise on every row.
            'rarity' => ($subset['key'] ?? 'base') === 'base' ? null : ($subset['name'] ?? null),
            // Identity-defining, so an autograph is its own card rather than a
            // printing of the unsigned one.
            'autograph' => ! empty($subset['autograph']) ?: null,
            'memorabilia' => ! empty($subset['memorabilia']) ?: null,
        ], fn ($v) => $v !== null && $v !== '');
    }
}
