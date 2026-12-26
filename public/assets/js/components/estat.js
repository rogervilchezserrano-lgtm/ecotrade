import { el } from '../dom.js';
import { icona } from './icones.js';

const ESTATS = {
    disponible: { text: 'Disponible', classe: 'estat-disponible', icona: 'check' },
    prestat: { text: 'Prestat', classe: 'estat-prestat', icona: 'rellotge' },
    no_disponible: { text: 'No disponible', classe: 'estat-no-disponible', icona: 'pausa' },
    baixa: { text: 'De baixa', classe: 'estat-baixa', icona: 'baixa' },
};

/** Badge d'estat: color + text (el color mai es l'unica pista). */
export function badgeEstat(estat) {
    const info = ESTATS[estat] ?? { text: String(estat ?? ''), classe: 'estat-no-disponible' };
    return el('span', { class: `badge badge-estat ${info.classe}` }, info.icona ? icona(info.icona) : null, info.text);
}

const ESTATS_PRESTEC = {
    actiu: { text: 'Actiu', classe: 'prestec-actiu', icona: 'rellotge' },
    retornat: { text: 'Retornat', classe: 'prestec-retornat', icona: 'check' },
    retardat: { text: 'Retardat', classe: 'prestec-retardat', icona: 'alerta' },
};

/** Badge d'estat d'un prestec (retardat = calculat pel servidor, destacat). */
export function badgePrestec(estat) {
    const info = ESTATS_PRESTEC[estat] ?? { text: String(estat ?? ''), classe: 'prestec-retornat' };
    return el('span', { class: `badge badge-estat ${info.classe}` }, info.icona ? icona(info.icona) : null, info.text);
}

