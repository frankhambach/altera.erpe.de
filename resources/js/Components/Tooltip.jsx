import { forwardRef } from "react";

const Tooltip = forwardRef(function Tooltip({ feature, polity, dimension, groups, subGroups }, ref) {
    return <div ref={ref} role="tooltip" aria-hidden="true"
                className={`tooltip ${groups.map(group => 'g' + group.id).join(' ')}`}
                style={{position: "absolute", zIndex: 1001, pointerEvents: "none"}}>
        {feature ? (
            <>
                <div className="arrow"></div>
                <div className="polity-names">
                    <div className="polity-name">{feature.name}</div>
                    {feature.parentName ?
                        <div className="parent-name">{feature.parentName}</div> : null}
                </div>
            </>
        ) : null}
        {dimension == 'federations' && polity?.flag?.shape ? (
            <div className={"flag shape-" + polity?.flag?.shape}>
                <img src={"/storage/flags/" + feature.slug + ".svg"} />
                {/*<div className="language-name">{polity.flag?.shape}</div>*/}
            </div>
        ) : null}
        {dimension == 'regions' ? (
            <div className="details">
                <div className="region-name">{[...new Set(subGroups.map(subGroup => subGroup.name))].sort().join(", ")}</div>
                <div className="region-name"><span className={"region-quarterprefix"}>{subGroups[0]?.quarterName?.replace(groups[0].name, '').trimEnd()}</span> {[...new Set(groups.map(group => group.name))].sort().join(", ")}</div>
                <div className="region-name">{groups[0]?.continentName}</div>
                <div className="region-name">{[...new Set(groups.map(group => group.landmassName))].sort().join(", ")}</div>
            </div>
        ) : null}
        {dimension == 'languages' && polity?.languoid?.name ? (
            <div className="details">
                <div className="body">
                    <div className="language-name">{polity.languoid?.name}</div>
                    <div className="language-code">{polity.languoid?.code ?? '—'}</div>
                </div>
                <div className="footer">
                    <div className="language-family-names">{[...new Set(groups.map(group => group.name))].sort().map(groupName => (<div className="language-family-name" key={groupName}>{groupName}</div>))}</div>
                    <div className="script-name">{polity.script}</div>
                </div>
            </div>
        ) : null}
        {dimension == 'scripts' && groups.length == 1 ? (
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
        {dimension == 'religions' && groups.length == 1 ? (
            <div className="details">
                <div className="body">
                    <div className="language-name">{subGroups[0].name}</div>
                </div>
                <div className="footer">
                    <div className="language-family-names"><div className="language-family-name">{groups[0].name}</div></div>
                    <div className="script-name">{polity.epidoxy}</div>
                </div>
            </div>
        ) : null}
    </div>;
})

export default Tooltip;
