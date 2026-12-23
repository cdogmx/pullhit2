<?php

namespace App\Support\Ebay;

use App\Models\CatalogItem;
use Illuminate\Support\Facades\DB;

/**
 * Decides whether a listing title is about THIS printing of a collectible.
 *
 * A Topps Chrome card shares its name and number with thirty other printings,
 * its number with the same card in the Sapphire edition and in last year's set,
 * and its subject with a dozen inserts. So the title is read as evidence, in
 * order: year, edition, card code, autograph, and only then the parallel.
 *
 * The parallel is matched on what it is made of (colours, pattern, print run)
 * rather than on its name. Sellers write "Gold /50" for a Gold Refractor and
 * "Lava /125" for a Dark Blue and Light Blue Lava, and add "Refractor" to
 * almost everything. A title that fits more than one printing equally well is
 * rejected, never given to the base card.
 */
class CollectibleTitleMatcher
{
    /** Separate releases that reuse the base set's card numbers. */
    private const EDITIONS = ['sapphire', 'logofractor', 'cosmic chrome'];

    private const COLOURS = [
        'aqua', 'black', 'blue', 'bronze', 'gold', 'green', 'magenta', 'orange', 'pearl',
        'pink', 'purple', 'red', 'rose', 'silver', 'teal', 'white', 'yellow',
    ];

    /** Finishes recognised in a title even when this card does not come in them. */
    private const PATTERNS = [
        'wave', 'raywave', 'xfractor', 'superfractor', 'prism', 'shimmer', 'lava',
        'minidiamond', 'speckle', 'kaleidoscope', 'padparadscha', 'wishstar', 'printingplate',
    ];

    /** Words in a parallel's name that say nothing about which one it is. */
    private const FILLER = [
        'refractor', 'parallel', 'and', 'or', 'of', 'the', 'a', 'an', 'light', 'dark', 'base',
    ];

    /** Different spellings of one finish, applied to titles and names alike. */
    private const SPELLINGS = [
        '/\bx[\s-]*fra?ctors?\b/' => 'xfractor',
        '/\bx[\s-]*factors?\b/' => 'xfractor',
        '/\bray[\s-]*waves?\b/' => 'raywave',
        '/\bsuper[\s-]*(?:re)?fractors?\b/' => 'superfractor',
        '/\bmini[\s-]*diamonds?\b/' => 'minidiamond',
        '/\bprizms?\b/' => 'prism',
        '/\brefractors\b/' => 'refractor',
        '/\bspeckled\b/' => 'speckle',
        '/\bdalmatians\b/' => 'dalmatian',
        '/\b(?:when\s+you\s+)?wish\s+upon\s+a\s+star\b/' => 'wishstar',
        '/\bprinting\s+plates?\b/' => 'printingplate',
        // A Beckett slab tier, not a colour of card.
        '/\b(?:black|gold)\s+label\b/' => ' ',
    ];

    /** @var array<string, list<array{name: string, run: ?int}>> */
    private array $parallels = [];

    /** @var array<int, array{codes: array<string, true>, subsets: list<string>, names: list<string>, size: int}> */
    private array $sets = [];

    /** @var array<int, list<string>> insert names by product line */
    private array $lineSubsets = [];

    /** Why this listing is not this printing, or null when it is. */
    public function rejectReason(CatalogItem $item, string $title): ?string
    {
        $lower = mb_strtolower($title);
        $set = $this->setFacts($item);

        if ($year = $this->otherYear($item, $lower)) {
            return "listing is from {$year}, this card is not";
        }

        if ($edition = $this->otherEdition($item, $lower)) {
            return $edition;
        }

        $stated = $this->statedCodes($title, $set);
        $own = self::code((string) $item->number);
        $statesOwn = $own !== '' && in_array($own, $stated, true);

        if ($own !== '' && $stated !== [] && ! $statesOwn) {
            return 'collector number does not match';
        }

        if (! $statesOwn && $insert = $this->otherSubset($item, $lower, $set['subsets'])) {
            return "listing is from “{$insert}”, this card is not";
        }

        if (! $statesOwn && $reason = $this->namesAnotherCard($item, $lower, $set['names'])) {
            return $reason;
        }

        if ($reason = $this->imageVariationContradicts($item, $lower)) {
            return $reason;
        }

        if ($reason = $this->autographContradicts($item, $lower, $statesOwn && ! ctype_digit($own))) {
            return $reason;
        }

        // "Refractor and Base Card" is both of them, at the price of the pair.
        if (preg_match('/\bbase(?:\s+card)?\s*(?:and|&|\+)\s*\w*\s*(?:re)?fractor\b|\b(?:re)?fractor\s*(?:and|&|\+)\s*base\b/', $lower)) {
            return 'multiple cards (bundle/set)';
        }

        return $this->parallelMatches($item, $lower, $set['size']) ? null : 'wrong printing / variant';
    }

    /**
     * The title without its serial numbers, for gates that count card numbers.
     * "#50, 148/199" is one card, and "Mickey Mouse 12/50" is not card 12.
     */
    public static function withoutSerials(string $lower): string
    {
        return (string) preg_replace('~#?\s*(?:(?<![\w/-])\d+\s*)?/\s*\d{1,5}\b(?!\s*/)~', ' ', $lower);
    }

    /** The year a title states when none of its years is this set's. */
    private function otherYear(CatalogItem $item, string $lower): ?string
    {
        $setYears = self::years($item->set?->name.' '.$item->set?->slug);

        if ($setYears === []) {
            return null;
        }

        // A year in the card's own name ("Dumbo (2019)") dates the film.
        $titleYears = array_values(array_diff(
            self::years(self::withoutSerials($lower)),
            array_diff(self::years((string) $item->name), $setYears),
        ));

        return $titleYears === [] || array_intersect($titleYears, $setYears) !== []
            ? null
            : $titleYears[0];
    }

    /** @return list<string> */
    private static function years(string $text): array
    {
        preg_match_all('/(?<![\d#])(?:19[5-9]|20[0-4])\d(?!\d)/', $text, $m);

        return array_values(array_unique($m[0]));
    }

    private function otherEdition(CatalogItem $item, string $lower): ?string
    {
        $setName = ' '.self::fold((string) $item->set?->name).' ';
        $parallel = ' '.self::fold((string) $this->attribute($item, 'parallel')).' ';
        $title = ' '.self::fold($lower).' ';

        foreach (self::EDITIONS as $edition) {
            $needle = " {$edition} ";
            $named = str_contains($title, $needle);
            $ours = str_contains($setName, $needle);

            if ($named && ! $ours && ! str_contains($parallel, $needle)) {
                return "listing is the {$edition} edition, this card is not";
            }

            if ($ours && ! $named) {
                return "listing does not say {$edition}, this card is that edition";
            }
        }

        return null;
    }

    /**
     * Every card code the title states, normalised: "#50", "#AA-POH", "I&P-1".
     *
     * A code without a hash counts when this set prints it, or when it is
     * written in capitals inside an otherwise mixed-case title, which is how a
     * code from a set we do not hold ("CA-PO") gives itself away.
     *
     * @param  array{codes: array<string, true>, subsets: list<string>, size: int}  $set
     * @return list<string>
     */
    private function statedCodes(string $title, array $set): array
    {
        $stated = [];

        if (! self::statesHashNumber($title) && preg_match_all('~(?<![\w/])(\d{1,4})\s*/\s*(\d{1,4})\b~', $title, $m, PREG_SET_ORDER)) {
            foreach ($m as [, $number, $size]) {
                if ($set['size'] > 0 && (int) $size === $set['size']) {
                    // "1/200" out of a 200-card set; any other fraction on a
                    // collectible is a serial number.
                    $stated[] = self::code($number);
                }
            }
        }

        $bare = self::withoutSerials($title);

        if (preg_match_all('/#\s*([a-z0-9&]{1,6}(?:-[a-z0-9]{1,5})?)(?![\w-])/i', $bare, $m)) {
            foreach ($m[1] as $token) {
                if (preg_match('/\d|-/', $token)) {
                    $stated[] = self::code($token);
                }
            }
        }

        $mixedCase = preg_match_all('/[a-z]/', $bare) > preg_match_all('/[A-Z]/', $bare);

        if (preg_match_all('/(?<![\w&-])([a-z&]{1,5}\d{0,2})-([a-z0-9]{1,4})(?![\w-])/i', $bare, $m, PREG_SET_ORDER)) {
            foreach ($m as [$token, $prefix, $suffix]) {
                $code = self::code($token);
                $shouted = $mixedCase
                    && $token === strtoupper($token)
                    && strlen($prefix) >= 2
                    && ! in_array($code, ['nmmt', 'gemmt', 'nmm', 'raywave'], true);

                if (isset($set['codes'][$code]) || $shouted) {
                    $stated[] = $code;
                }
            }
        }

        return array_values(array_unique($stated));
    }

    /**
     * Whether the title marks its card number with a hash. When it does, a
     * fraction beside it is a serial even if its run happens to be the set's
     * size: "#50 Gold 12/50" is card 50.
     */
    private static function statesHashNumber(string $title): bool
    {
        return preg_match('/#\s*[a-z0-9]/i', self::withoutSerials($title)) === 1;
    }

    /** "I&P-1" and "ip1" are one code; "007" and "7" are one number. */
    private static function code(string $number): string
    {
        $clean = (string) preg_replace('/[^a-z0-9]/', '', mb_strtolower($number));

        return ctype_digit($clean) ? (ltrim($clean, '0') ?: '0') : $clean;
    }

    /**
     * An insert this title names that is not the one this card belongs to.
     *
     * @param  list<string>  $subsets
     */
    private function otherSubset(CatalogItem $item, string $lower, array $subsets): ?string
    {
        $title = ' '.self::fold($lower).' ';
        $own = self::fold((string) $this->attribute($item, 'rarity'));
        $identity = ' '.self::fold($item->name.' '.$this->attribute($item, 'franchise')).' ';

        foreach ($subsets as $subset) {
            $name = self::fold($subset);
            // "Disney Ink and Paint" is written "Ink & Paint".
            $short = (string) preg_replace('/^disney (?=\w+ \w+)/', '', $name);

            // One word is too little to go on: "Helix" and "Scorched" are words.
            if ($name === $own || ! str_contains($short, ' ') || str_contains($own, $short)) {
                continue;
            }

            if (str_contains($title, " {$short} ") && ! str_contains($identity, " {$short} ")) {
                return $subset;
            }
        }

        return null;
    }

    /**
     * Whether a title without this card's number is about another character.
     *
     * "Giselle Mickey Mouse Red & Black /28" is Giselle: the parallel itself is
     * called "Mickey Mouse Red and Black". "Minnie Mouse Magenta, Mickey &
     * Friends" is Minnie, from a franchise with Mickey in its name. So both are
     * taken out before asking whose name is left.
     *
     * @param  list<string>  $names  every card name in the set, folded
     */
    private function namesAnotherCard(CatalogItem $item, string $lower, array $names): ?string
    {
        $own = self::fold((string) $item->name);
        $franchise = self::fold((string) $this->attribute($item, 'franchise'));
        $text = $this->withoutDesigns($item, ' '.self::fold($lower).' ');

        foreach (array_filter([$franchise, str_replace(' and ', ' ', $franchise)]) as $phrase) {
            // A film named after its lead ("Dumbo") is still the card's name.
            if ($phrase !== $own && ! str_contains(" {$own} ", " {$phrase} ")) {
                $text = str_replace(" {$phrase} ", ' ', $text);
            }
        }

        $first = explode(' ', $own)[0];

        if ($first !== '' && ! str_contains(str_replace(' ', '', $text), $first)) {
            return 'title does not name this card';
        }

        // Words this card may carry for other reasons than naming a character.
        $context = ' '.implode(' ', [
            $own, $franchise, self::fold((string) $this->attribute($item, 'rarity')),
            ...array_map(fn (array $p) => self::fold($p['name']), $this->printings($item)),
        ]).' ';

        foreach ($names as $name) {
            if (in_array($name, self::COLOURS, true)
                || str_contains($context, " {$name} ")
                // "Sorcerer Mickey Mouse" is judged as the more specific card.
                || str_contains(" {$name} ", " {$own} ")) {
                continue;
            }

            if (str_contains($text, " {$name} ")) {
                return "listing names “{$name}”, not this card";
            }
        }

        return null;
    }

    /**
     * The title less any parallel named after a character, in either colour
     * order: "Mickey Mouse Black & Red" as well as "Mickey Mouse Red and Black".
     */
    private function withoutDesigns(CatalogItem $item, string $text): string
    {
        foreach ($this->printings($item) as $printing) {
            if (! preg_match('/^(mickey mouse) (\w+) and (\w+)\b/', self::fold($printing['name']), $m)) {
                continue;
            }

            [, $character, $a, $b] = $m;
            $text = (string) preg_replace("/ {$character} (?:{$a} (?:and )?{$b}|{$b} (?:and )?{$a}) /", ' ', $text);
        }

        return $text;
    }

    /**
     * Image variations reuse the base card's number and character, so no code
     * tells them apart and the title has to. "Dumbo #85" is the base card; the
     * variation, also #85, sells for many times as much and says so.
     */
    private function imageVariationContradicts(CatalogItem $item, string $lower): ?string
    {
        $says = preg_match('/\b(?:image|photo)\s+variations?\b/', $lower) === 1;
        $ours = str_contains(self::fold((string) $this->attribute($item, 'rarity')), 'image variation');

        if ($says === $ours) {
            return null;
        }

        return $says ? 'listing is an image variation, this card is not' : 'listing does not say it is an image variation';
    }

    private function autographContradicts(CatalogItem $item, string $lower, bool $statesOwnCode): ?string
    {
        // An insert code settles it: nothing else in the set carries "PA-PO".
        if ($statesOwnCode) {
            return null;
        }

        $signed = preg_match('/\b(auto|autos|autograph|autographs|autographed|signed)\b/', $lower) === 1
            && ! str_contains($lower, 'facsimile');
        $ours = (bool) $this->attribute($item, 'autograph');

        if ($signed && ! $ours) {
            return 'listing is autographed, this card is not';
        }

        return $ours && ! $signed ? 'listing is not autographed, this card is' : null;
    }

    private function parallelMatches(CatalogItem $item, string $lower, int $setSize): bool
    {
        $printings = $this->printings($item);
        $mine = self::fold((string) $this->attribute($item, 'parallel'));

        $context = self::words(implode(' ', [
            $item->name, $this->attribute($item, 'franchise'), $this->attribute($item, 'rarity'), $item->set?->name,
        ]));

        // What each printing is made of, and the finish words this card's own
        // printings teach us beyond the ones listed above.
        $candidates = [];
        $known = [...self::COLOURS, ...self::PATTERNS];

        foreach ($printings as $printing) {
            $traits = array_values(array_filter(
                array_diff(self::words($printing['name']), self::FILLER),
                fn (string $w) => in_array($w, self::COLOURS, true)
                    || in_array($w, self::PATTERNS, true)
                    || (! ctype_digit($w) && ! in_array($w, $context, true)),
            ));

            $candidates[] = [
                'name' => self::fold($printing['name']),
                'run' => $printing['run'],
                'traits' => $traits,
            ];
            $known = [...$known, ...$traits];
        }

        $text = $this->withoutIdentity($item, $lower);
        $words = self::words($text);
        $seen = array_values(array_intersect(array_unique($words), $known));
        $run = $this->statedRun($lower, $setSize);
        $plain = array_filter($candidates, fn (array $c) => $c['traits'] === []) !== [];
        $saysRefractor = $plain && in_array('refractor', $words, true);

        if ($seen === [] && $run === null && ! $saysRefractor) {
            // Nothing names a parallel. "Parallel/Variety" says there is one
            // without saying which, so it is no more a base card than a Gold.
            return $mine === '' && ! preg_match('/\b(parallel|variation)\b/', $text);
        }

        return $mine !== '' && $this->choose($candidates, $seen, $run, $saysRefractor) === $mine;
    }

    /**
     * The one printing this evidence points at, or null for none or several.
     *
     * @param  list<array{name: string, run: ?int, traits: list<string>}>  $candidates
     * @param  list<string>  $seen  colours and finishes the title states
     */
    private function choose(array $candidates, array $seen, ?int $run, bool $saysRefractor): ?string
    {
        // Everything the title says has to be true of the printing.
        $fits = array_filter($candidates, fn (array $c) => array_diff($seen, $c['traits']) === []
            && ($run === null || $c['run'] === null || $c['run'] === $run)
            // The plain Refractor is not numbered.
            && ! ($run !== null && $c['traits'] === [] && $c['run'] === null));

        $full = array_filter($fits, fn (array $c) => array_diff($c['traits'], $seen) === []);

        if ($run !== null) {
            // A run says which of two readings is meant: "Raywave /225" is the
            // Yellow and Green one, not the unnumbered Raywave.
            $numbered = array_filter($fits, fn (array $c) => $c['run'] === $run);
            $numberedFull = array_intersect_key($full, $numbered);

            if ($numberedFull !== []) {
                return self::only($numberedFull);
            }

            // Coloured parallels are always numbered, so one without a run is
            // one whose run we have not recorded. It may be this run too.
            $unrecorded = array_filter($fits, fn (array $c) => $c['run'] === null
                && array_intersect($c['traits'], self::COLOURS) !== []);

            return self::only($full !== [] && $numbered === [] ? $full : $numbered + $unrecorded);
        }

        if ($seen === []) {
            return self::only($full);
        }

        // "Gold", with neither a run nor the word Refractor, could be any gold
        // printing; "Gold Refractor" is the one called that.
        $colourOnly = array_diff($seen, self::COLOURS) === [];

        if ($full !== [] && ($saysRefractor || ! $colourOnly || count($fits) === 1)) {
            return self::only($full);
        }

        return self::only($fits);
    }

    /** @param  array<int, array{name: string}>  $candidates */
    private static function only(array $candidates): ?string
    {
        return count($candidates) === 1 ? reset($candidates)['name'] : null;
    }

    /** The print run a title states: "148/199", "#/75", "numbered to 25", "1 of 1". */
    private function statedRun(string $lower, int $setSize): ?int
    {
        if (preg_match('/\b(1\s+of\s+1|one\s+of\s+one)\b/', $lower)) {
            return 1;
        }

        if (preg_match_all('~(?:(?<![\w/-])(\d{1,5})\s*)?/\s*(\d{1,5})\b(?!\s*/)~', $lower, $m, PREG_SET_ORDER)) {
            $hashed = self::statesHashNumber($lower);

            foreach ($m as [, $copy, $of]) {
                $isCardOfSet = ! $hashed && $copy !== '' && $setSize > 0 && (int) $of === $setSize;

                if ((int) $of > 0 && (int) $copy <= (int) $of && ! $isCardOfSet) {
                    return (int) $of;
                }
            }
        }

        return preg_match("/(?:numbered(?:\s+to)?|#['’]?d(?:\s+to)?|\bd\s+to)\s*\/?\s*(\d{1,4})\b/u", $lower, $m)
            ? (int) $m[1]
            : null;
    }

    /**
     * The title less the words that say which card it is, once each, so "Red
     * #24 Red Refractor" (the Cars character) still states one red.
     */
    private function withoutIdentity(CatalogItem $item, string $lower): string
    {
        $text = ' '.self::fold($lower).' ';
        $names = [$item->set?->name, $this->attribute($item, 'rarity'), $this->attribute($item, 'franchise'), $item->name];

        foreach ($names as $name) {
            $phrase = self::fold((string) $name);

            if ($phrase !== '' && ($at = strpos($text, " {$phrase} ")) !== false) {
                $text = substr_replace($text, ' ', $at, strlen($phrase) + 2);
            }
        }

        return $text;
    }

    /**
     * Every parallel this card is printed in. Read per card rather than per set:
     * an autograph's "Checker Flag X-Fractor" is no reason to doubt that a base
     * card's X-Fractor is one.
     *
     * @return list<array{name: string, run: ?int}>
     */
    private function printings(CatalogItem $item): array
    {
        $key = $item->set_id.'|'.$item->number.'|'.$item->name;

        // Decoded here rather than with JSON_EXTRACT so the gate behaves the
        // same on MySQL and on the suite's SQLite.
        return $this->parallels[$key] ??= DB::table('catalog_items')
            ->where('set_id', $item->set_id)
            ->where('number', $item->number)
            ->where('name', $item->name)
            ->pluck('attributes')
            ->map(fn ($json) => (array) json_decode((string) $json, true))
            ->filter(fn (array $a) => is_string($a['parallel'] ?? null) && $a['parallel'] !== '')
            ->map(fn (array $a) => [
                'name' => $a['parallel'],
                'run' => isset($a['print_run']) ? (int) $a['print_run'] : null,
            ])
            ->unique(fn (array $p) => self::fold($p['name']))
            ->values()
            ->all();
    }

    /** @return array{codes: array<string, true>, subsets: list<string>, names: list<string>, size: int} */
    private function setFacts(CatalogItem $item): array
    {
        if ($item->set_id === null) {
            return ['codes' => [], 'subsets' => [], 'names' => [], 'size' => 0];
        }

        return $this->sets[$item->set_id] ??= (function () use ($item): array {
            $rows = CatalogItem::query()->where('set_id', $item->set_id)->toBase();
            $codes = (clone $rows)->whereNotNull('number')->distinct()->pluck('number');
            $plain = $codes->filter(fn ($n) => ctype_digit((string) $n))->map(fn ($n) => (int) $n);

            return [
                'codes' => $codes
                    ->reject(fn ($n) => ctype_digit((string) $n))
                    ->mapWithKeys(fn ($n) => [self::code((string) $n) => true])
                    ->all(),
                // Of every set in the line: "Epic Mickey" is an insert of Neon,
                // and says a listing is not from Chrome.
                'subsets' => $this->lineSubsets[$item->product_line_id] ??= DB::table('catalog_items')
                    ->where('product_line_id', $item->product_line_id)
                    ->whereNotNull('rarity')->distinct()->pluck('rarity')->values()->all(),
                'names' => (clone $rows)->distinct()->pluck('name')
                    ->map(fn ($n) => self::fold((string) $n))
                    ->filter(fn (string $n) => strlen($n) > 2)
                    ->unique()->values()->all(),
                'size' => (int) $plain->max(),
            ];
        })();
    }

    private function attribute(CatalogItem $item, string $key): mixed
    {
        return ($item->getAttribute('attributes') ?? [])[$key] ?? null;
    }

    /** @return list<string> */
    private static function words(string $text): array
    {
        return array_values(array_filter(explode(' ', self::fold($text)), fn (string $w) => $w !== ''));
    }

    /** Lowercase, one spelling per finish, punctuation to spaces. */
    private static function fold(string $text): string
    {
        $text = mb_strtolower($text);
        $text = (string) preg_replace(array_keys(self::SPELLINGS), array_values(self::SPELLINGS), $text);
        $text = str_replace('&', ' and ', $text);

        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', $text));
    }
}
