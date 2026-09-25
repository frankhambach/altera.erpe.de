import {useEffect, useRef, useState} from 'react';
import {computeFeatureBounds} from '@/lib/geo/featureBounds';

const GEOJSON_BASE_URL = '/storage/geojson/';

/**
 * Available geometries, coarsest first.
 *
 * All of them are requested at once: the coarse one draws a usable globe
 * quickly, the finer one replaces it when it arrives.
 */
const RESOLUTIONS = [
    {name: 'low', file: 'territories.d3.low.geojson'},
    {name: 'medium', file: 'territories.d3.medium.geojson'}
];

const NOTHING_LOADED = {territories: null, bounds: new Map(), resolution: null};

/**
 * Gate that only ever lets finer geometry through.
 *
 * The requests run in parallel, so a coarse response can arrive after a fine
 * one — on a warm cache, routinely. Without this the coarse geometry would
 * overwrite the fine geometry and the globe would stay blocky.
 *
 * Returns a predicate: call it with a resolution's rank, and it reports
 * whether that resolution should be applied, remembering the finest so far.
 */
export function createResolutionGate() {
    let loadedRank = -1;

    return function accepts(rank) {
        if (rank <= loadedRank) return false;
        loadedRank = rank;
        return true;
    };
}

/**
 * Load the territory geometries, progressively refining them.
 *
 * The features and their bounding caps are held in one piece of state so they
 * can never be observed out of step. React 17 does not batch updates made from
 * a promise callback, so two separate setters would render once with new
 * features and stale bounds.
 */
export function useTerritories() {
    const [data, setData] = useState(NOTHING_LOADED);
    const [error, setError] = useState(null);

    const gateRef = useRef(null);

    useEffect(() => {
        let isCancelled = false;
        const accepts = createResolutionGate();
        gateRef.current = accepts;

        RESOLUTIONS.forEach(({name, file}, rank) => {
            fetch(GEOJSON_BASE_URL + file)
                .then(response => {
                    if (!response.ok) {
                        throw new Error(`${response.status} ${response.statusText}`);
                    }
                    return response.json();
                })
                .then(loaded => {
                    // A finer resolution already won; this response is stale.
                    if (isCancelled || !accepts(rank)) return;

                    setData({
                        territories: loaded.features,
                        bounds: computeFeatureBounds(loaded.features),
                        resolution: name
                    });
                })
                .catch(loadError => {
                    if (isCancelled) return;
                    console.error(`Failed to load ${name}-resolution territories`, loadError);
                    setError(loadError);
                });
        });

        return () => { isCancelled = true; };
    }, []);

    return {...data, error};
}
