import React, {useEffect, useMemo, useRef, useState} from "react";
import TerritoryName from "@/Components/TerritoryName";
import Conjugation from "@/Components/Conjugation";
import './Almanach.css';

export default function Almanach({ country }) {
    const [wikipediaArticleName, setWikipediaArticleName] = useState(null);
    const [wikipediaText, setWikipediaText] = useState(null);
    const [wikipediaUrl, setWikipediaUrl] = useState(null);
    const [unescoLanguageStatusLabel, setUnescoLanguageStatusLabel] = useState(null);
    const [ethnologueLanguageStatusLabel, setEthnologueLanguageStatusLabel] = useState(null);
    const [numberOfSpeakers, setNumberOfSpeakers] = useState(null);
    const [numberOfSpeakersYear, setNumberOfSpeakersYear] = useState(null);
    const [unescoLanguageAtlasId, setUnescoLanguageAtlasId] = useState(null);
    const [unescoLanguageAtlasUrl, setUnescoLanguageAtlasUrl] = useState(null);
    const [linguasphereId, setLinguasphereId] = useState(null);
    const [linguasphereUrl, setLinguasphereUrl] = useState(null);
    const [linguistListId, setLinguistListId] = useState(null);
    const [linguistListUrl, setLinguistListUrl] = useState(null);
    const [endangeredLanguagesId, setEndangeredLanguagesId] = useState(null);
    const [endangeredLanguagesUrl, setEndangeredLanguagesUrl] = useState(null);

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

    // load wikipedia entry when language code changes
    const queryWikidata = function(where) {
        var endpointUrl = 'https://query.wikidata.org/sparql';
        var sparqlQuery = "SELECT\n" +
            "  ?item\n" +
            "  ?itemLabel\n" +
            "  ?article\n" +
            "  ?numberOfSpeakers\n" +
            "  (YEAR(?numberOfSpeakersDate) as ?numberOfSpeakersYear)\n" +
            "  ?absAsclCode\n" +
            "  ?austlangCode\n" +
            "  ?austlangUrl\n" +
            "  ?bpsLanguageCode\n" +
            "  ?endangeredLanguagesId\n" +
            "  ?endangeredLanguagesUrl\n" +
            "  ?glottologId\n" +
            "  ?glottologUrl\n" +
            "  ?guthrieCode\n" +
            "  ?iso6391Code\n" +
            "  ?iso6391Url\n" +
            "  ?iso6392Code\n" +
            "  ?iso6392Url\n" +
            "  ?iso6393Code\n" +
            "  ?iso6393Url\n" +
            "  ?linguasphereId\n" +
            "  ?linguasphereUrl\n" +
            "  ?linguistListId\n" +
            "  ?linguistListUrl\n" +
            "  ?unescoLanguageAtlasId\n" +
            "  ?unescoLanguageAtlasUrl\n" +
            "  ?walsCode\n" +
            "  ?walsUrl\n" +
            "  ?unescoLanguageStatusLabel\n" +
            "  ?ethnologueLanguageStatusLabel\n" +
            "WHERE {\n" +
            "  ?article schema:about ?item ; schema:isPartOf <https://en.wikipedia.org/>\n" +
            "\n" +
            "  OPTIONAL{\n" +
            "    ?item p:P1098 ?numberOfSpeakersStatement .\n" +
            "    ?numberOfSpeakersStatement ps:P1098 ?numberOfSpeakers .\n" +
            "    ?numberOfSpeakersStatement pq:P585 ?numberOfSpeakersDate .}\n" +
            "  FILTER NOT EXISTS {\n" +
            "    ?item p:P1098/pq:P585 ?numberOfSpeakersDate2 .\n" +
            "    FILTER (?numberOfSpeakersDate2 > ?numberOfSpeakersDate)\n" +
            "  }\n" +
            "\n" +
            "  OPTIONAL{?item wdt:P1251 ?absAsclCode .}\n" +
            "\n" +
            "  OPTIONAL{?item wdt:P1252 ?austlangCode .}\n" +
            "  wd:P1252 wdt:P1630 ?austlangFormatterUrl .\n" +
            "  BIND(IRI(REPLACE(?austlangCode, '^(.+)$', ?austlangFormatterUrl)) AS ?austlangUrl).\n" +
            "\n" +
            "  OPTIONAL{?item wdt:P2590 ?bpsLanguageCode .}\n" +
            "\n" +
            "  OPTIONAL{?item wdt:P2192 ?endangeredLanguagesId .}\n" +
            "  wd:P2192 wdt:P1630 ?endangeredLanguagesFormatterUrl .\n" +
            "  BIND(IRI(REPLACE(?endangeredLanguagesId, '^(.+)$', ?endangeredLanguagesFormatterUrl)) AS ?endangeredLanguagesUrl).\n" +
            "  \n" +
            "  OPTIONAL{?item wdt:P1394 ?glottologId .}\n" +
            "  wd:P1394 wdt:P1630 ?glottologFormatterUrl .\n" +
            "  BIND(IRI(REPLACE(?glottologId, '^(.+)$', ?glottologFormatterUrl)) AS ?glottologUrl).\n" +
            "\n" +
            "  OPTIONAL{?item wdt:P2161 ?guthrieCode .}\n" +
            "\n" +
            "  OPTIONAL{?item wdt:P218 ?iso6391Code .}\n" +
            "  wd:P218 wdt:P1630 ?iso6391FormatterUrl .\n" +
            "  BIND(IRI(REPLACE(?iso6391Code, '^(.+)$', ?iso6391FormatterUrl)) AS ?iso6391Url).\n" +
            "\n" +
            "  OPTIONAL{?item wdt:P219 ?iso6392Code .}\n" +
            "  wd:P219 wdt:P1630 ?iso6392FormatterUrl .\n" +
            "  BIND(IRI(REPLACE(?iso6392Code, '^(.+)$', ?iso6392FormatterUrl)) AS ?iso6392Url).\n" +
            "\n" +
            "  OPTIONAL{?item wdt:P220 ?iso6393Code .}\n" +
            "  wd:P220 wdt:P1630 ?iso6393FormatterUrl .\n" +
            "  BIND(IRI(REPLACE(?iso6393Code, '^(.+)$', ?iso6393FormatterUrl)) AS ?iso6393Url).\n" +
            "\n" +
            "  OPTIONAL{?item wdt:P1396 ?linguasphereId .}\n" +
            "  wd:P1396 wdt:P1630 ?linguasphereFormatterUrl .\n" +
            "  BIND(IRI(REPLACE(?linguasphereId, '^(.+)$', ?linguasphereFormatterUrl)) AS ?linguasphereUrl).\n" +
            "  \n" +
            "  OPTIONAL{?item wdt:P1232 ?linguistListId .}\n" +
            "  wd:P1232 wdt:P1630 ?linguistListFormatterUrl .\n" +
            "  BIND(IRI(REPLACE(?linguistListId, '^(.+)$', ?linguistListFormatterUrl)) AS ?linguistListUrl).\n" +
            "  \n" +
            "  OPTIONAL{?item wdt:P2355 ?unescoLanguageAtlasId .}\n" +
            "  wd:P2355 wdt:P1630 ?unescoLanguageAtlasFormatterUrl .\n" +
            "  BIND(IRI(REPLACE(?unescoLanguageAtlasId, '^(.+)$', ?unescoLanguageAtlasFormatterUrl)) AS ?unescoLanguageAtlasUrl).\n" +
            "\n" +
            "  OPTIONAL{?item wdt:P1466 ?walsCode .}\n" +
            "  wd:P1466 wdt:P1630 ?walsFormatterUrl .\n" +
            "  BIND(IRI(REPLACE(?walsCode, '^(.+)$', ?walsFormatterUrl)) AS ?walsUrl).\n" +
            "  \n" +
            "  OPTIONAL{?item wdt:P1999 ?unescoLanguageStatus .}\n" +
            "  OPTIONAL{?item wdt:P3823 ?ethnologueLanguageStatus .}\n" +
            ( where.glottolog ? "  ?item wdt:P1394 \"" + where.glottolog + "\" .\n" : "" ) +
            ( where.iso639 ? "  ?item wdt:P220 \"" + where.iso639 + "\" .\n" : "" ) +
            "  SERVICE wikibase:label {\n" +
            "    bd:serviceParam wikibase:language \"en\" .\n" +
            "   }\n" +
            "}";
        var settings = {
            headers: { Accept: 'application/sparql-results+json' },
        };
        fetch(endpointUrl + "?query=" + encodeURIComponent(sparqlQuery), settings)
            .then(response => response.json())
            .then(data => {
                if (data.results.bindings.length > 0) {
                    var record = data.results.bindings[0];
                    setUnescoLanguageStatusLabel(record.unescoLanguageStatusLabel?.value);
                    setEthnologueLanguageStatusLabel(record.ethnologueLanguageStatusLabel?.value);
                    setNumberOfSpeakers(record.numberOfSpeakers ? parseInt(record.numberOfSpeakers.value) : null);
                    setNumberOfSpeakersYear(record.numberOfSpeakersYear ? parseInt(record.numberOfSpeakersYear.value) : null);

                    setUnescoLanguageAtlasId(record.unescoLanguageAtlasId?.value);
                    setUnescoLanguageAtlasUrl(record.unescoLanguageAtlasUrl?.value);
                    setLinguasphereId(record.linguasphereId?.value);
                    setLinguasphereUrl(record.linguasphereUrl?.value);
                    setLinguistListId(record.linguistListId?.value);
                    setLinguistListUrl(record.linguistListUrl?.value);
                    setEndangeredLanguagesId(record.endangeredLanguagesId.value);
                    setEndangeredLanguagesUrl(record.endangeredLanguagesUrl.value);
                    /*setAbsAsclCode(record.absAsclCode.value);
                    setAustlangCode(record.austlangCode.value);
                    setAustlangUrl(record.austlangUrl.value);
                    setBpsLanguageCode(record.bpsLanguageCode.value);
                    setGlottologId(record.glottologId.value);
                    setGlottologUrl(record.glottologUrl.value);
                    setGuthrieCode(record.guthrieCode.value);
                    setIso6391Code(record.iso6391Code.value);
                    setIso6391Url(record.iso6391Url.value);
                    setIso6392Code(record.iso6392Code.value);
                    setIso6392Url(record.iso6392Url.value);
                    setIso6393Code(record.iso6393Code.value);
                    setIso6393Url(record.iso6393Url.value);*/

                    var article = data.results.bindings[0].article;
                    if (article && article.value.startsWith("https://en.wikipedia.org/wiki/")) {
                        setWikipediaArticleName(article.value.substring(30));
                    }
                }
            });
    };

    useEffect(() => {
        if (country?.languoid.source.glottologCode) {
            queryWikidata({glottolog: country?.languoid.source.glottologCode});
        }
    }, [country?.languoid.source.glottologCode]);

    useEffect(() => {
        if (wikipediaArticleName) {
            fetch('https://en.wikipedia.org/api/rest_v1/page/summary/' + wikipediaArticleName).then(response => response.json()).then(data => {
                setWikipediaText(data.extract);
                setWikipediaUrl(data.content_urls.desktop.page);
            });
        }
    }, [wikipediaArticleName]);

    /*
            if (languageName) {
                var languageNotes = normalizeNotes(territory[25]);
                if (languageNotes) {
                    languageNotes = ` (${languageNotes})`;
                }

                var baseLanguageName = (territory[21] + languageNotes) || languageName;

            $('#language-wikipedia-title').html(territory[21]);
            $('#language-wikipedia-firstline').html(`<p>The <b>${languageName} language</b> of Altera is based on ${baseLanguageName}.</p>`);

            $('#language-wikidata').html(
                        `<tr class="record"><th class="title">Status</th><td class="value"><div>${territory[24]}</div><div class="unescoStatus"></div><div class="ethnologueStatus"></div></td></tr>`
                        + `<tr class="record"><th class="title">No. of Speakers</th><td class="value"><div class="numberOfSpeakers"></div></td></tr>`
                        + formatWikidataRecord('ISO 639-3', {value:territory[22]}, {value:'https://iso639-3.sil.org/code/' + territory[22]})
                        + formatWikidataRecord('Glottolog', {value:territory[23]}, {value:'http://glottolog.org/resource/languoid/id/' + territory[23]}));

            // query wikidata by glottolog
            // if not successful: query wikidata by iso
            // if wikipedia link returned: use that for summary, else use ISO_639:.. schema
            queryWikidata({ glottolog: territory[23] })
                .then(
                    data => {
                        var dataLoaded = false;
                        var articleLoaded = false;
                        if (data.results.bindings.length > 0) {
                            loadWikidata(data.results.bindings[0], '#language-wikidata');
                            dataLoaded = true;

                            var article = data.results.bindings[0].article;
                            if (article && article.value.startsWith("https://en.wikipedia.org/wiki/")) {
                                loadWikipedia(article.value.substring(30), '#language-wikipedia-text');
                                articleLoaded = true;
                            }
                        }

                        if (!dataLoaded || !articleLoaded) {
                            queryWikidata({ iso639: territory[22] })
                                .then(data2 => {
                                    if (data2.results.bindings.length > 0) {
                                        if (!dataLoaded) {
                                            loadWikidata(data2.results.bindings[0], '#language-wikidata');
                                        }

                                        var article = data2.results.bindings[0].article;
                                        if (article && article.value.startsWith("https://en.wikipedia.org/wiki/")) {
                                            loadWikipedia(article.value.substring(30), '#language-wikipedia-text');
                                        } else {
                                            loadWikipedia('ISO_639%3A' + territory[22], '#language-wikipedia-text');
                                        }
                                    }
                                });
                        }
                });
            }

    * */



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

    function countryText(culture){
        switch (culture.stateType) {
            case 'federated_state':
                return `${conjugate(culture?.federatedState?.name.grammaticalNumber, "", "The ", "The ")}${culture?.federatedState?.name.name} ${conjugate(culture?.federatedState?.name.grammaticalNumber, "is", "is", "are")} a state of ${conjugate(culture.federatedState.federalState.officialName.grammaticalNumber, "", "the ", "the ")}${culture.federatedState.federalState.officialName.name}, ${areaText(culture.federatedState.federalState, culture.federatedState.federalState.area, culture.federatedState.federalState.region, culture.federatedState.federalState.continent)}`;
            case 'unitary_state':
                return `${conjugate(culture?.unitaryState?.name.grammaticalNumber, "", "The ", "The ")}${culture?.unitaryState?.name.name} ${conjugate(culture?.unitaryState?.name.grammaticalNumber, "is", "is", "are")} a country, ${areaText(culture.unitaryState, culture.unitaryState.area, culture.unitaryState.region, culture.unitaryState.continent)}`;
            case 'dependency':
                return `${conjugate(culture.dependency.name.grammaticalNumber, "", "The ", "The ")}${culture.dependency.name.name} ${conjugate(culture.dependency.name.grammaticalNumber, "is", "is", "are")} a dependency of ${conjugate(culture.dependency.state.name.grammaticalNumber, "", "the ", "the ")}${culture.dependency.state.name.name}, ${areaText(culture.dependency.state, culture.dependency.area, culture.dependency.region, culture.dependency.continent)}`;
        }

        return '';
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
                        <img src={"/storage/flags/" + country?.slug + ".svg"} />
                        {/*<div className="language-name">{country.flag?.shape}</div>*/}
                    </div>
                ) : null}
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
            <div className={'country'}>
            <p>
                {countryText(country)}
            </p>
            </div>
            <div className={'country-otl'}>

            </div>
            <div className={'language'}>
            <p>
                The <strong>{country?.languoid?.name}</strong> language is the official language of <Conjugation grammaticalNumber={state?.name.grammaticalNumber} singular={"The "} plural={"The "} none={""} />{state?.name.name}.
            </p>
            </div>
            <div className={'language-otl'}>
                <table>
                    <tr>
                        <th>Status</th>
                        <td className={"value"}>
                            {(unescoLanguageStatusLabel ? <div>{unescoLanguageStatusLabel} (UNESCO)</div> : null)}
                            {(ethnologueLanguageStatusLabel ?
                                <div>{ethnologueLanguageStatusLabel} (Ethnologue)</div> : null)}
                        </td>
                    </tr>
                    <tr>
                        <th>No. of Speakers</th>
                        <td>{numberOfSpeakers}</td>
                    </tr>
                    {(unescoLanguageAtlasId ? <tr className="record">
                        <th>UNESCO Language Atlas</th>
                        <td className="value">{(unescoLanguageAtlasUrl ? <a href={unescoLanguageAtlasUrl} target="_blank" rel="noopener noreferrer">{unescoLanguageAtlasId}</a> : unescoLanguageAtlasId)}</td>
                    </tr> : null)}
                    {(linguasphereId ? <tr className="record">
                        <th>Linguasphere</th>
                        <td className="value">{(linguasphereUrl ? <a href={linguasphereUrl} target="_blank" rel="noopener noreferrer">{linguasphereId}</a> : linguasphereId)}</td>
                    </tr> : null)}
                    {(linguistListId ? <tr className="record">
                        <th>Linguist List</th>
                        <td className="value">{(linguistListUrl ? <a href={linguistListUrl} target="_blank" rel="noopener noreferrer">{linguistListId}</a> : linguistListId)}</td>
                    </tr> : null)}
                    {(endangeredLanguagesId ? <tr className="record">
                        <th>Endangered Languages</th>
                        <td className="value">{(endangeredLanguagesUrl ? <a href={endangeredLanguagesUrl} target="_blank" rel="noopener noreferrer">{endangeredLanguagesId}</a> : endangeredLanguagesId)}</td>
                    </tr> : null)}
                </table>
                <div className={'wikipedia'}>
                    <p>The <b>{country?.languoid?.name} language</b> of Altera is based on <b>{country?.languoid?.source.name}</b> {country?.languoid?.source?.notes ? ' (' + country?.languoid?.source?.notes + ')' : ''}.</p>
                {wikipediaText && wikipediaText.split('\n').map((line, index) => <p key={index}>{line}</p>)}
                {wikipediaUrl && <p className="readmore"><a href={wikipediaUrl} target="_blank" rel="noopener noreferrer">Read more on Wikipedia</a></p>}
                </div>
            </div>
            <div className={'script'}></div>
            <div className={'script-otl'}></div>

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
