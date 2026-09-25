import {useEffect, useMemo, useRef} from 'react';

const EDGE_PADDING = 8;
const POINTER_OFFSET = 30;

/**
 * Slightly longer than the CSS opacity transition, so the element is only
 * taken out of the layout once it has finished fading.
 */
const HIDE_DELAY = 220;

/**
 * Show, move and hide the tooltip by writing to its element.
 *
 * React renders the tooltip's *content* from hovered state; its position is
 * written straight to the node instead. Following the pointer through React
 * would re-render on every mousemove, and the content it renders would not
 * change — only the two coordinates would.
 *
 * Positioning is coalesced into an animation frame so a burst of mousemove
 * events costs one layout rather than one per event.
 */
export function useTooltipController(tooltipRef) {
    const frameRef = useRef(null);
    const hideTimeoutRef = useRef(null);

    const controller = useMemo(() => {
        function moveTo(event) {
            const tooltip = tooltipRef.current;
            if (!tooltip) return;

            if (frameRef.current) {
                cancelAnimationFrame(frameRef.current);
            }

            // pageX/pageY are read now; the event is gone by the next frame.
            const {pageX, pageY} = event;

            frameRef.current = requestAnimationFrame(() => {
                const box = tooltip.getBoundingClientRect();

                const maxLeft = window.innerWidth - box.width - EDGE_PADDING;
                const maxTop = window.innerHeight - box.height - EDGE_PADDING;

                const left = Math.max(EDGE_PADDING, Math.min(maxLeft, pageX - box.width / 2));
                const top = Math.max(EDGE_PADDING, Math.min(maxTop, pageY + POINTER_OFFSET));

                tooltip.style.left = `${left}px`;
                tooltip.style.top = `${top}px`;
                frameRef.current = null;
            });
        }

        return {
            showAt(event) {
                const tooltip = tooltipRef.current;
                if (!tooltip) return;

                if (hideTimeoutRef.current) {
                    clearTimeout(hideTimeoutRef.current);
                    hideTimeoutRef.current = null;
                }

                tooltip.style.visibility = 'visible';
                tooltip.style.opacity = '1';
                tooltip.setAttribute('aria-hidden', 'false');

                moveTo(event);
            },

            /** Follow the pointer, but only while already visible. */
            follow(event) {
                const tooltip = tooltipRef.current;
                if (!tooltip || tooltip.style.visibility === 'hidden') return;

                moveTo(event);
            },

            hide() {
                const tooltip = tooltipRef.current;
                if (!tooltip) return;

                tooltip.style.opacity = '0';
                tooltip.setAttribute('aria-hidden', 'true');

                if (hideTimeoutRef.current) {
                    clearTimeout(hideTimeoutRef.current);
                }

                hideTimeoutRef.current = setTimeout(() => {
                    tooltip.style.visibility = 'hidden';
                    hideTimeoutRef.current = null;
                }, HIDE_DELAY);

                if (frameRef.current) {
                    cancelAnimationFrame(frameRef.current);
                    frameRef.current = null;
                }
            }
        };
    }, [tooltipRef]);

    useEffect(() => () => {
        if (frameRef.current) cancelAnimationFrame(frameRef.current);
        if (hideTimeoutRef.current) clearTimeout(hideTimeoutRef.current);
    }, []);

    return controller;
}
