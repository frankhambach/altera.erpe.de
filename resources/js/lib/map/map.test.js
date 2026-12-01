import {describe, expect, it} from 'vitest';
import {getGroupIds, highlightClasses, labelClasses, polityClasses} from '@/lib/map/classNames';
import {polityUrl, globeUrl} from '@/lib/map/urls';
import {
    buildPolityList,
    buildPolitiesById,
    buildGroupIdsBySubGroupId,
    buildGroupsById,
    buildFeaturesById,
    buildFeaturesBySlug
} from '@/lib/map/lookups';
import {groupNameFor, SELECTABLE_DIMENSIONS} from '@/lib/map/dimensions';

const groups = [
    {id: 1, color: 'C4452F', subGroups: [{id: 11}, {id: 12}]},
    {id: 2, color: '2F6FC4', subGroups: [{id: 21}]},
    {id: 3, color: 'F2E8A0', subGroups: [{id: 31}]}
];

const polities = [
    {id: 100, subGroups: [11]},                 // group derived from its subgroup
    {id: 101, subGroups: [11, 21]},             // spans two groups
    {id: 102, subGroups: [31], groups: [3]},    // states its groups outright
    {id: 103, subGroups: [99]}                  // subgroup with no parent group
];

const features = [
    {properties: {id: 100, slug: 'alpha', name: 'Zeta'}},
    {properties: {id: 101, slug: 'beta', name: 'Alpha'}},
    {properties: {id: 102, slug: 'gamma', name: 'Mu'}},
    {properties: {id: 999, slug: 'nowhere', name: 'No Polity'}}
];

const politiesById = buildPolitiesById(polities);
const groupIdsBySubGroupId = buildGroupIdsBySubGroupId(groups);
const context = {politiesById, groupIdsBySubGroupId, currentSlug: 'beta'};

describe('getGroupIds', () => {
    it('prefers groups stated on the polity', () => {
        expect(getGroupIds(polities[2], groupIdsBySubGroupId)).toEqual([3]);
    });

    it('otherwise derives them from the subgroups', () => {
        expect(getGroupIds(polities[1], groupIdsBySubGroupId)).toEqual([1, 2]);
    });

    it('drops subgroups with no parent group', () => {
        expect(getGroupIds(polities[3], groupIdsBySubGroupId)).toEqual([]);
    });

    it('treats a missing polity as belonging to nothing', () => {
        expect(getGroupIds(undefined, groupIdsBySubGroupId)).toEqual([]);
    });
});

describe('polityClasses', () => {
    it('names every group and subgroup the feature belongs to', () => {
        const classes = polityClasses(features[1], context).split(/\s+/).filter(Boolean);

        expect(classes).toContain('polity');
        expect(classes).toEqual(expect.arrayContaining(['g1', 'g2', 'sg11', 'sg21']));
    });

    it('marks only the selected feature as current', () => {
        expect(polityClasses(features[1], context)).toMatch(/\bcurrent\b/);
        expect(polityClasses(features[0], context)).not.toMatch(/\bcurrent\b/);
    });

    it('falls back to a bare feature when there is no polity', () => {
        expect(polityClasses(features[3], context)).toBe('polity');
    });
});

describe('labelClasses', () => {
    it('mirrors the feature classes without the selection marker', () => {
        const classes = labelClasses(features[1], context);

        expect(classes).toMatch(/^label /);
        expect(classes).not.toMatch(/\bcurrent\b/);
        expect(classes).toContain('g1');
    });

    it('falls back to a bare label when there is no polity', () => {
        expect(labelClasses(features[3], context)).toBe('label');
    });
});

describe('highlightClasses', () => {
    it('names the groups and subgroups to light up', () => {
        const classes = highlightClasses(polities[1], groupIdsBySubGroupId).split(/\s+/).filter(Boolean);

        expect(classes.sort()).toEqual(['active-g1', 'active-g2', 'active-sg11', 'active-sg21']);
    });

    it('still names a subgroup whose parent group is unknown', () => {
        // Subgroup classes come straight off the polity, so they survive even
        // when the group lookup has nothing to say about them.
        const classes = highlightClasses(polities[3], groupIdsBySubGroupId).trim();

        expect(classes).toBe('active-sg99');
        expect(classes).not.toMatch(/active-g\d/);
    });
});

describe('urls', () => {
    it('leaves the default dimension out of the path', () => {
        expect(globeUrl('federations')).toBe('/explore/globe');
        expect(polityUrl('faraway', 'federations')).toBe('/explore/country/faraway');
    });

    it('includes any other dimension', () => {
        expect(globeUrl('languages')).toBe('/explore/globe/with/languages');
        expect(polityUrl('faraway', 'regions'))
            .toBe('/explore/country/faraway/on/globe/with/regions');
    });

    it('does not emit an empty dimension segment', () => {
        // A trailing '/with/' matches no route.
        expect(globeUrl('')).toBe('/explore/globe');
        expect(globeUrl(undefined)).toBe('/explore/globe');
        expect(polityUrl('faraway', '')).toBe('/explore/country/faraway');
    });

    it('offers a url for every selectable dimension', () => {
        for (const dimension of SELECTABLE_DIMENSIONS) {
            expect(globeUrl(dimension.value)).toMatch(/^\/explore\/globe/);
            expect(polityUrl('x', dimension.value)).toMatch(/^\/explore\/country\/x/);
        }
    });
});

describe('dimensions', () => {
    it('does not offer dimensions marked unavailable', () => {
        expect(SELECTABLE_DIMENSIONS.map(a => a.value)).not.toContain('religions');
    });

    it('names groups per dimension, falling back for anything unknown', () => {
        expect(groupNameFor('languages')).toBe('Language Families');
        expect(groupNameFor('regions')).toBe('Regions');
        expect(groupNameFor('federations')).toBe('Federations');
        expect(groupNameFor('')).toBe('Federations');
        expect(groupNameFor('nonsense')).toBe('Federations');
    });
});

describe('lookups', () => {
    it('indexes by the keys the joins and handlers use', () => {
        expect(buildPolitiesById(polities).get(101)).toBe(polities[1]);
        expect(buildGroupsById(groups).get(2)).toBe(groups[1]);
        expect(buildFeaturesById(features).get(100)).toBe(features[0]);
        expect(buildFeaturesBySlug(features).get('gamma')).toBe(features[2]);
    });

    it('maps every subgroup to its parent group', () => {
        expect([...buildGroupIdsBySubGroupId(groups).entries()])
            .toEqual([[11, 1], [12, 1], [21, 2], [31, 3]]);
    });

    it('copes with features not having loaded yet', () => {
        expect(buildFeaturesById(null).size).toBe(0);
        expect(buildFeaturesBySlug(null).size).toBe(0);
        expect(buildPolityList(null)).toEqual([]);
    });

    it('sorts the polity list by name', () => {
        expect(buildPolityList(features).map(c => c.name))
            .toEqual(['Alpha', 'Mu', 'No Polity', 'Zeta']);
    });
});
