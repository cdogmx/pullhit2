<?php

use App\Actions\Catalog\CreateCatalogItem;
use App\Actions\Catalog\ImportToppsSet;
use App\Actions\Catalog\ShowCatalogItem;
use App\Enums\ItemType;
use App\Models\CatalogItem;
use App\Models\ProductLine;
use App\Models\Set;
use App\Models\Vertical;

/**
 * Building a collectibles set from its published checklist and odds.
 *
 * Topps ships both as PDFs per release, and between them they describe the whole
 * product. The import creates a row per PRINTING rather than per card, because a
 * Gold Refractor and its base card are different cards at different prices —
 * 2026 Disney Chrome is 534 subjects and 8,069 printings.
 */
function toppsFixture(array $overrides = []): array
{
    return array_merge([
        'brand' => 'Topps',
        'set' => ['name' => 'Disney Chrome 2026', 'slug' => 'topps-disney-chrome-2026', 'language' => 'en'],
        'subsets' => [
            [
                'key' => 'base',
                'name' => 'Base',
                'parallels' => [
                    ['name' => 'Refractor', 'odds' => ['hobby' => '1:2']],
                    ['name' => 'Gold Refractor', 'odds' => ['hobby' => '1:163'], 'print_run' => 50],
                ],
                'cards' => [
                    ['number' => '50', 'name' => 'Mickey Mouse', 'franchise' => 'Mickey & Friends'],
                    ['number' => '150', 'name' => 'Stitch', 'franchise' => 'Lilo & Stitch'],
                ],
            ],
            [
                'key' => 'iconic-moments',
                'name' => 'Iconic Moments',
                'parallels' => [['name' => 'Red Refractor']],
                'cards' => [
                    ['number' => 'IM-5', 'name' => 'A Whole New World', 'franchise' => 'Aladdin'],
                ],
            ],
        ],
    ], $overrides);
}

test('it creates a row for the base card and one for every parallel', function () {
    $result = app(ImportToppsSet::class)(toppsFixture());

    // 2 base cards x (base + 2 parallels) + 1 insert x (base + 1 parallel).
    expect($result['cards'])->toBe(3)
        ->and($result['printings'])->toBe(8)
        ->and(CatalogItem::count())->toBe(8);

    $mickey = CatalogItem::where('name', 'Mickey Mouse')->get();

    expect($mickey)->toHaveCount(3)
        ->and($mickey->pluck('attributes.parallel')->filter()->sort()->values()->all())
        ->toBe(['Gold Refractor', 'Refractor']);
});

test('the base printing carries no parallel at all', function () {
    app(ImportToppsSet::class)(toppsFixture());

    $base = CatalogItem::where('name', 'Mickey Mouse')
        ->get()
        ->first(fn ($c) => ! isset($c->attributes['parallel']));

    // Absent rather than "Base": a placeholder hashes differently from an
    // absent facet, and the official importer would never match it.
    expect($base)->not->toBeNull()
        ->and($base->number)->toBe('50')
        ->and($base->attributes)->not->toHaveKey('parallel');
});

test('printings of one card group under a single base card', function () {
    app(ImportToppsSet::class)(toppsFixture());

    $keys = CatalogItem::where('name', 'Mickey Mouse')->pluck('base_key')->unique();

    // parallel is variant-defining, so the printings share a base_key and the
    // catalog can collapse them under one card.
    expect($keys)->toHaveCount(1);
});

test('an insert records which insert it is, and the base set does not', function () {
    app(ImportToppsSet::class)(toppsFixture());

    $insert = CatalogItem::where('number', 'IM-5')->first();
    $base = CatalogItem::where('number', '50')->first();

    expect($insert->attributes['rarity'])->toBe('Iconic Moments')
        // "Base" on every base card would be noise.
        ->and($base->attributes)->not->toHaveKey('rarity');
});

test('an autograph subset is flagged, so it never collides with the unsigned card', function () {
    $data = toppsFixture();
    $data['subsets'][] = [
        'key' => 'authentic-autographs',
        'name' => 'Authentic Autographs',
        'autograph' => true,
        'parallels' => [],
        'cards' => [['number' => 'AA-TH', 'name' => 'Tom Hanks', 'franchise' => 'Toy Story']],
    ];

    app(ImportToppsSet::class)($data);

    expect(CatalogItem::where('number', 'AA-TH')->first()->attributes['autograph'])->toBeTrue();
});

test('--base-only skips the parallels', function () {
    $result = app(ImportToppsSet::class)(toppsFixture(), withParallels: false);

    expect($result['printings'])->toBe(3)
        ->and(CatalogItem::count())->toBe(3);
});

test('re-running changes nothing', function () {
    // CreateCatalogItem upserts on identity_hash, so a correction can be
    // re-imported without doubling the set — the mistake that put 2,590
    // duplicate rows in Lorcana.
    app(ImportToppsSet::class)(toppsFixture());
    $first = CatalogItem::count();

    app(ImportToppsSet::class)(toppsFixture());

    expect(CatalogItem::count())->toBe($first);
});

test('it files the set under collectibles, not under the game vertical', function () {
    app(ImportToppsSet::class)(toppsFixture());

    $set = Set::where('slug', 'topps-disney-chrome-2026')->first();
    $line = ProductLine::find($set->product_line_id);

    expect($line->name)->toBe('Topps')
        ->and($line->vertical_id)->toBe(Vertical::where('slug', 'collectibles')->first()->id);
});

test('a serial-numbered parallel records its print run, and an unnumbered one does not', function () {
    app(ImportToppsSet::class)(toppsFixture());

    $printings = CatalogItem::where('name', 'Mickey Mouse')->get();

    $gold = $printings->firstWhere('attributes.parallel', 'Gold Refractor');
    $plain = $printings->firstWhere('attributes.parallel', 'Refractor');

    // "/50" is stated on the card, so it is worth storing. An unnumbered
    // parallel carries no key at all — a 0 would read as a one-of-none.
    expect($gold->attributes['print_run'])->toBe(50)
        ->and($plain->attributes)->not->toHaveKey('print_run');
});

test('the print run does not change the identity of a printing', function () {
    app(ImportToppsSet::class)(toppsFixture());
    $before = CatalogItem::where('name', 'Mickey Mouse')
        ->get()
        ->pluck('identity_hash', 'id');

    // Learning a parallel's print run later is a correction, not a new card, so
    // re-importing with it must update the row rather than land beside it.
    $data = toppsFixture();
    $data['subsets'][0]['parallels'][0]['print_run'] = 1299;
    app(ImportToppsSet::class)($data);

    $after = CatalogItem::where('name', 'Mickey Mouse')->get();

    expect($after)->toHaveCount($before->count())
        ->and($after->pluck('identity_hash', 'id')->all())->toBe($before->all())
        ->and($after->firstWhere('attributes.parallel', 'Refractor')->attributes['print_run'])->toBe(1299);
});

test('an insert with no plain version gets no base row', function () {
    // The least of a Goofy Movie autograph is the Gold Refractor. A base row
    // would be a card nobody can own.
    $data = toppsFixture();
    $data['subsets'] = [[
        'key' => 'a-goofy-movie-autographs',
        'name' => 'A Goofy Movie Autograph Variation',
        'autograph' => true,
        'no_base' => true,
        'parallels' => [['name' => 'Gold Refractor', 'print_run' => 50], ['name' => 'Red Refractor', 'print_run' => 5]],
        'cards' => [['number' => 'AGMA-BF', 'name' => 'Bill Farmer', 'franchise' => 'A Goofy Movie']],
    ]];

    app(ImportToppsSet::class)($data);

    expect(CatalogItem::pluck('attributes')->pluck('parallel')->sort()->values()->all())
        ->toBe(['Gold Refractor', 'Red Refractor']);
});

test('--base-only still creates a card that has no plain version', function () {
    $data = toppsFixture();
    $data['subsets'][1]['no_base'] = true;

    app(ImportToppsSet::class)($data, withParallels: false);

    expect(CatalogItem::where('number', 'IM-5')->sole()->attributes['parallel'])->toBe('Red Refractor');
});

test('a numbered plain version records its print run', function () {
    // A 2025 Scorched is /20 before any parallel of it.
    $data = toppsFixture();
    $data['subsets'][1]['print_run'] = 20;

    app(ImportToppsSet::class)($data);

    $rows = CatalogItem::where('number', 'IM-5')->get();

    expect($rows->first(fn ($c) => ! isset($c->attributes['parallel']))->attributes['print_run'])->toBe(20)
        ->and($rows->firstWhere('attributes.parallel', 'Red Refractor')->attributes)->not->toHaveKey('print_run');
});

test('the preview tells new rows from ones already there, and writes nothing', function () {
    app(ImportToppsSet::class)(toppsFixture());

    $data = toppsFixture();
    $data['subsets'][1]['parallels'][] = ['name' => 'Superfractor', 'print_run' => 1];
    $before = CatalogItem::count();

    $preview = app(ImportToppsSet::class)->preview($data);

    expect($preview['subsets'])->toBe([
        ['name' => 'Base', 'cards' => 2, 'new' => 0, 'existing' => 6],
        ['name' => 'Iconic Moments', 'cards' => 1, 'new' => 1, 'existing' => 2],
    ])
        ->and($preview['duplicates'])->toBe([])
        ->and(CatalogItem::count())->toBe($before);
});

test('the preview names a card that would overwrite another', function () {
    // An image variation reuses the base card's number and character. Filed
    // under the same name, the second would silently replace the first.
    $data = toppsFixture();
    $data['subsets'][1]['cards'][] = ['number' => '50', 'name' => 'Mickey Mouse'];

    expect(app(ImportToppsSet::class)->preview($data)['duplicates'])->toBe(['50 Mickey Mouse (Base and Iconic Moments)']);
});

/*
 * The data files themselves, as built from Topps' PDFs by scripts/topps.
 */
dataset('topps sets', [
    'Chrome Disney 2026' => ['disney-chrome-2026.json', 582, 200],
    'Chrome Disney Sapphire 2026' => ['disney-chrome-sapphire-2026.json', 200, 200],
    'Disney Neon 2026' => ['disney-neon-2026.json', 653, 200],
    'Chrome Disney 2025' => ['disney-chrome-2025.json', 487, 200],
    'Chrome Disney Sapphire 2025' => ['disney-chrome-sapphire-2025.json', 306, 200],
]);

test('a set file imports every card once and with plausible print runs', function (string $file, int $cards, int $base) {
    $data = json_decode(file_get_contents(database_path("data/topps/{$file}")), true, flags: JSON_THROW_ON_ERROR);
    $preview = app(ImportToppsSet::class)->preview($data);
    $subsets = collect($data['subsets']);

    expect($preview['duplicates'])->toBe([])
        ->and($subsets->sum(fn ($s) => count($s['cards'])))->toBe($cards)
        ->and(count($subsets->firstWhere('key', 'base')['cards']))->toBe($base)
        ->and($subsets->pluck('key')->duplicates()->all())->toBe([])
        ->and($subsets->pluck('name')->duplicates()->all())->toBe([]);

    foreach ($subsets as $subset) {
        $runs = collect($subset['parallels'])->pluck('print_run', 'name');

        foreach ($runs as $name => $run) {
            // One of one, whatever the set calls it.
            if (preg_match('/superfractor|foilfractor|padparadscha/i', $name)) {
                expect($run)->toBe(1, "{$subset['name']} {$name}");
            }

            expect($run === null || ($run >= 1 && $run <= 399))->toBeTrue("{$subset['name']} {$name} /{$run}");
        }

        foreach ($subset['cards'] as $card) {
            // A name with a stray column in it, or a trademark sign.
            expect($card['name'])->toMatch('/^[^®™\x{0}]{2,110}$/u')->not->toMatch('/[a-z][A-Z][a-z]+ [A-Z].*[a-z]{2}[A-Z]/');
        }
    }
})->with('topps sets');

test('the batch import gives a row the identity CreateCatalogItem would', function () {
    app(ImportToppsSet::class)(toppsFixture());
    $gold = CatalogItem::where('name', 'Mickey Mouse')->get()->firstWhere('attributes.parallel', 'Gold Refractor');

    $again = app(CreateCatalogItem::class)(
        vertical: $gold->vertical, productLine: $gold->productLine, set: $gold->set, itemType: ItemType::Single,
        name: $gold->name, number: $gold->number, attributes: $gold->getAttribute('attributes'),
    );

    // Otherwise a scan or a hand-made card would land beside the imported one.
    expect($again->id)->toBe($gold->id)
        ->and($again->base_key)->toBe($gold->base_key);
});

test('every printing has an address that says which it is', function () {
    app(ImportToppsSet::class)(toppsFixture());

    expect(CatalogItem::where('name', 'Mickey Mouse')->orderBy('id')->pluck('slug')->all())
        ->toBe(['mickey-mouse-50', 'mickey-mouse-refractor-50', 'mickey-mouse-gold-refractor-50']);
});

test('re-importing leaves a card its address, image and history', function () {
    app(ImportToppsSet::class)(toppsFixture());
    $card = CatalogItem::where('number', 'IM-5')->first();
    CatalogItem::whereKey($card->id)->update(['slug' => 'an-older-address', 'primary_image_path' => 'cards/im-5.webp', 'popularity' => 7]);

    $data = toppsFixture();
    $data['subsets'][1]['cards'][0]['franchise'] = 'Aladdin (1992)';
    app(ImportToppsSet::class)($data);

    $after = $card->fresh();
    expect($after->slug)->toBe('an-older-address')
        ->and($after->primary_image_path)->toBe('cards/im-5.webp')
        ->and($after->popularity)->toBe(7)
        ->and($after->attributes['franchise'])->toBe('Aladdin (1992)')
        ->and($after->created_at->toDateTimeString())->toBe($card->created_at->toDateTimeString());
});

test('the card page lists parallels commonest first', function () {
    $data = toppsFixture();
    $data['subsets'][0]['parallels'] = [
        ['name' => 'Superfractor', 'print_run' => 1],
        ['name' => 'Gold Refractor', 'print_run' => 50],
        ['name' => 'Refractor'],
        ['name' => 'Magenta Refractor', 'print_run' => 399],
    ];
    app(ImportToppsSet::class)($data);

    $shown = app(ShowCatalogItem::class)(CatalogItem::where('name', 'Mickey Mouse')->first());

    expect($shown->variants->map(fn ($c) => $c->attributes['parallel'] ?? 'Base')->all())
        ->toBe(['Base', 'Refractor', 'Magenta Refractor', 'Gold Refractor', 'Superfractor']);
});
