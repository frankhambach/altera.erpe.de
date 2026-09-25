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
 * Returns the features of the finest resolution received so far, which
 * resolution that is, and the last load error if one occurred.
 */
export function useTerritories() {
    const [territories, setTerritories] = useState(null);
    const [resolution, setResolution] = useState(null);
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
                .then(data => {
                    if (isCancelled || !accepts(rank)) return;

                    computeFeatureBounds(data.features);
                    setTerritories(data.features);
                    setResolution(name);
                })
                .catch(loadError => {
                    if (isCancelled) return;
                    console.error(`Failed to load ${name}-resolution territories`, loadError);
                    setError(loadError);
                });
        });

        return () => { isCancelled = true; };
    }, []);

    return {territories, resolution, error};
}
