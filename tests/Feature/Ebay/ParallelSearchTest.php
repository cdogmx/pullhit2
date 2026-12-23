<?php

use App\Models\CatalogItem;
use App\Models\EbayScrapeJob;
use App\Models\EbaySweepOverride;
use App\Models\ProductLine;
use App\Models\SaleObservation;
use App\Models\Set;
use App\Models\Vertical;
use App\Support\Ebay\CardSearchTerms;
use App\Support\Ebay\EbaySoldSource;

/**
 * Every parallel of a Topps card ran the same eBay search, and each kept only
 * its own sales from the page that came back.
 */
beforeEach(function () {
    config()->set('services.scrape_agent.token', 'test-token');

    $vertical = Vertical::factory()->create(['slug' => 'collectibles', 'name' => 'Collectibles']);
    $line = ProductLine::factory()->create(['vertical_id' => $vertical->id, 'slug' => 'topps', 'name' => 'Topps']);

    $this->makeSet = fn (string $name) => Set::factory()->create([
        'product_line_id' => $line->id, 'name' => $name, 'slug' => str($name)->slug()->toString(), 'language' => 'en',
    ]);
    $this->set = ($this->makeSet)('Chrome Disney 2026');

    $this->card = fn (?string $parallel, array $attributes = [], ?Set $set = null) => CatalogItem::factory()->create([
        'vertical_id' => $vertical->id, 'product_line_id' => $line->id, 'set_id' => ($set ?? $this->set)->id,
        'name' => 'Mickey Mouse', 'number' => '50', 'ebay_refreshed_at' => null,
        'attributes' => array_filter(['language' => 'en', 'parallel' => $parallel, ...$attributes]),
    ]);

    // Post a page of [title, price] sales as the plugin's answer for a card.
    $this->report = function (CatalogItem $item, array $sales) {
        $rows = '';
        foreach ($sales as $n => [$title, $price]) {
            $id = 355111222000 + $n;
            $rows .= "<li><a class=s-card__link href=https://www.ebay.com/itm/{$id}><div class=s-card__title><span>{$title}</span></div></a>"
                ."<span class=\"s-card__price\">\${$price}</span><span>Sold  Jun 1, 2026</span></li>";
        }
        $job = EbayScrapeJob::factory()->create(['catalog_item_id' => $item->id]);
        $this->postJson('/api/agent/result', ['id' => $job->id, 'html' => "<ul>{$rows}</ul>"], ['Authorization' => 'Bearer test-token'])
            ->assertOk();

        return $job->fresh();
    };

    $this->titles = fn (CatalogItem $item) => $item->saleObservations()->get()->map(fn ($s) => $s->raw['title'])->sort()->values()->all();
});

test('each parallel searches for itself', function (?string $parallel, string $expected) {
    expect(app(EbaySoldSource::class)->searchQuery(($this->card)($parallel)))->toBe($expected);
})->with([
    'base' => [null, 'Topps Chrome Disney 2026 Mickey Mouse 50'],
    'colour, without Refractor' => ['Aqua Refractor', 'Topps Chrome Disney 2026 Mickey Mouse Aqua 50'],
    'plain refractor keeps it' => ['Refractor', 'Topps Chrome Disney 2026 Mickey Mouse Refractor 50'],
    'pattern' => ['Aqua Wave', 'Topps Chrome Disney 2026 Mickey Mouse Aqua Wave 50'],
    'hyphen survives' => ['X-Fractor', 'Topps Chrome Disney 2026 Mickey Mouse X-Fractor 50'],
    'two-colour pattern' => ['Dark Blue and Light Blue Lava', 'Topps Chrome Disney 2026 Mickey Mouse Blue Lava 50'],
    'two colours alone' => ['Mickey Mouse Red and Black Refractor', 'Topps Chrome Disney 2026 Mickey Mouse Red Black 50'],
    'named design' => ['When You Wish Upon a Star Refractor', 'Topps Chrome Disney 2026 Mickey Mouse Wish Upon a Star 50'],
    'slashes' => ['Pink/Green/Blue', 'Topps Chrome Disney 2026 Mickey Mouse Pink Green Blue 50'],
    'order kept' => ['Rose Gold', 'Topps Chrome Disney 2026 Mickey Mouse Rose Gold 50'],
]);

test('a word the set already says is not repeated', function () {
    $gold = ($this->card)('Gold Sapphire', set: ($this->makeSet)('Chrome Disney Sapphire 2026'));

    expect(CardSearchTerms::parallelTerm($gold))->toBe('Gold');
});

test('live listings use the same words, and an image variation says so', function () {
    expect(CardSearchTerms::browseQuery(($this->card)('Aqua Wave')))->toContain('Aqua Wave')
        ->and(CardSearchTerms::browseQuery(($this->card)(null, ['rarity' => 'Image Variation'])))->toContain('Variation');
});

test('an English collectible does not ask for the language field', function () {
    $source = app(EbaySoldSource::class);

    expect($source->soldSearchUrl(($this->card)(null)))->not->toContain('Language=')
        ->and($source->soldSearchUrl(CatalogItem::factory()->create(['attributes' => ['language' => 'en']])))->toContain('Language=English');
});

test('sales of other printings on the page are filed under them', function () {
    $base = ($this->card)(null);
    $aqua = ($this->card)('Aqua Refractor', ['print_run' => 199]);
    $gold = ($this->card)('Gold Refractor', ['print_run' => 50]);

    $job = ($this->report)($base, [
        ['2026 Topps Chrome Disney Mickey Mouse #50', '9.99'],
        ['2026 Topps Chrome Disney Mickey Mouse #50 Aqua Refractor /199', '250.00'],
        ['2026 Topps Chrome Disney Mickey Mouse #50 Gold /50', '600.00'],
        // Says it is a parallel without saying which: nobody's.
        ['2026 Topps Chrome Disney Mickey Mouse #50 Parallel', '20.00'],
    ]);

    expect(($this->titles)($base))->toBe(['2026 Topps Chrome Disney Mickey Mouse #50'])
        ->and(($this->titles)($aqua))->toBe(['2026 Topps Chrome Disney Mickey Mouse #50 Aqua Refractor /199'])
        ->and(($this->titles)($gold))->toBe(['2026 Topps Chrome Disney Mickey Mouse #50 Gold /50'])
        ->and($aqua->marketValues()->exists())->toBeTrue()
        // Its own search still finds more, so it stays due for one.
        ->and($aqua->fresh()->ebay_refreshed_at)->toBeNull()
        ->and($base->fresh()->ebay_refreshed_at)->not->toBeNull()
        ->and($job->comps_found)->toBe(1)
        ->and($job->note)->toContain('2 more');
});

test('a sale already filed under a printing is not filed again', function () {
    $base = ($this->card)(null);
    $aqua = ($this->card)('Aqua Refractor', ['print_run' => 199]);
    $gold = ($this->card)('Gold Refractor', ['print_run' => 50]);
    SaleObservation::factory()->for($gold)->create(['venue' => 'ebay', 'source_listing_id' => '355111222000', 'raw' => ['title' => 'kept by hand']]);

    ($this->report)($base, [['2026 Topps Chrome Disney Mickey Mouse #50 Aqua Refractor /199', '250.00']]);

    expect($aqua->saleObservations()->count())->toBe(0)->and($gold->saleObservations()->count())->toBe(1);
});

test('trading cards do not share', function () {
    $set = Set::factory()->create();
    [$normal, $holo] = array_map(fn ($variant) => CatalogItem::factory()->create([
        'set_id' => $set->id, 'name' => 'Snivy', 'number' => '1', 'attributes' => ['language' => 'en', 'variant' => $variant],
    ]), ['normal', 'reverse_holo']);

    ($this->report)($normal, [['Pokemon Snivy 1 Reverse Holo', '3.00']]);

    expect($holo->saleObservations()->count())->toBe(0);
});

test('a sale an admin removed or moved does not come back', function () {
    $base = ($this->card)(null);
    $red = ($this->card)('Red Refractor', ['print_run' => 5]);
    $title = '2026 Topps Chrome Disney Mickey Mouse #50 Red Refractor';

    EbaySweepOverride::create(['source_listing_id' => '355111222000', 'action' => EbaySweepOverride::REJECT]);
    EbaySweepOverride::create(['source_listing_id' => '355111222001', 'action' => EbaySweepOverride::REASSIGN, 'catalog_item_id' => $base->id]);
    EbaySweepOverride::create(['source_listing_id' => '355111222002', 'action' => EbaySweepOverride::REASSIGN, 'catalog_item_id' => $red->id]);
    $sales = [[$title, '24.99'], [$title, '30.00'], [$title, '900.00']];

    // Whether its own search finds it or another printing's does.
    ($this->report)($red, $sales);
    ($this->report)($base, $sales);

    expect($red->saleObservations()->pluck('source_listing_id')->all())->toBe(['355111222002'])
        ->and($base->saleObservations()->count())->toBe(0);
});
