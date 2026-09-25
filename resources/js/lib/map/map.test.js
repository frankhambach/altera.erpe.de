import {describe, expect, it} from 'vitest';
import {getGroupIds, highlightClasses, labelClasses, territoryClasses} from '@/lib/map/classNames';
import {countryUrl, globeUrl} from '@/lib/map/urls';
import {
    buildCountryList,
    buildCulturesById,
    buildGroupIdsBySubGroupId,
    buildGroupsById,
    buildTerritoriesById,
    buildTerritoriesBySlug
} from '@/lib/map/lookups';
import {groupNameFor, SELECTABLE_ASPECTS} from '@/lib/map/aspects';

const groups = [
    {id: 1, color: 'C4452F', subGroups: [{id: 11}, {id: 12}]},
    {id: 2, color: '2F6FC4', subGroups: [{id: 21}]},
    {id: 3, color: 'F2E8A0', subGroups: [{id: 31}]}
];

const cultures = [
    {id: 100, subGroups: [11]},                 // group derived from its subgroup
    {id: 101, subGroups: [11, 21]},             // spans two groups
    {id: 102, subGroups: [31], groups: [3]},    // states its groups outright
    {id: 103, subGroups: [99]}                  // subgroup with no parent group
];

const territories = [
    {properties: {id: 100, slug: 'alpha', name: 'Zeta'}},
    {properties: {id: 101, slug: 'beta', name: 'Alpha'}},
    {properties: {id: 102, slug: 'gamma', name: 'Mu'}},
    {properties: {id: 999, slug: 'nowhere', name: 'No Culture'}}
];

const culturesById = buildCulturesById(cultures);
const groupIdsBySubGroupId = buildGroupIdsBySubGroupId(groups);
const context = {culturesById, groupIdsBySubGroupId, currentSlug: 'beta'};

describe('getGroupIds', () => {
    it('prefers groups stated on the culture', () => {
        expect(getGroupIds(cultures[2], groupIdsBySubGroupId)).toEqual([3]);
    });

    it('otherwise derives them from the subgroups', () => {
        expect(getGroupIds(cultures[1], groupIdsBySubGroupId)).toEqual([1, 2]);
    });

    it('drops subgroups with no parent group', () => {
        expect(getGroupIds(cultures[3], groupIdsBySubGroupId)).toEqual([]);
    });

    it('treats a missing culture as belonging to nothing', () => {
        expect(getGroupIds(undefined, groupIdsBySubGroupId)).toEqual([]);
    });
});

describe('territoryClasses', () => {
    it('names every group and subgroup the territory belongs to', () => {
        const classes = territoryClasses(territories[1], context).split(/\s+/).filter(Boolean);

        expect(classes).toContain('territory');
        expect(classes).toEqual(expect.arrayContaining(['g1', 'g2', 'sg11', 'sg21']));
    });

    it('marks only the selected territory as current', () => {
        expect(territoryClasses(territories[1], context)).toMatch(/\bcurrent\b/);
        expect(territoryClasses(territories[0], context)).not.toMatch(/\bcurrent\b/);
    });

    it('falls back to a bare territory when there is no culture', () => {
        expect(territoryClasses(territories[3], context)).toBe('territory');
    });
});

describe('labelClasses', () => {
    it('mirrors the territory classes without the selection marker', () => {
        const classes = labelClasses(territories[1], context);

        expect(classes).toMatch(/^label /);
        expect(classes).not.toMatch(/\bcurrent\b/);
        expect(classes).toContain('g1');
    });

    it('falls back to a bare label when there is no culture', () => {
        expect(labelClasses(territories[3], context)).toBe('label');
    });
});

describe('highlightClasses', () => {
    it('names the groups and subgroups to light up', () => {
        const classes = highlightClasses(cultures[1], groupIdsBySubGroupId).split(/\s+/).filter(Boolean);

        expect(classes.sort()).toEqual(['active-g1', 'active-g2', 'active-sg11', 'active-sg21']);
    });

    it('still names a subgroup whose parent group is unknown', () => {
        // Subgroup classes come straight off the culture, so they survive even
        // when the group lookup has nothing to say about them.
        const classes = highlightClasses(cultures[3], groupIdsBySubGroupId).trim();

        expect(classes).toBe('active-sg99');
        expect(classes).not.toMatch(/active-g\d/);
    });
});

describe('urls', () => {
    it('leaves the default aspect out of the path', () => {
        expect(globeUrl('countries')).toBe('/explore/globe');
        expect(countryUrl('faraway', 'countries')).toBe('/explore/country/faraway');
    });

    it('includes any other aspect', () => {
        expect(globeUrl('languages')).toBe('/explore/globe/with/languages');
        expect(countryUrl('faraway', 'regions'))
            .toBe('/explore/country/faraway/on/globe/with/regions');
    });

    it('does not emit an empty aspect segment', () => {
        // A trailing '/with/' matches no route.
        expect(globeUrl('')).toBe('/explore/globe');
        expect(globeUrl(undefined)).toBe('/explore/globe');
        expect(countryUrl('faraway', '')).toBe('/explore/country/faraway');
    });

    it('offers a url for every selectable aspect', () => {
        for (const aspect of SELECTABLE_ASPECTS) {
            expect(globeUrl(aspect.value)).toMatch(/^\/explore\/globe/);
            expect(countryUrl('x', aspect.value)).toMatch(/^\/explore\/country\/x/);
        }
    });
});

describe('aspects', () => {
    it('does not offer aspects marked unavailable', () => {
        expect(SELECTABLE_ASPECTS.map(a => a.value)).not.toContain('religions');
    });

    it('names groups per aspect, falling back for anything unknown', () => {
        expect(groupNameFor('languages')).toBe('Language Families');
        expect(groupNameFor('regions')).toBe('Regions');
        expect(groupNameFor('countries')).toBe('Federations');
        expect(groupNameFor('')).toBe('Federations');
        expect(groupNameFor('nonsense')).toBe('Federations');
    });
});

describe('lookups', () => {
    it('indexes by the keys the joins and handlers use', () => {
        expect(buildCulturesById(cultures).get(101)).toBe(cultures[1]);
        expect(buildGroupsById(groups).get(2)).toBe(groups[1]);
        expect(buildTerritoriesById(territories).get(100)).toBe(territories[0]);
        expect(buildTerritoriesBySlug(territories).get('gamma')).toBe(territories[2]);
    });

    it('maps every subgroup to its parent group', () => {
        expect([...buildGroupIdsBySubGroupId(groups).entries()])
            .toEqual([[11, 1], [12, 1], [21, 2], [31, 3]]);
    });

    it('copes with territories not having loaded yet', () => {
        expect(buildTerritoriesById(null).size).toBe(0);
        expect(buildTerritoriesBySlug(null).size).toBe(0);
        expect(buildCountryList(null)).toEqual([]);
    });

    it('sorts the country list by name', () => {
        expect(buildCountryList(territories).map(c => c.name))
            .toEqual(['Alpha', 'Mu', 'No Culture', 'Zeta']);
    });
});
