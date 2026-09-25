import { forwardRef } from "react";

const Tooltip = forwardRef(function Tooltip({ territory, culture, aspect, groups, subGroups }, ref) {
    return <div ref={ref} role="tooltip" aria-hidden="true"
                className={`tooltip ${groups.map(group => 'g' + group.id).join(' ')}`}
                style={{position: "absolute", zIndex: 1001, pointerEvents: "none"}}>
        {territory ? (
            <>
                <div className="arrow"></div>
                <div className="state-name">
                    <div className="territory-name">{territory.name}</div>
                    {territory.countryName ?
                        <div className="country-name">{territory.countryName}</div> : null}
                </div>
            </>
        ) : null}
        {aspect == 'countries' && culture?.flag?.shape ? (
            <div className={"flag shape-" + culture?.flag?.shape}>
                <img src={"/storage/flags/" + territory.slug + ".svg"} />
                {/*<div className="language-name">{culture.flag?.shape}</div>*/}
            </div>
        ) : null}
        {aspect == 'regions' ? (
            <div className="details">
                <div className="region-name">{[...new Set(subGroups.map(subGroup => subGroup.name))].sort().join(", ")}</div>
                <div className="region-name"><span className={"region-quarterprefix"}>{subGroups[0]?.quarterName?.replace(groups[0].name, '').trimEnd()}</span> {[...new Set(groups.map(group => group.name))].sort().join(", ")}</div>
                <div className="region-name">{groups[0]?.continentName}</div>
                <div className="region-name">{[...new Set(groups.map(group => group.landmassName))].sort().join(", ")}</div>
            </div>
        ) : null}
        {aspect == 'languages' && culture?.languoid?.name ? (
            <div className="details">
                <div className="body">
                    <div className="language-name">{culture.languoid?.name}</div>
                    <div className="language-code">{culture.languoid?.code ?? '—'}</div>
                </div>
                <div className="footer">
                    <div className="language-family-names">{[...new Set(groups.map(group => group.name))].sort().map(groupName => (<div className="language-family-name" key={groupName}>{groupName}</div>))}</div>
                    <div className="script-name">{culture.script}</div>
                </div>
            </div>
        ) : null}
        {aspect == 'scripts' && groups.length == 1 ? (
            <div className="details">
                <div className="body">
                    <div className="language-name">{groups[0].name}</div>
                    <div className="language-code">{groups[0].code ?? '—'}</div>
                </div>
                <div className="footer">
                    <div className="language-family-names"><div className="language-family-name">{groups[0].type}</div></div>
                </div>
            </div>
        ) : null}
        {aspect == 'religions' && groups.length == 1 ? (
            <div className="details">
                <div className="body">
                    <div className="language-name">{subGroups[0].name}</div>
                </div>
                <div className="footer">
                    <div className="language-family-names"><div className="language-family-name">{groups[0].name}</div></div>
                    <div className="script-name">{culture.epidoxy}</div>
                </div>
            </div>
        ) : null}
    </div>;
})

export default Tooltip;
