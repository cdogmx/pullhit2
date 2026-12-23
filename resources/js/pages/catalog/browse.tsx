import { Head, Link, router, usePage, WhenVisible } from '@inertiajs/react';
import {
    ArrowDownUp,
    CheckSquare,
    LayoutGrid,
    Layers,
    List,
    Plus,
    Search,
    SlidersHorizontal,
    X,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { CardFinish, finishOf } from '@/components/catalog/card-finish';
import { PriceTag } from '@/components/catalog/price-tag';
import { AddToCollectionDialog } from '@/components/collection/add-to-collection-dialog';
import { SearchSuggest } from '@/components/search-suggest';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Combobox } from '@/components/ui/combobox';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Sheet,
    SheetContent,
    SheetHeader,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
import { Spinner } from '@/components/ui/spinner';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { BulkWishlistButton } from '@/components/wishlist/bulk-wishlist-button';
import { WishlistButton } from '@/components/wishlist/wishlist-button';
import { cardHref, languageLabel } from '@/lib/format';
import { printingName, printRun } from '@/lib/printing';
import { cn } from '@/lib/utils';
import type {
    CatalogFilterOptions,
    CatalogFilters,
    CatalogItem,
    GradingCompanyOption,
} from '@/types';

type Pagination = {
    page: number;
    last_page: number;
    per_page: number;
    total: number;
    has_more: boolean;
};

type BrowseTile = {
    kind: 'brand' | 'series' | 'set' | 'subset';
    slug: string;
    /** Set a subset tile navigates to (a gallery child set); null = the main set. */
    set_slug?: string | null;
    name: string;
    code?: string | null;
    language?: string | null;
    released_at?: string | null;
    count: number;
    thumb: string | null;
};

type Props = {
    items: CatalogItem[];
    pagination: Pagination;
    options: CatalogFilterOptions;
    filters: CatalogFilters;
    gradingCompanies: GradingCompanyOption[];
    wishlistedIds: number[];
    seo?: { title: string; heading: string } | null;
    /** Smart browse: brands → series → sets → subsets → cards. */
    mode: 'brands' | 'series' | 'sets' | 'subsets' | 'cards';
    tiles: BrowseTile[];
    tileLanguages: string[];
    /** Admin-authored description for the current brand/set. */
    blurb: string | null;
    /** A "did you mean" correction shown on a zero-result search. */
    didYouMean?: string | null;
    /** When a typo was auto-corrected, the term we searched instead. */
    autoCorrectedTo?: string | null;
    /** The original query as the server saw it (banner/empty-state echo). */
    searchedQuery?: string | null;
    /**
     * Whether this vertical collapses a card's printings by default. The toggle
     * needs it to know when an explicit group=0 has to be sent.
     */
    groupDefault: boolean;
};

const SORTS = [
    { value: 'number', label: 'Number' },
    { value: 'name', label: 'Name' },
    { value: 'set', label: 'Set' },
    { value: 'release', label: 'Release date' },
    { value: 'newest', label: 'Newest' },
    { value: 'price', label: 'Price' },
    { value: 'change', label: '% Change' },
];

// Sorts that read best high-to-low by default (the toggle can still flip them).
const DESC_BY_DEFAULT: Record<string, 'asc' | 'desc'> = {
    price: 'desc',
    change: 'desc',
    newest: 'desc',
    release: 'desc',
};

const ALL = '__all__';

/**
 * The sort the server applies when none is sent: price, high to low — except
 * a catalog-wide search, which ranks by relevance ("number"). Inside a set the
 * box only filters the set, so price stands. Mirrors renderBrowse.
 */
const defaultSortFor = (f: Pick<CatalogFilters, 'q' | 'set'>): string =>
    f.q && !f.set ? 'number' : 'price';

const isDefaultSort = (f: CatalogFilters): boolean =>
    f.sort === defaultSortFor(f) &&
    f.direction === (DESC_BY_DEFAULT[f.sort] ?? 'asc');

/** The only subset value that appears as a filter is the parent's own "main" set. */
const subsetLabel = (key: string): string =>
    key === 'main' ? 'Main set' : key;

const humanize = (value: string): string =>
    value.replace(/_/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase());

/** Sets repeat across languages, so tag the non-English ones in a flat list. */
const setOptionLabel = (s: CatalogFilterOptions['sets'][number]): string =>
    s.language && s.language !== 'en'
        ? `${s.name} (${s.language.toUpperCase()})`
        : s.name;

function buildQuery(
    filters: CatalogFilters,
    groupDefault = false,
): Record<string, string | number> {
    const out: Record<string, string | number> = {};

    if (filters.q) {
        out.q = filters.q;
    }

    for (const key of [
        'vertical',
        'product_line',
        'series',
        'set',
        'subset',
        'item_type',
        'language',
        'rarity',
        'variant',
        'edition',
        'grading_company',
    ] as const) {
        const value = filters[key];

        if (value) {
            out[key] = value;
        }
    }

    // Grade is numeric and only meaningful alongside a grader.
    if (filters.grading_company && filters.grade != null) {
        out.grade = filters.grade;
    }

    // Ownership filter (logged-in only); 'all' is the default, so omit it.
    if (filters.owned === 'owned' || filters.owned === 'unowned') {
        out.owned = filters.owned;
    }

    // Omit what the server would pick anyway (see defaultSortFor).
    if (filters.sort && filters.sort !== defaultSortFor(filters)) {
        out.sort = filters.sort;
    }

    if (
        filters.direction &&
        filters.direction !== (DESC_BY_DEFAULT[filters.sort] ?? 'asc')
    ) {
        out.direction = filters.direction;
    }

    // Grouping's default comes from the vertical (collectibles collapse their
    // printings, TCG does not), so emit it only when it differs. Omitting a
    // deliberate "off" would be read as an untouched page and snap back on.
    if (filters.group !== groupDefault) {
        out.group = filters.group ? 1 : 0;
    }

    if (filters.all) {
        out.all = 1;
    }

    if (filters.per_page && filters.per_page !== 24) {
        out.per_page = filters.per_page;
    }

    return out;
}

// Refinement chips shown in cards view. The brand→series→set→subset path is the
// breadcrumb's job, so those navigational keys are intentionally excluded here.
// item_type is excluded too — it has its own always-visible "Type" select that
// defaults to Singles, so a permanent "Single" chip would just be noise.
const ACTIVE_KEYS: (keyof CatalogFilters)[] = [
    'q',
    'owned',
    'language',
    'rarity',
    'variant',
    'edition',
    'grading_company',
    'grade',
];

/** Labels for the ownership filter values. */
const OWNED_LABELS: Record<string, string> = {
    owned: 'In a collection',
    unowned: 'Not in a collection',
};

/** Friendlier labels for the catalog's item types. */
const ITEM_TYPE_LABELS: Record<string, string> = {
    single: 'Singles',
    sealed: 'Sealed',
    lot: 'Lots',
    other: 'Other',
};

export default function Browse({
    items,
    pagination,
    options,
    filters,
    gradingCompanies,
    wishlistedIds,
    seo,
    mode,
    tiles,
    tileLanguages,
    blurb,
    didYouMean,
    autoCorrectedTo,
    searchedQuery,
    groupDefault,
}: Props) {
    const { auth } = usePage().props;
    const canAdd = Boolean(auth.user);
    // A set is selected → the search box filters that set instead of searching.
    const inSet = Boolean(filters.set);
    const [q, setQ] = useState(filters.q ?? '');
    const [view, setView] = useState<'grid' | 'list'>(filters.view ?? 'grid');

    // Multi-select for the bulk add actions. Off by default so a normal browse
    // still opens cards on click; the "Select" toggle turns the grid into
    // checkboxes. Ids only — the bulk endpoints take catalog item ids.
    const [selecting, setSelecting] = useState(false);
    const [selected, setSelected] = useState<Set<number>>(new Set());
    const [bulkAdding, setBulkAdding] = useState(false);

    const clearSelection = () => setSelected(new Set());

    const toggleSelected = (id: number) =>
        setSelected((prev) => {
            const next = new Set(prev);

            if (!next.delete(id)) {
                next.add(id);
            }

            return next;
        });

    // The header checkbox covers what's loaded, which for infinite scroll is
    // what the user can actually see — not the whole result set.
    const allLoadedSelected =
        items.length > 0 && items.every((i) => selected.has(i.id));

    const toggleAllLoaded = () =>
        setSelected(
            allLoadedSelected ? new Set() : new Set(items.map((i) => i.id)),
        );

    // Keep the box in sync when the active query changes underneath us (a "did
    // you mean" jump, a suggestion click landing back here, Back/Forward). Done
    // during render (not in an effect) per React's "adjust state on prop change"
    // pattern — no cascading effect render.
    //
    // The echo of our own search is not such a change. Inside a set every
    // keystroke sends a debounced request, and the reply for "char" arrives
    // after someone has finished typing "charizard" — adopting it put "char"
    // back in the box and ate the rest. So the term we sent is remembered, and
    // a response carrying it back is a round trip completing rather than
    // somebody else's idea of what the query should be.
    // State rather than a ref: this is read while rendering, which a ref may
    // not be.
    const [sentQ, setSentQ] = useState<string | null>(null);
    const [syncedQ, setSyncedQ] = useState(filters.q ?? '');

    if ((filters.q ?? '') !== syncedQ) {
        setSyncedQ(filters.q ?? '');

        if ((filters.q ?? '') !== sentQ) {
            setQ(filters.q ?? '');
        }
    }

    // Scroll memory: remember where the user was in this browse view so that
    // loading more → opening a card → coming back (browser Back or the "Browse"
    // crumb, which history-restores the accumulated list) lands in place.
    const scrollKey = `browse-scroll:${JSON.stringify(buildQuery(filters, groupDefault))}`;
    useEffect(() => {
        const save = () => {
            try {
                sessionStorage.setItem(scrollKey, String(window.scrollY));
            } catch {
                // ignore (private mode / quota)
            }
        };

        // Inertia fires "before" on any visit away (opening a card, loading more).
        const stop = router.on('before', save);
        window.addEventListener('pagehide', save);

        return () => {
            stop();
            window.removeEventListener('pagehide', save);
        };
    }, [scrollKey]);

    // Restore once when this view comes back with more than the first page
    // loaded — i.e. an accumulated list restored from history, not a fresh visit.
    const restoredScroll = useRef(false);
    useEffect(() => {
        if (restoredScroll.current || items.length <= pagination.per_page) {
            return;
        }

        const saved = sessionStorage.getItem(scrollKey);

        if (saved !== null) {
            restoredScroll.current = true;
            const y = Number(saved);
            // Two frames so the restored rows are painted before we scroll.
            requestAnimationFrame(() =>
                requestAnimationFrame(() => window.scrollTo(0, y)),
            );
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [items.length, pagination.per_page]);

    // A filter/sort/group change resets the infinite-scroll list back to page 1.
    // Props the list/filters visits need to refresh (shared across update/reset).
    const LIST_PROPS = [
        'items',
        'pagination',
        'options',
        'filters',
        'seo',
        'mode',
        'blurb',
        'tiles',
        'tileLanguages',
        'didYouMean',
        'autoCorrectedTo',
        'searchedQuery',
    ];

    // Push a history entry by default so the browser Back button steps back
    // through the drill-down (brand → series → set → subset) and each filter
    // change — mirroring the breadcrumb. Search-as-you-type passes replace so
    // keystrokes don't each become their own history entry (Back would then
    // walk letter-by-letter); it just updates the current entry in place.
    function update(
        partial: Partial<CatalogFilters>,
        { replace = false }: { replace?: boolean } = {},
    ) {
        // The list is about to change under the selection — drop it rather than
        // keep ids the user can no longer see.
        clearSelection();

        const merged = { ...filters, ...partial };

        // Starting or clearing a search moves to that context's default sort
        // (relevance vs price) — unless the user chose a sort themselves.
        if (!('sort' in partial) && isDefaultSort(filters)) {
            merged.sort = defaultSortFor(merged);
            merged.direction = DESC_BY_DEFAULT[merged.sort] ?? 'asc';
        }

        const next = buildQuery(merged, groupDefault);
        router.get('/browse', next, {
            preserveState: true,
            preserveScroll: true,
            replace,
            reset: ['items'],
            only: LIST_PROPS,
        });
    }

    function reset() {
        setQ('');
        clearSelection();
        router.get(
            '/browse',
            {},
            {
                preserveState: true,
                preserveScroll: true,
                reset: ['items'],
                only: LIST_PROPS,
            },
        );
    }

    // Inside a set the box stops being a catalog search and becomes a filter over
    // that set's cards: it narrows as you type instead of waiting on Enter, and
    // each keystroke replaces the history entry rather than stacking one. The
    // request still goes to the server (scoped to the set), so it matches every
    // card in the set — not just the page that happens to be loaded.
    useEffect(() => {
        if (!inSet) {
            return;
        }

        const term = q.trim();

        if (term === (filters.q ?? '')) {
            return;
        }

        const t = setTimeout(() => {
            setSentQ(term);
            update({ q: term || null }, { replace: true });
        }, 250);

        return () => clearTimeout(t);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [q, inSet, filters.q]);

    // Re-run the original query with auto-correct off (pins the exact term).
    function searchExact() {
        router.get(
            '/browse',
            {
                ...buildQuery(
                    { ...filters, q: searchedQuery ?? null },
                    groupDefault,
                ),
                exact: 1,
            },
            {
                preserveState: true,
                preserveScroll: true,
                reset: ['items'],
                only: LIST_PROPS,
            },
        );
    }

    const activeCount = ACTIVE_KEYS.filter((k) => filters[k]).length;

    // Thread the current browse query onto detail links so "Back to browse"
    // (and printing hops) can return here with the same search/filters/page.
    const returnTo =
        typeof window !== 'undefined' && window.location.search
            ? `?return=${encodeURIComponent(window.location.search)}`
            : '';

    const isCards = mode === 'cards';
    const brandName =
        options.product_lines.find((p) => p.slug === filters.product_line)
            ?.name ?? null;
    const seriesName = filters.series ?? null;
    const setName =
        options.sets.find((s) => s.slug === filters.set)?.name ?? null;
    const subsetName = filters.subset ? subsetLabel(filters.subset) : null;

    const heading =
        seo?.heading ??
        (mode === 'brands'
            ? 'Browse the catalog'
            : mode === 'series'
              ? (brandName ?? 'Browse')
              : mode === 'sets'
                ? (seriesName ?? brandName ?? 'Browse')
                : mode === 'subsets'
                  ? (setName ?? 'Browse')
                  : subsetName
                    ? `${setName ?? ''}${setName ? ' · ' : ''}${subsetName}`
                    : (setName ??
                      brandName ??
                      (filters.q ? `“${filters.q}”` : 'Browse the catalog')));

    const countNoun =
        mode === 'series'
            ? 'series'
            : mode === 'sets'
              ? 'sets'
              : mode === 'subsets'
                ? 'subsets'
                : 'brands';
    const countLabel = isCards
        ? `${pagination.total.toLocaleString()} items`
        : `${tiles.length.toLocaleString()} ${countNoun}`;

    // Breadcrumb up the brand → series → set → subset path. Each crumb clears the
    // deeper filters; the last (current location) is rendered as plain text.
    const crumbs: { label: string; go?: () => void }[] = [];

    if (
        filters.product_line ||
        filters.series ||
        filters.set ||
        filters.subset
    ) {
        crumbs.push({ label: 'All brands', go: reset });

        if (brandName) {
            crumbs.push({
                label: brandName,
                go: () =>
                    update({
                        series: null,
                        set: null,
                        subset: null,
                        q: null,
                    }),
            });
        }

        if (seriesName) {
            crumbs.push({
                label: seriesName,
                go: () => update({ set: null, subset: null, q: null }),
            });
        }

        if (setName) {
            crumbs.push({
                label: setName,
                go: () => update({ subset: null, q: null }),
            });
        }

        if (subsetName) {
            crumbs.push({ label: subsetName });
        }
    }

    return (
        <>
            <Head title={seo?.title ?? 'Browse catalog'} />

            <div className="mx-auto w-full max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
                {crumbs.length > 0 && (
                    <nav className="mb-2 flex flex-wrap items-center gap-1.5 text-sm text-muted-foreground">
                        {crumbs.map((crumb, i) => {
                            const isLast = i === crumbs.length - 1;

                            return (
                                <span
                                    key={i}
                                    className="flex items-center gap-1.5"
                                >
                                    {i > 0 && <span>/</span>}
                                    {crumb.go && !isLast ? (
                                        <button
                                            type="button"
                                            onClick={crumb.go}
                                            className="hover:text-foreground"
                                        >
                                            {crumb.label}
                                        </button>
                                    ) : (
                                        <span className="text-foreground">
                                            {crumb.label}
                                        </span>
                                    )}
                                </span>
                            );
                        })}
                    </nav>
                )}

                <div className="mb-6">
                    <h1 className="text-2xl font-bold tracking-tight sm:text-3xl">
                        {heading}
                    </h1>
                    <p className="mt-1 text-sm text-muted-foreground">
                        {countLabel}
                    </p>
                    {blurb && (
                        <p className="mt-2 max-w-3xl text-sm text-muted-foreground">
                            {blurb}
                        </p>
                    )}
                    {!isCards && filters.product_line && (
                        <Button
                            variant="outline"
                            size="sm"
                            className="mt-3"
                            onClick={() => update({ all: true })}
                        >
                            <LayoutGrid className="size-4" />
                            Browse all cards
                        </Button>
                    )}
                </div>

                {/* Top bar: search + controls, with the brand → series → set
                    scope pickers beneath. Outside a set, typing shows suggestions
                    and the search runs on Enter / a suggestion click — bounded by
                    whatever scope is selected. Inside a set the box filters that
                    set's cards live (see the debounce effect above). */}
                <div className="mb-6 space-y-3">
                    <div className="flex flex-col gap-3 sm:flex-row sm:items-center">
                        {inSet ? (
                            <div className="relative flex-1">
                                <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                                <input
                                    value={q}
                                    onChange={(e) => setQ(e.target.value)}
                                    placeholder={`Filter ${setName ?? 'this set'}…`}
                                    aria-label="Filter cards in this set"
                                    className="h-10 w-full rounded-md border border-input bg-background/60 pr-9 pl-9 text-sm transition-[color,box-shadow] outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                />
                                {q !== '' && (
                                    <button
                                        type="button"
                                        onClick={() => setQ('')}
                                        aria-label="Clear filter"
                                        className="absolute top-1/2 right-3 -translate-y-1/2 text-muted-foreground hover:text-foreground"
                                    >
                                        <X className="size-4" />
                                    </button>
                                )}
                            </div>
                        ) : (
                            <SearchSuggest
                                value={q}
                                onChange={setQ}
                                onSubmit={(term) => update({ q: term || null })}
                                variant="browse"
                                placeholder={
                                    seriesName
                                        ? `Search ${seriesName}…`
                                        : brandName
                                          ? `Search ${brandName}…`
                                          : 'Search by name or number…'
                                }
                                ariaLabel="Search catalog"
                                clearOnNavigate={false}
                                scope={{
                                    product_line: filters.product_line,
                                    series: filters.series,
                                }}
                                className="flex-1"
                            />
                        )}

                        {isCards && (
                            <div className="flex items-center gap-2">
                                {/* Mobile filter sheet */}
                                <Sheet>
                                    <SheetTrigger asChild>
                                        <Button
                                            variant="outline"
                                            className="lg:hidden"
                                            size="sm"
                                        >
                                            <SlidersHorizontal className="size-4" />
                                            Filters
                                            {activeCount > 0 && (
                                                <Badge
                                                    variant="secondary"
                                                    className="ml-1"
                                                >
                                                    {activeCount}
                                                </Badge>
                                            )}
                                        </Button>
                                    </SheetTrigger>
                                    <SheetContent side="left" className="w-80">
                                        <SheetHeader>
                                            <SheetTitle>Filters</SheetTitle>
                                        </SheetHeader>
                                        <div className="space-y-4 overflow-y-auto px-4 pb-6">
                                            <FilterControls
                                                options={options}
                                                filters={filters}
                                                onChange={update}
                                                showOwnership={canAdd}
                                            />
                                        </div>
                                    </SheetContent>
                                </Sheet>

                                {/* Sort */}
                                <Select
                                    value={filters.sort}
                                    onValueChange={(value) =>
                                        update({
                                            sort: value,
                                            direction:
                                                DESC_BY_DEFAULT[value] ?? 'asc',
                                        })
                                    }
                                >
                                    <SelectTrigger
                                        size="sm"
                                        className="w-[8.5rem]"
                                    >
                                        <ArrowDownUp className="size-4" />
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {SORTS.map((s) => (
                                            <SelectItem
                                                key={s.value}
                                                value={s.value}
                                            >
                                                {s.label}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>

                                <Button
                                    variant="outline"
                                    size="sm"
                                    aria-label="Toggle sort direction"
                                    onClick={() =>
                                        update({
                                            direction:
                                                filters.direction === 'asc'
                                                    ? 'desc'
                                                    : 'asc',
                                        })
                                    }
                                >
                                    {filters.direction === 'asc' ? '↑' : '↓'}
                                </Button>

                                {/* Multi-select, for the bulk add actions */}
                                {canAdd && (
                                    <Button
                                        variant={
                                            selecting ? 'default' : 'outline'
                                        }
                                        size="sm"
                                        aria-pressed={selecting}
                                        onClick={() => {
                                            setSelecting(!selecting);
                                            clearSelection();
                                        }}
                                    >
                                        <CheckSquare className="size-4" />
                                        <span className="hidden sm:inline">
                                            Select
                                        </span>
                                    </Button>
                                )}

                                {/* Group by base */}
                                <Button
                                    variant={
                                        filters.group ? 'default' : 'outline'
                                    }
                                    size="sm"
                                    aria-pressed={filters.group}
                                    onClick={() =>
                                        update({ group: !filters.group })
                                    }
                                >
                                    <Layers className="size-4" />
                                    <span className="hidden sm:inline">
                                        Group
                                    </span>
                                </Button>

                                {/* Grid / list view */}
                                <ToggleGroup
                                    type="single"
                                    value={view}
                                    onValueChange={(v) =>
                                        v && setView(v as 'grid' | 'list')
                                    }
                                    variant="outline"
                                    size="sm"
                                >
                                    <ToggleGroupItem
                                        value="grid"
                                        aria-label="Grid view"
                                    >
                                        <LayoutGrid className="size-4" />
                                    </ToggleGroupItem>
                                    <ToggleGroupItem
                                        value="list"
                                        aria-label="List view"
                                    >
                                        <List className="size-4" />
                                    </ToggleGroupItem>
                                </ToggleGroup>
                            </div>
                        )}
                    </div>

                    <ScopeBar
                        options={options}
                        filters={filters}
                        onChange={update}
                    />
                </div>

                {!isCards && (
                    <TilesView
                        mode={mode}
                        tiles={tiles}
                        tileLanguages={tileLanguages}
                        filters={filters}
                        onChange={update}
                    />
                )}

                {isCards && (
                    <div className="flex gap-8">
                        {/* Desktop filter rail */}
                        <aside className="hidden w-60 shrink-0 lg:block">
                            <div className="sticky top-20 space-y-4">
                                <div className="flex items-center justify-between">
                                    <h2 className="text-sm font-semibold">
                                        Filters
                                    </h2>
                                    {activeCount > 0 && (
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            onClick={reset}
                                            className="h-auto p-1 text-xs"
                                        >
                                            Clear
                                        </Button>
                                    )}
                                </div>
                                <FilterControls
                                    options={options}
                                    filters={filters}
                                    onChange={update}
                                    showOwnership={canAdd}
                                />
                            </div>
                        </aside>

                        {/* Results */}
                        <div className="min-w-0 flex-1">
                            {/* Bulk action bar — sticky so it stays reachable
                                as the infinite list grows under it. */}
                            {selecting && (
                                <div className="sticky top-20 z-30 mb-4 flex flex-wrap items-center gap-2 rounded-md border border-primary/30 bg-primary/5 px-3 py-2 backdrop-blur">
                                    <Checkbox
                                        checked={allLoadedSelected}
                                        onCheckedChange={toggleAllLoaded}
                                        aria-label="Select all loaded cards"
                                    />
                                    <span className="text-sm font-medium">
                                        {selected.size > 0
                                            ? `${selected.size} selected`
                                            : 'Pick cards to add'}
                                    </span>
                                    <div className="ml-auto flex items-center gap-2">
                                        <Button
                                            size="sm"
                                            className="h-8"
                                            disabled={selected.size === 0}
                                            onClick={() => setBulkAdding(true)}
                                        >
                                            <Plus className="size-4" />
                                            Collection
                                        </Button>
                                        <BulkWishlistButton
                                            catalogItemIds={[...selected]}
                                            onAdded={clearSelection}
                                        />
                                        <Button
                                            size="sm"
                                            variant="ghost"
                                            className="h-8"
                                            onClick={() => {
                                                setSelecting(false);
                                                clearSelection();
                                            }}
                                        >
                                            Done
                                        </Button>
                                    </div>
                                </div>
                            )}

                            {canAdd && (
                                <AddToCollectionDialog
                                    catalogItemIds={[...selected]}
                                    gradingCompanies={gradingCompanies}
                                    open={bulkAdding}
                                    onOpenChange={setBulkAdding}
                                    onAdded={clearSelection}
                                    // Keep the page mounted so selection mode
                                    // survives the add and onAdded can clear it.
                                    postOptions={{
                                        preserveScroll: true,
                                        preserveState: true,
                                        reset: ['items'],
                                    }}
                                />
                            )}

                            {activeCount > 0 && (
                                <ActiveChips
                                    filters={filters}
                                    inSet={inSet}
                                    onClear={(key) =>
                                        key === 'q'
                                            ? (setQ(''), update({ q: null }))
                                            : update({ [key]: null })
                                    }
                                    onReset={reset}
                                />
                            )}

                            {autoCorrectedTo && searchedQuery && (
                                <p className="mb-3 text-sm text-muted-foreground">
                                    Showing results for{' '}
                                    <span className="font-semibold text-foreground">
                                        {autoCorrectedTo}
                                    </span>
                                    . Search instead for{' '}
                                    <button
                                        type="button"
                                        onClick={searchExact}
                                        className="font-semibold text-primary hover:underline"
                                    >
                                        {searchedQuery}
                                    </button>
                                    .
                                </p>
                            )}

                            {items.length === 0 ? (
                                <div className="rounded-lg border border-dashed border-border py-20 text-center">
                                    <p className="text-sm text-muted-foreground">
                                        {searchedQuery
                                            ? inSet
                                                ? `No cards in ${setName ?? 'this set'} match “${searchedQuery}”.`
                                                : `No results for “${searchedQuery}”.`
                                            : 'No items match your filters.'}
                                    </p>
                                    {didYouMean && (
                                        <p className="mt-2 text-sm">
                                            Did you mean{' '}
                                            <button
                                                type="button"
                                                onClick={() => {
                                                    setQ(didYouMean);
                                                    update({ q: didYouMean });
                                                }}
                                                className="font-semibold text-primary hover:underline"
                                            >
                                                {didYouMean}
                                            </button>
                                            ?
                                        </p>
                                    )}
                                    {/* Inside a set, clear the filter term and stay
                                        put — a full reset would eject the user
                                        from the set they're looking at. */}
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        className="mt-4"
                                        onClick={inSet ? () => setQ('') : reset}
                                    >
                                        {inSet
                                            ? 'Clear filter'
                                            : 'Clear filters'}
                                    </Button>
                                </div>
                            ) : view === 'grid' ? (
                                <div className="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-4">
                                    {items.map((item) => (
                                        <CardTile
                                            key={item.id}
                                            item={item}
                                            returnTo={returnTo}
                                            canAdd={canAdd}
                                            gradingCompanies={gradingCompanies}
                                            wishlisted={wishlistedIds.includes(
                                                item.id,
                                            )}
                                            selecting={selecting}
                                            selected={selected.has(item.id)}
                                            onToggle={() =>
                                                toggleSelected(item.id)
                                            }
                                        />
                                    ))}
                                </div>
                            ) : (
                                <div className="divide-y divide-border overflow-hidden rounded-lg border border-border">
                                    {items.map((item) => (
                                        <ListRow
                                            key={item.id}
                                            item={item}
                                            returnTo={returnTo}
                                            canAdd={canAdd}
                                            gradingCompanies={gradingCompanies}
                                            wishlisted={wishlistedIds.includes(
                                                item.id,
                                            )}
                                            selecting={selecting}
                                            selected={selected.has(item.id)}
                                            onToggle={() =>
                                                toggleSelected(item.id)
                                            }
                                        />
                                    ))}
                                </div>
                            )}

                            <InfiniteFooter
                                pagination={pagination}
                                filters={filters}
                                hasItems={items.length > 0}
                                groupDefault={groupDefault}
                            />
                        </div>
                    </div>
                )}
            </div>
        </>
    );
}

function TilesView({
    mode,
    tiles,
    tileLanguages,
    filters,
    onChange,
}: {
    mode: 'brands' | 'series' | 'sets' | 'subsets' | 'cards';
    tiles: BrowseTile[];
    tileLanguages: string[];
    filters: CatalogFilters;
    onChange: (partial: Partial<CatalogFilters>) => void;
}) {
    return (
        <div>
            {(mode === 'series' || mode === 'sets') &&
                tileLanguages.length > 1 && (
                    <div className="mb-6 flex items-center gap-2">
                        <span className="text-sm text-muted-foreground">
                            Language
                        </span>
                        <Select
                            value={filters.language ?? ALL}
                            onValueChange={(v) =>
                                onChange({ language: v === ALL ? null : v })
                            }
                        >
                            <SelectTrigger size="sm" className="w-44">
                                <SelectValue placeholder="All languages" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value={ALL}>
                                    All languages
                                </SelectItem>
                                {tileLanguages.map((l) => (
                                    <SelectItem key={l} value={l}>
                                        {languageLabel(l)}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>
                )}

            {tiles.length === 0 ? (
                <div className="rounded-lg border border-dashed border-border py-20 text-center text-sm text-muted-foreground">
                    Nothing here yet.
                </div>
            ) : (
                <div className="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-4">
                    {tiles.map((tile) => (
                        <TileCard
                            key={`${tile.kind}-${tile.slug}`}
                            tile={tile}
                            onOpen={() =>
                                onChange(
                                    tile.kind === 'brand'
                                        ? { product_line: tile.slug }
                                        : tile.kind === 'series'
                                          ? { series: tile.slug }
                                          : tile.kind === 'set'
                                            ? { set: tile.slug }
                                            : tile.set_slug
                                              ? {
                                                    set: tile.set_slug,
                                                    subset: null,
                                                }
                                              : { subset: tile.slug },
                                )
                            }
                        />
                    ))}
                </div>
            )}
        </div>
    );
}

function TileCard({ tile, onOpen }: { tile: BrowseTile; onOpen: () => void }) {
    return (
        <button
            type="button"
            onClick={onOpen}
            className="group flex flex-col overflow-hidden rounded-lg border border-border bg-card text-left transition-colors hover:border-ring"
        >
            <div className="flex aspect-[4/3] items-center justify-center overflow-hidden bg-muted p-4">
                {tile.thumb ? (
                    <img
                        src={tile.thumb}
                        alt={tile.name}
                        loading="lazy"
                        className="size-full object-contain transition-transform group-hover:scale-105"
                    />
                ) : (
                    <span className="text-xs text-muted-foreground">
                        No image
                    </span>
                )}
            </div>
            <div className="space-y-0.5 p-3">
                <p className="truncate text-sm font-medium" title={tile.name}>
                    {tile.name}
                </p>
                <p className="text-xs text-muted-foreground">
                    {tile.kind === 'set' && tile.released_at
                        ? `${tile.released_at.slice(0, 4)} · `
                        : ''}
                    {tile.count.toLocaleString()}{' '}
                    {tile.kind === 'series' ? 'sets' : 'cards'}
                    {tile.kind === 'set' && tile.language
                        ? ` · ${languageLabel(tile.language)}`
                        : ''}
                </p>
            </div>
        </button>
    );
}

/**
 * Brand → series → set, the scope the search box works inside. Each rung is
 * narrowed by the one above it (the server sends only the chosen brand's series
 * and only that series' sets), and choosing one clears everything below it so a
 * stale set can't survive a brand change.
 *
 * These live next to the search box rather than in the filter rail because they
 * change what a search means, not just which of its results are shown.
 */
function ScopeBar({
    options,
    filters,
    onChange,
}: {
    options: CatalogFilterOptions;
    filters: CatalogFilters;
    onChange: (partial: Partial<CatalogFilters>) => void;
}) {
    const hasBrand = Boolean(filters.product_line);

    const rungs: {
        key: 'product_line' | 'series' | 'set';
        label: string;
        allLabel: string;
        opts: { value: string; label: string }[];
        disabled: boolean;
        clears: Partial<CatalogFilters>;
    }[] = [
        {
            key: 'product_line',
            label: 'Brand',
            allLabel: 'All brands',
            opts: options.product_lines.map((p) => ({
                value: p.slug,
                label: p.name,
            })),
            disabled: false,
            clears: { series: null, set: null, subset: null },
        },
        {
            key: 'series',
            label: 'Series',
            allLabel: hasBrand ? 'All series' : 'Pick a brand first',
            opts: options.series.map((s) => ({ value: s, label: s })),
            disabled: !hasBrand || options.series.length === 0,
            clears: { set: null, subset: null },
        },
        {
            key: 'set',
            label: 'Set',
            allLabel: hasBrand ? 'All sets' : 'Pick a brand first',
            opts: options.sets.map((s) => ({
                value: s.slug,
                label: setOptionLabel(s),
            })),
            disabled: !hasBrand || options.sets.length === 0,
            clears: { subset: null },
        },
    ];

    return (
        <div className="grid grid-cols-1 gap-2 sm:grid-cols-3">
            {rungs.map((rung) => (
                <div key={rung.key} className="space-y-1.5">
                    <label className="text-xs font-medium text-muted-foreground">
                        {rung.label}
                    </label>
                    <Combobox
                        options={[
                            { value: '', label: rung.allLabel },
                            ...rung.opts,
                        ]}
                        value={filters[rung.key] ?? ''}
                        onChange={(value) =>
                            onChange({
                                [rung.key]: value === '' ? null : value,
                                ...rung.clears,
                            })
                        }
                        placeholder={rung.allLabel}
                        searchPlaceholder={`Search ${rung.label.toLowerCase()}…`}
                        disabled={rung.disabled}
                        triggerClassName="h-10"
                    />
                </div>
            ))}
        </div>
    );
}

function FilterControls({
    options,
    filters,
    onChange,
    showOwnership = false,
}: {
    options: CatalogFilterOptions;
    filters: CatalogFilters;
    onChange: (partial: Partial<CatalogFilters>) => void;
    /** Show the "In a collection" ownership filter (logged-in users only). */
    showOwnership?: boolean;
}) {
    const selects: {
        key: keyof CatalogFilters;
        label: string;
        opts: { value: string; label: string }[];
        // Override the "clear" option's value/label (item_type opts back into
        // every type with an explicit 'all' rather than the null sentinel).
        allValue?: string;
        allLabel?: string;
        // Other filter keys to reset when this one changes (switching grader
        // invalidates a grade picked for the old one).
        clears?: (keyof CatalogFilters)[];
        // Brand / series / set aren't here — they're the search scope, and live
        // in the ScopeBar next to the search box.
    }[] = [
        {
            key: 'item_type',
            label: 'Type',
            allValue: 'all',
            allLabel: 'All types',
            opts: options.item_types.map((v) => ({
                value: v,
                label: ITEM_TYPE_LABELS[v] ?? humanize(v),
            })),
        },
        // Ownership — logged-in only. Clears to null (= all cards).
        ...(showOwnership
            ? [
                  {
                      key: 'owned' as keyof CatalogFilters,
                      label: 'Collection',
                      allLabel: 'All cards',
                      opts: [
                          { value: 'owned', label: OWNED_LABELS.owned },
                          { value: 'unowned', label: OWNED_LABELS.unowned },
                      ],
                  },
              ]
            : []),
        {
            key: 'rarity',
            label: 'Rarity',
            opts: options.rarities,
        },
        {
            key: 'variant',
            label: 'Variant',
            opts: options.variants.map((v) => ({
                value: v,
                label: humanize(v),
            })),
        },
        {
            key: 'edition',
            label: 'Edition',
            opts: options.editions.map((v) => ({
                value: v,
                label: v === 'first_edition' ? '1st Edition' : humanize(v),
            })),
        },
        {
            key: 'language',
            label: 'Language',
            opts: options.languages.map((v) => ({
                value: v,
                label: languageLabel(v),
            })),
        },
        {
            key: 'grading_company',
            label: 'Grader',
            opts: options.grading_companies.map((g) => ({
                value: g.slug,
                label: g.name,
            })),
            // Switching grader invalidates a grade picked for the old grader.
            clears: ['grade'],
        },
    ];

    return (
        <div className="space-y-4">
            {selects
                .filter((s) => s.opts.length > 0)
                .map((s) => {
                    // The "clear" entry: item_type opts back into every type with
                    // an explicit 'all'; every other filter clears to null via ''.
                    const clearVal = s.allValue ?? '';
                    const allLabel =
                        s.allLabel ?? `All ${s.label.toLowerCase()}`;
                    const clears = Object.fromEntries(
                        (s.clears ?? []).map((k) => [k, null]),
                    );

                    return (
                        <div key={s.key} className="space-y-1.5">
                            <label className="text-xs font-medium text-muted-foreground">
                                {s.label}
                            </label>
                            <Combobox
                                options={[
                                    { value: clearVal, label: allLabel },
                                    ...s.opts,
                                ]}
                                value={(filters[s.key] as string) || clearVal}
                                onChange={(value) =>
                                    onChange({
                                        [s.key]: value === '' ? null : value,
                                        ...clears,
                                    })
                                }
                                placeholder={allLabel}
                                searchPlaceholder={`Search ${s.label.toLowerCase()}…`}
                            />
                        </div>
                    );
                })}

            {/* Grade — only once a grader is chosen, scoped to grades it offers. */}
            {filters.grading_company && options.grades.length > 0 && (
                <div className="space-y-1.5">
                    <label className="text-xs font-medium text-muted-foreground">
                        Grade
                    </label>
                    <Combobox
                        options={[
                            { value: '', label: 'All grades' },
                            ...options.grades.map((g) => ({
                                value: String(g),
                                label: String(g),
                            })),
                        ]}
                        value={
                            filters.grade != null ? String(filters.grade) : ''
                        }
                        onChange={(value) =>
                            onChange({
                                grade: value === '' ? null : Number(value),
                            })
                        }
                        placeholder="All grades"
                        searchPlaceholder="Search grade…"
                    />
                </div>
            )}
        </div>
    );
}

function ActiveChips({
    filters,
    inSet,
    onClear,
    onReset,
}: {
    filters: CatalogFilters;
    /** Inside a set `q` filters the set's list rather than searching. */
    inSet?: boolean;
    onClear: (key: keyof CatalogFilters) => void;
    onReset: () => void;
}) {
    const chipLabel = (k: keyof CatalogFilters): string => {
        if (k === 'q') {
            return `${inSet ? 'Filter' : 'Search'}: ${filters.q}`;
        }

        if (k === 'grading_company') {
            return `Grader: ${String(filters.grading_company).toUpperCase()}`;
        }

        if (k === 'grade') {
            return `Grade: ${filters.grade}`;
        }

        if (k === 'owned') {
            return OWNED_LABELS[String(filters.owned)] ?? String(filters.owned);
        }

        return `${humanize(k)}: ${filters[k]}`;
    };

    const chips = ACTIVE_KEYS.filter((k) => filters[k]).map((k) => ({
        key: k,
        label: chipLabel(k),
    }));

    return (
        <div className="mb-4 flex flex-wrap items-center gap-2">
            {chips.map((chip) => (
                <Badge
                    key={chip.key}
                    variant="secondary"
                    className="gap-1 py-1"
                >
                    {chip.label}
                    <button
                        type="button"
                        onClick={() => onClear(chip.key)}
                        aria-label={`Clear ${chip.key}`}
                        className="ml-0.5 rounded-full hover:text-foreground"
                    >
                        <X className="size-3" />
                    </button>
                </Badge>
            ))}
            <Button
                variant="ghost"
                size="sm"
                onClick={onReset}
                className="h-auto p-1 text-xs"
            >
                Clear all
            </Button>
        </div>
    );
}

function ItemImage({
    item,
    className,
}: {
    item: CatalogItem;
    className?: string;
}) {
    if (!item.image_url) {
        return (
            <div
                className={cn(
                    'flex items-center justify-center bg-muted text-muted-foreground',
                    className,
                )}
            >
                <span className="text-xs">No image</span>
            </div>
        );
    }

    return (
        <CardFinish variant={finishOf(item)} className={className}>
            <img
                src={item.image_url}
                alt={item.name}
                loading="lazy"
                className="size-full object-contain"
            />
        </CardFinish>
    );
}

/**
 * The printing this row is, named on BOTH halves of a pair.
 *
 * "Normal" used to be shown as nothing at all, which is fine for a card with one
 * printing and misleading for one with two: the foil said "Foil" and its sibling
 * said nothing, so a listing of Lorcana's normal/foil pairs looked like every
 * card was in the catalog twice. They share a name, a number and an image —
 * catalogs publish one scan per card — so the label is the only thing telling
 * them apart.
 *
 * Only when there is something to distinguish. A card with one printing needs no
 * "Normal" badge, and stamping one on every card in the catalog would be noise.
 */
function VariantBadges({ item }: { item: CatalogItem }) {
    const printings = item.variants_count ?? 0;
    const hasSiblings = printings > 1;
    const isBase = item.attributes?.parallel
        ? false
        : (item.variant ?? 'normal') === 'normal';
    const label =
        printingName(item) ??
        (item.vertical?.slug === 'collectibles' ? 'Base' : 'Normal');
    const run = printRun(item);

    return (
        <div className="flex flex-wrap gap-1">
            {item.rarity && (
                <Badge variant="secondary" className="text-[10px]">
                    {item.rarity}
                </Badge>
            )}
            {(hasSiblings || !isBase) && (
                <Badge
                    variant={isBase ? 'outline' : 'default'}
                    className="text-[10px]"
                >
                    {run ? `${label} ${run}` : label}
                </Badge>
            )}
            {hasSiblings && (
                <Badge variant="outline" className="text-[10px]">
                    {printings} printings
                </Badge>
            )}
        </div>
    );
}

function AddButton({
    item,
    gradingCompanies,
    className,
}: {
    item: CatalogItem;
    gradingCompanies: GradingCompanyOption[];
    className?: string;
}) {
    return (
        <AddToCollectionDialog
            catalogItemIds={[item.id]}
            gradingCompanies={gradingCompanies}
            postOptions={{ preserveScroll: true, reset: ['items'] }}
            trigger={
                <button
                    type="button"
                    aria-label={`Add ${item.name} to collection`}
                    title="Add to collection"
                    className={cn(
                        'flex size-8 items-center justify-center rounded-full bg-background/85 text-foreground ring-1 ring-border backdrop-blur transition-colors hover:bg-primary hover:text-primary-foreground hover:ring-primary',
                        className,
                    )}
                >
                    <Plus className="size-4" />
                </button>
            }
        />
    );
}

/**
 * Selection state shared by the grid tile and the list row. While selecting,
 * the card body toggles instead of opening the card, and the per-card add/heart
 * buttons step aside for a checkbox — the bulk bar owns those actions.
 */
type Selectable = {
    selecting: boolean;
    selected: boolean;
    onToggle: () => void;
};

function CardTile({
    item,
    returnTo,
    canAdd,
    gradingCompanies,
    wishlisted,
    selecting,
    selected,
    onToggle,
}: {
    item: CatalogItem;
    returnTo: string;
    canAdd: boolean;
    gradingCompanies: GradingCompanyOption[];
    wishlisted: boolean;
} & Selectable) {
    const body = (
        <>
            <div className="aspect-[3/4] overflow-hidden bg-muted">
                <ItemImage
                    item={item}
                    className="size-full object-contain transition-transform group-hover:scale-105"
                />
            </div>
            <div className="space-y-1.5 p-3">
                <p
                    className="truncate text-sm font-medium"
                    title={item.display_name ?? item.name}
                >
                    {item.display_name ?? item.name}
                </p>
                <p
                    className="truncate text-xs text-muted-foreground"
                    title={item.set?.name ?? undefined}
                >
                    {item.set?.name}
                    {item.number ? ` · ${item.number}` : ''}
                </p>
                {item.market_value && <PriceTag value={item.market_value} />}
                <VariantBadges item={item} />
            </div>
        </>
    );

    return (
        <div
            className={cn(
                'group relative overflow-hidden rounded-lg border bg-card transition-colors',
                selected
                    ? 'border-primary ring-2 ring-primary/40'
                    : 'border-border hover:border-ring',
            )}
        >
            {selecting ? (
                // Click anywhere on the card to toggle it. The checkbox below is
                // the labelled control — this is the mouse convenience.
                <div onClick={onToggle} className="block cursor-pointer">
                    {body}
                </div>
            ) : (
                <Link href={`${cardHref(item)}${returnTo}`} className="block">
                    {body}
                </Link>
            )}
            {selecting ? (
                <Checkbox
                    checked={selected}
                    onCheckedChange={onToggle}
                    aria-label={`Select ${item.display_name ?? item.name}`}
                    className="absolute top-2 left-2 size-5 bg-background/85 backdrop-blur"
                />
            ) : (
                canAdd && (
                    <div className="absolute top-2 right-2 flex gap-1.5">
                        <WishlistButton
                            catalogItemId={item.id}
                            wishlisted={wishlisted}
                        />
                        <AddButton
                            item={item}
                            gradingCompanies={gradingCompanies}
                        />
                    </div>
                )
            )}
        </div>
    );
}

function ListRow({
    item,
    returnTo,
    canAdd,
    gradingCompanies,
    wishlisted,
    selecting,
    selected,
    onToggle,
}: {
    item: CatalogItem;
    returnTo: string;
    canAdd: boolean;
    gradingCompanies: GradingCompanyOption[];
    wishlisted: boolean;
} & Selectable) {
    const body = (
        <>
            <div className="h-16 w-12 shrink-0 overflow-hidden rounded bg-muted">
                <ItemImage item={item} className="size-full object-contain" />
            </div>
            <div className="min-w-0 flex-1">
                <p className="truncate text-sm font-medium">
                    {item.display_name ?? item.name}
                </p>
                <p className="text-xs text-muted-foreground">
                    {item.set?.name}
                    {item.number ? ` · ${item.number}` : ''}
                    {item.language ? ` · ${languageLabel(item.language)}` : ''}
                </p>
                <div className="mt-1">
                    <VariantBadges item={item} />
                </div>
            </div>
            {item.market_value && (
                <PriceTag value={item.market_value} className="shrink-0" />
            )}
        </>
    );

    return (
        <div
            className={cn(
                'flex items-center bg-card hover:bg-accent/40',
                selected && 'bg-primary/5',
            )}
        >
            {selecting && (
                <Checkbox
                    checked={selected}
                    onCheckedChange={onToggle}
                    aria-label={`Select ${item.display_name ?? item.name}`}
                    className="ml-3 shrink-0"
                />
            )}
            {selecting ? (
                <div
                    onClick={onToggle}
                    className="flex min-w-0 flex-1 cursor-pointer items-center gap-3 p-3"
                >
                    {body}
                </div>
            ) : (
                <Link
                    href={`${cardHref(item)}${returnTo}`}
                    className="flex min-w-0 flex-1 items-center gap-3 p-3"
                >
                    {body}
                </Link>
            )}
            {!selecting && canAdd && (
                <div className="flex items-center gap-1.5 pr-3">
                    <WishlistButton
                        catalogItemId={item.id}
                        wishlisted={wishlisted}
                    />
                    <AddButton
                        item={item}
                        gradingCompanies={gradingCompanies}
                    />
                </div>
            )}
        </div>
    );
}

function InfiniteFooter({
    pagination,
    filters,
    hasItems,
    groupDefault,
}: {
    pagination: Pagination;
    filters: CatalogFilters;
    hasItems: boolean;
    groupDefault: boolean;
}) {
    if (pagination.has_more) {
        return (
            <WhenVisible
                always
                buffer={400}
                params={{
                    only: ['items', 'pagination'],
                    data: {
                        ...buildQuery(filters, groupDefault),
                        page: pagination.page + 1,
                    },
                    preserveUrl: true,
                }}
                fallback={null}
            >
                <div className="flex items-center justify-center gap-2 py-10 text-sm text-muted-foreground">
                    <Spinner className="size-4" />
                    Loading more…
                </div>
            </WhenVisible>
        );
    }

    if (hasItems && pagination.total > pagination.per_page) {
        return (
            <p className="py-10 text-center text-sm text-muted-foreground">
                That's all {pagination.total.toLocaleString()} items.
            </p>
        );
    }

    return null;
}
