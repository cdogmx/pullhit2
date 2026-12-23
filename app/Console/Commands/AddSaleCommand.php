<?php

namespace App\Console\Commands;

use App\Actions\Valuation\RecomputeCatalogItem;
use App\Enums\Venue;
use App\Models\CatalogItem;
use App\Models\GradingCompany;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Record a sale by hand.
 *
 * The scraper cannot reach every sale. A colourway print is the clearest case:
 * one real listing reads "Ultra-Rare Blue Mew B/RGB Thirty Aniv Freshly Pulled
 * Clean" — no "Pokemon", no "30th Celebration" — so no keyword query built from
 * what we know about the card would return it, and it sold for $20,000.
 *
 * Three things keep a hand-entered sale honest:
 *
 * - It is keyed on the eBay listing id, the same key the sweep uses, so if the
 *   scraper ever does reach this sale it updates the row instead of counting it
 *   twice.
 * - raw.source says "manual", so it can always be told from scraped data and
 *   audited later.
 * - It clears the card's synthetic placeholder for that priced state, exactly as
 *   an ingested sale does — a real figure should retire the guess.
 *
 * It deliberately does NOT go through the comp classifier. The gates exist to
 * judge titles nobody vouched for; a sale typed in by hand has been vouched for.
 */
class AddSaleCommand extends Command
{
    protected $signature = 'valuation:add-sale
        {item : catalog item id}
        {price : sale price in dollars}
        {--listing= : the eBay listing id, so a later scrape updates rather than duplicates}
        {--title= : the listing title, for the audit trail}
        {--sold= : the date it sold (default: today)}
        {--condition=NM : NM, LP, MP, HP or DMG; ignored for a graded card}
        {--grader= : psa, bgs, cgc … for a graded card}
        {--grade= : the grade, with --grader}
        {--venue=ebay : ebay, whatnot, tcgplayer or other (an auction house)}
        {--url= : where the sale can be seen, when it is not an eBay listing}
        {--execute : write it (otherwise report only)}';

    protected $description = 'Record a sale the scraper cannot reach';

    public function handle(RecomputeCatalogItem $recompute): int
    {
        $item = CatalogItem::with('set')->find($this->argument('item'));

        if (! $item) {
            $this->error("No catalog item {$this->argument('item')}.");

            return self::FAILURE;
        }

        $cents = (int) round((float) $this->argument('price') * 100);

        if ($cents <= 0) {
            $this->error('The price has to be a positive number of dollars.');

            return self::FAILURE;
        }

        $soldAt = $this->option('sold') ? Carbon::parse($this->option('sold')) : Carbon::now();
        $listing = $this->option('listing') ?: 'manual-'.$item->getKey().'-'.$soldAt->format('Ymd');
        $venue = Venue::tryFrom((string) $this->option('venue'));
        $url = $this->option('url')
            ?: ($this->option('listing') && $venue === Venue::Ebay ? 'https://www.ebay.com/itm/'.$this->option('listing') : null);

        if (! $venue) {
            $this->error("No venue \"{$this->option('venue')}\".");

            return self::FAILURE;
        }

        // Graded and raw are separate prices, so a slab carries no condition.
        $grader = null;
        $grade = null;

        if ($this->option('grader') || $this->option('grade')) {
            $grader = GradingCompany::where('slug', strtolower((string) $this->option('grader')))->first();
            $grade = is_numeric($this->option('grade')) ? (float) $this->option('grade') : null;

            if (! $grader || $grade === null || $grade < 1 || $grade > 10) {
                $this->error('A graded sale needs --grader (one we track) and --grade (1 to 10).');

                return self::FAILURE;
            }
        }

        $condition = $grader ? null : strtoupper((string) $this->option('condition'));
        $gradeLabel = $grader ? strtoupper($grader->slug).' '.rtrim(rtrim(sprintf('%.1f', $grade), '0'), '.') : null;

        $this->table(['field', 'value'], [
            ['card', $item->display_name.' — '.($item->set?->name ?? 'no set')],
            ['price', '$'.number_format($cents / 100, 2)],
            ['condition', $gradeLabel ?? $condition],
            ['venue', $venue->value],
            ['sold', $soldAt->toDayDateTimeString()],
            ['listing', $listing],
            ['title', $this->option('title') ?: '—'],
            ['url', $url ?: '—'],
        ]);

        if (! $this->option('execute')) {
            $this->warn('Dry run. Pass --execute to record it.');

            return self::SUCCESS;
        }

        // A real figure retires the guess for this priced state, the same way an
        // ingested sale does.
        $item->saleObservations()
            ->where('is_synthetic', true)
            ->where('grading_company_id', $grader?->id)
            ->where('grade', $grade)
            ->where('condition', $condition)
            ->delete();

        $item->saleObservations()->updateOrCreate(
            ['source_listing_id' => $listing, 'venue' => $venue->value],
            [
                'condition' => $condition,
                'grading_company_id' => $grader?->id,
                'grade' => $grade,
                'grade_label' => $gradeLabel,
                'price' => $cents,
                'currency' => 'USD',
                'observed_at' => $soldAt,
                'is_outlier' => false,
                'is_synthetic' => false,
                'raw' => [
                    'title' => $this->option('title'),
                    'url' => $url,
                    'source' => 'manual',
                ],
            ],
        );

        $states = $recompute($item);

        $this->info("Recorded. Recomputed {$states} priced state(s) for {$item->display_name}.");

        return self::SUCCESS;
    }
}
