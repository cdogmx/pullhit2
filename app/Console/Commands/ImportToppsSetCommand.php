<?php

namespace App\Console\Commands;

use App\Actions\Catalog\ImportToppsSet;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Throwable;

/**
 * Import a Topps collectibles set from its checklist + odds, as JSON.
 *
 * Topps publishes both as PDFs per release. scripts/topps/build_set.py turns the
 * two into the JSON this reads; a new product is an entry in products.py.
 *
 * Idempotent, because CreateCatalogItem upserts on identity_hash — re-running
 * after correcting a name updates that row rather than making a second.
 */
class ImportToppsSetCommand extends Command
{
    protected $signature = 'catalog:import-topps
        {file : path to the set JSON (checklist + odds)}
        {--base-only : create only the base printing of each card, no parallels}
        {--dry-run : report what would be created, write nothing}';

    protected $description = 'Import a Topps collectibles set (checklist + odds) into the catalog';

    public function handle(ImportToppsSet $import): int
    {
        @ini_set('memory_limit', '1024M');

        $path = (string) $this->argument('file');

        if (! File::exists($path)) {
            $this->error("No such file: {$path}");

            return self::FAILURE;
        }

        try {
            $data = json_decode(File::get($path), true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable $e) {
            $this->error("Could not read {$path}: {$e->getMessage()}");

            return self::FAILURE;
        }

        $withParallels = ! $this->option('base-only');

        // Counted before writing, so the size of the job is visible up front:
        // a complete Topps set runs to thousands of rows and nobody should
        // discover that halfway through.
        [$cards, $printings] = $this->tally($data, $withParallels);

        $this->line(sprintf(
            '%s — %s card(s), %s printing(s)%s',
            $data['set']['name'] ?? 'set',
            number_format($cards),
            number_format($printings),
            $withParallels ? '' : ' (base only)',
        ));

        if ($this->option('dry-run')) {
            return $this->preview($import, $data, $withParallels);
        }

        $bar = $this->output->createProgressBar($printings);
        $bar->start();

        $result = $import($data, $withParallels);

        $bar->finish();
        $this->newLine(2);

        $this->info(sprintf(
            'Imported %s: %s card(s) across %s printing(s).',
            $result['set'],
            number_format($result['cards']),
            number_format($result['printings']),
        ));

        return self::SUCCESS;
    }

    /** @param  array<string, mixed>  $data */
    protected function preview(ImportToppsSet $import, array $data, bool $withParallels): int
    {
        $preview = $import->preview($data, $withParallels);

        $this->table(['Insert', 'Cards', 'New rows', 'Already there'], array_map(
            fn (array $s) => [$s['name'], number_format($s['cards']), number_format($s['new']), number_format($s['existing'])],
            $preview['subsets'],
        ));

        $this->line(sprintf(
            'Total: %s new, %s already there.',
            number_format(array_sum(array_column($preview['subsets'], 'new'))),
            number_format(array_sum(array_column($preview['subsets'], 'existing'))),
        ));

        foreach ($preview['duplicates'] as $duplicate) {
            $this->warn("Listed twice: {$duplicate}");
        }

        $this->info('Dry run — nothing written.');

        return $preview['duplicates'] === [] ? self::SUCCESS : self::FAILURE;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{0: int, 1: int}
     */
    protected function tally(array $data, bool $withParallels): array
    {
        $cards = 0;
        $printings = 0;

        foreach ($data['subsets'] ?? [] as $subset) {
            $n = count($subset['cards'] ?? []);
            $treatments = count(ImportToppsSet::treatments($subset, $withParallels));

            $cards += $n;
            $printings += $n * $treatments;
        }

        return [$cards, $printings];
    }
}
