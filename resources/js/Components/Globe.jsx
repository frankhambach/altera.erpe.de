import React, {useEffect, useMemo, useRef, useState} from "react";
import * as d3 from "d3";
import Tooltip from "@/Components/Tooltip";
import {Inertia} from "@inertiajs/inertia";

export default function Globe({ aspect, cultures, groups, country }) {
    const [currentAspect, setCurrentAspect] = useState(aspect || '');
    // sync whenever the server-provided aspect changes (Inertia visit may update props)
    useEffect(() => setCurrentAspect(aspect), [aspect]);
    const currentAspectRef = useRef(currentAspect);
    useEffect(() => { currentAspectRef.current = currentAspect; }, [currentAspect]);

    const [currentCountrySlug, setCurrentCountrySlug] = useState(country?.slug || '');
    useEffect(() => setCurrentCountrySlug(country?.slug || ''), [country]);

    const previousCountrySlugRef = useRef('');

    const [territories, setTerritories] = useState(null);
    const [hoveredId, setHoveredId] = useState(null);

    const containerRef = useRef();
    const svgRef = useRef();
    const tooltipRef = useRef();

    // camera state (do NOT use React state here)
    const rotationRef = useRef([0, -30, 0]);
    const scaleRef = useRef(1);

    const maxScale = 10;

    const territoriesById = useMemo(() => new Map(territories?.map(territory => [territory.properties.id, territory])), [territories]);
    const culturesById = useMemo(() => new Map(cultures.map(culture => [culture.id, culture])), [cultures]);
    const groupsById = useMemo(() => new Map(groups.map(group => [group.id, group])), [groups]);
    const groupIdsBySubGroupId = useMemo(() => new Map(groups.flatMap(group => group.subGroups.map(subGroup => [subGroup.id, group.id]))), [groups]);

    const territoriesBySlug = useMemo(() => new Map(territories?.map(territory => [territory.properties.slug, territory])), [territories]);

    const culturesByIdRef = useRef(culturesById);
    useEffect(() => { culturesByIdRef.current = culturesById; }, [culturesById]);
    const groupIdsBySubGroupIdRef = useRef(groupIdsBySubGroupId);
    useEffect(() => { groupIdsBySubGroupIdRef.current = groupIdsBySubGroupId; }, [groupIdsBySubGroupId]);

    const hoveredTerritory = useMemo(() => territoriesById.get(hoveredId)?.properties, [hoveredId, territoriesById]);
    const hoveredCulture = useMemo(() => culturesById.get(hoveredId), [hoveredId, culturesById]);
    const hoveredGroups = useMemo(() => getGroupIds(hoveredCulture).map(groupId => groupsById.get(groupId)), [hoveredCulture, groupsById]);
    const hoveredSubGroups = useMemo(() => hoveredCulture?.subGroups.flatMap(subGroupId => groupsById.get(groupIdsBySubGroupId.get(subGroupId)).subGroups.filter(subGroup => subGroup.id === subGroupId)) ?? [], [hoveredCulture, groupsById, groupIdsBySubGroupId]);

    // build country list once
    const countries = useMemo(() => {
        if (!territories) return [];
        return territories
            .map(f => ({
                name: f.properties.name,
                slug: f.properties.slug,
            }))
            .sort((a, b) => a.name.localeCompare(b.name));
    }, [territories]);

    useEffect(() => {
        const baseUrl = '/storage/geojson/';
        const lowResolutionUrl = baseUrl + 'territories.d3.low.geojson';
        const mediumResolutionUrl = baseUrl + 'territories.d3.medium.geojson';
        let isCancelled = false;

        // Load low-res first
        fetch(lowResolutionUrl)
            .then(response => response.json())
            .then(data => {
                if (!isCancelled) {
                    setTerritories(data.features)
                };
            });

        // Then load high-res
        fetch(mediumResolutionUrl)
            .then(response => response.json())
            .then(data => {
                if (!isCancelled) {
                    setTerritories(data.features);
                }
            });

        return () => { isCancelled = true; };
    }, []);

    function getGroupIds(culture) {
        if (!culture) {
            return [];
        }

        return culture.groups ? culture.groups : culture.subGroups.map(id => groupIdsBySubGroupIdRef.current.get(id)).filter(Boolean);
    }

    useEffect(() => {
        if (!territories) return;

        const svg = d3.select(svgRef.current);
        //svg.selectAll("*").remove();

        function getInitialProjection() {
            const width = containerRef.current.clientWidth;
            const height = containerRef.current.clientHeight;
            return d3.geoOrthographic()
                .translate([width / 2, height / 2])
                .scale(getBaseScale(width, height))
                .rotate([0,-30])
                .clipAngle(90);
        }

        function getBaseScale(width, height) {
            const viewportWidth = window.innerWidth;
            const viewportHeight = window.innerHeight;
            return Math.min(viewportWidth, viewportHeight) / 2.2;
        }

        const projection = getInitialProjection();
        const isInitialRendering = svg.select('path.territory').node() === null;

        const path = d3.geoPath(projection);

        if (!svg.select('.background').node()) {
            svg.append('circle').attr('class', 'background').attr('fill', 'white');
        }

        if (!svg.select('.graticules').node()) {
            const graticuleLayer = svg.append("g").attr('class', 'graticules');
            const graticule = d3.geoGraticule();
            const graticulePath = graticuleLayer.append("path")
                .datum(graticule())
                .attr("fill", "none")
                .attr("stroke", "#999")
                .attr("stroke-opacity", 0.5)
                .attr("stroke-width", 0.5);
        }

        svg.selectAll("path.territory")
            .data(territories, data => data.properties.id)
            .join(
                enter => enter.append('path')
                    .attr('class', data => {
                        const id = data.properties.id;
                        const culture = culturesById.get(id);
                        if (!culture) {
                            return 'territory';
                        }

                        const subGroupIds = culture.subGroups;
                        const groupIds = getGroupIds(culture);

                        const groupClasses = groupIds.map(groupId => 'g' + groupId).join(' ');
                        const subGroupClasses = subGroupIds.map(subGroupId => 'sg' + subGroupId).join(' ');
                        const currentClass = data.properties.slug === currentCountrySlug ? 'current' : '';
                        return `territory ${groupClasses} ${subGroupClasses} ${currentClass}`;
                    })
                    .attr('d', path)
                    //.style('opacity', 1)
                    .on('mouseover', function(event, data) {
                        const id = data.properties.id;
                        const culture = culturesByIdRef.current?.get(id);
                        if (culture) {
                            const subGroupIds = culture.subGroups;
                            const groupIds = getGroupIds(culture);

                            containerRef.current.className = `map ${groupIds.map(groupId => `active-g${groupId}`).join(' ')} ${subGroupIds.map(subGroupId => `active-sg${subGroupId}`).join(' ')}`;
                            //setActiveGroups(groupIds);
                            //setActiveSubGroups(subGroupIds);
                        }

                        setHoveredId(id);
                        // merge: let culture metadata override any stale geometry-derived properties
                        //setActiveTerritory(Object.assign({}, data.properties || {}, culture));
                        showTooltipAt(event);
                    })
                    .on('click', function(event, data) {
                        const slug = data.properties.slug;
                        setCurrentCountrySlug(slug);
                        const mapSegment = currentAspectRef.current != 'countries' ? `/on/globe/with/${currentAspectRef.current}` : '';
                        const url = `/explore/country/${slug}${mapSegment}`;
                        Inertia.get(url, {}, { preserveState: true, preserveScroll: true, only: ["country"] });
                        event.stopPropagation();
                    })
                    .on('mousemove', function(event) {
                        moveTooltipTo(event);
                    })
                    .on('mouseout', function() {
                        hideTooltip();
                    })
                ,
                // UPDATE
                update => update.attr('d', path).attr('class', data => {
                        const id = data.properties.id;
                        const culture = culturesById.get(id);
                        if (!culture) {
                            return 'territory';
                        }

                        const subGroupIds = culture.subGroups;
                        const groupIds = getGroupIds(culture);

                        const groupClasses = groupIds.map(groupId => 'g' + groupId).join(' ');
                        const subGroupClasses = subGroupIds.map(subGroupId => 'sg' + subGroupId).join(' ');
                        const currentClass = data.properties.slug === currentCountrySlug ? 'current' : '';
                        return `territory ${groupClasses} ${subGroupClasses} ${currentClass}`;
                    }
                ),
                // EXIT
                exit => exit.remove());

        /*if (!svg.select('.current-country-overlay').node()) {
            svg.append('use').attr('class', 'current-country-overlay').attr('href', '#current').attr('fill', 'none');
        }*/
        svg.selectAll("path.current-territory")
            .data(territories.filter(territory => territory.properties.slug === currentCountrySlug), data => data.properties.id)
            .join("path")
            .attr('class', 'current-territory');

        // Sort features by area (priority)
        const featuresSorted = [...territories.filter(territory => territory.properties.slug === currentCountrySlug), ...[...territories.filter(territory => territory.properties.slug !== currentCountrySlug)].sort(
            (a, b) => d3.geoArea(b) - d3.geoArea(a)
        )];

        // LABEL INIT
        const labelLayer = svg.select('.labels').node() ? svg.select('.labels') : svg.append('g').attr('class', 'labels');
        labelLayer.selectAll("text")
            .data(featuresSorted, d => d.properties.id)
            .join("text")
            .style("pointer-events", "none")
            //.style("opacity", 0)
            .text(data => data.properties.name)
            .attr('class', data => {
                const id = data.properties.id;
                const culture = culturesById.get(id);
                if (!culture) {
                    return 'label';
                }

                const subGroupIds = culture.subGroups;
                const groupIds = getGroupIds(culture);

                const groupClasses = groupIds.map(groupId => 'g' + groupId).join(' ');
                const subGroupClasses = subGroupIds.map(subGroupId => 'sg' + subGroupId).join(' ');
                return `label ${groupClasses} ${subGroupClasses}`;
            });

        if (!svg.select('.shadow').node()) {
            // svg defs: radial gradient + subtle drop shadow for spherical look
            const defs = svg.append('defs');
            const radial = defs.append('radialGradient').attr('id', 'globeGradient').attr('cx', '35%').attr('cy', '30%').attr('r', '75%');
            radial.append('stop').attr('offset', '0%').attr('stop-color', '#ffffff').attr('stop-opacity', 0);
            //radial.append('stop').attr('offset', '85%').attr('stop-color', '#ffffff').attr('stop-opacity', 0.1);
            radial.append('stop').attr('offset', '100%').attr('stop-color', '#000000').attr('stop-opacity', 0.1);

            //const filter = defs.append('filter').attr('id', 'globeDrop').attr('x', '-50%').attr('y', '-50%').attr('width', '200%').attr('height', '200%');
            //filter.append('feDropShadow').attr('dx', 0).attr('dy', 12).attr('stdDeviation', 14).attr('flood-color', '#000').attr('flood-opacity', 0.22);

            svg.append('circle').attr('class', 'shadow').attr('fill', 'url(#globeGradient)');
        }

        // Zoom
        const zoom = d3.zoom()
            .scaleExtent([1, maxScale])
            .on("zoom", (event) => {
                scaleRef.current = event.transform.k;
                render();
            });


        const drag = d3.drag()
            .on("start", (event) => {
                stopInertia();
                v0 = projectToSphere(event.x, event.y);
                vp = v0;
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

                const deltap = rotationFromVectors(vp, v1);
                vp = v1;
                velocity = [deltap[0], deltap[1]];
                render();
            })
            .on("end", () => startInertia());

        svg.call(drag).call(zoom);

        function overlaps(a, b) {
            return !(a.x2 < b.x1 || a.x1 > b.x2 || a.y2 < b.y1 || a.y1 > b.y2);
        }

        function render() {
            const width = containerRef.current.clientWidth;
            const height = containerRef.current.clientHeight;
            const baseScale = getBaseScale(width, height);
            //console.log('render');

            //console.log(width, height, scaleRef.current, baseScale * scaleRef.current);
            //console.trace();
            svg.selectAll("circle")
            //background
                .attr("cx", width / 2)
                .attr("cy", height / 2)
                .attr("r", baseScale * scaleRef.current);

            projection
                .translate([width / 2, height / 2])
                .rotate(rotationRef.current)
                .scale(baseScale * scaleRef.current);

            svg.selectAll("path").attr("d", path);

            // --- LABELS ---
            const placed = [];

            labelLayer.selectAll("text")
                .each(function(d) {
                    const el = d3.select(this);

                    const centroidGeo = d3.geoCentroid(d);

                    const visible =
                        d3.geoDistance(centroidGeo, [
                            -rotationRef.current[0],
                            -rotationRef.current[1]
                        ]) < Math.PI / 2.5;

                    if (!visible) {
                        el.style("opacity", 0);
                        return;
                    }

                    const [x, y] = projection(centroidGeo) || [];
                    if (!x || !y) {
                        el.style("opacity", 0);
                        return;
                    }

                    const [[x0, y0], [x1, y1]] = path.bounds(d);
                    const area = (x1 - x0) * (y1 - y0);

                    const maxCutoffArea = Math.min(height, width);
                    if (area < maxCutoffArea + (maxCutoffArea - scaleRef.current * maxCutoffArea) / (maxScale - 1)) {
                        el.style("opacity", 0);
                        return;
                    }

                    const fontSize = Math.max(12, Math.min(20, (area * 2 / 5000) + 12));

                    const labelHeight = fontSize;
                    const labelWidth = el.text().length * fontSize;
                    const labelBoundingBox = {
                        x1: x - labelWidth / 2,
                        x2: x + labelWidth / 2,
                        y1: y - labelHeight / 2,
                        y2: y + labelHeight / 2,
                    };
                    const tooClose = placed.some(p => overlaps(labelBoundingBox, p));
                    // TODO: try again with smaller font

                    if (tooClose) {
                        el.style("opacity", 0);
                        return;
                    }

                    el
                        .attr("x", x)
                        .attr("y", y)
                        .attr("font-size", fontSize)
                        .style("opacity", 1);

                    placed.push(labelBoundingBox);
                });
        }

        let tooltipTimeout = null;
        let tooltipAnimationFrame = null;

        // Draw countries
        function moveTooltip(tooltip, event) {
            if (tooltipAnimationFrame) {
                cancelAnimationFrame(tooltipAnimationFrame);
            }

            tooltipAnimationFrame = requestAnimationFrame(() => {
                const padding = 8;
                const tooltipRectangle = tooltip.getBoundingClientRect();
                const viewportWidth = window.innerWidth;
                const viewportHeight = window.innerHeight;
                let left = event.pageX - tooltipRectangle.width / 2;
                let top = event.pageY + 30;

                if (left + tooltipRectangle.width + padding > viewportWidth) {
                    left = viewportWidth - tooltipRectangle.width - padding;
                }

                if (left < padding) {
                    left = padding;
                }
                if (top + tooltipRectangle.height + padding > viewportHeight) {
                    top = viewportHeight - tooltipRectangle.height - padding;
                }

                if (top < padding) {
                    top = padding;
                }

                tooltip.style.left = left + 'px';
                tooltip.style.top = top + 'px';
                tooltipAnimationFrame = null;
            });
        }

        function showTooltipAt(event) {
            const tooltip = tooltipRef.current;
            if (!tooltip) {
                return;
            }

            // clear any pending hide timeout
            if (tooltipTimeout) {
                clearTimeout(tooltipTimeout);
                tooltipTimeout = null;
            }

            tooltip.style.visibility = 'visible';
            tooltip.style.opacity = '1';
            tooltip.setAttribute('aria-hidden', 'false');
            //console.log('show tooltip');

            moveTooltip(tooltip, event);
        }

        // move tooltip to follow pointer (throttled)
        function moveTooltipTo(event) {
            const tooltip = tooltipRef.current;
            if (!tooltip || tooltip.style.visibility === 'hidden') {
                return;
            }

            moveTooltip(tooltip, event);
        }

        function hideTooltip() {
            const tooltip = tooltipRef.current;
            if (!tooltip) {
                return;
            }

            // fade out using opacity; after transition, hide visibility
            tooltip.style.opacity = '0';
            tooltip.setAttribute('aria-hidden', 'true');
            if (tooltipTimeout) {
                clearTimeout(tooltipTimeout);
            }

            tooltipTimeout = setTimeout(() => {
                if (tooltip)
                {
                    tooltip.style.visibility = 'hidden';
                }

                tooltipTimeout = null;
            }, 220); // slightly longer than CSS transition

            containerRef.current.className = 'map';
            setHoveredId(null);
            if (tooltipAnimationFrame) {
                cancelAnimationFrame(tooltipAnimationFrame);
                tooltipAnimationFrame = null;
            }
        }

        // --- Trackball helpers ---
        function projectToSphere(x, y) {
            const width = containerRef.current.clientWidth;
            const height = containerRef.current.clientHeight;
            const r = getBaseScale(width, height) * scaleRef.current;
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

        let v0, vp, r0;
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

        function expand() {
            stopInertia();

            const heightInVh = country ? 34 : 100;
            const heightInterp = d3.interpolate(heightInVh, 100);

            const duration = 1250;
            const start = performance.now();

            function animate(now) {
                //console.log(now);
                const t = Math.min(1, (now - start) / duration);
                //console.log('t = ', t);

                if (t > 0) {
                    containerRef.current.style.height = `${heightInterp(t)}vh`;

                    render();

                    if (t === 1) {
                        svg.call(
                            zoom.transform,
                            d3.zoomIdentity.scale(scaleRef.current)
                        );

                        containerRef.current.style.removeProperty('height');
                        isAnimating = false;
                    }
                }

                if (t < 1) {
                    requestAnimationFrame(animate);
                }
            }

            isAnimating = true;
            requestAnimationFrame(animate);
        }

        let isAnimating = false;

        // --- Focus logic (shared by click + dropdown) ---
        function focusCountry(feature) {
            stopInertia();

            const heightInVh = country ? 34 : 100;
            //containerRef.current.style.height = `${containerHeight}vh`;

            const width = containerRef.current.clientWidth;
            const height = containerRef.current.clientHeight;
            const targetHeight = height / heightInVh * 34;
            //console.log(targetHeight, heightInVh, height);

            // --- Compute target rotation first ---
            const centroid = d3.geoCentroid(feature.geometry);
            const targetRotation = [-centroid[0], -centroid[1], 0];
            //console.log('targetRotation = ', targetRotation);

            // --- Use a TEMPORARY projection to compute bounds correctly ---
            const tempProjection = d3.geoOrthographic()
                .rotate(targetRotation)
                .scale(getBaseScale(width, targetHeight) /* * scaleRef.current*/);

            const tempPath = d3.geoPath(tempProjection);

            const [[x0, y0], [x1, y1]] = tempPath.bounds(feature.geometry);

            const dx = x1 - x0;
            const dy = y1 - y0;

            const targetK = Math.max(1, Math.min(maxScale, Math.min(width / dx, targetHeight / dy) * 0.8));// / baseScale;

            const startRotation = rotationRef.current;
            const rotateInterp = d3.interpolate(startRotation, targetRotation);
            const kInterp = d3.interpolate(scaleRef.current, targetK);
            //console.log('targetK = ', targetK, scaleRef.current);
            const heightInterp = d3.interpolate(heightInVh, 34);

            const duration = 1250;
            const start = performance.now();
            //console.log('start = ', start);

            let numFrames = 0;

            function animate(now) {
                //console.log(now);
                const t = Math.min(1, (now - start) / duration);
                //console.log('t = ', t);

                if (t > 0) {
                    ++numFrames;

                    rotationRef.current = rotateInterp(t);
                    scaleRef.current = kInterp(t);

                    containerRef.current.style.height = `${heightInterp(t)}vh`;

                    render();

                    if (t === 1) {
                        svg.call(
                            zoom.transform,
                            d3.zoomIdentity.scale(scaleRef.current)
                        );

                        containerRef.current.style.removeProperty('height');
                        //setContainerHeight(34);
                        console.log('number of frames', ++numFrames);
                        isAnimating = false;

                        /*const mapSegment = currentAspect ? `/on/map/${currentAspect}` : '';
                        const url = `/explore/country/${feature.properties.slug}${mapSegment}`;
                        Inertia.get(url, {}, { preserveState: true, preserveScroll: true });*/
                    }
                }

                if (t < 1) {
                    requestAnimationFrame(animate);
                }
            }

            isAnimating = true;
            requestAnimationFrame(animate);
        }

        function focusCountryImmediately(feature){
            const width = containerRef.current.clientWidth;
            const height = containerRef.current.clientHeight;

            const centroid = d3.geoCentroid(feature.geometry);
            const targetRotation = [-centroid[0], -centroid[1], 0];

            const tempProjection = d3.geoOrthographic()
                .rotate(targetRotation)
                .scale(getBaseScale(width, height));

            const tempPath = d3.geoPath(tempProjection);

            const [[x0, y0], [x1, y1]] = tempPath.bounds(feature.geometry);

            const dx = x1 - x0;
            const dy = y1 - y0;

            const k = Math.max(1, Math.min(maxScale, Math.min(width / dx, height / dy) * 0.8));// / baseScale;

            rotationRef.current = targetRotation;
            scaleRef.current = k;

            svg.call(
                zoom.transform,
                d3.zoomIdentity.scale(scaleRef.current)
            );
        }

        const resizeObserver = new ResizeObserver(() => { if (!isAnimating) { render(); } });
        resizeObserver.observe(containerRef.current);

        if (isInitialRendering) {
            // map newly rendered
            if (currentCountrySlug) {
                // initialProjection on country without animation
                focusCountryImmediately(territoriesBySlug.get(currentCountrySlug));
                previousCountrySlugRef.current = currentCountrySlug;
            } else {
                // default initialProjection
            }

            render();
        } else {

            render();

            // map already rendered
            //console.log(currentCountrySlug, previousCountrySlugRef.current);
            if (currentCountrySlug) { // use currentCountrySlug (easier to track in React state) rather than country prop directly, to avoid unnecessary focus if country object reference changes without actual country change)
                if (currentCountrySlug != previousCountrySlugRef.current) {
                    // if country is not the same as previousCountry then focusCountry
                    // previousCountry will be saved in ref
                    //console.log('animating to country ', currentCountrySlug);
                    focusCountry(territoriesBySlug.get(currentCountrySlug));
                    previousCountrySlugRef.current = currentCountrySlug;
                }
            } else {
                if (previousCountrySlugRef.current != null) {
                    expand();
                    previousCountrySlugRef.current = null;
                }
            }
        }

        return () => resizeObserver.disconnect();
    }, [territories, culturesById, groupIdsBySubGroupId, currentCountrySlug]);

    // Hide tooltip when clicking/tapping outside the map. Clicking on a path stops propagation so won't hide.
    useEffect(() => {
        function onDocClick(e) {
            if (containerRef.current && !containerRef.current.contains(e.target)) {
                hideTooltip();
            }
        }

        document.addEventListener('click', onDocClick);
        return () => document.removeEventListener('click', onDocClick);
    }, []);

    function handleAspectChange(event) {
        const next = event.target.value || '';
        setCurrentAspect(next);
        let url = next != 'countries' ? `/explore/globe/with/${next}` : '/explore/globe';
        if (currentCountrySlug) {
            const mapSegment = next ? `/on/globe/with/${next}` : '';
            url = `/explore/country/${currentCountrySlug}${mapSegment}`;
        }

        // Use Inertia to visit the new URL without full page reload and preserve component state
        Inertia.get(url, {}, { preserveState: true, preserveScroll: true });
    }

    // React handler for dropdown
    function handleSelect(e) {
        const slug = e.target.value;
        setCurrentCountrySlug(slug);
        const mapSegment = currentAspect != 'countries' ? `/on/globe/with/${currentAspect}` : '';
        const url = `/explore/country/${slug}${mapSegment}`;
        Inertia.get(url, {}, { preserveState: true, preserveScroll: true, only: ["country"] });
    }

    function handleExpand(event) {
        setCurrentCountrySlug(null);
        const mapSegment = currentAspect != 'countries' ? `/with/${currentAspect}` : '';
        const url = `/explore/globe`;
        Inertia.get(url, {}, { preserveState: true, preserveScroll: true, only: [] });
    }

    // height: `${100 - progress * 66}vh`,
    return (
        <div className={country != null ? 'territory-details' : 'explore'} style={{width: "100%", height: "100vh", display: "flex", flexDirection: "column"}}>
            <div
                ref={containerRef}
                className={'map'}>
                <div className="title">
                    <h1>Explore<br /><em>Altera</em></h1>
                    {/* aspect switcher combobox */}
                    <div className="aspect-switcher">
                        <label htmlFor="aspect-select">by </label>
                        <select id="aspect-select" aria-label="Map view" value={currentAspect} onChange={handleAspectChange}>
                            <option value="countries">Countries</option>
                            <option value="regions">Regions</option>
                            <option value="languages">Languages</option>
                            <option value="scripts">Scripts</option>
                        </select>
                    </div>
                    {/* culture selector
                    <div style={{marginTop: '8px'}}>
                        <label htmlFor="culture-select">Look for a territory</label>
                        <select id="culture-select" onChange={e => { const id = Number(e.target.value); if (id) flyToCulture(id, true); }} value="">
                            <option value="">-- select culture --</option>
                            {states.map(s => (
                                <option key={s.id} value={s.id}>{s.name || s.slug || `#${s.id}`}</option>
                            ))}
                        </select>
                    </div>*/}
                </div>
                <div className="territory-lookup">
                    <label htmlFor={"territory-select"}>Look for a territory</label>
                    <div className={"territory-switcher"}>
                        <select
                            id={"territory-select"}
                            onChange={handleSelect}
                            value={currentCountrySlug}
                        >
                            {countries.map(c => (
                                <option key={c.name} value={c.slug}>{c.name}</option>
                            ))}
                        </select>
                    </div>
                    <button onClick={handleExpand}>Expand</button>
                </div>

                <svg ref={svgRef} style={{width: "100%", height: "100%"}}/>
            </div>

            <Tooltip ref={tooltipRef} territory={hoveredTerritory} culture={hoveredCulture} aspect={aspect} groups={hoveredGroups} subGroups={hoveredSubGroups}/>

            <div className={'almanach'} style={{flex: 1, background: "#f5f5f5"}}>
                <h1>{country?.slug}</h1>
                <p style={{margin: "0 auto", padding: "2rem", width: "500px"}}>
                    Lorem ipsum dolor sit amet, consectetur adipiscing elit. Nunc eget commodo elit, id vulputate nulla.
                    Maecenas sed massa ultrices nulla tempor scelerisque sit amet eget ipsum. Vestibulum vel mauris a
                    velit finibus lobortis vel quis ipsum. Donec consectetur sapien est, ut aliquam mi pretium vitae.
                    Nam ornare turpis eu velit eleifend bibendum. Donec congue pretium sem hendrerit malesuada. Ut ut
                    lectus aliquet diam ultrices mollis. Fusce ac accumsan dui, eu lacinia velit. Lorem ipsum dolor sit
                    amet, consectetur adipiscing elit. Cras facilisis posuere sapien, eu ullamcorper elit semper sit
                    amet. In id viverra tellus. Class aptent taciti sociosqu ad litora torquent per conubia nostra, per
                    inceptos himenaeos. Cras finibus, justo ac aliquam mattis, nibh erat ullamcorper lectus, ac auctor
                    lorem odio ut lacus. Suspendisse euismod ex a nisl volutpat congue.

                    Nulla congue odio et nulla luctus, eget posuere lorem tempus. In mollis, nibh at sollicitudin
                    suscipit, leo dolor maximus purus, vitae ornare nunc tortor aliquet nisl. Proin id rutrum turpis,
                    sed rhoncus metus. Curabitur sed metus eros. Ut mattis eleifend lectus id dignissim. Aliquam erat
                    volutpat. Aliquam in elit nulla. Donec accumsan ante magna, ut iaculis leo congue nec. Proin
                    convallis massa id ex porttitor varius.

                    Maecenas rhoncus dictum varius. Pellentesque nec neque eget massa porttitor mollis sit amet quis
                    dui. Nulla vitae sapien id dolor mattis bibendum. Vivamus nec porta ante, eu vestibulum eros. Fusce
                    sagittis dictum nibh in malesuada. Mauris non odio quis erat facilisis fringilla sit amet eu odio.
                    Pellentesque at tempus massa. Phasellus quis turpis nisl. Aenean luctus egestas efficitur. Duis
                    congue massa quis tellus congue egestas.

                    Aenean quis finibus nisi. Vivamus posuere accumsan orci, sit amet posuere urna cursus at. Fusce a
                    quam ipsum. Proin id neque ipsum. Aenean nec auctor massa. Nam vel mi non turpis consequat molestie.
                    Pellentesque fringilla purus vel libero laoreet ullamcorper. Etiam aliquet viverra semper. Nullam
                    non sagittis est. Integer luctus eros quis tristique ornare. Suspendisse ullamcorper leo non mattis
                    rhoncus. Etiam posuere at turpis sit amet efficitur.

                    Proin nec dui neque. Mauris finibus malesuada ipsum, quis facilisis sem laoreet quis. Lorem ipsum
                    dolor sit amet, consectetur adipiscing elit. Donec at nulla tellus. Vestibulum cursus rhoncus
                    feugiat. Donec vel dui vel urna sagittis convallis. Nulla facilisi. Etiam rutrum urna eget eros
                    rhoncus, at pellentesque metus malesuada. In nibh leo, efficitur sed accumsan id, varius at turpis.
                    Fusce gravida vehicula enim, vel rhoncus ligula faucibus ac. Aenean lacus dolor, fermentum et diam
                    sit amet, ullamcorper lobortis nibh.

                    Maecenas porttitor arcu vel augue venenatis condimentum. Aliquam vel sem in est vehicula hendrerit
                    tincidunt sit amet mauris. Suspendisse maximus leo sit amet lorem aliquet, ac viverra tellus luctus.
                    In hac habitasse platea dictumst. Mauris iaculis augue convallis ultrices viverra. Praesent vitae
                    sagittis felis. Pellentesque porta molestie odio tempus hendrerit. Nulla dictum, sem vitae rhoncus
                    commodo, metus massa congue nunc, ornare pulvinar nunc diam id felis. Class aptent taciti sociosqu
                    ad litora torquent per conubia nostra, per inceptos himenaeos. Suspendisse bibendum mauris elit, sed
                    efficitur nibh pretium ut. Praesent non purus quis tellus eleifend venenatis. Phasellus condimentum,
                    nisl ut ornare tincidunt, erat felis condimentum turpis, ut porta augue tortor fermentum dui.
                    Praesent vehicula, lacus at accumsan iaculis, eros orci porta odio, quis vehicula odio justo
                    vulputate nisi. Cras pellentesque dolor ac mauris varius, in rhoncus urna tincidunt.

                    Cras nulla turpis, iaculis quis malesuada ac, interdum ac neque. Maecenas commodo porta rutrum. Duis
                    ut lectus laoreet justo accumsan fringilla tempus quis lorem. Suspendisse euismod orci in libero
                    semper vehicula. Curabitur nec dui vitae magna tincidunt tristique non tincidunt nisl. Vivamus eu
                    lectus vulputate, commodo quam at, fermentum magna. Morbi non sapien non libero dapibus egestas eget
                    at ex. Cras ac efficitur orci. Suspendisse sem turpis, pharetra eget rhoncus in, accumsan et orci.
                    Suspendisse lobortis nulla et dui efficitur, vitae blandit ex congue.

                    Vivamus lobortis velit nec velit rhoncus, non porttitor sapien pharetra. Ut mi mi, sodales sit amet
                    urna ut, eleifend maximus sem. Nulla dignissim vel dui in porta. Aenean malesuada diam at consequat
                    feugiat. Nulla vel justo fringilla nulla tempus tincidunt. In placerat nibh elit, ut finibus magna
                    ultricies sed. Ut enim lectus, lacinia vitae velit nec, condimentum aliquet ex. Aliquam viverra,
                    purus vitae placerat viverra, mauris est tempor dolor, at accumsan leo lorem sed magna. Class aptent
                    taciti sociosqu ad litora torquent per conubia nostra, per inceptos himenaeos. Pellentesque in lorem
                    quam. Sed nibh massa, cursus at sapien sit amet, fermentum feugiat tellus.
                </p>
            </div>
        </div>
    );
}
