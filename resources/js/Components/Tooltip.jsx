import { forwardRef } from "react";

const Tooltip = forwardRef(function Tooltip({ territory, culture, groups }, ref) {
    return <div ref={ref} role="tooltip" aria-hidden="true"
                className={`tooltip ${groups.map(group => 'g' + group.id).join(' ')}`}
                style={{position: "absolute", zIndex: 1001, pointerEvents: "none"}}>
        {culture ? (
            <>
                <div className="arrow"></div>
                <div className="state-name">
                    <div className="territory-name">{territory.name}</div>
                    {territory.countryName ?
                        <div className="country-name">{territory.countryName}</div> : null}
                </div>
                {culture?.languoid?.name ? (
                    <div className="details">
                        <div className="language-name">{culture.languoid?.name}</div>
                        <div className="language-code">{culture.languoid?.code}</div>
                        <div className="footer">
                            <div className="language-family-name">{[...new Set(groups.map(group => group.name))].sort().join(", ")}</div>
                            <div className="script-name">{culture.script}</div>
                        </div>
                    </div>
                ) : null}
            </>
        ) : null}
    </div>;
})

export default Tooltip;
