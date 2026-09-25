import React from "react";
import {groupNameFor, SELECTABLE_ASPECTS} from "@/lib/map/aspects";

/**
 * The map's title block: which aspect colours the globe, and whether to
 * colour every group at once rather than only the one under the pointer.
 */
export default function MapControls({aspect, currentAspect, onAspectChange, showAllGroups, onShowAllGroupsChange}) {
    return (
        <div className="title">
            <h1>Explore<br /><em>Altera</em></h1>

            <div className="aspect-switcher">
                <label htmlFor="aspect-select">by </label>
                <select id="aspect-select" aria-label="Map view" value={currentAspect} onChange={onAspectChange}>
                    {SELECTABLE_ASPECTS.map(option => (
                        <option key={option.value} value={option.value}>{option.label}</option>
                    ))}
                </select>
            </div>

            {/* The input is hidden by CSS and styled through the slider next to
                it, so the surrounding label is what a click actually lands on. */}
            <label className="show-all-groups-switcher">
                <div className="switch">
                    <input
                        id="show-all-groups"
                        type="checkbox"
                        checked={showAllGroups}
                        onChange={event => onShowAllGroupsChange(event.target.checked)}
                    />
                    <div className="slider round"></div>
                </div>
                <div className="label">Show all {groupNameFor(aspect)}</div>
            </label>
        </div>
    );
}
