"""Turn a Topps checklist PDF and odds PDF into the JSON catalog:import-topps reads.

    python scripts/topps/build_set.py chrome-disney-2025 --pdfs _checklists

Topps publishes the PDFs at topps.com/pages/checklists and pages/odds. Download
them by hand (their terms do not allow automated downloads) and keep them out of
the repo. Needs PyMuPDF (pip install pymupdf).

What a set is made of (which odds heading belongs to which checklist heading,
which file is which) lives in products.py. The script refuses to write when an
odds row matches no insert, an insert has no odds, a card row cannot be placed,
or a card appears twice, because each of those is a page it misread.

Print runs come from three places, in this order: the odds sheet's own "/50", the
`runs` ladder in products.py, and nothing. Where the pack odds allow, a run from
the ladder is checked against them:

    run = packs made / (odds x cards in the insert)

with "packs made" taken from a base parallel whose run is known. A box type's
odds only compare within that box type, and something found in one box type only
is compared with a parallel that also is.
"""

from __future__ import annotations

import argparse
import json
import re
import sys
from pathlib import Path
from statistics import median

import pymupdf

from products import PRODUCTS

ROOT = Path(__file__).resolve().parents[2]
SMALL = {'and', 'of', 'the', 'a', 'upon', 'or'}
# How far a run worked out from the odds may sit from the one we were told.
TOLERANCE = 0.2


class Misread(Exception):
    pass


def tidy(text: str) -> str:
    return re.sub(r'\s+', ' ', text.replace('\u00ae', '').replace('\u2122', '')).strip()


def fold(text: str) -> str:
    return re.sub(r'[^a-z0-9]+', ' ', text.lower().replace("'", '')).strip()


# --- checklist ------------------------------------------------------------


def lines(path: Path):
    """Every printed line as (page, y, [(x, text), ...]) in reading order."""
    for number, page in enumerate(pymupdf.open(path), 1):
        spans = [
            (span['origin'][1], span['origin'][0], span['text'])
            for block in page.get_text('dict')['blocks']
            for line in block.get('lines', [])
            for span in line['spans']
            if span['text'].strip()
        ]
        row: list = []
        for y, x, text in sorted(spans):
            if row and y - row[0][0] > 1.5:
                yield number, row[0][0], sorted((c[1], c[2].strip()) for c in row)
                row = []
            row.append((y, x, text))
        if row:
            yield number, row[0][0], sorted((c[1], c[2].strip()) for c in row)


CODE = re.compile(r'^(\d{1,3}|[A-Z0-9&]{1,6}-[A-Z0-9]{1,5})$')


def join_names(names: list[str]) -> str:
    """Topps' own way of writing several subjects: "Elsa, Moana and Mirabel"."""
    names = [n for i, n in enumerate(names) if n not in names[:i]]

    return names[0] if len(names) == 1 else ', '.join(names[:-1]) + ' and ' + names[-1]


def read_checklist(path: Path, product: dict) -> dict[str, list[dict]]:
    """Heading => cards, for the headings products.py knows."""
    fixes = product.get('fixes', {})
    known = {fold(h): h for h in product['sections']}
    ignored = {fold(h) for h in product.get('ignore', [])}
    sections: dict[str, list[dict]] = {}
    current = product.get('opens_with')
    waiting: list[str] = []
    last = None

    if current:
        sections[current] = []

    for page, y, cells in lines(path):
        first = cells[0][1]
        where = f'{path.name} p{page} y{y:.0f}: {cells}'

        if first in ('Card Number', 'Artist Name') or re.search(product.get('skip', r'(?!)'), first):
            continue

        if fold(first) in known and len(cells) == 1:
            current, last = known[fold(first)], None
            sections.setdefault(current, [])
            continue

        if fold(first) in ignored:
            current = None
            continue

        if current is None:
            continue

        if not CODE.match(first):
            signer = product['sections'][current].get('layout') == 'signer' and 'signer_x' in product
            # A cell too long for its column. The franchise is set above its
            # row's last line, a name below its first.
            if len(cells) == 1 and cells[0][0] > (product['signer_x'][1] if signer else product['franchise_x']):
                waiting.append(first)
            elif len(cells) == 1 and last is not None and cells[0][0] > product['name_x']:
                last['cells'][1] = (last['cells'][1][0], last['cells'][1][1] + ' ' + first)
            else:
                raise Misread(f'cannot place {where}')
            continue

        cells = [(x, fixes.get(t, t)) for x, t in cells]
        flat = []
        for x, t in cells:
            # A fix that splits a cell puts the second part in the character column.
            flat += [(x, t[0]), *((product['signer_x'][0], part) for part in t[1:] if part)] \
                if isinstance(t, tuple) else [(x, t)]

        if waiting:
            x, t = flat[-1]
            flat[-1] = (x, ' '.join([*waiting, t]))
            waiting = []

        last = {'code': first, 'cells': flat, 'where': where}
        sections[current].append(last)

    if waiting:
        raise Misread(f'left over: {waiting}')

    return {h: merge([describe(r, product, h) for r in rows]) for h, rows in sections.items()}


def describe(row: dict, product: dict, heading: str) -> dict:
    """Name the columns of one row, by where they sit on the page."""
    layout = product['sections'][heading].get('layout', 'name')
    cells = [(x, tidy(t)) for x, t in row['cells'][1:]]
    card = {'number': row['code'], 'name': None, 'franchise': None, 'character': None}
    edges = product.get('signer_x')

    if layout == 'signer':
        # Code | first | last | character | property. A mononym leaves a gap, so
        # the columns are told apart by position.
        if edges is None:
            card['name'], card['character'] = cells[0][1], cells[1][1]
        else:
            character_x, property_x = edges
            card['name'] = ' '.join(t for x, t in cells if x < character_x)
            card['character'] = ' '.join(t for x, t in cells if character_x <= x < property_x) or None
            card['franchise'] = ' '.join(t for x, t in cells if x >= property_x) or None
            if not card['name']:
                card['name'], card['character'] = card['character'], None
    elif layout == 'pair':
        card['name'] = join_names([t for _, t in cells])
    else:
        if len(cells) not in (1, 2, 3):
            raise Misread(f'cannot name {row["where"]}')
        card['name'] = cells[0][1]
        # The third column is "DEBUT" or a baseball division.
        card['franchise'] = cells[1][1] if len(cells) > 1 else None

    if not card['name']:
        raise Misread(f'no name in {row["where"]}')

    return card


def merge(cards: list[dict]) -> list[dict]:
    """A card with several subjects is listed once per subject under one code."""
    out: dict[str, dict] = {}
    people: dict[str, dict[str, list[str]]] = {}

    for card in cards:
        who = people.setdefault(card['number'], {'name': [], 'character': [], 'franchise': []})
        for field in who:
            if card[field]:
                who[field].append(card[field])
        out.setdefault(card['number'], card)

    for number, card in out.items():
        for field, values in people[number].items():
            card[field] = join_names(values) if values else None

    return list(out.values())


# --- odds -----------------------------------------------------------------


def read_odds(path: Path) -> tuple[list[str], list[tuple[str, list[str]]]]:
    """Box types, and (parallel, odds per box type) for every row of the table."""
    boxes: list[str] = []
    rows = []

    for page in pymupdf.open(path):
        words = page.get_text('words')

        def cell(box) -> str:
            x0, y0, x1, y1 = box
            inside = [w for w in words if x0 <= (w[0] + w[2]) / 2 <= x1 and y0 <= (w[1] + w[3]) / 2 <= y1]

            return tidy(' '.join(w[4] for w in sorted(inside, key=lambda w: (w[5], w[6], w[7]))))

        for table in page.find_tables().tables:
            for row in table.rows:
                cells = [cell(c) if c else '' for c in row.cells]
                if cells[0] in ('Cards', 'Component Description'):
                    boxes = [re.sub(r'\s*Pack Odds$', '', c, flags=re.I) or 'Pack' for c in cells[1:]]
                elif cells[0]:
                    rows.append((cells[0], cells[1:]))

    return boxes, rows


def packs(odds: str) -> float | None:
    """How many packs per hit: "1:1,628" is 1628."""
    odds = re.sub(r'^0?(\d+):(\d+):00$', r'\1:\2', odds)  # "01:14:00", a spreadsheet's idea of 1:14
    m = re.fullmatch(r'1:([\d,]+)', odds)

    return float(m[1].replace(',', '')) if m else None


def parallel_name(text: str, spelling: dict[str, str]) -> str:
    """ "GOLD REFRACTOR" and "Gold Refractor Parallel" are both "Gold Refractor"."""
    text = re.sub(r'\s+Parallel$', '', text, flags=re.I)

    if text.isupper() or re.fullmatch(r'[A-Z0-9 \-]*\d+TH[A-Z0-9 \-]*', text):
        words = text.lower().split()
        text = ' '.join(w if i and w in SMALL else re.sub(r'(^|-)([a-z])', lambda m: m[1] + m[2].upper(), w)
                        for i, w in enumerate(words))

    text = re.sub(r'\b(Refractor|Diamond)s\b', r'\1', text)

    return spelling.get(text, text)


def assign_odds(rows, product: dict) -> dict[str, list[dict]]:
    """Heading => its printings in sheet order, each with name, run and odds."""
    prefixes = []
    for heading, section in product['sections'].items():
        odds = section['odds']
        for prefix in [odds] if isinstance(odds, str) else odds:
            prefixes.append((prefix, heading))
    prefixes.sort(key=lambda p: -len(p[0]))
    skip = [fold(s) for s in product.get('ignore_odds', [])]
    out: dict[str, list[dict]] = {h: [] for h in product['sections']}

    for label, odds in rows:
        if any(fold(label).startswith(s) for s in skip):
            continue

        for prefix, heading in prefixes:
            if label == prefix or re.match(re.escape(prefix) + r'(\s*-)?\s', label, re.I):
                rest = re.sub(r'^\s*-?\s*', '', label[len(prefix):])
                break
        else:
            if product.get('only_listed_odds'):
                continue
            raise Misread(f'no insert for odds row "{label}"')

        rest = re.sub(r'\s*\([^)]*EXCLUSIVE\)', '', rest, flags=re.I)
        run = None
        if m := re.search(r'\s*/(\d+)$|\s*\b1/1$', rest):
            run = int(m[1]) if m[1] else 1
            rest = rest[:m.start()]

        out[heading].append({'name': parallel_name(rest, product.get('spelling', {})), 'run': run, 'odds': odds})

    return out


# --- the set --------------------------------------------------------------


def build(slug: str, pdfs: Path) -> tuple[dict, list[str]]:
    product = PRODUCTS[slug]
    notes: list[str] = []
    boxes, rows = read_odds(pdfs / product['odds_file'])
    printings = assign_odds(rows, product)
    borrowed = product.get('cards_from')
    cards = {'BASE': borrowed_base(borrowed)} if borrowed else read_checklist(pdfs / product['checklist'], product)
    out_path = ROOT / 'database/data/topps' / product['file']
    before = {(s['key'], c['number']): c for s in json.loads(out_path.read_text('utf-8'))['subsets']
              for c in s['cards']} if product.get('keep_names') and out_path.exists() else {}

    anchors = make_anchors(printings, cards, product, boxes)
    subsets = []

    for heading, section in product['sections'].items():
        found = cards.get(heading) or []
        if len(found) != section['count']:
            raise Misread(f'{heading}: read {len(found)} cards, expected {section["count"]}')
        if not printings[heading]:
            if section['odds']:
                raise Misread(f'{heading}: no odds')
            notes.append(f'{section["name"]}: not on the odds sheet, so only the plain version is known')

        subset: dict = {'key': section['key'], 'name': section['name']}
        for flag in ('autograph', 'memorabilia'):
            if section.get(flag):
                subset[flag] = True

        base, parallels = None, []
        scale = proportion(printings[heading], len(found), anchors, product, section)
        for p in printings[heading]:
            is_base = plainest(p, section)
            run = told(p, product, section)
            seen = estimate(p['odds'], len(found), anchors)

            # Topps' own number stands. One of ours has to agree with the odds.
            if run and run > 1 and seen and not p['run'] and abs(seen / scale - run) / run > TOLERANCE:
                notes.append(f'{section["name"]} / {p["name"] or "Base"}: expected /{run}, odds suggest about '
                             f'{seen / scale:.0f}, so none is recorded')
                run = None
            elif not run and not is_base and p['name'] not in product.get('unnumbered', []):
                notes.append(f'{section["name"]} / {p["name"]}: no print run known'
                             + (f', odds suggest about {seen / scale:.0f}' if seen else ''))

            entry = {'name': p['name'], 'odds': {b: o for b, o in zip(boxes_as_keys(boxes), p['odds']) if packs(o) or 'BOX' in o}}
            if run:
                entry['print_run'] = run
            if is_base:
                base = entry
            else:
                parallels.append(entry)

        if base is None and not section.get('implied_base'):
            # The plainest version is itself a named parallel ("Gold Refractor").
            subset['no_base'] = True
        elif base is not None:
            finish = re.sub(r'\bBase\b', '', base['name']).strip()
            if finish:
                subset['base_finish'] = finish
            if base.get('print_run'):
                subset['print_run'] = base['print_run']
            subset['odds'] = base['odds']

        names = [p['name'] for p in parallels]
        if len(set(names)) != len(names):
            raise Misread(f'{heading}: a parallel is listed twice in {names}')

        subset['parallels'] = parallels
        subset['cards'] = [finish_card(c, section, before) for c in found]
        subsets.append(subset)

    seen_cards: dict = {}
    for s in subsets:
        for c in s['cards']:
            for p in ([] if s.get('no_base') else [None]) + [p['name'] for p in s['parallels']]:
                key = (c['number'], c['name'], bool(s.get('autograph')), bool(s.get('memorabilia')), p)
                if key in seen_cards:
                    raise Misread(f'{key} is in both {seen_cards[key]} and {s["name"]}')
                seen_cards[key] = s['name']

    return {'brand': 'Topps', 'source': product['source'], 'set': product['set'], 'subsets': subsets}, notes


def finish_card(card: dict, section: dict, before: dict) -> dict:
    card = dict(card)
    if card['number'].startswith('TR0N-'):
        card['number'] = card['number'].replace('TR0N', 'TRON')  # a zero in Topps' own PDF
    card['name'] += section.get('suffix', '')

    if section.get('franchise') and not card['franchise']:
        card['franchise'] = section['franchise']

    # The name is part of a card's identity, so a set that is already live keeps
    # the names it went live with.
    if old := before.get((section['key'], card['number'])):
        card['name'], card['franchise'] = old['name'], old.get('franchise') or card['franchise']

    return {k: v for k, v in card.items() if v}


def borrowed_base(file: str) -> list[dict]:
    data = json.loads((ROOT / 'database/data/topps' / file).read_text('utf-8'))
    base = next(s for s in data['subsets'] if s['key'] == 'base')

    return [{'number': c['number'], 'name': c['name'], 'franchise': c.get('franchise'), 'character': None}
            for c in base['cards']]


def boxes_as_keys(boxes: list[str]) -> list[str]:
    return [re.sub(r'[^a-z0-9]+', '_', b.lower()).strip('_') for b in boxes]


def ladder(name: str, product: dict, section: dict) -> int | None:
    runs = section['ladder'] if 'ladder' in section else product.get('ladder', {})

    return runs.get(name) or (1 if re.search(r'superfractor|foilfractor|padparadscha', name, re.I) else None)


def plainest(p: dict, section: dict) -> bool:
    return p['name'] in section.get('base', ['', 'Base', 'Refractor Base', 'Base Refractor'])


def told(p: dict, product: dict, section: dict) -> int | None:
    return p['run'] or section.get('runs', {}).get(p['name'] or 'Base') \
        or (None if plainest(p, section) else ladder(p['name'], product, section))


def proportion(rows, count, anchors, product, section) -> float:
    """How far this insert's odds as a whole sit from the base set's.

    Autographs go into packs at their own rate, so a whole insert can read 0.8 of
    its print runs while 50, 25, 10 and 5 keep their proportions. Beyond half or
    double it is a misread, not a rate, and is left to fail the check.
    """
    ratios = [estimate(p['odds'], count, anchors) / told(p, product, section) for p in rows
              if told(p, product, section) and estimate(p['odds'], count, anchors)]
    middle = median(ratios) if ratios else 1

    return middle if 0.5 < middle < 2 else 1


def make_anchors(printings, cards, product, boxes):
    """Packs made per box type, from the base parallels named in products.py."""
    anchors = []
    for name in product.get('anchors', []):
        p = next(p for p in printings[product['base']] if p['name'] == name)
        run = p['run'] or product['sections'][product['base']]['runs'][name]
        sold_in = frozenset(i for i, o in enumerate(p['odds']) if packs(o))
        n = len(cards[product['base']])
        anchors.append((sold_in, {i: packs(p['odds'][i]) * n * run for i in sold_in}))

    return anchors


def estimate(odds: list[str], count: int, anchors) -> float | None:
    """The run these odds imply, using a parallel sold in the same boxes."""
    sold_in = frozenset(i for i, o in enumerate(odds) if packs(o))
    for boxes, made in anchors:
        if sold_in and sold_in == boxes:
            i = min(sold_in)
            # Odds this short are rounded too hard to say anything.
            return made[i] / (packs(odds[i]) * count) if packs(odds[i]) >= 4 else None

    return None


def main() -> int:
    args = argparse.ArgumentParser(description=__doc__.split('\n')[0])
    args.add_argument('set', choices=[*PRODUCTS, 'all'])
    args.add_argument('--pdfs', type=Path, default=ROOT / '_checklists')
    args.add_argument('--check', action='store_true', help='report only, write nothing')
    args = args.parse_args()
    failed = False

    for slug in PRODUCTS if args.set == 'all' else [args.set]:
        try:
            data, notes = build(slug, args.pdfs)
        except Misread as e:
            print(f'{slug}: STOPPED, {e}')
            failed = True
            continue

        cards = sum(len(s['cards']) for s in data['subsets'])
        rows = sum(len(s['cards']) * (len(s['parallels']) + (not s.get('no_base'))) for s in data['subsets'])
        print(f'{slug}: {len(data["subsets"])} inserts, {cards} cards, {rows} printings, {len(notes)} notes')
        for note in notes:
            print('   ', note)

        if not args.check:
            path = ROOT / 'database/data/topps' / PRODUCTS[slug]['file']
            path.write_text(json.dumps(data, ensure_ascii=False, indent=2) + '\n', 'utf-8', newline='\n')

    return 1 if failed else 0


if __name__ == '__main__':
    sys.stdout.reconfigure(encoding='utf-8')
    raise SystemExit(main())
