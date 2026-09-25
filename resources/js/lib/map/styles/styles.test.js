import {describe, expect, it} from 'vitest';
import {contrastingTextColor, tint} from '@/lib/map/styles/colors';
import {cartesian} from '@/lib/map/styles/cartesian';
import {createBorderKeyframes, createKeyframes, cycleDuration} from '@/lib/map/styles/keyframes';
import {buildGroupStyles} from '@/lib/map/styles/groupStyles';
import {buildMultiGroupStyles} from '@/lib/map/styles/multiGroupStyles';

const groups = [
    {id: 1, color: 'C4452F', subGroups: [{id: 11}, {id: 12}]},
    {id: 2, color: '2F6FC4', subGroups: [{id: 21}]},
    {id: 3, color: 'F2E8A0', subGroups: [{id: 31}]}
];

const subGroupToFamily = new Map();
groups.forEach(group => group.subGroups.forEach(sub => subGroupToFamily.set(sub.id, group)));

describe('contrastingTextColor', () => {
    it('picks black on light and white on dark', () => {
        expect(contrastingTextColor('F2E8A0')).toBe('#000000');
        expect(contrastingTextColor('2F6FC4')).toBe('#ffffff');
    });

    it('accepts a colour with or without its hash', () => {
        expect(contrastingTextColor('#F2E8A0')).toBe(contrastingTextColor('F2E8A0'));
    });
});

describe('tint', () => {
    it('blends towards the resting fill', () => {
        // A stronger blend lands nearer the base colour than a weaker one.
        expect(tint('C4452F', 0.666)).not.toBe(tint('C4452F', 0.333));
        expect(tint('C4452F', 0)).toBe('#c4452f');
    });
});

describe('cartesian', () => {
    it('enumerates every combination, in order', () => {
        expect(cartesian([[1, 2], ['a', 'b']]))
            .toEqual([[1, 'a'], [1, 'b'], [2, 'a'], [2, 'b']]);
    });

    it('grows multiplicatively with each group', () => {
        expect(cartesian([[1, 2, 3], [1, 2], [1, 2]])).toHaveLength(12);
    });

    it('has exactly one empty combination for no inputs', () => {
        expect(cartesian([])).toEqual([[]]);
    });
});

describe('keyframes', () => {
    it('holds each colour flat before fading to the next', () => {
        const css = createKeyframes('k', ['#ff0000', '#00ff00']);

        // Two stops per colour, plus a closing stop back at the first.
        expect(css.match(/%\s*\{/g)).toHaveLength(5);
        expect(css).toMatch(/^@keyframes k \{/);
        expect(css).toMatch(/100% \{ background-color: #ff0000/);
    });

    it('applies an alpha suffix to every colour', () => {
        const css = createKeyframes('k', ['#ff0000'], '7F');

        expect(css.match(/#ff00007F/g).length).toBeGreaterThan(1);
    });

    it('animates one named property for borders', () => {
        const css = createBorderKeyframes('k', ['#ff0000', '#00ff00'], 'border-color');

        expect(css).toContain('border-color: #00ff00;');
        expect(css).not.toContain('background-color');
    });

    it('lengthens the cycle with each extra colour', () => {
        expect(cycleDuration(2)).toBeCloseTo(cycleDuration(1) * 2, 10);
    });
});

describe('buildGroupStyles', () => {
    const css = buildGroupStyles(groups);

    it('returns nothing when there are no groups', () => {
        expect(buildGroupStyles([])).toBe('');
        expect(buildGroupStyles(null)).toBe('');
    });

    it('paints a whole family when the family is active', () => {
        expect(css).toContain('.active-g1 path.g1');
    });

    it('paints every family under the show-all switch', () => {
        expect(css).toContain('.active-g-all path.g1');
    });

    it('paints a subgroup more strongly than its family', () => {
        expect(css).toContain('.active-sg11 path.g1.sg11');
    });

    it('gives the hovered territory the full colour', () => {
        expect(css).toContain('.active-g1 path.g1:hover { fill: #C4452F }');
    });

    it('themes the tooltip to match, with legible text', () => {
        expect(css).toContain('.tooltip.g1 .state-name .territory-name');
        expect(css).toContain('color: #ffffff');
    });
});

describe('buildMultiGroupStyles', () => {
    it('returns nothing when no territory spans several groups', () => {
        expect(buildMultiGroupStyles({multiGroups: [], groups, subGroupToFamily}))
            .toEqual({patterns: [], css: ''});
    });

    const {patterns, css} = buildMultiGroupStyles({
        multiGroups: [[11, 21]],
        groups,
        subGroupToFamily
    });

    it('builds a pattern for every combination of highlight states', () => {
        // Two groups, each idle / family-active / subgroup-active, less the
        // full-colour pattern which is keyed separately.
        const keys = patterns.map(p => p.key);

        expect(keys).toContain('d-d');
        expect(keys).toContain('g1-d');
        expect(keys).toContain('sg1-sg2');
        expect(keys).toContain('t1-t2');
    });

    it('gives each pattern one stripe per group', () => {
        const stripes = patterns.find(p => p.key === 'sg1-sg2');

        expect(stripes.colors).toHaveLength(2);
        expect(stripes.patternWidth).toBe(stripes.colors.length * stripes.stripeWidth);
    });

    it('references its patterns by id from the stylesheet', () => {
        for (const pattern of patterns) {
            expect(css).toContain(`url(#mg-${pattern.key})`);
        }
    });

    it('matches the show-all switch as well as a single active family', () => {
        expect(css).toContain('.active-g-all');
    });

    it('animates the tooltip through the colours of every family involved', () => {
        expect(css).toContain('@keyframes kftn1-2');
        expect(css).toContain('.tooltip.g1.g2 .state-name .territory-name');
    });

    it('does not emit the malformed rule the inline version used to', () => {
        expect(css).not.toContain('});');
    });
});
