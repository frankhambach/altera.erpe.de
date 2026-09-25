/**
 * The ways the map can be coloured.
 *
 * One list, so the switcher's options and the name used elsewhere in the UI
 * cannot drift apart. `groupName` is what a group is called under that aspect:
 * language families, regions, and so on.
 */
export const ASPECTS = [
    {value: 'countries', label: 'Countries', groupName: 'Federations'},
    {value: 'regions', label: 'Regions', groupName: 'Regions'},
    {value: 'languages', label: 'Languages', groupName: 'Language Families'},
    {value: 'scripts', label: 'Scripts', groupName: 'Scripts'},
    // Present in the data and handled by the tooltip, but not offered yet.
    {value: 'religions', label: 'Religions', groupName: 'Religions', available: false}
];

/** The aspects the switcher offers. */
export const SELECTABLE_ASPECTS = ASPECTS.filter(aspect => aspect.available !== false);

/** What a group is called under `value`, for labelling the UI. */
export function groupNameFor(value) {
    return ASPECTS.find(aspect => aspect.value === value)?.groupName ?? 'Federations';
}
