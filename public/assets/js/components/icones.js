// Icones SVG pròpies (traç 1.75, 24x24), dibuixades amb createElementNS: cap estil inline (la CSP no el permet).
const NS = 'http://www.w3.org/2000/svg';

const ICONES = {
    eines: ['M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z'],
    cuina: ['M4 11h16v6a3 3 0 0 1-3 3H7a3 3 0 0 1-3-3z', 'M2 11h2M20 11h2M9 8c0-1.6 1-1.6 1-3M14 8c0-1.6 1-1.6 1-3'],
    electronica: ['M13 2 3 14h9l-1 8 10-12h-9z'],
    esports: ['M3 12a9 9 0 1 0 18 0 9 9 0 0 0-18 0', 'M3 12h18M12 3c3.2 3 3.2 15 0 18M12 3c-3.2 3-3.2 15 0 18'],
    jardineria: ['M12 21v-8', 'M12 13c0-4 3-6 7-6 0 4-3 6-7 6z', 'M12 16c0-3-2-5-6-5 0 3 2 5 6 5z'],
    llibres: ['M12 6c-2-1.5-5-2-8-2v14c3 0 6 .5 8 2 2-1.5 5-2 8-2V4c-3 0-6 .5-8 2z', 'M12 6v14'],
    generic: ['M3 8l9-5 9 5v8l-9 5-9-5z', 'M3 8l9 5 9-5M12 13v8'],
    check: ['M3 12a9 9 0 1 0 18 0 9 9 0 0 0-18 0', 'm8 12.5 2.8 2.8L16 9.5'],
    rellotge: ['M3 12a9 9 0 1 0 18 0 9 9 0 0 0-18 0', 'M12 7v5l3 2'],
    alerta: ['M12 3 2.5 20h19z', 'M12 10v4M12 17.2v.1'],
    pausa: ['M3 12a9 9 0 1 0 18 0 9 9 0 0 0-18 0', 'M9 12h6'],
    info: ['M3 12a9 9 0 1 0 18 0 9 9 0 0 0-18 0', 'M12 11v5M12 7.8v.1'],
    escut: ['M12 3 4.5 6v6c0 4.5 3.2 7.8 7.5 9 4.3-1.2 7.5-4.5 7.5-9V6z', 'm9 12 2.2 2.2L15.5 10'],
    cerca: ['M4 11a7 7 0 1 0 14 0 7 7 0 0 0-14 0', 'm20 20-3.5-3.5'],
    baixa: ['M3 12a9 9 0 1 0 18 0 9 9 0 0 0-18 0', 'm9 9 6 6M15 9l-6 6'],
    brossa: ['M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3'],
};

const CATEGORIES = {
    eines: 'eines', cuina: 'cuina', 'cuina i llar': 'cuina', electronica: 'electronica', esports: 'esports',
    jardineria: 'jardineria', llibres: 'llibres',
};

function normalitzar(nom) {
    return String(nom ?? '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').trim();
}

/** Clau de categoria ("eines", "cuina"...) a partir del nom; "generic" si no es coneix. */
export function claveCategoria(nom) {
    return CATEGORIES[normalitzar(nom)] ?? 'generic';
}

/** Icona SVG decorativa (aria-hidden). */
export function icona(nom, classe = 'ico') {
    const svg = document.createElementNS(NS, 'svg');
    svg.setAttribute('viewBox', '0 0 24 24');
    svg.setAttribute('class', classe);
    svg.setAttribute('aria-hidden', 'true');
    svg.setAttribute('focusable', 'false');
    svg.setAttribute('fill', 'none');
    svg.setAttribute('stroke', 'currentColor');
    svg.setAttribute('stroke-width', '1.75');
    svg.setAttribute('stroke-linecap', 'round');
    svg.setAttribute('stroke-linejoin', 'round');
    for (const d of ICONES[nom] ?? ICONES.generic) {
        const p = document.createElementNS(NS, 'path');
        p.setAttribute('d', d);
        svg.append(p);
    }
    return svg;
}

/** Icona d'una categoria pel seu nom. */
export function iconaCategoria(nomCategoria, classe = 'ico') {
    return icona(claveCategoria(nomCategoria), classe);
}

/** Avatar d'inicials (decoratiu: el nom ja es al text del costat). */
export function avatar(nom, classe = '') {
    const parts = String(nom ?? '').trim().split(/\s+/).filter(Boolean);
    const inicials = ((parts[0]?.[0] ?? '') + (parts.length > 1 ? parts[parts.length - 1][0] : '')).toUpperCase() || '?';
    const span = document.createElement('span');
    span.className = `avatar ${classe}`.trim();
    span.setAttribute('aria-hidden', 'true');
    span.textContent = inicials;
    return span;
}
