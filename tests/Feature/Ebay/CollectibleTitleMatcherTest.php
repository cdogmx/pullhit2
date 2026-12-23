<?php

use App\Actions\Catalog\ImportToppsSet;
use App\Models\CatalogItem;
use App\Models\ProductLine;
use App\Models\Set;
use App\Models\Vertical;
use App\Support\Ebay\CollectibleTitleMatcher;
use App\Support\Ebay\SoldCompClassifier;

/**
 * Titles that put real sales on the wrong Topps card, or dropped them.
 *
 * The parallels and runs are those of 2026 Topps Chrome Disney, including the
 * Waves with no recorded run, which is how the live set holds them.
 */
beforeEach(function () {
    $vertical = Vertical::factory()->create(['slug' => 'collectibles', 'name' => 'Collectibles']);
    $line = ProductLine::factory()->create(['vertical_id' => $vertical->id, 'slug' => 'topps', 'name' => 'Topps']);

    $this->makeSet = fn (string $name) => Set::factory()->create([
        'product_line_id' => $line->id, 'name' => $name, 'slug' => str($name)->slug()->toString(), 'language' => 'en',
    ]);

    $this->card = fn (Set $set, string $name, string $number, array $attributes = []) => CatalogItem::factory()->create([
        'vertical_id' => $vertical->id, 'product_line_id' => $line->id, 'set_id' => $set->id,
        'name' => $name, 'number' => $number, 'attributes' => ['language' => 'en', ...$attributes],
    ]);

    $this->set = ($this->makeSet)('Chrome Disney 2026');

    $this->parallels = [
        'Refractor' => null, 'Prism Refractor' => null, 'X-Fractor' => null, 'Raywave' => null,
        'Magenta Refractor' => 399, 'Pink Refractor' => 250, 'Yellow and Green Raywave' => 225,
        'Aqua Refractor' => 199, 'Purple and Light Green Shimmer Refractor' => 175, 'Blue Refractor' => 150,
        'Dark Blue and Light Blue Lava' => 125, '101 Dalmatians Black and White Shimmer' => 101,
        'Gold Refractor' => 50, 'Mickey Mouse Red and Black Refractor' => 28, 'Orange Refractor' => 25,
        'Black Refractor' => 10, 'Red Refractor' => 5, 'Superfractor' => 1,
        'Aqua Wave' => null, 'Blue Wave' => null, 'Gold Wave' => null, 'Pink Mini Diamond' => null,
    ];

    $this->print = function (string $name, string $number, array $attributes = []) {
        $base = ($this->card)($this->set, $name, $number, $attributes);
        foreach ($this->parallels as $parallel => $run) {
            ($this->card)($this->set, $name, $number, [
                ...$attributes, 'parallel' => $parallel, ...($run ? ['print_run' => $run] : []),
            ]);
        }

        return $base;
    };

    // Every printing of a card that accepts the title.
    $this->takers = function (CatalogItem $card, string $title): array {
        $classifier = new SoldCompClassifier;

        return CatalogItem::where('set_id', $card->set_id)->where('number', $card->number)->get()
            ->filter(fn ($i) => $classifier->titleRejectReason($i, $title) === null)
            ->map(fn ($i) => $i->getAttribute('attributes')['parallel'] ?? 'Base')
            ->values()->all();
    };
});

test('a title lands on the one printing it describes', function (string $says, array $expected) {
    $mickey = ($this->print)('Mickey Mouse', '50', ['franchise' => 'Mickey & Friends']);

    expect(($this->takers)($mickey, "2026 Topps Chrome Disney Mickey Mouse #50 {$says}"))->toBe($expected);
})->with([
    'plain' => ['', ['Base']],
    'called base' => ['Base Set Non-Sport Trading Card', ['Base']],
    'refractor' => ['Refractor', ['Refractor']],
    'colour and run' => ['Gold /50', ['Gold Refractor']],
    'copy number' => ['Gold 12/50 SSP', ['Gold Refractor']],
    'run against the word before it' => ['Orange Refractor/25', ['Orange Refractor']],
    'comma before the serial' => [', Aqua Refractor, 148/199', ['Aqua Refractor']],
    'wave with an unrecorded run' => ['Aqua Wave Refractor 148/199 BGS 9 MINT', ['Aqua Wave']],
    'half a two-colour name' => ['Purple Shimmer /175', ['Purple and Light Green Shimmer Refractor']],
    'two-colour raywave' => ['Yellow Green Raywave /225', ['Yellow and Green Raywave']],
    'raywave told by its run' => ['Raywave /225', ['Yellow and Green Raywave']],
    'plain raywave' => ['RayWave Refractor CGC 7', ['Raywave']],
    'lava' => ['Lava Refractor /125', ['Dark Blue and Light Blue Lava']],
    'dalmatian' => ['Dalmatian Shimmer 044/101', ['101 Dalmatians Black and White Shimmer']],
    'red and black' => ['Red Black Refractor /28', ['Mickey Mouse Red and Black Refractor']],
    'x-factor' => ['X-Factor Refractor', ['X-Fractor']],
    'x-fractor refractor' => ['X-Fractor Refractor SP Disney', ['X-Fractor']],
    'prizm' => ['Prizm Refractor', ['Prism Refractor']],
    'mini-diamond' => ['Pink Mini-Diamond /250', ['Pink Mini Diamond']],
    'one of one' => ['Superfractor 1/1', ['Superfractor']],
    'black label is a grade' => ['BGS 10 Black Label', ['Base']],
]);

test('a title that could be several printings goes to none of them', function (string $says) {
    $mickey = ($this->print)('Mickey Mouse', '50', ['franchise' => 'Mickey & Friends']);

    expect(($this->takers)($mickey, "2026 Topps Chrome Disney Mickey Mouse #50 {$says}"))->toBe([]);
})->with([
    'run shared by three printings' => ['099/150'],
    'colour alone' => ['Gold'],
    'pattern in two colourways' => ['Shimmer'],
    'a parallel nobody named' => ['Parallel/Variety Non-Sport Card'],
    'a colour this card is not printed in' => ['Teal Refractor /299'],
    'printing plate' => ['Printing Plate 1/1'],
    'the pair, sold together' => ['Refractor and Base Card'],
]);

test('another year or edition is another card', function () {
    $base = ($this->print)('Mickey Mouse', '50');
    $sapphire = ($this->card)(($this->makeSet)('Chrome Disney Sapphire 2026'), 'Mickey Mouse', '50');

    expect(($this->takers)($base, '2025 Topps Chrome Disney Mickey Mouse #50'))->toBe([])
        ->and(($this->takers)($base, '2026 Topps Chrome Disney Sapphire Mickey Mouse #50'))->toBe([])
        ->and(($this->takers)($base, '2026 Topps Chrome Disney Sapphire Mickey Mouse #50 Gold /50'))->toBe([])
        ->and(($this->takers)($sapphire, '2026 Topps Chrome Disney Sapphire Mickey Mouse #50'))->toBe(['Base'])
        ->and(($this->takers)($sapphire, '2026 Topps Chrome Disney Mickey Mouse #50'))->toBe([])
        // No year is silence, not disagreement.
        ->and(($this->takers)($base, 'Topps Chrome Disney Mickey Mouse #50'))->toBe(['Base']);
});

test('a season set takes either of its years', function () {
    $card = ($this->card)(($this->makeSet)('Chrome Basketball 2025-26'), 'Cooper Flagg', '201');

    expect(($this->takers)($card, '2025-26 Topps Chrome Basketball Cooper Flagg #201'))->toBe(['Base'])
        ->and(($this->takers)($card, '2025 Topps Chrome Cooper Flagg #201'))->toBe(['Base'])
        ->and(($this->takers)($card, '2024-25 Topps Chrome Cooper Flagg #201'))->toBe([]);
});

test('an insert of the same subject is not the base card', function () {
    $base = ($this->print)('Snow White', '1', ['franchise' => 'Snow White and the Seven Dwarfs']);
    $insert = ($this->card)($this->set, 'Snow White', 'I&P-1', ['rarity' => 'Disney Ink and Paint']);

    foreach (['2026 Topps Chrome Disney #I&P-1 Snow White A Disney Ink and Paint Card',
        '2026 Topps Chrome Disney Snow White Ink & Paint'] as $title) {
        expect(($this->takers)($base, $title))->toBe([])
            ->and(($this->takers)($insert, $title))->toBe(['Base']);
    }

    // Two hash marks, one of them a serial written as a card number.
    expect(($this->takers)($base, 'Topps 2026 Disney Topps Chrome Snow White #1 Magenta #250 /399'))->toBe(['Magenta Refractor'])
        ->and(($this->takers)($base, '2026 Topps Chrome Disney Snow White 1/200'))->toBe([]);

    // 200 becomes the set's size once card 200 exists, and "1/200" its card 1.
    ($this->card)($this->set, 'Hi-Tech Edition Buzz Lightyear', '200');
    expect(($this->takers)($base, '2026 Topps Chrome Disney Snow White 1/200'))->toBe(['Base']);
});

test('one signer has several autographs, told apart by code', function () {
    $princess = ($this->card)($this->set, "Paige O'Hara", 'PA-PO', ['autograph' => true, 'rarity' => 'Disney Princess Autographs']);
    ($this->card)($this->set, "Paige O'Hara", 'PA-PO', ['autograph' => true, 'rarity' => 'Disney Princess Autographs', 'parallel' => 'Gold Refractor']);
    ($this->card)($this->set, "Paige O'Hara", 'AA-POH', ['autograph' => true, 'rarity' => 'Authentic Autographs']);

    expect(($this->takers)($princess, '2026 Topps Chrome Disney Belle Paige O’Hara Auto PA-PO'))->toBe(['Base'])
        ->and(($this->takers)($princess, 'Topps Chrome Disney Belle Paige O’Hara Autograph #AA-POH'))->toBe([])
        // A code from a set we do not hold.
        ->and(($this->takers)($princess, "Topps 2026 Mint Disney Chrome Autograph Belle Paige O'Hara CA-PO Comic Con"))->toBe([])
        ->and(($this->takers)($princess, '2026 Topps Chrome Disney Belle Disney Princess Auto Paige O’Hara Purple #/75'))->toBe([]);
});

test('a signed card is not the unsigned one', function () {
    $base = ($this->print)('Belle', '35');

    expect(($this->takers)($base, '2026 Topps Chrome Disney Belle #35 Auto'))->toBe([])
        ->and(($this->takers)($base, '2026 Topps Chrome Disney Belle #35'))->toBe(['Base']);
});

test('a colour in the character or film is not a parallel', function () {
    $red = ($this->print)('Red', '24', ['franchise' => 'Cars']);
    $taran = ($this->print)('Taran', '90', ['franchise' => 'The Black Cauldron']);

    expect(($this->takers)($red, '2026 Topps Chrome Disney Red #24 Cars'))->toBe(['Base'])
        ->and(($this->takers)($red, '2026 Topps Chrome Disney Red #24 Red Refractor 3/5'))->toBe(['Red Refractor'])
        ->and(($this->takers)($taran, '2026 Topps Chrome Disney Taran #90 The Black Cauldron'))->toBe(['Base']);
});

test('an image variation is told from the base card whose number and name it shares', function () {
    $card = fn (string $key, string $name, array $parallels) => [
        'key' => $key,
        'name' => $key === 'base' ? 'Base' : 'Image Variation',
        'parallels' => $parallels,
        'cards' => [['number' => '85', 'name' => $name, 'franchise' => 'Dumbo (2019)']],
    ];

    app(ImportToppsSet::class)([
        'brand' => 'Topps',
        'set' => ['name' => 'Chrome Disney 2026', 'slug' => 'chrome-disney-2026'],
        'subsets' => [
            $card('base', 'Dumbo', [['name' => 'Refractor'], ['name' => 'Red Refractor', 'print_run' => 5]]),
            $card('image-variations', 'Dumbo (Image Variation)', [['name' => 'Red Speckle', 'print_run' => 5]]),
        ],
    ]);

    $fits = fn (string $title) => CatalogItem::with(['set', 'productLine'])->get()
        ->filter(fn ($i) => app(CollectibleTitleMatcher::class)->rejectReason($i, $title) === null)
        ->map(fn ($i) => trim($i->name.' '.($i->attributes['parallel'] ?? '')))->values()->all();

    expect($fits('2026 Topps Chrome Disney Dumbo #85'))->toBe(['Dumbo'])
        ->and($fits('2026 Topps Chrome Disney Dumbo #85 Refractor'))->toBe(['Dumbo Refractor'])
        ->and($fits('2026 Topps Chrome Disney Dumbo Image Variation #85'))->toBe(['Dumbo (Image Variation)'])
        ->and($fits('2026 Topps Chrome Disney Dumbo #85 Red Refractor /5'))->toBe(['Dumbo Red Refractor'])
        ->and($fits('2026 Topps Chrome Disney Dumbo Image Variation Red Speckle /5 #85'))
        ->toBe(['Dumbo (Image Variation) Red Speckle']);
});

test('a parallel named after Mickey does not make every card Mickey', function (string $title, array $mickeys, array $bambis) {
    $mickey = ($this->print)('Mickey Mouse', '50', ['franchise' => 'Mickey & Friends']);
    $bambi = ($this->print)('Bambi', '12', ['franchise' => 'Bambi']);
    ($this->print)('Minnie Mouse', '51', ['franchise' => 'Mickey & Friends']);
    ($this->card)($this->set, 'Evil Queen', '7');
    ($this->card)(($this->makeSet)('Disney Neon 2026'), 'Mickey Mouse', 'EM-1', ['rarity' => 'Epic Mickey']);

    expect(($this->takers)($mickey, $title))->toBe($mickeys)
        ->and(($this->takers)($bambi, $title))->toBe($bambis);
})->with([
    'another character' => ['2026 Topps Chrome Disney Bambi Mickey Mouse Red & Black Refractor 8/28', [], ['Mickey Mouse Red and Black Refractor']],
    'colours the other way round' => ['2026 Topps Chrome Disney Bambi Mickey Mouse Black & Red Refractor /28', [], ['Mickey Mouse Red and Black Refractor']],
    'a character we do not hold' => ['2026 Topps Chrome Disney Kotu Mickey Mouse Red & Black /28', [], []],
    'Mickey himself, by number' => ['2026 Topps Chrome Disney Mickey Mouse #50 Red & Black /28', ['Mickey Mouse Red and Black Refractor'], []],
    'Mickey himself, by name' => ['2026 Topps Chrome Disney Mickey Mouse - Mickey Mouse Red & Black /28', ['Mickey Mouse Red and Black Refractor'], []],
    'a friend of Mickey' => ['2026 Topps Chrome Disney Minnie Mouse Magenta Refractor /399 Mickey & Friends', [], []],
    'another card named as well' => ['2026 Topps Chrome Disney Evil Queen Mickey Mouse Gold Refractor #/50', [], []],
    'an insert of another set' => ['2026 Topps Chrome Disney Steamboat Willie True Gold /50 Epic Mickey Mouse', [], []],
    'no number, still Mickey' => ['MICKEY MOUSE • 2026 TOPPS CHROME DISNEY | MAGENTA /399', ['Magenta Refractor'], []],
]);
