import assert from 'node:assert/strict';
import { test } from 'node:test';
import { parallelSwatch, printingName, printRun } from './printing.ts';

test('a collectible is called by its parallel', () => {
    const gold = { attributes: { parallel: 'Gold Refractor', print_run: 50 } };

    assert.equal(printingName(gold), 'Gold Refractor');
    assert.equal(printRun(gold), '/50');
});

test('a trading card is called by its variant', () => {
    assert.equal(printingName({ variant: 'reverse_holo' }), 'Reverse Holo');
    assert.equal(printingName({ attributes: { variant: 'normal' } }), 'Normal');
});

test('a base collectible states no printing', () => {
    const base = { variant: null, attributes: { manufacturer: 'Topps' } };

    assert.equal(printingName(base), null);
    assert.equal(printRun(base), null);
    assert.equal(parallelSwatch(base), null);
});

test('a one of one is written 1/1', () => {
    assert.equal(
        printRun({ attributes: { parallel: 'Superfractor', print_run: 1 } }),
        '1/1',
    );
});

test('swatches use every colour in the name', () => {
    const swatch = (parallel: string) =>
        parallelSwatch({ attributes: { parallel } }) ?? '';

    assert.match(swatch('Yellow and Green Raywave'), /#f2ce2e.*#2fa35a/);
    assert.match(swatch('Purple/Yellow/Blue'), /#7e4bc4.*#f2ce2e.*#2f6fde/);
    assert.notEqual(swatch('Red Refractor'), swatch('Blue Refractor'));
    assert.match(swatch('Prism Refractor'), /#f7b8c4/);
});
