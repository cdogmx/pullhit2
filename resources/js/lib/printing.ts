/** The parts of a catalog item that say which printing it is. */
export type PrintingFields = {
    variant?: string | null;
    attributes?: Record<string, string | number | null>;
};

const humanize = (value: string): string =>
    value.replace(/_/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase());

/**
 * What to call this printing: a collectible's parallel ("Gold Refractor"), or a
 * trading card's variant ("Reverse Holo"). Null when it states neither, which
 * for a collectible means the base card.
 */
export function printingName(item: PrintingFields): string | null {
    const parallel = item.attributes?.parallel;

    if (parallel) {
        return String(parallel);
    }

    const variant = item.attributes?.variant ?? item.variant;

    return variant ? humanize(String(variant)) : null;
}

/** The print run as collectors write it: "/50", or "1/1". Null when unstated. */
export function printRun(item: PrintingFields): string | null {
    const run = Number(item.attributes?.print_run ?? 0);

    if (!run) {
        return null;
    }

    return run === 1 ? '1/1' : `/${run}`;
}

const COLOURS: Record<string, string> = {
    aqua: '#5fd3d6',
    black: '#1f1f23',
    blue: '#2f6fde',
    gold: '#d9a520',
    green: '#2fa35a',
    magenta: '#d13a9a',
    orange: '#ef7d1a',
    padparadscha: '#f48a72',
    pearl: '#ece7dc',
    pink: '#f28bb6',
    purple: '#7e4bc4',
    red: '#d0302f',
    rose: '#d98f86',
    superfractor: '#d9a520',
    foilfractor: '#d9a520',
    teal: '#1f8f8a',
    white: '#f4f4f5',
    yellow: '#f2ce2e',
};

/** An uncoloured finish still shines, so it gets a pale rainbow. */
const RAINBOW = ['#f7b8c4', '#f8e3a1', '#b9e8c4', '#b3d9f7', '#d9c2f2'];

/**
 * A background for a parallel we have no photo of, from the colours in its name.
 * Null for a printing with no parallel, whose colour we do not know.
 */
export function parallelSwatch(item: PrintingFields): string | null {
    const parallel = item.attributes?.parallel;

    if (!parallel) {
        return null;
    }

    const found = String(parallel)
        .toLowerCase()
        .split(/[^a-z]+/)
        .flatMap((word) => (COLOURS[word] ? [COLOURS[word]] : []));

    if (found.length === 0) {
        return `linear-gradient(135deg, ${RAINBOW.join(', ')})`;
    }

    if (found.length > 1) {
        const step = 100 / found.length;
        const stops = found.map(
            (c, i) => `${c} ${i * step}% ${(i + 1) * step}%`,
        );

        return `linear-gradient(135deg, ${stops.join(', ')})`;
    }

    // One colour, with a highlight so it reads as foil rather than a flat chip.
    return `linear-gradient(135deg, ${found[0]} 30%, color-mix(in srgb, ${found[0]} 55%, white) 50%, ${found[0]} 70%)`;
}
