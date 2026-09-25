import React from "react";

/** Jump to a territory by name, for the ones too small to find on the globe. */
export default function TerritoryLookup({countries, value, onSelect}) {
    return (
        <div className="territory-lookup">
            <label htmlFor="territory-select">Look for a territory</label>
            <div className="territory-switcher">
                <select
                    id="territory-select"
                    onChange={event => onSelect(event.target.value)}
                    value={value}
                >
                    {countries.map(country => (
                        <option key={country.slug} value={country.slug}>{country.name}</option>
                    ))}
                </select>
            </div>
        </div>
    );
}
