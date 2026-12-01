import React, {useEffect, useMemo, useRef, useState} from "react";
import './Almanach.css';
import LanguageSourcesSection from "@/Components/LanguageSourcesSection";
import ScriptSourcesSection from "@/Components/ScriptSourcesSection";
import {Link} from "@inertiajs/inertia-react";

export default function Almanach({ country, selectCountry, getCountryUrl }) {

    const geoscheme = country.geoscheme;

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

    function areaText(polity) {
        const {area, region, continent} = geoscheme;
        return 'located '
            + (polity.name.name === area.name.name ? '' : `in ${conjugate(area.name.grammaticalNumber, "", "the ", "the ")}${area.name.name} `)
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

    /** "The X is", or "X are": the subject and its copula. */
    function subject(name) {
        return `${conjugate(name.grammaticalNumber, "", "The ", "The ")}${name.name} ${conjugate(name.grammaticalNumber, "is", "is", "are")}`;
    }

    /** "the X", for a name after a preposition. */
    function object(name) {
        return `${conjugate(name.grammaticalNumber, "", "the ", "the ")}${name.name}`;
    }

    function polityText(polity) {
        const density = polity.population && polity.area ? polity.population / polity.area : null;
        const qualifier = sizeDensityQualifier(polity.area, density);
        switch (polity.kind) {
            case 'codependency':
            case 'interdependency':
            case 'archidistrict':
                return `${subject(polity.name)} a ${qualifier} state of ${object(polity.parent.officialName ?? polity.parent.name)}, ${areaText(polity.parent)}`;
            case 'independency':
            case 'mandate':
                return `${subject(polity.name)} a ${qualifier} ${polity.kind === 'mandate' ? 'mandate of the Society of Nations' : 'country'}, ${areaText(polity)}`;
            case 'dependency':
                return `${subject(polity.name)} a ${qualifier} dependency of ${object(polity.parent.name)}, ${areaText(polity.parent)}`;
            case 'federation':
            case 'confederation':
                return `${subject(polity.name)} a ${qualifier} ${polity.kind} of ${polity.memberSlugs.length} states, ${areaText(polity)}`;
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
                    {languoid.parents ? <ul>{languoid.parents.map(parentLanguoid => <li key={parentLanguoid.id}>{languageNarrative(parentLanguoid, state, ` a contributing language of ${languoid.name}, the official language of `)}</li>)}</ul> : null}
                </>
            )
        }

        return null;
    }

    function formatNarrative(narrative, state) {
        return [...narrative.matchAll(/\[(.*?)\]\((.+?):(.+?)\)|([^\[]+)/g).map((match, index) => {
            if (match[4]) {
                return <React.Fragment key={index}>{match[4]}</React.Fragment>
            }

            if (match[2] == 'country' && match[3] != country.slug) {
                let slug = match[3];
                let name = match[1];
                return <a key={index} onClick={(e) => { e.preventDefault(); e.stopPropagation(); selectCountry(slug); }} href={getCountryUrl(slug)}>{name}</a>
            }

            return <React.Fragment key={index}>{match[1]}</React.Fragment>
        })];
    }

    function scriptNarrative(culture){
        if (culture.script) {
            return (
                <p>{culture.languoid ? <>The contemporary {culture.languoid.name} literary tradition is centered around</> : <>{conjugate(culture.name.grammaticalNumber, "", "The ", "The ")}{culture.name.name} uses</>} the <strong>{culture.script.name}</strong> writing system. The {culture.script.name} script is a {culture.script.case}, {culture.script.flow} {culture.script.type}, printed {culture.script.verticalOrientation} in {culture.script.flow}, {culture.script.fitting} {culture.script.format}.</p>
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

        return (<>{items.slice(0, -1).map((item, index) => <React.Fragment key={index}>{item}, </React.Fragment>)}and {items[items.length - 1]}</>);
    }

    function languageName(languoid) {
        if (languoid.type == 'dialect') {
            return (<><strong>{languoid.name}</strong>, a dialect of {languoid.parent.name}</>);
        }

        return (<strong>{languoid.name}</strong>);
    }

    if (!country) {
        return null;
    }

    // , has a population of {country?.population.toLocaleString()} people.
    // , located in the region of {country?.state?.region.name}, on the continent of {country?.state?.region.continent.name}
    return (
        <div className={'almanach'} style={{flex: 1, background: "#f5f5f5"}}>
            <div className={'overview'}>
                <h1>{country.name.name}</h1>
                {country.flag?.shape ? (
                    <div className={"flag shape-" + country.flag.shape}>
                        <img src={"/storage/flags/" + country?.slug + ".svg"}/>
                        {/*<div className="language-name">{country.flag?.shape}</div>*/}
                    </div>
                ) : null}
                {country.flag?.attribution ? (<p className={"attribution"}>by {country.flag.attribution}</p>) : null}
                <h2>Overview</h2>
                <table>
                    <tbody>
                    <tr>
                        <th>Size</th>
                        <td className={"value"}>{country.area.toLocaleString()} km²</td>
                    </tr>
                    <tr>
                        <th>Capital</th>
                        <td className={"value"}>{country.capital}</td>
                    </tr>
                    <tr>
                        <th>Population</th>
                        <td className={"value"}>{country.population?.toLocaleString()}</td>
                    </tr>
                    <tr>
                        <th>Density</th>
                        <td className={"value"}>{country.population ? (country.population / country.area)?.toLocaleString() + ' per km²' : ''}</td>
                    </tr>
                    </tbody>
                </table>
                <h2>Geoscheme</h2>
                <table>
                    <tbody>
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
                    </tbody>
                </table>
            </div>
            <div className={'overview-side'}></div>
            <div className={'country'}>
                <p>
                    {polityText(country)}
                </p>
            </div>
            <div className={'country-otl'}>

            </div>
            <div className={'language'}>
                {languageNarrative(country.languoid, country, country.languoid?.role === 'lingua_franca' ? ' the lingua franca of ' : undefined)}
            </div>
            <div className={'language-sources'}>
                {country?.languoid ? <h2>About the Language</h2> : null}
                {country?.languoid ? <LanguageSourcesSection languoid={country?.languoid}/> : null}
                {country?.languoid?.parents ? <h2>About the contributing Languages</h2> : null}
                {country?.languoid?.parents?.filter(parentLanguoid => parentLanguoid.source.name).map(parentLanguoid => <LanguageSourcesSection key={parentLanguoid.id} languoid={parentLanguoid}/>)}
            </div>
            <div className={'script'}>
                {scriptNarrative(country)}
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
