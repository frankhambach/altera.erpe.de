import React from "react";

/** Jump to a polity by name, for the ones too small to find on the globe. */
export default function PolityLookup({polities, value, onSelect}) {
    return (
        <div className="polity-lookup">
            <label htmlFor="polity-select">Look for a territory</label>
            <div className="polity-switcher">
                <select
                    id="polity-select"
                    onChange={event => onSelect(event.target.value)}
                    value={value}
                >
                    {polities.map(polity => (
                        <option key={polity.slug} value={polity.slug}>{polity.name}</option>
                    ))}
                </select>
            </div>
        </div>
    );
}
