import { el } from '../dom.js';

const ESTATS = {
    disponible: { text: 'Disponible', classe: 'estat-disponible' },
    prestat: { text: 'Prestat', classe: 'estat-prestat' },
    no_disponible: { text: 'No disponible', classe: 'estat-no-disponible' },
    baixa: { text: 'De baixa', classe: 'estat-baixa' },
};

/** Badge d'estat: color + text (el color mai es l'unica pista). */
export function badgeEstat(estat) {
    const info = ESTATS[estat] ?? { text: String(estat ?? ''), classe: 'estat-no-disponible' };
    return el('span', { class: `badge badge-estat ${info.classe}`, text: info.text });
}

const ESTATS_PRESTEC = {
    actiu: { text: 'Actiu', classe: 'prestec-actiu' },
    retornat: { text: 'Retornat', classe: 'prestec-retornat' },
    retardat: { text: 'Retardat', classe: 'prestec-retardat' },
};

/** Badge d'estat d'un prestec (retardat = calculat pel servidor, destacat). */
export function badgePrestec(estat) {
    const info = ESTATS_PRESTEC[estat] ?? { text: String(estat ?? ''), classe: 'prestec-retornat' };
    return el('span', { class: `badge badge-estat ${info.classe}`, text: info.text });
}

export const etiquetaEstat = (estat) => (ESTATS[estat] ?? { text: String(estat ?? '') }).text;
