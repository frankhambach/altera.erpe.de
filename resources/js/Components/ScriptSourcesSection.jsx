import React, {useEffect, useState} from "react";

export default function ScriptSourcesSection({ script }) {
    const [wikipediaText, setWikipediaText] = useState(null);
    const [wikipediaUrl, setWikipediaUrl] = useState(null);

    const resetData = function() {
        setWikipediaUrl(null);
        setWikipediaText(null);
    }

    useEffect(() => {
        resetData();
        if (script?.source?.isoCode) {
            fetch('https://en.wikipedia.org/api/rest_v1/page/summary/ISO_15924%3A' + script.source.isoCode[0].toUpperCase() + script.source.isoCode.substring(1)).then(response => response.json()).then(data => {
                setWikipediaText(data.extract);
                setWikipediaUrl(data.content_urls.desktop.page);
            });
        }
    }, [script?.source?.isoCode]);

    return <div className={'script-source'}>
        <div className={'wikipedia'}>
            <p>The <b>{script?.name} script</b> of Altera is based
                on <b>{script?.source.name}</b>.
            </p>
            {wikipediaText && wikipediaText.split('\n').map((line, index) => <p key={index}>{line}</p>)}
            {wikipediaUrl &&
                <p className="readmore"><a href={wikipediaUrl} target="_blank" rel="noopener noreferrer">Read more
                    on Wikipedia</a></p>}
        </div>
        <table>
            <tbody>
            {(script?.source?.isoCode ? <tr>
                <th>ISO 15924</th>
                <td>{script.source.isoCode[0].toUpperCase() + script.source.isoCode.substring(1)}</td>
            </tr> : null)}
            </tbody>
        </table>
    </div>
}
