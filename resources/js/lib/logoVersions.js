// Makes the white version, the app icon and the tab icon from one logo, in the
// browser, so they can be checked before anything is saved.

const canvasOf = (width, height) => Object.assign(document.createElement('canvas'), { width: Math.round(width), height: Math.round(height) });

async function load(file) {
    let source = file;
    if (/\.svg$/i.test(file.name)) {
        // Some browsers draw nothing when an SVG has a view box but no size.
        const svg = new DOMParser().parseFromString(await file.text(), 'image/svg+xml').documentElement;
        const box = (svg.getAttribute('viewBox') ?? '').trim().split(/[\s,]+/).map(Number);
        const [width, height] = box.length === 4 ? box.slice(2) : [parseFloat(svg.getAttribute('width')), parseFloat(svg.getAttribute('height'))];
        if (!(width > 0 && height > 0)) throw new Error('This SVG has no size. Export it again with a view box.');
        svg.setAttribute('width', width);
        svg.setAttribute('height', height);
        source = new Blob([new XMLSerializer().serializeToString(svg)], { type: 'image/svg+xml' });
    }
    const url = URL.createObjectURL(source);
    try {
        const image = new Image();
        image.src = url;
        await image.decode();
        return image;
    } catch {
        throw new Error('This file could not be opened as a picture.');
    } finally {
        URL.revokeObjectURL(url);
    }
}

const toFile = (canvas, name) => new Promise((resolve) => canvas.toBlob((blob) => resolve(new File([blob], name, { type: 'image/png' })), 'image/png'));

export async function makeVersions(file) {
    const image = await load(file);
    const ratio = image.width / image.height;
    const [width, height] = ratio >= 1 ? [512, Math.max(64, 512 / ratio)] : [Math.max(64, 512 * ratio), 512];

    const white = canvasOf(width, height);
    const pen = white.getContext('2d');
    pen.drawImage(image, 0, 0, white.width, white.height);
    const pixels = pen.getImageData(0, 0, white.width, white.height).data;
    let solid = 0;
    for (let i = 3; i < pixels.length; i += 4) if (pixels[i] > 200) solid++;
    // A logo on its own background would become a plain white block.
    const hasBackground = solid / (pixels.length / 4) > 0.85;
    pen.globalCompositeOperation = 'source-in';
    pen.fillStyle = '#fff';
    pen.fillRect(0, 0, white.width, white.height);

    const icon = (size, share, background) => {
        const canvas = canvasOf(size, size);
        const c = canvas.getContext('2d');
        if (background) {
            c.fillStyle = background;
            c.fillRect(0, 0, size, size);
        }
        const [w, h] = ratio >= 1 ? [size * share, (size * share) / ratio] : [size * share * ratio, size * share];
        c.drawImage(image, (size - w) / 2, (size - h) / 2, w, h);
        return canvas;
    };

    const versions = {
        mark: await toFile(icon(256, hasBackground ? 1 : 0.8, '#fff'), 'mark.png'),
        favicon: await toFile(icon(128, 1, null), 'favicon.png'),
    };
    if (!hasBackground) versions.logo_dark = await toFile(white, 'logo-white.png');

    return { versions, hasBackground };
}
