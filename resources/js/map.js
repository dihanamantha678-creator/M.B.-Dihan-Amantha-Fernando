// The GIS map (C09), on the Map page only: app.js loads this file only when the page has
// #dmeas-map, so other pages don't download Leaflet.
//   8.1: active incidents as dots coloured by severity (FR-45) with their danger circles (FR-46)
//   8.2: shelters and hospitals (FR-47) and evacuation routes (FR-50)
//   8.3: response teams for officers (FR-48), and everything kept up to date live
//   8.4: filters by disaster type, severity and stage (FR-51), without a reload
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';

const element = document.getElementById('dmeas-map');
const read = (id) => JSON.parse(document.getElementById(id)?.textContent ?? '[]');
const showsTeams = element.dataset.mapTeams === '1';
const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

const SRI_LANKA = [7.8731, 80.7718];
const WAITING_GREY = '#6c757d';
const ROUTE_PURPLE = '#6a1b9a';

const map = L.map(element, { scrollWheelZoom: false });

// The wheel zooms only after the map is clicked, so scrolling down the page doesn't get stuck in it.
map.on('focus', () => map.scrollWheelZoom.enable());
map.on('blur', () => map.scrollWheelZoom.disable());

// OpenStreetMap's free tiles. Its licence asks for this credit line on the map.
L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
    maxZoom: 19,
    attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
}).addTo(map);

// One layer per kind of thing, so each can be switched off with the control in the corner.
const layers = {
    incidents: L.layerGroup().addTo(map),
    teams: L.layerGroup(),
    shelters: L.layerGroup().addTo(map),
    hospitals: L.layerGroup().addTo(map),
    routes: L.layerGroup().addTo(map),
};
const switches = { Emergencies: layers.incidents };
if (showsTeams) {
    layers.teams.addTo(map);
    switches['Response teams'] = layers.teams;
}
Object.assign(switches, { Shelters: layers.shelters, Hospitals: layers.hospitals, 'Evacuation routes': layers.routes });
L.control.layers(null, switches, { collapsed: window.innerWidth < 768 }).addTo(map);

// ---------- Popups ----------
// Built from DOM elements with textContent: words from the database are never read as HTML.
const line = (text, className) => {
    const div = document.createElement('div');
    div.textContent = text;
    if (className) {
        div.className = className;
    }
    return div;
};
const link = (href, text, newTab = false) => {
    const a = document.createElement('a');
    a.href = href;
    a.textContent = text;
    if (newTab) {
        a.target = '_blank';
        a.rel = 'noopener';
    }
    return a;
};
const button = (text, onClick) => {
    const b = document.createElement('button');
    b.type = 'button';
    b.className = 'btn btn-sm btn-outline-dark mt-2';
    b.textContent = text;
    b.addEventListener('click', onClick);
    return b;
};
const popup = (title, ...rows) => {
    const box = document.createElement('div');
    box.className = 'map-popup';
    const heading = document.createElement('strong');
    heading.textContent = title;
    box.append(heading, ...rows.filter(Boolean));
    return box;
};

// ---------- Finding things: "Show on map" buttons, ?focus= links, and popups kept open ----------
// Everything findable, by key: "incident-3", "team-7", "place-5", "route-2".
const findable = new Map();
// The popup that is open now, so a live refresh can open it again after redrawing.
let openKey = null;

const remember = (key, layer, bounds = null) => {
    findable.set(key, { layer, bounds });
    layer.on('popupopen', () => { openKey = key; });
    layer.on('popupclose', () => { if (openKey === key) openKey = null; });
};
const forget = (prefix) => {
    [...findable.keys()].filter((key) => key.startsWith(prefix)).forEach((key) => findable.delete(key));
};

// Moves the map to one thing and opens its popup. Animated for buttons; instant on page load.
const focusOn = (key, { animate = true } = {}) => {
    const target = findable.get(key);
    if (!target) {
        return false;
    }
    if (!animate) {
        if (target.bounds) {
            map.fitBounds(target.bounds.pad(0.2));
        } else {
            map.setView(target.layer.getLatLng(), 15);
        }
        target.layer.openPopup();
        return true;
    }
    map.once('moveend', () => target.layer.openPopup());
    if (target.bounds) {
        map.flyToBounds(target.bounds.pad(0.2));
    } else {
        map.flyTo(target.layer.getLatLng(), 15);
    }
    return true;
};

// ---------- Incidents (8.1) ----------
// Each incident's circle and dot, so the filters can take them off the map and put them back.
const incidentLayers = new Map();

const drawIncidents = (incidents) => {
    layers.incidents.clearLayers();
    incidentLayers.clear();
    forget('incident-');

    return incidents.map((incident) => {
        const colour = incident.verified ? incident.colour : WAITING_GREY;
        const point = [incident.lat, incident.lng];

        // FR-46: the danger area, as big as the alert radius. Dashed while not yet verified.
        const area = L.circle(point, {
            radius: incident.radius_m,
            color: colour,
            weight: 1.5,
            fillColor: colour,
            fillOpacity: 0.1,
            dashArray: incident.verified ? null : '6 6',
            interactive: false,
        }).addTo(layers.incidents);

        // FR-45: the incident itself, filled with its severity colour, with a white ring so it shows on any map.
        const dot = L.circleMarker(point, { radius: 9, color: '#ffffff', weight: 2, fillColor: colour, fillOpacity: 1 })
            .bindPopup(popup(
                `${incident.type} in ${incident.place}`,
                line(`Severity ${incident.severity}: ${incident.severity_label}`),
                line(incident.verified ? incident.status_label : 'Waiting to be verified'),
                line(`Reported ${incident.reported}`, 'text-muted'),
                // FR-50: the fixed evacuation route that passes through this incident's alert area.
                incident.route && line(`Nearest evacuation route: ${incident.route.name}, ${incident.route.distance_text} away.`),
                incident.url && link(incident.url, `Open report #${incident.id}`),
                incident.route && button('Show route', () => focusOn(`route-${incident.route.id}`)),
            ))
            .bindTooltip(`${incident.type}, severity ${incident.severity}`)
            .addTo(layers.incidents);

        remember(`incident-${incident.id}`, dot);
        incidentLayers.set(incident.id, { incident, parts: [area, dot] });
        return dot;
    });
};

// ---------- Filters (8.4, FR-51) ----------
// Ticks in three dropdowns: disaster type, severity and stage. An emergency shows only when all
// three of its values are ticked. The others are taken off the map and hidden in the list, and
// come back when ticked again: nothing is reloaded. The choices are kept in the address, such as
// /map?type=3,5&severity=4,5, so a refresh or a shared link keeps them.
const filterBar = document.querySelector('[data-map-filters]');
const filters = filterBar ? [...filterBar.querySelectorAll('[data-map-filter]')] : [];
// Which field of an incident each filter looks at.
const FIELD = { type: 'type_id', severity: 'severity', stage: 'status' };

const boxes = (filter) => [...filter.querySelectorAll('input[type="checkbox"]')];
const ticked = () => Object.fromEntries(filters.map((filter) => [
    filter.dataset.mapFilter,
    new Set(boxes(filter).filter((box) => box.checked).map((box) => box.value)),
]));
// Compared as text, because that is what the boxes and the list's data- attributes hold.
const passes = (values, wanted) => filters.every((filter) => wanted[filter.dataset.mapFilter].has(String(values[filter.dataset.mapFilter])));

// What a filter's button says: "all", "none", the one choice, or "2 of 6".
const summary = (filter) => {
    const all = boxes(filter);
    const on = all.filter((box) => box.checked);
    if (on.length === all.length) {
        return 'all';
    }
    if (on.length === 0) {
        return 'none';
    }
    if (on.length === 1) {
        return on[0].closest('label').querySelector('.map-filter-name').textContent.trim();
    }
    return `${on.length} of ${all.length}`;
};

const setText = (node, text) => {
    if (node && node.textContent !== text) {
        node.textContent = text; // only when it changed, so a screen reader doesn't repeat it
    }
};

const saveToAddress = () => {
    const params = new URLSearchParams(window.location.search);
    filters.forEach((filter) => {
        const all = boxes(filter);
        const on = all.filter((box) => box.checked).map((box) => box.value);
        if (on.length === all.length) {
            params.delete(filter.dataset.mapFilter);
        } else {
            params.set(filter.dataset.mapFilter, on.length > 0 ? on.join(',') : 'none');
        }
    });
    const query = params.toString().replaceAll('%2C', ',');
    window.history.replaceState(null, '', `${window.location.pathname}${query ? `?${query}` : ''}`);
};

const readFromAddress = () => {
    const params = new URLSearchParams(window.location.search);
    filters.forEach((filter) => {
        const value = params.get(filter.dataset.mapFilter);
        if (value !== null) {
            const keep = new Set(value.split(','));
            boxes(filter).forEach((box) => { box.checked = keep.has(box.value); });
        }
    });
};

const applyFilters = () => {
    if (filters.length === 0) {
        styleRoutes();
        return;
    }
    const wanted = ticked();
    const all = [...incidentLayers.values()];
    let shown = 0;

    // The map.
    all.forEach(({ incident, parts }) => {
        const values = Object.fromEntries(Object.entries(FIELD).map(([name, field]) => [name, incident[field]]));
        const show = passes(values, wanted);
        parts.forEach((layer) => (show ? layers.incidents.addLayer(layer) : layers.incidents.removeLayer(layer)));
        shown += show ? 1 : 0;
    });

    // The list under the map.
    document.querySelectorAll('[data-map-incident]').forEach((item) => {
        item.hidden = !passes({ type: item.dataset.type, severity: item.dataset.severity, stage: item.dataset.status }, wanted);
    });
    document.querySelectorAll('[data-map-filter-empty]').forEach((note) => { note.hidden = !(all.length > 0 && shown === 0); });

    // How many emergencies each choice has, each button's summary, and the count line.
    filters.forEach((filter) => {
        const field = FIELD[filter.dataset.mapFilter];
        filter.querySelectorAll('[data-count-for]').forEach((count) => {
            setText(count, `(${all.filter(({ incident }) => String(incident[field]) === count.dataset.countFor).length})`);
        });
        setText(filter.querySelector('[data-map-filter-summary]'), summary(filter));
    });
    const filtered = filters.some((filter) => summary(filter) !== 'all');
    const noun = all.length === 1 ? 'emergency' : 'emergencies';
    let countText = filtered ? `Showing ${shown} of ${all.length} ${noun}.` : `Showing all ${all.length} ${noun}.`;
    if (all.length === 0) {
        countText = 'No active emergencies right now.';
    } else if (all.length === 1 && !filtered) {
        countText = 'Showing the 1 active emergency.';
    }
    setText(filterBar.querySelector('[data-map-filter-count]'), countText);
    filterBar.querySelector(':scope > [data-map-filter-clear]').hidden = !filtered;
    saveToAddress();
    styleRoutes();
};

if (filterBar) {
    filterBar.addEventListener('change', applyFilters);
    filterBar.addEventListener('click', (event) => {
        const filter = event.target.closest('[data-map-filter]');
        const tickAll = event.target.closest('[data-map-filter-all]');
        if (filter && (tickAll || event.target.closest('[data-map-filter-none]'))) {
            boxes(filter).forEach((box) => { box.checked = Boolean(tickAll); });
            applyFilters();
        }
    });
}

// "Show everything": in the filter bar, and under the list when nothing matches.
document.addEventListener('click', (event) => {
    if (event.target.closest('[data-map-filter-clear]')) {
        filters.forEach((filter) => boxes(filter).forEach((box) => { box.checked = true; }));
        applyFilters();
    }
});

// The list is swapped for a fresh copy when the map changes (live.js): filter the new rows too.
const liveArea = document.querySelector('[data-live-refresh]');
if (liveArea && filters.length > 0) {
    new MutationObserver(applyFilters).observe(liveArea, { childList: true, subtree: true });
}

// ---------- Response teams (8.3, FR-48) ----------
// A round marker with a truck, navy when free and amber when busy. The word is in the popup and
// tooltip as well, so the status never depends on colour alone.
const teamMarkers = new Map();

const teamIcon = (team) => L.divIcon({
    className: '',
    html: `<span class="map-team is-${team.busy ? 'busy' : 'available'}"><i class="bi bi-truck"></i></span>`,
    iconSize: [30, 30],
    iconAnchor: [15, 15],
    popupAnchor: [0, -16],
});

const teamPopup = (team) => popup(
    team.name,
    line(team.department),
    line(team.status_label),
    team.job && line(`Working on: ${team.job.type} in ${team.job.place}`),
    team.job?.url && link(team.job.url, `Open report #${team.job.id}`),
    line(team.updated ? `Location updated ${team.updated}` : 'At its base', 'text-muted'),
);

// Glides a marker to its new spot, so people can see it move (FR-48's "the marker moves").
// People who ask their device for less motion get the jump without the glide.
const slide = (marker, to) => {
    const from = marker.getLatLng();
    if (from.equals(to)) {
        return;
    }
    cancelAnimationFrame(marker.slideFrame);
    if (reducedMotion) {
        marker.setLatLng(to);
        return;
    }
    const start = performance.now();
    const duration = 1200;
    const step = (now) => {
        const t = Math.min(1, (now - start) / duration);
        const eased = t < 0.5 ? 2 * t * t : 1 - ((-2 * t + 2) ** 2) / 2; // slow start, slow stop
        marker.setLatLng([from.lat + (to.lat - from.lat) * eased, from.lng + (to.lng - from.lng) * eased]);
        if (t < 1) {
            marker.slideFrame = requestAnimationFrame(step);
        }
    };
    marker.slideFrame = requestAnimationFrame(step);
};

// Teams are updated in place, not redrawn: a moved team glides, and an open popup stays open.
const syncTeams = (teams) => {
    const seen = new Set();

    teams.filter((team) => team.lat !== null).forEach((team) => {
        seen.add(team.id);
        const to = L.latLng(team.lat, team.lng);
        let marker = teamMarkers.get(team.id);

        if (!marker) {
            marker = L.marker(to, { icon: teamIcon(team), title: `Team: ${team.name}`, zIndexOffset: 500 })
                .bindPopup(teamPopup(team))
                .bindTooltip(`${team.name}, ${team.status_label.toLowerCase()}`)
                .addTo(layers.teams);
            marker.busy = team.busy;
            teamMarkers.set(team.id, marker);
            remember(`team-${team.id}`, marker);
            return;
        }

        slide(marker, to);
        if (marker.busy !== team.busy) {
            marker.setIcon(teamIcon(team));
            marker.busy = team.busy;
        }
        marker.setPopupContent(teamPopup(team));
        marker.setTooltipContent(`${team.name}, ${team.status_label.toLowerCase()}`);
    });

    // Teams that were removed, or lost their location.
    teamMarkers.forEach((marker, id) => {
        if (!seen.has(id)) {
            layers.teams.removeLayer(marker);
            teamMarkers.delete(id);
            findable.delete(`team-${id}`);
        }
    });

    return [...teamMarkers.values()];
};

// ---------- Shelters and hospitals (8.2, FR-47) ----------
// A rounded square with an icon: a different shape from the round incident dots, not only a different colour.
const placeIcon = (type) => L.divIcon({
    className: '',
    html: `<span class="map-place is-${type}"><i class="bi ${type === 'shelter' ? 'bi-house-heart-fill' : 'bi-hospital-fill'}"></i></span>`,
    iconSize: [30, 30],
    iconAnchor: [15, 15],
    popupAnchor: [0, -16],
});

const drawPlaces = (places) => {
    layers.shelters.clearLayers();
    layers.hospitals.clearLayers();
    forget('place-');

    places.forEach((place) => {
        const marker = L.marker([place.lat, place.lng], { icon: placeIcon(place.type), title: `${place.type_label}: ${place.name}` })
            .bindPopup(popup(
                place.name,
                line(`${place.type_label}, ${place.district}`),
                place.address && line(place.address, 'text-muted'),
                place.department && line(`Run by ${place.department}`),
                place.capacity && line(`Capacity: ${place.capacity}`),
                place.distance_text && line(`${place.distance_text} from your home`),
                place.phone && link(place.phone_link, `Call ${place.phone}`),
                link(place.directions_url, 'Directions', true),
            ))
            .addTo(place.type === 'shelter' ? layers.shelters : layers.hospitals);

        remember(`place-${place.id}`, marker);
    });
};

// ---------- Evacuation routes (8.2, FR-50) ----------
// A purple line with a white edge so it shows on any road colour, and a flag at the safe end.
// Routes are a fixed plan, so they are always drawn: pale while nothing needs them, and bold
// while a verified emergency's alert area reaches them ("in use"). When that emergency closes,
// the route goes back to pale by itself.
const routeLayers = new Map();
const ROUTE_LOOK = {
    normal: { edge: { weight: 7, opacity: 0.6 }, path: { weight: 4, opacity: 0.55 } },
    inUse: { edge: { weight: 11, opacity: 0.95 }, path: { weight: 7, opacity: 1 } },
};

// In use only for emergencies that are on the map now: the filters (FR-51) count too.
const styleRoutes = () => {
    const shown = new Set([...incidentLayers.values()]
        .filter(({ parts }) => layers.incidents.hasLayer(parts[1]))
        .map(({ incident }) => incident.id));

    routeLayers.forEach(({ route, edge, path }) => {
        const look = route.in_use_for.some(({ id }) => shown.has(id)) ? ROUTE_LOOK.inUse : ROUTE_LOOK.normal;
        edge.setStyle(look.edge);
        path.setStyle(look.path);
        if (look === ROUTE_LOOK.inUse) {
            edge.bringToFront();
            path.bringToFront();
        }
    });
};

const drawRoutes = (routes) => {
    layers.routes.clearLayers();
    routeLayers.clear();
    forget('route-');

    routes.filter((route) => route.path.length >= 2).forEach((route) => {
        const uses = route.in_use_for.map((incident) => `${incident.type} in ${incident.place}`).join('; ');
        const details = () => popup(
            route.name,
            line(`${route.district}, ${route.length_text} long`),
            route.description && line(route.description),
            route.ends_at && line(`Ends at ${route.ends_at}`, 'fw-semibold'),
            route.department && line(`Planned by ${route.department}`, 'text-muted'),
            uses ? line(`In use now for: ${uses}`, 'fw-semibold') : line('Not in use right now: ready for the next emergency.', 'text-muted'),
            line('Follow the line to the flag: that is the safe end.', 'text-muted'),
        );

        const edge = L.polyline(route.path, { color: '#ffffff', interactive: false, ...ROUTE_LOOK.normal.edge }).addTo(layers.routes);
        const path = L.polyline(route.path, { color: ROUTE_PURPLE, ...ROUTE_LOOK.normal.path })
            .bindPopup(details())
            .bindTooltip(route.name)
            .addTo(layers.routes);
        L.marker(route.path.at(-1), {
            icon: L.divIcon({ className: '', html: '<span class="map-flag"><i class="bi bi-flag-fill"></i></span>', iconSize: [26, 26], iconAnchor: [6, 24] }),
            title: `${route.name}: safe end`,
        }).bindPopup(details()).addTo(layers.routes);

        remember(`route-${route.id}`, path, path.getBounds());
        routeLayers.set(route.id, { route, edge, path });
    });
};

// ---------- First drawing, from the data in the page ----------
const incidentDots = drawIncidents(read('map-incidents'));
const teamDots = showsTeams ? syncTeams(read('map-teams')) : [];
drawPlaces(read('map-facilities'));
drawRoutes(read('map-routes'));
readFromAddress();
applyFilters();
const visibleDots = incidentDots.filter((dot) => layers.incidents.hasLayer(dot));

// Where the map starts: around your home; otherwise around the incidents (or the teams);
// otherwise all of Sri Lanka.
const home = element.dataset.homeLat ? [Number(element.dataset.homeLat), Number(element.dataset.homeLng)] : null;
if (home) {
    L.marker(home, {
        icon: L.divIcon({ className: 'map-home', html: '<i class="bi bi-house-door-fill"></i>', iconSize: [28, 28] }),
        title: 'Your home',
        keyboard: false,
        zIndexOffset: -1000, // under incidents and places, so it never hides them
    }).addTo(map);
    map.setView(home, 12);
} else if (visibleDots.length > 0 || teamDots.length > 0) {
    map.fitBounds(L.featureGroup(visibleDots.length > 0 ? visibleDots : teamDots).getBounds().pad(0.3), { maxZoom: 13 });
} else {
    map.setView(SRI_LANKA, 7);
}

// A link such as /map?focus=route-2 (from a report page) opens the map on that thing.
const wanted = new URLSearchParams(window.location.search).get('focus');
if (wanted) {
    focusOn(wanted, { animate: false });
}

// "Show on map" buttons in the lists under the map. One listener on the page, not one per
// button, because the lists are swapped for fresh copies when the map changes.
document.addEventListener('click', (event) => {
    const focusButton = event.target.closest('[data-map-focus]');
    if (focusButton && findable.has(focusButton.dataset.mapFocus)) {
        element.scrollIntoView({ behavior: 'smooth', block: 'center' });
        focusOn(focusButton.dataset.mapFocus);
    }
});

// ---------- Live updates (8.3) ----------
// A "map.changed" message says only which part changed. The map then asks /map/data for a fresh
// copy, with the person's own login, and redraws just that part. Messages that arrive close
// together are joined into one fetch. If the live server is down, the map just stays as it is.
const live = window.Echo;

if (live) {
    const changed = new Set();
    let timer = null;
    let fetching = false;

    const apply = (data) => {
        const reopen = openKey;
        const all = changed.has('all');

        if (all || changed.has('incidents')) {
            drawIncidents(data.incidents);
        }
        if (showsTeams && (all || changed.has('teams'))) {
            syncTeams(data.teams);
        }
        if (all || changed.has('places')) {
            drawPlaces(data.facilities);
        }
        // An incident changing stage can put a route in use or out of it, so routes follow both.
        if (all || changed.has('incidents') || changed.has('places')) {
            drawRoutes(data.routes);
            applyFilters();
        }
        changed.clear();

        // Redrawing closed the popup someone was reading: open it again if that thing is still there.
        if (reopen && reopen !== openKey && findable.has(reopen)) {
            findable.get(reopen).layer.openPopup();
        }
    };

    const load = async () => {
        if (fetching) {
            timer = setTimeout(load, 300);
            return;
        }
        fetching = true;
        try {
            const { data } = await window.axios.get(element.dataset.mapData);
            apply(data);
        } catch {
            // logged out, or the server is busy: keep the map as it is
        }
        fetching = false;
    };

    const onChange = (event) => {
        changed.add(['incidents', 'teams', 'places'].includes(event?.what) ? event.what : 'all');
        clearTimeout(timer);
        timer = setTimeout(load, 250);
    };

    live.private('map').listen('.map.changed', onChange);
    if (showsTeams) {
        live.private('map.teams').listen('.map.changed', onChange);
    }
}
