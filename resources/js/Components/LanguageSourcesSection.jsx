import React, {useEffect, useState} from "react";

export default function LanguageSourcesSection({ languoid }) {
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

                    if (record.unescoLanguageAtlasId?.type != 'uri') {
                        setUnescoLanguageAtlasId(record.unescoLanguageAtlasId?.value);
                        setUnescoLanguageAtlasUrl(record.unescoLanguageAtlasUrl?.value);
                    }

                    setLinguasphereId(record.linguasphereId?.value);
                    setLinguasphereUrl(record.linguasphereUrl?.value);
                    setLinguistListId(record.linguistListId?.value);
                    setLinguistListUrl(record.linguistListUrl?.value);
                    setEndangeredLanguagesId(record.endangeredLanguagesId?.value);
                    setEndangeredLanguagesUrl(record.endangeredLanguagesUrl?.value);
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

    const resetData = function() {
        setUnescoLanguageStatusLabel(null);
        setEthnologueLanguageStatusLabel(null);
        setNumberOfSpeakers(null);
        setNumberOfSpeakersYear(null);

        setUnescoLanguageAtlasId(null);
        setUnescoLanguageAtlasUrl(null);
        setLinguasphereId(null);
        setLinguasphereUrl(null);
        setLinguistListId(null);
        setLinguistListUrl(null);
        setEndangeredLanguagesId(null);
        setEndangeredLanguagesUrl(null);
        setWikipediaArticleName(null);
        setWikipediaUrl(null);
        setWikipediaText(null);
    }

    useEffect(() => {
        resetData();
        if (languoid.source.glottologCode) {
            queryWikidata({glottolog: languoid.source.glottologCode});
        }
    }, [languoid?.source?.glottologCode]);

    useEffect(() => {
        if (wikipediaArticleName) {
            fetch('https://en.wikipedia.org/api/rest_v1/page/summary/' + wikipediaArticleName).then(response => response.json()).then(data => {
                setWikipediaText(data.extract);
                setWikipediaUrl(data.content_urls.desktop.page);
            });
        }
    }, [wikipediaArticleName]);

    return <div className={'language-source'}>
        <div className={'wikipedia'}>
            <p>The <b>{languoid?.name} language</b> of Altera is based
                on <b>{languoid?.source.name}</b>{languoid?.source?.notes ? ' (' + languoid?.source?.notes + ').' : '.'}
            </p>
            {wikipediaText && wikipediaText.split('\n').map((line, index) => <p key={index}>{line}</p>)}
            {wikipediaUrl &&
                <p className="readmore"><a href={wikipediaUrl} target="_blank" rel="noopener noreferrer">Read more
                    on Wikipedia</a></p>}
        </div>
        <table>
            <tbody>
            <tr>
                <th>Status</th>
                <td className={"value"}>
                    <div>{languoid?.source.status}</div>
                    {(unescoLanguageStatusLabel ? <div>{unescoLanguageStatusLabel} (UNESCO)</div> : null)}
                    {(ethnologueLanguageStatusLabel ?
                        <div>{ethnologueLanguageStatusLabel} (Ethnologue)</div> : null)}
                </td>
            </tr>
            <tr>
                <th>No. of Speakers</th>
                <td>{numberOfSpeakers?.toLocaleString()}</td>
            </tr>
            {(languoid?.source?.isoCode ? <tr>
                <th>ISO 639-3</th>
                <td><a href={"https://iso639-3.sil.org/code/" + languoid.source.isoCode} target="_blank" rel="noopener noreferrer">{languoid.source.isoCode}</a></td>
            </tr> : null)}
            {(languoid?.source?.glottologCode ?
            <tr>
                <th>Glottolog</th>
                <td><a href={"http://glottolog.org/resource/languoid/id/" + languoid?.source.glottologCode} target="_blank" rel="noopener noreferrer">{languoid?.source.glottologCode}</a></td>
            </tr> : null)}
            {(unescoLanguageAtlasId ? <tr className="record">
                <th>UNESCO Language Atlas</th>
                <td className="value">{(unescoLanguageAtlasUrl ?
                    <a href={unescoLanguageAtlasUrl} target="_blank"
                       rel="noopener noreferrer">{unescoLanguageAtlasId}</a> : unescoLanguageAtlasId)}</td>
            </tr> : null)}
            {(linguasphereId ? <tr className="record">
                <th>Linguasphere</th>
                <td className="value">{(linguasphereUrl ? <a href={linguasphereUrl} target="_blank"
                                                                   rel="noopener noreferrer">{linguasphereId}</a> : linguasphereId)}</td>
            </tr> : null)}
            {(linguistListId ? <tr className="record">
                <th>Linguist List</th>
                <td className="value">{(linguistListUrl ? <a href={linguistListUrl} target="_blank"
                                                                   rel="noopener noreferrer">{linguistListId}</a> : linguistListId)}</td>
            </tr> : null)}
            {(endangeredLanguagesId ? <tr className="record">
                <th>Endangered Languages</th>
                <td className="value">{(endangeredLanguagesUrl ?
                    <a href={endangeredLanguagesUrl} target="_blank"
                       rel="noopener noreferrer">{endangeredLanguagesId}</a> : endangeredLanguagesId)}</td>
            </tr> : null)}
            </tbody>
        </table>
    </div>
}
