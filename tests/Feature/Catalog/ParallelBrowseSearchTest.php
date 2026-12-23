<?php

use App\Actions\Catalog\SearchCatalog;
use App\Actions\Catalog\SuggestSearch;
use App\Actions\Marketplace\SearchCatalogForListing;
use App\Models\CatalogItem;
use App\Models\ProductLine;
use App\Models\Set;
use App\Models\Vertical;
use Inertia\Testing\AssertableInertia as Assert;

/** "Mickey Mouse aqua refractor" found nothing: the parallel was never searched. */
beforeEach(function () {
    $vertical = Vertical::factory()->create(['slug' => 'collectibles', 'name' => 'Collectibles']);
    $line = ProductLine::factory()->create(['vertical_id' => $vertical->id, 'slug' => 'topps', 'name' => 'Topps']);
    $set = Set::factory()->create(['product_line_id' => $line->id, 'name' => 'Chrome Disney 2026', 'slug' => 'chrome-disney-2026', 'language' => 'en']);

    $card = fn (string $name, string $number, array $attributes = []) => CatalogItem::factory()->create([
        'vertical_id' => $vertical->id, 'product_line_id' => $line->id, 'set_id' => $set->id, 'item_type' => 'single',
        'name' => $name, 'number' => $number, 'base_key' => "{$name}-{$number}", 'attributes' => ['language' => 'en', ...$attributes],
    ]);

    $card('Mickey Mouse', '50');
    foreach (['Refractor' => null, 'Aqua Refractor' => 199, 'Aqua Wave' => 199, 'Gold Refractor' => 50, 'X-Fractor' => null] as $parallel => $run) {
        $card('Mickey Mouse', '50', array_filter(['parallel' => $parallel, 'print_run' => $run]));
    }
    $card('Belle', '12', ['parallel' => 'Aqua Refractor', 'print_run' => 199]);
    $card('Bambi', '7', ['parallel' => 'Mickey Mouse Red and Black Refractor', 'print_run' => 28]);
    $card('Belle', 'PA-PO', ['rarity' => 'Disney Princess Autograph']);

    $this->found = fn (string $q, array $filters = []) => collect(app(SearchCatalog::class)(['q' => $q, ...$filters])->items())
        ->map(fn ($i) => $i->name.'/'.($i->getAttribute('attributes')['parallel'] ?? 'Base'))->sort()->values()->all();
});

test('browse finds a printing by its colour, pattern, run or insert', function (string $q, array $expected) {
    expect(($this->found)($q))->toBe($expected);
})->with([
    'colour and refractor' => ['Mickey Mouse aqua refractor', ['Mickey Mouse/Aqua Refractor']],
    'colour alone' => ['mickey aqua', ['Mickey Mouse/Aqua Refractor', 'Mickey Mouse/Aqua Wave']],
    'only a colour' => ['gold', ['Mickey Mouse/Gold Refractor']],
    'pattern' => ['AQUA WAVE', ['Mickey Mouse/Aqua Wave']],
    'hyphen' => ['mickey x-fractor', ['Mickey Mouse/X-Fractor']],
    'no hyphen' => ['mickey xfractor', ['Mickey Mouse/X-Fractor']],
    'print run' => ['belle /199', ['Belle/Aqua Refractor']],
    'insert' => ['belle autograph', ['Belle/Base']],
    'a parallel named after Mickey, by its colours' => ['bambi red black', ['Bambi/Mickey Mouse Red and Black Refractor']],
    'a colour it is not printed in' => ['belle gold', []],
]);

test('searching for Mickey does not bring every card in his colours', function () {
    expect(($this->found)('mickey mouse'))->toHaveCount(6)->not->toContain('Bambi/Mickey Mouse Red and Black Refractor');
});

test('the browse page shows it, with printings listed or grouped', function (string $group) {
    $this->get("/browse?group={$group}&item_type=single&product_line=topps&q=Mickey%20Mouse%20aqua%20refractor&set=chrome-disney-2026")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('items', 1)->where('items.0.display_name', 'Mickey Mouse (Aqua Refractor)'));
})->with(['0', '1']);

test('suggestions and the marketplace picker find it too', function () {
    expect(collect(app(SuggestSearch::class)('mickey aqua wave')['cards'])->pluck('name')->all())->toBe(['Mickey Mouse (Aqua Wave)'])
        ->and(app(SearchCatalogForListing::class)('mickey aqua wave'))->toHaveCount(1);
});

test('a trading card is not matched on a parallel', function () {
    CatalogItem::factory()->create(['name' => 'Snivy', 'attributes' => ['language' => 'en', 'parallel' => 'Aqua Refractor']]);

    expect(($this->found)('snivy aqua'))->toBe([]);
});
