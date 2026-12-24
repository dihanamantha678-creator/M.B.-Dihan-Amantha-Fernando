// Map helpers on the admin forms for shelters, hospitals and routes (8.5, FR-49).
// app.js loads this file only on pages that have one of them.
//   [data-place-picker]: one pin for a shelter or hospital. It fills the latitude and longitude boxes.
//   [data-route-drawer]: a route drawn by clicking. It fills the points box, one "lat, lng" per line.
// The boxes are the real form fields. The maps only help to fill them, so typing still works,
// and the server checks everything again (FacilityRequest, EvacuationRouteRequest).
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';

const SRI_LANKA = [7.8731, 80.7718];
const POINT = /^\s*(-?\d+(?:\.\d+)?)\s*[,\s]\s*(-?\d+(?:\.\d+)?)\s*$/;
const inSriLanka = (lat, lng) => lat >= 5.8 && lat <= 9.9 && lng >= 79.5 && lng <= 82.0;
const round = (n) => Number(Number(n).toFixed(6)); // about 10 cm

const baseMap = (element) => {
    const map = L.map(element, { scrollWheelZoom: false });
    // The wheel zooms only after the map is clicked, so scrolling down the form doesn't get stuck in it.
    map.on('focus', () => map.scrollWheelZoom.enable());
    map.on('blur', () => map.scrollWheelZoom.disable());
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
    }).addTo(map);
    return map;
};

// Choosing a district moves the map there (config/dmeas.php has each district's centre).
const followDistrict = (form, map, districts) => {
    form.querySelector('[data-picker-district]')?.addEventListener('change', (event) => {
        const centre = districts[event.target.value];
        if (centre) {
            map.setView(centre, 13);
        }
    });
};

// ---------- One pin: a shelter or a hospital ----------
const placePicker = (element) => {
    const form = element.closest('form');
    const lat = form.querySelector('[name="latitude"]');
    const lng = form.querySelector('[name="longitude"]');
    const districts = JSON.parse(element.dataset.districts);
    const map = baseMap(element);
    let type = element.dataset.type;
    let pin = null;

    const icon = () => L.divIcon({
        className: '',
        html: `<span class="map-place is-${type}"><i class="bi ${type === 'hospital' ? 'bi-hospital-fill' : 'bi-house-heart-fill'}"></i></span>`,
        iconSize: [30, 30],
        iconAnchor: [15, 15],
    });
    const typed = () => {
        const point = [Number(lat.value), Number(lng.value)];
        return lat.value.trim() !== '' && lng.value.trim() !== '' && inSriLanka(...point) ? point : null;
    };
    const write = (latlng) => {
        lat.value = round(latlng.lat);
        lng.value = round(latlng.lng);
    };
    const place = (point) => {
        if (pin) {
            pin.setLatLng(point);
            return;
        }
        pin = L.marker(point, { icon: icon(), draggable: true, title: 'The place: drag to move it' }).addTo(map);
        pin.on('dragend', () => write(pin.getLatLng()));
    };

    map.on('click', (event) => {
        place(event.latlng);
        write(event.latlng);
    });
    // Typed numbers, or "Use this device's location", move the pin.
    [lat, lng].forEach((input) => ['input', 'change'].forEach((name) => input.addEventListener(name, () => {
        const point = typed();
        if (point) {
            place(point);
            map.panTo(point);
        }
    })));
    // The pin looks like what is being added: a shelter or a hospital.
    form.querySelectorAll('[name="type"]').forEach((radio) => radio.addEventListener('change', () => {
        type = radio.value;
        pin?.setIcon(icon());
    }));
    followDistrict(form, map, districts);

    const start = typed();
    const centre = districts[form.querySelector('[data-picker-district]')?.value];
    if (start) {
        place(start);
        map.setView(start, 16);
    } else {
        map.setView(centre ?? SRI_LANKA, centre ? 12 : 7);
    }
};

// ---------- A line: an evacuation route ----------

// Keeps a line's shape within about 4 m with far fewer points (the Douglas-Peucker method):
// keep the two ends, then keep the point furthest from the straight line between them if it is
// more than 4 m away, and do the same for each half.
const distanceToSegment = ([px, py], [ax, ay], [bx, by]) => {
    const dx = bx - ax;
    const dy = by - ay;
    const lengthSquared = dx * dx + dy * dy;
    const t = lengthSquared > 0 ? Math.max(0, Math.min(1, ((px - ax) * dx + (py - ay) * dy) / lengthSquared)) : 0;
    return Math.hypot(px - (ax + t * dx), py - (ay + t * dy));
};
const simplify = (points, metres = 4) => {
    if (points.length <= 2) {
        return points;
    }
    const lat0 = (points[0][0] * Math.PI) / 180;
    const xy = points.map(([lat, lng]) => [lng * 111320 * Math.cos(lat0), lat * 110540]);
    const keep = points.map((_, index) => index === 0 || index === points.length - 1);
    const stack = [[0, points.length - 1]];
    while (stack.length > 0) {
        const [first, last] = stack.pop();
        let furthest = -1;
        let distance = 0;
        for (let index = first + 1; index < last; index += 1) {
            const d = distanceToSegment(xy[index], xy[first], xy[last]);
            if (d > distance) {
                distance = d;
                furthest = index;
            }
        }
        if (furthest !== -1 && distance > metres) {
            keep[furthest] = true;
            stack.push([first, furthest], [furthest, last]);
        }
    }
    return points.filter((_, index) => keep[index]);
};

const routeDrawer = (fieldset) => {
    const form = fieldset.closest('form');
    const box = fieldset.querySelector('[name="points"]');
    const status = fieldset.querySelector('[data-route-status]');
    const roadsButton = fieldset.querySelector('[data-route-roads]');
    const districts = JSON.parse(fieldset.dataset.districts);
    const map = baseMap(fieldset.querySelector('[data-route-map]'));

    // The same look as on the Map page: purple with a white edge, a dot at the start, a flag at the safe end.
    const edge = L.polyline([], { color: '#ffffff', weight: 9, opacity: 0.9, interactive: false }).addTo(map);
    const line = L.polyline([], { color: '#6a1b9a', weight: 5, interactive: false }).addTo(map);
    const start = L.circleMarker(SRI_LANKA, { radius: 7, color: '#ffffff', weight: 2, fillColor: '#6a1b9a', fillOpacity: 1, interactive: false });
    const flag = L.marker(SRI_LANKA, {
        icon: L.divIcon({ className: '', html: '<span class="map-flag"><i class="bi bi-flag-fill"></i></span>', iconSize: [26, 26], iconAnchor: [6, 24] }),
        interactive: false,
        keyboard: false,
    });

    // The box, line by line. Lines that aren't points are left for the server to point out.
    const lines = () => box.value.split(/\r?\n/).filter((row) => row.trim() !== '');
    const points = () => lines()
        .map((row) => row.match(POINT))
        .filter(Boolean)
        .map((match) => [Number(match[1]), Number(match[2])])
        .filter(([lat, lng]) => inSriLanka(lat, lng));
    const setLines = (rows) => {
        box.value = rows.join('\n');
    };
    const asLine = ([lat, lng]) => `${round(lat)}, ${round(lng)}`;
    const lengthKm = (list) => list.slice(1).reduce((km, point, index) => km + map.distance(list[index], point) / 1000, 0);
    const describe = (list) => {
        if (list.length === 0) {
            return 'No points yet: click the map where the route starts.';
        }
        if (list.length === 1) {
            return 'One point. Click where the route goes next.';
        }
        return `${list.length} points, ${lengthKm(list).toFixed(1)} km.`;
    };
    const draw = () => {
        const list = points();
        edge.setLatLngs(list);
        line.setLatLngs(list);
        if (list.length > 0) {
            start.setLatLng(list[0]).addTo(map);
        } else {
            start.remove();
        }
        if (list.length >= 2) {
            flag.setLatLng(list.at(-1)).addTo(map);
        } else {
            flag.remove();
        }
        status.textContent = describe(list);
        return list;
    };

    map.on('click', (event) => {
        setLines([...lines(), asLine([event.latlng.lat, event.latlng.lng])]);
        draw();
    });
    box.addEventListener('input', draw);
    fieldset.querySelector('[data-route-undo]').addEventListener('click', () => {
        setLines(lines().slice(0, -1));
        draw();
    });
    fieldset.querySelector('[data-route-reverse]').addEventListener('click', () => {
        setLines(lines().reverse());
        draw();
        status.textContent = `Swapped: the flag is at the other end now. ${status.textContent}`;
    });
    fieldset.querySelector('[data-route-clear]').addEventListener('click', () => {
        if (lines().length === 0 || window.confirm('Clear all the points of this route?')) {
            setLines([]);
            draw();
        }
    });

    // "Follow the roads": asks the free OpenStreetMap walking route service for the way along
    // real roads and paths through the clicked points, then thins it out. The browser asks it
    // directly with plain fetch, so no login or cookie goes with the request: only the points.
    roadsButton.addEventListener('click', async () => {
        const list = points();
        if (list.length < 2) {
            status.textContent = 'Click at least 2 points first: where the route starts and its safe end.';
            return;
        }
        // The service takes up to 25 stops: keep the first, the last and an even spread between.
        const stops = list.length <= 25 ? list : Array.from({ length: 25 }, (_, i) => list[Math.round((i * (list.length - 1)) / 24)]);
        const coordinates = stops.map(([lat, lng]) => `${lng},${lat}`).join(';');

        roadsButton.disabled = true;
        status.textContent = 'Finding the roads...';
        try {
            const response = await fetch(`https://routing.openstreetmap.de/routed-foot/route/v1/foot/${coordinates}?overview=full&geometries=geojson`);
            const data = await response.json();
            if (data.code !== 'Ok') {
                throw new Error(data.code);
            }
            const road = simplify(data.routes[0].geometry.coordinates.map(([lng, lat]) => [lat, lng]));
            setLines(road.map(asLine));
            draw();
            map.fitBounds(line.getBounds().pad(0.2));
            status.textContent = `Done: the line follows roads and paths now, ${(data.routes[0].distance / 1000).toFixed(1)} km on foot. Check it, then save.`;
        } catch {
            status.textContent = "Couldn't reach the route service (it needs the internet). You can still click the points yourself.";
        }
        roadsButton.disabled = false;
    });

    followDistrict(form, map, districts);

    const list = draw();
    const centre = districts[form.querySelector('[data-picker-district]')?.value];
    if (list.length >= 2) {
        map.fitBounds(line.getBounds().pad(0.2));
    } else if (list.length === 1) {
        map.setView(list[0], 15);
    } else {
        map.setView(centre ?? SRI_LANKA, centre ? 12 : 7);
    }
};

document.querySelectorAll('[data-place-picker]').forEach(placePicker);
document.querySelectorAll('[data-route-drawer]').forEach(routeDrawer);
