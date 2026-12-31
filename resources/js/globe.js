// The turning globe on the home page, drawn on a canvas without a library.
// The page passes the countries that members publicly come from; those are lit. The lines between them are decoration.
// Without this script the still picture stays. With reduced motion the globe is drawn once and does not turn by itself.
const TILT = 20 * Math.PI / 180;
const DEGREES_PER_SECOND = 7;
const FRAME = 1000 / 30;

const vector = (lon, lat) => {
    const l = lon * Math.PI / 180, p = lat * Math.PI / 180;
    return [Math.cos(p) * Math.sin(l), Math.cos(p) * Math.cos(l), Math.sin(p)];
};

// Shapes are stored as degrees x 10: the first point, then the step to each next one.
const ring = (numbers) => {
    const points = [];
    for (let i = 0, lon = 0, lat = 0; i < numbers.length; i += 2) points.push(vector((lon += numbers[i]) / 10, (lat += numbers[i + 1]) / 10));
    return points;
};

// A curve over the surface from one place to another; longer ones rise higher.
const arc = (a, b) => {
    const angle = Math.acos(Math.min(1, a[0] * b[0] + a[1] * b[1] + a[2] * b[2]));
    const steps = Math.max(8, Math.round(angle * 24));
    return Array.from({ length: steps + 1 }, (_, i) => {
        const t = i / steps, from = Math.sin((1 - t) * angle) / Math.sin(angle), to = Math.sin(t * angle) / Math.sin(angle);
        const lift = 1 + Math.sin(Math.PI * t) * angle * 0.12;
        return a.map((v, k) => (v * from + b[k] * to) * lift);
    });
};

// Each place is joined to its two nearest neighbours.
const connect = (places) => {
    const pairs = new Set();
    places.forEach((a, i) => places
        .map((b, j) => [a[0] * b[0] + a[1] * b[1] + a[2] * b[2], j])
        .filter(([near, j]) => j !== i && near < 0.9999)
        .sort((x, y) => y[0] - x[0]).slice(0, 2)
        .forEach(([, j]) => pairs.add(i < j ? `${i}-${j}` : `${j}-${i}`)));
    return [...pairs].map((pair) => arc(...pair.split('-').map((i) => places[i])));
};

export default async function globe(root) {
    const canvas = root.querySelector('canvas'), button = root.querySelector('button');
    const response = await fetch(root.dataset.map);
    if (!response.ok) return;
    const world = await response.json();
    const lit = new Set(root.dataset.countries.split(',').filter(Boolean));
    const shapes = world.shapes.map(([code, rings]) => ({ lit: lit.has(code), rings: rings.map(ring) }));
    const places = [...lit].filter((code) => world.points[code]).map((code) => vector(...world.points[code]));
    const arcs = connect(places);
    const grid = [];
    for (let lon = -180; lon < 180; lon += 20) grid.push(Array.from({ length: 33 }, (_, i) => vector(lon, -80 + i * 5)));
    for (let lat = -60; lat <= 60; lat += 20) grid.push(Array.from({ length: 73 }, (_, i) => vector(-180 + i * 5, lat)));

    const ctx = canvas.getContext('2d');
    const still = matchMedia('(prefers-reduced-motion: reduce)').matches;
    let size = 0, turn = 70, playing = !still, visible = true, drag = null, last = 0, clock = 0, frame = 0;

    const draw = () => {
        const c = size / 2, r = size * 0.44, L = turn * Math.PI / 180;
        const sinL = Math.sin(L), cosL = Math.cos(L), sinT = Math.sin(TILT), cosT = Math.cos(TILT);
        const project = ([a, b, s]) => {
            const h = a * sinL + b * cosL;
            return [a * cosL - b * sinL, cosT * s - sinT * h, sinT * s + cosT * h];
        };
        const line = (points, close) => {
            let pen = false;
            for (const point of points) {
                let [x, y, z] = project(point);
                if (z < 0) {
                    const flat = Math.hypot(x, y) || 1;
                    if (close) { x /= flat; y /= flat; } // the far part of a country follows the edge
                    else if (flat < 1) { pen = false; continue; }
                }
                ctx[pen ? 'lineTo' : 'moveTo'](c + r * x, c - r * y);
                pen = true;
            }
            if (close) ctx.closePath();
        };

        ctx.clearRect(0, 0, size, size);
        const glow = ctx.createRadialGradient(c, c, r * 0.96, c, c, r * 1.13);
        glow.addColorStop(0, 'rgba(217,192,138,.30)');
        glow.addColorStop(1, 'rgba(217,192,138,0)');
        ctx.fillStyle = glow;
        ctx.fillRect(0, 0, size, size);
        const sea = ctx.createRadialGradient(c - r * 0.4, c - r * 0.45, r * 0.1, c, c, r);
        sea.addColorStop(0, '#41558a');
        sea.addColorStop(0.6, '#24365f');
        sea.addColorStop(1, '#14213f');
        ctx.fillStyle = sea;
        ctx.beginPath(); ctx.arc(c, c, r, 0, 2 * Math.PI); ctx.fill();

        ctx.beginPath(); grid.forEach((points) => line(points)); ctx.strokeStyle = 'rgba(217,192,138,.16)'; ctx.lineWidth = 0.8; ctx.stroke();

        for (const group of [false, true]) {
            ctx.beginPath();
            shapes.filter((shape) => shape.lit === group).forEach(({ rings }) => rings.forEach((points) => {
                if (points.some((point) => project(point)[2] > 0)) line(points, true);
            }));
            ctx.fillStyle = group ? '#d9b566' : 'rgba(169,191,174,.55)';
            ctx.strokeStyle = group ? '#fff3d6' : 'rgba(20,33,63,.55)';
            ctx.lineWidth = 0.7;
            ctx.fill(); ctx.stroke();
        }

        // Light from the upper left, shadow at the lower right: this is what makes it look round.
        const shade = ctx.createRadialGradient(c - r * 0.45, c - r * 0.5, r * 0.3, c, c, r * 1.05);
        shade.addColorStop(0, 'rgba(255,255,255,.10)');
        shade.addColorStop(0.5, 'rgba(10,18,40,0)');
        shade.addColorStop(1, 'rgba(10,18,40,.55)');
        ctx.fillStyle = shade;
        ctx.beginPath(); ctx.arc(c, c, r, 0, 2 * Math.PI); ctx.fill();

        ctx.beginPath(); arcs.forEach((points) => line(points)); ctx.strokeStyle = 'rgba(255,236,190,.75)'; ctx.lineWidth = 1.3; ctx.stroke();
        const dot = (point, radius, fill) => {
            const [x, y, z] = project(point);
            if (z < 0 && Math.hypot(x, y) < 1) return;
            ctx.beginPath(); ctx.arc(c + r * x, c - r * y, radius, 0, 2 * Math.PI); ctx.fillStyle = fill; ctx.fill();
        };
        if (!still) arcs.forEach((points, i) => dot(points[Math.floor(((clock / 4000 + i * 0.37) % 1) * points.length)], 2, '#fff'));
        places.forEach((point, i) => {
            const beat = still ? 0.4 : (clock / 2600 + i * 0.23) % 1;
            dot(point, 4 + beat * 8, `rgba(255,255,255,${(0.35 * (1 - beat)).toFixed(3)})`);
            dot(point, 4.6, '#8a6a2a');
            dot(point, 3.2, '#fff');
        });
    };

    const tick = (now) => {
        frame = requestAnimationFrame(tick);
        const passed = now - last;
        if (passed < FRAME - 2) return;
        last = now;
        clock += Math.min(passed, 100);
        if (drag === null) turn += DEGREES_PER_SECOND * Math.min(passed, 100) / 1000;
        draw();
    };
    const run = () => {
        cancelAnimationFrame(frame);
        if (playing && visible) { last = performance.now(); frame = requestAnimationFrame(tick); }
    };
    const label = () => {
        button.setAttribute('aria-label', playing ? 'Stop the globe' : 'Turn the globe');
        button.querySelectorAll('[data-when]').forEach((icon) => { icon.classList.toggle('hidden', (icon.dataset.when === 'playing') !== playing); });
    };

    root.classList.add('is-ready');
    new ResizeObserver(() => {
        const scale = Math.min(devicePixelRatio || 1, 2);
        size = canvas.clientWidth;
        canvas.width = canvas.height = Math.round(size * scale);
        ctx.setTransform(scale, 0, 0, scale, 0, 0);
        draw();
    }).observe(canvas);
    new IntersectionObserver(([entry]) => { visible = entry.isIntersecting; run(); }).observe(canvas);
    button.addEventListener('click', () => { playing = !playing; label(); run(); });
    canvas.addEventListener('pointerdown', (event) => { drag = event.clientX; canvas.setPointerCapture(event.pointerId); });
    canvas.addEventListener('pointermove', (event) => {
        if (drag === null) return;
        turn -= (event.clientX - drag) * 0.35;
        drag = event.clientX;
        if (!playing) draw();
    });
    ['pointerup', 'pointercancel'].forEach((name) => canvas.addEventListener(name, () => { drag = null; }));
    label();
}
