import React, {useEffect, useMemo, useRef, useState} from "react";
import './Almanach.css';
import LanguageSourcesSection from "@/Components/LanguageSourcesSection";
import ScriptSourcesSection from "@/Components/ScriptSourcesSection";
import {Link} from "@inertiajs/inertia-react";

export default function Almanach({ country, selectCountry, getCountryUrl }) {

    const state = useMemo(() => {
        switch (country.stateType) {
            case 'federated_state':
                return country.federatedState;
            case 'unitary_state':
                return country.unitaryState;
            case 'dependency':
                return country.dependency;
        }
    }, [country]);

    const geoscheme = useMemo(() => {
        switch (country.stateType) {
            case 'federated_state':
                return {area: country.federatedState.federalState.area, region: country.federatedState.federalState.region, continent: country.federatedState.federalState.continent};
            case 'unitary_state':
                return {area: country.unitaryState.area, region: country.unitaryState.region, continent: country.unitaryState.continent};
            case 'dependency':
                return {area: country.dependency.area, region: country.dependency.region, continent: country.dependency.continent};
        }
    }, [country])

    function conjugate(grammaticalNumber, none, singular, plural){
        switch (grammaticalNumber){
            case 'none':
                return none;
            case 'singular':
                return singular;
            case 'plural':
                return plural;
        }

        return '';
    }

    function areaText(country, area, region, continent) {
        return 'located '
            + (country.name.name === area.name.name ? '' : `in ${conjugate(area.name.grammaticalNumber, "", "the ", "the ")}${area.name.name} `)
            + `in the region of ${region.name.name} on the continent of ${continent.name.name}.`;
    }

    function sizeTier(area) {
        if (area === null) return null
        if (area < 75_000) return 'small'
        if (area > 250_000) return 'large'
        return null
    }

    function densityTier(d) {
        if (d === null || d <= 0) return null
        if (d < 10) return 'sparsely populated'
        if (d > 200) return 'densely populated'
        return null
    }

    function sizeDensityQualifier(area, density) {
        const s = sizeTier(area)
        const d = densityTier(density)
        if (s && d) return `${s}, ${d}`
        return s ?? d ?? '';
    }

    function countryText(culture){
        let density = culture?.population && culture?.area ? culture?.population / culture?.area : null;
        switch (culture.stateType) {
            case 'federated_state':
                return `${conjugate(culture?.federatedState?.name.grammaticalNumber, "", "The ", "The ")}${culture?.federatedState?.name.name} ${conjugate(culture?.federatedState?.name.grammaticalNumber, "is", "is", "are")} a ${sizeDensityQualifier(culture?.area, density)} state of ${conjugate(culture.federatedState.federalState.officialName.grammaticalNumber, "", "the ", "the ")}${culture.federatedState.federalState.officialName.name}, ${areaText(culture.federatedState.federalState, culture.federatedState.federalState.area, culture.federatedState.federalState.region, culture.federatedState.federalState.continent)}`;
            case 'unitary_state':
                return `${conjugate(culture?.unitaryState?.name.grammaticalNumber, "", "The ", "The ")}${culture?.unitaryState?.name.name} ${conjugate(culture?.unitaryState?.name.grammaticalNumber, "is", "is", "are")} a ${sizeDensityQualifier(culture?.area, density)} ${culture.unitaryState.type == 'mandate' ? 'mandate of the Society of Nations' : 'country'}, ${areaText(culture.unitaryState, culture.unitaryState.area, culture.unitaryState.region, culture.unitaryState.continent)}`;
            case 'dependency':
                return `${conjugate(culture.dependency.name.grammaticalNumber, "", "The ", "The ")}${culture.dependency.name.name} ${conjugate(culture.dependency.name.grammaticalNumber, "is", "is", "are")} a ${sizeDensityQualifier(culture?.area, density)} dependency of ${conjugate(culture.dependency.state.name.grammaticalNumber, "", "the ", "the ")}${culture.dependency.state.name.name}, ${areaText(culture.dependency.state, culture.dependency.area, culture.dependency.region, culture.dependency.continent)}`;
        }

        return '';
    }

    function countryLink(languoidCountry) {
        if (languoidCountry.slug == country.slug) {
            return languoidCountry.name.name;
        }

        return <a onClick={(e) => { e.preventDefault(); e.stopPropagation(); selectCountry(languoidCountry.slug); }} href={getCountryUrl(languoidCountry.slug)} key={languoidCountry.id}>{languoidCountry.name.name}</a>;
    }

    function languageDistributionNarrative(languoid, distribution, title) {
        if (languoid.familyNarrative) {
            return <span dangerouslySetInnerHTML={languoid.familyNarrative}/>;
        }
        if (languoid.family) {
            if (distribution.countries.length == 0) {
                return '';
            } else if (distribution.countries.length == 1) {
                return <span>{languoid.name} is the only official language of the {languoid.family.name} family.</span>
            } else if (languoid.family.distribution.countries.length <= 5) {
                return <span>{title} of the {languoid.family.name} family can be found in {formatList(distribution.countries.map((languoidCountry) => countryLink(languoidCountry)))}.</span>
            } else {
                return <span>{title} of the {languoid.family.name} family can be found {distribution.continents.length == 1 ? 'only' : null} in {formatList(distribution.continents.map((continent) => continent.name.name))}.</span>
            }
        }
    }

    function languageNarrative(languoid, state, introduction = ' the official language of ') {
        if (languoid) {
            return (
                <>
                    <p><span>The <strong>{languoid.name}</strong> language{languoid.type == 'dialect' ? (', a dialect of ' + languoid.parent.name) + ',' : null} is
                        {introduction}
                        {conjugate(state?.name.grammaticalNumber, "", "the ", "the ")}{state?.name.name}. </span>
                        {languoid.type == 'creole' ?
                            <span>{languoid.name} is a Creole language influenced by {formatList(languoid.parents.map((parent) => languageName(parent)))}.</span> :
                            <span>{languoid.name} is {languoid.family?.name.startsWith(['A', 'E', 'I', 'O', 'U']) ? 'an' : 'a'} {languoid?.family?.name} language{languoid.genus? <>, belonging to the {languoid?.genus?.name} genus</> : null}. </span>}
                        {languoid.family?.narrative ? formatNarrative(languoid.family.narrative, state) : null}
                    </p>
                    {languoid.parents ? <ul>{languoid.parents.map(parentLanguoid => <li>{languageNarrative(parentLanguoid, state, ` a contributing language of ${languoid.name}, the official language of `)}</li>)}</ul> : null}
                </>
            )
        }

        return null;
    }

    function formatNarrative(narrative, state) {
        return [...narrative.matchAll(/\[(.*?)\]\((.+?):(.+?)\)|([^\[]+)/g).map(match => {
            if (match[4]) {
                return <>{match[4]}</>
            }

            if (match[2] == 'country' && match[3] != country.slug) {
                let slug = match[3];
                let name = match[1];
                return <a onClick={(e) => { e.preventDefault(); e.stopPropagation(); selectCountry(slug); }} href={getCountryUrl(slug)}>{name}</a>
            }

            return <>{match[1]}</>
        })];
    }

    function scriptNarrative(culture, state){
        if (culture.script) {
            return (
                <p>{culture.languoid ? <>The contemporary {culture.languoid.name} literary tradition is centered around</> : <>{conjugate(culture?.unitaryState?.name.grammaticalNumber, "", "The ", "The ")}{state?.name.name} uses</>} the <strong>{culture.script.name}</strong> writing system. The {culture.script.name} script is a {culture.script.case}, {culture.script.flow} {culture.script.type}, printed {culture.script.verticalOrientation} in {culture.script.flow}, {culture.script.fitting} {culture.script.format}.</p>
            )
        }
    }

    const formatList = function(items) {
        if (items.length === 1) {
            return items[0];
        }

        if (items.length === 2) {
            return (<>{items[0]}  and {items[1]}</>);
        }

        return (<>{items.slice(0, -1).map((item) => <>{item}, </>)}and {items[items.length - 1]}</>);
    }

    function languageName(languoid) {
        if (languoid.type == 'dialect') {
            return (<><strong>{languoid.name}</strong>, a dialect of {languoid.parent.name}</>);
        }

        return (<strong>{languoid.name}</strong>);
    }

    function countryName(culture){
        switch (culture.stateType) {
            case 'federated_state':
                return culture.federatedState.name.name;
            case 'unitary_state':
                return culture.unitaryState.name.name;
            case 'dependency':
                return culture.dependency.name.name;
        }

        return '';
    }

    if (!country) {
        return null;
    }

    // , has a population of {country?.population.toLocaleString()} people.
    // , located in the region of {country?.state?.region.name}, on the continent of {country?.state?.region.continent.name}
    return (
        <div className={'almanach'} style={{flex: 1, background: "#f5f5f5"}}>
            <div className={'overview'}>
                <h1>{state.name.name}</h1>
                {state.flag?.shape ? (
                    <div className={"flag shape-" + state.flag?.shape}>
                        <img src={"/storage/flags/" + country?.slug + ".svg"}/>
                        {/*<div className="language-name">{country.flag?.shape}</div>*/}
                    </div>
                ) : null}
                {state.flag?.attribution ? (<p className={"attribution"}>by {state.flag?.attribution}</p>) : null}
                <h2>Overview</h2>
                <table>
                    <tr>
                        <th>Size</th>
                        <td className={"value"}>{country.area.toLocaleString()} km²</td>
                    </tr>
                    <tr>
                        <th>Capital</th>
                        <td className={"value"}>{state.capital}</td>
                    </tr>
                    <tr>
                        <th>Population</th>
                        <td className={"value"}>{country.population?.toLocaleString()}</td>
                    </tr>
                    <tr>
                        <th>Density</th>
                        <td className={"value"}>{country.population ? (country.population / country.area)?.toLocaleString() + ' per km²' : ''}</td>
                    </tr>
                </table>
                <h2>Geoscheme</h2>
                <table>
                    <tr>
                        <th>Area</th>
                        <td className={"value"}>{geoscheme.area.name.name}</td>
                    </tr>
                    <tr>
                        <th>Region</th>
                        <td className={"value"}>{geoscheme.region.name.name}</td>
                    </tr>
                    <tr>
                        <th>Continent</th>
                        <td className={"value"}>{geoscheme.continent.name.name}</td>
                    </tr>
                </table>
            </div>
            <div className={'overview-side'}></div>
            <div className={'country'}>
                <p>
                    {countryText(country)}
                </p>
            </div>
            <div className={'country-otl'}>

            </div>
            <div className={'language'}>
                {languageNarrative(country.languoid, state)}
            </div>
            <div className={'language-sources'}>
                {country?.languoid ? <h2>About the Language</h2> : null}
                {country?.languoid ? <LanguageSourcesSection languoid={country?.languoid}/> : null}
                {country?.languoid?.parents ? <h2>About the contributing Languages</h2> : null}
                {country?.languoid?.parents?.filter(parentLanguoid => parentLanguoid.source.name).map(parentLanguoid => <LanguageSourcesSection key={parentLanguoid.id} languoid={parentLanguoid}/>)}
            </div>
            <div className={'script'}>
                {scriptNarrative(country, state)}
            </div>
            <div className={'script-sources'}>
                {country?.script ? <h2>About the Script</h2> : null}
                {country?.script ? <ScriptSourcesSection script={country?.script}/> : null}
            </div>

            {/*var familyArticle = ['A', 'E', 'I', 'O', 'U'].includes(territory[8][0]) ? 'an' : 'a';
                    var branchText = territory[10] ? `the ${territory[10]} branch of ` : '';
                    var genusText = territory[9] ? `, belonging to ${branchText}the ${territory[9]} genus` : '';
                    if (territory[8] === 'Creole') {
                    if (territory[9]) {
                    genusText = ' influenced by ' + formatList([...Array(12).keys()].map(x => territory[x + 9]).filter(x => x != ''));
                } else {
                    genusText = '.';
                }
                }

                    var countryStateText = `in the country of ${countryName}, located${areaName === countryName ? '' : ' in ' + areaName}`;
                    if (stateName !== countryName) {
                    countryStateText = `of ${countryName}, in the country of ${stateName}, located${areaName === stateName ? '' : ' in ' + areaName}`;
                }

                    var languageBranchesText = `<p>The <strong>${languageName}</strong> language is the prevailing official language ${countryStateText} in the region of ${territory[3]}, on the continent of ${continentsByRegion[territory[3]]}.</p><p>${languageName} is ${familyArticle} ${territory[8]} language${genusText}.`;

                    var familyContinents = {};
                    var familyRegions = {};
                    var familyCountries = [];

                    /var familyContinents = territoriesByFamily[territory[7]].reduce((dict, territory) =>  {
                        (dict[continentsByRegion[territory[3]]] = continentsByRegion[territory[3]] || []).push(territory); return dict;
                    })/
                    for (var name of Object.values(territoriesByFamily[territory[8]]).flat()/[territory[9]]/) {
                        var t = territories[name];
                        if (continentsByRegion[t[3]] in familyContinents) {
                        familyContinents[continentsByRegion[t[3]]]++;
                    } else {
                        familyContinents[continentsByRegion[t[3]]] = 1;
                    }

                        if (t[3] in familyRegions) {
                        familyRegions[t[3]]++;
                    } else {
                        familyRegions[t[3]] = 1;
                    }

                        familyCountries.push(name);
                    }

                    if (familyCountries.length === 1) { // is the only member of the language family that is used as an official language
                        familyDistributionText = ` ${languageName} is the only official language of the ${territory[8]} language family.`
                    } else if (familyCountries.length <= 5) {
                        familyDistributionText = ` Languages of the ${territory[8]} language family can be found in ${formatList(familyCountries)}`;
                    } else {
                        familyContinents = Object.entries(familyContinents).sort((x, y) => y[1] - x[1]);
                        familyRegions = Object.entries(familyRegions).sort();

                        var familyTerritoryCount = Object.values(territoriesByFamily[territory[8]]).reduce((count, x) => count + x.length, 0);
                        var familyDistributionText = '';

                        var mainFamilyContinents = familyContinents.filter(x => 1. * x[1] / familyTerritoryCount > .2);
                        familyDistributionText = ` Languages of the ${territory[8]} language family${mainFamilyContinents.length < familyContinents.length ? ' are concentrated mainly' : (mainFamilyContinents.length === 1 ? ' can be found only' : ' can be found')} in ${formatList(mainFamilyContinents.map(x => x[0]))}`;
                        if (familyRegions.length <= 5) {
                        familyDistributionText += `, and can be found as the prevailing official languages in the region${familyRegions.length === 1 ? '' : 's'} of ${formatList(familyRegions.map(x => x[0]))}.</p>`;
                    } else {
                        familyDistributionText += '.</p>';
                    }
                    }

                    if (!languageName) {
                        languageBranchesText = `<p>The territory of ${countryName}, located${areaName === countryName ? '' : ' in ' + areaName} in the region of ${territory[3]}, on the continent of ${continentsByRegion[territory[3]]}, has no official language.</p>`;
                        familyDistributionText = '';
                    }*/}


        </div>
    );
}
