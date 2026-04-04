import React, { useRef, useEffect, useMemo, useState } from "react";
import * as d3 from "d3";

export default function Globe({ geoData }) {
    const containerRef = useRef();
    const svgRef = useRef();

    // camera state (do NOT use React state here)
    const rotationRef = useRef([0, 0, 0]);
    const scaleRef = useRef(1);

    // expose focus function to React UI
    const focusRef = useRef(null);

    const [progress, setProgress] = useState(0); // 0 = full, 1 = compact

    // build country list once
    const countries = useMemo(() => {
        if (!geoData) return [];
        return geoData
            .map(f => ({
                name: f.name,
                feature: f,
            }))
            .sort((a, b) => a.name.localeCompare(b.name));
    }, [geoData]);

    useEffect(() => {
        if (!geoData) return;

        const svg = d3.select(svgRef.current);
        svg.selectAll("*").remove();

        let width = containerRef.current.clientWidth;
        let height = containerRef.current.clientHeight;

        let baseScale = Math.min(width, height) / 2.2;

        const projection = d3.geoOrthographic()
            .translate([width / 2, height / 2])
            .scale(baseScale)
            .clipAngle(90);

        const path = d3.geoPath(projection);

        const background = svg.append("circle").attr("fill", "white");
        const g = svg.append("g");

        const graticule = d3.geoGraticule();
        const graticulePath = g.append("path")
            .datum(graticule())
            .attr("fill", "none")
            .attr("stroke", "#999")
            .attr("stroke-opacity", 0.5)
            .attr("stroke-width", 0.5);

        function render() {
            width = containerRef.current.clientWidth;
            height = containerRef.current.clientHeight;
            baseScale = Math.min(width, height) / 2.2;

            projection
                .translate([width / 2, height / 2])
                .rotate(rotationRef.current)
                .scale(baseScale * scaleRef.current);
            console.log(rotationRef.current, scaleRef.current);

            background
                .attr("cx", width / 2)
                .attr("cy", height / 2)
                .attr("r", baseScale * scaleRef.current);

            svg.selectAll("path").attr("d", path);
        }

        // Draw countries
        svg.selectAll("path.territory")
            .data(geoData)
            .join("path")
            .attr("class", "territory")
            .attr("fill", "#69b3a2")
            .attr("stroke", "#333")
            .on("click", (event, d) => focusCountry(d));

        // Zoom
        const zoom = d3.zoom()
            .scaleExtent([1, 8])
            .on("zoom", (event) => {
                scaleRef.current = event.transform.k;
                render();
            });

        //svg.call(zoom);

        // --- Trackball helpers ---
        function projectToSphere(x, y) {
            const r = baseScale * scaleRef.current;
            //const r = Math.min(width, height) / 2;
            const nx = (x - width / 2) / r;
            const ny = (y - height / 2) / r;
            const d = nx * nx + ny * ny;

            if (d > 1) {
                const s = 1 / Math.sqrt(d);
                return [nx * s, ny * s, 0];
            }
            return [nx, ny, Math.sqrt(1 - d)];
        }

        function cross(a, b) {
            return [
                a[1]*b[2] - a[2]*b[1],
                a[2]*b[0] - a[0]*b[2],
                a[0]*b[1] - a[1]*b[0]
            ];
        }

        function dot(a, b) {
            return a[0]*b[0] + a[1]*b[1] + a[2]*b[2];
        }

        function rotationFromVectors(v0, v1) {
            const axis = cross(v0, v1);
            const angle = Math.acos(Math.max(-1, Math.min(1, dot(v0, v1))));
            const k = angle / Math.sqrt(dot(axis, axis) || 1);

            return [
                axis[1] * k * (180 / Math.PI),
                axis[0] * k * (180 / Math.PI),
                0
            ];
        }

        let v0, r0;
        let velocity = [0, 0];
        let inertiaFrame = null;

        function stopInertia() {
            if (inertiaFrame) {
                cancelAnimationFrame(inertiaFrame);
            }
        }

        function startInertia() {
            function step() {
                velocity[0] *= 0.6;
                velocity[1] *= 0.6;

                if (Math.abs(velocity[0]) < 0.01 && Math.abs(velocity[1]) < 0.01) {
                    return;
                }

                rotationRef.current = [
                    rotationRef.current[0] + velocity[0],
                    rotationRef.current[1] + velocity[1],
                    0
                ];

                render();
                inertiaFrame = requestAnimationFrame(step);
            }

            inertiaFrame = requestAnimationFrame(step);
        }

        const drag = d3.drag()
            .on("start", (event) => {
                stopInertia();
                v0 = projectToSphere(event.x, event.y);
                r0 = rotationRef.current.slice();
                velocity = [0, 0];
            })
            .on("drag", (event) => {
                const v1 = projectToSphere(event.x, event.y);
                const delta = rotationFromVectors(v0, v1);

                rotationRef.current = [
                    r0[0] + delta[0],
                    r0[1] + delta[1],
                    0
                ];

                velocity = [delta[0], delta[1]];
                render();
            })
            .on("end", () => startInertia());

        svg.call(drag).call(zoom);

        // --- Focus logic (shared by click + dropdown) ---
        function focusCountry(feature) {
            // --- Compute target rotation first ---
            const centroid = d3.geoCentroid(feature.geometry);
            const targetRotation = [-centroid[0], -centroid[1], 0];
            console.log('targetRotation = ', targetRotation);

            // --- Use a TEMPORARY projection to compute bounds correctly ---
            const tempProjection = d3.geoOrthographic()
                .rotate(targetRotation)
                .scale(baseScale/* * scaleRef.current*/);

            const tempPath = d3.geoPath(tempProjection);

            const [[x0, y0], [x1, y1]] = tempPath.bounds(feature.geometry);

            const dx = x1 - x0;
            const dy = y1 - y0;

            const targetK = Math.max(1, Math.min(8, Math.min(width / dx, height / dy) * 0.8));// / baseScale;

            const startRotation = rotationRef.current;
            const rotateInterp = d3.interpolate(startRotation, targetRotation);
            const kInterp = d3.interpolate(scaleRef.current, targetK);

            svg.transition()
                .duration(12500)
                .ease(d3.easeCubicInOut)
                .call(
                    zoom.transform,
                    d3.zoomIdentity.scale(targetK)
                )
                .tween("camera", () => (t) => {
                    console.log(t);
                    rotationRef.current = rotateInterp(t);
                    scaleRef.current = kInterp(t);
                    render();
                });

            // keep zoom state in sync
            //svg.call(zoom.transform, d3.zoomIdentity.scale(targetK));
            /*svg.transition()
                .duration(1250)
                .call(zoom.transform, d3.zoomIdentity.scale(targetK));*/
        }

        // expose to React
        focusRef.current = focusCountry;

        const resizeObserver = new ResizeObserver(() => render());
        resizeObserver.observe(containerRef.current);

        render();

        return () => resizeObserver.disconnect();
    }, [geoData]);

    // React handler for dropdown
    function handleSelect(e) {
        const name = e.target.value;
        const item = countries.find(c => c.name === name);
        if (item && focusRef.current) {
            focusRef.current(item.feature);
        }
    }

    return (
        <div style={{ width: "100%", height: "100vh", display: "flex", flexDirection: "column" }}>
            <div
                ref={containerRef}
                style={{
                    width: "100%",
                    height: `${100 - progress * 66}vh`,
                    position: "relative"
                }}
            >
                <select
                    onChange={handleSelect}
                    defaultValue=""
                    style={{ position: "absolute", top: 10, left: 10, zIndex: 1 }}
                >
                    <option value="" disabled>Select a country...</option>
                    {countries.map(c => (
                        <option key={c.name} value={c.name}>{c.name}</option>
                    ))}
                </select>

                <svg ref={svgRef} style={{ width: "100%", height: "100%" }} />
            </div>

            <div style={{ flex: 1, background: "#f5f5f5" }}>
                {/* Placeholder for country details */}
            </div>
        </div>
    );

    return (
        <div>
            <select onChange={handleSelect} defaultValue="">
                <option value="" disabled>Select a country...</option>
                {countries.map(c => (
                    <option key={c.name} value={c.name}>{c.name}</option>
                ))}
            </select>

            <svg ref={svgRef} style={{ width: "100%", height: "100%" }} />
        </div>
    );
}
