import {useCallback, useEffect, useRef, useState} from 'react';
import {computeFeatureBounds} from '@/lib/geo/featureBounds';
import {rankForRadius, RESOLUTIONS} from '@/lib/globe/resolutions';
import {getBaseScale} from '@/lib/geo/viewport';

const GEOJSON_BASE_URL = '/storage/geojson/';

const NOTHING_LOADED = {features: null, resolutions: new Map()};

/**
 * Add the geometry of one rank to what has been loaded.
 *
 * `features` stays the first geometry that arrived. The globe's elements and
 * the lookups are built from it, and a finer geometry changes neither.
 */
export function addResolution(data, rank, features) {
    const [known] = data.resolutions.values();

    return {
        features: data.features ?? features,
        resolutions: new Map(data.resolutions).set(rank, {
            featuresById: new Map(features.map(feature => [feature.properties.id, feature])),
            bounds: computeFeatureBounds(features, known?.bounds)
        })
    };
}

/**
 * Load the polities' geometries, finer ones only when they are needed.
 *
 * The geometry for the globe at rest is fetched at once. `requestDetail` is
 * called with the globe's radius in pixels when that is no longer enough, and
 * may be called on every frame: each file is requested once.
 */
export function useFeatures() {
    const [data, setData] = useState(NOTHING_LOADED);
    const [error, setError] = useState(null);

    const requestedRef = useRef(new Set());

    const load = useCallback(rank => {
        if (rank >= RESOLUTIONS.length || requestedRef.current.has(rank)) return;
        requestedRef.current.add(rank);

        const {file} = RESOLUTIONS[rank];

        fetch(GEOJSON_BASE_URL + file)
            .then(response => {
                if (!response.ok) {
                    throw new Error(`${response.status} ${response.statusText}`);
                }
                return response.json();
            })
            .then(({features}) => setData(current => addResolution(current, rank, features)))
            .catch(loadError => {
                console.error(`Failed to load ${file}`, loadError);
                setError(loadError);

                // Finer geometry is slower to draw, but better than a gap.
                load(rank + 1);
            });
    }, []);

    const requestDetail = useCallback(radius => load(rankForRadius(radius)), [load]);

    useEffect(() => requestDetail(getBaseScale()), [requestDetail]);

    return {...data, error, requestDetail};
}
