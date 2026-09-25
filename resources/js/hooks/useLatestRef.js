import {useEffect, useRef} from 'react';

/**
 * A ref that always holds the most recent value.
 *
 * For handing React values to code that captured its scope once and keeps
 * running afterwards — D3 listeners bound on enter, an animation loop, a
 * subscription. Reading `ref.current` at call time gets the current value
 * instead of whatever was in scope when the listener was attached.
 *
 * The write happens after commit, so only read this from callbacks that run
 * in response to something, never during render.
 */
export function useLatestRef(value) {
    const ref = useRef(value);

    useEffect(() => {
        ref.current = value;
    });

    return ref;
}
