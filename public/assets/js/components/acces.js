import { el } from '../dom.js';
import { icona, iconaCategoria } from './icones.js';

const CATS = ['Eines', 'Cuina i llar', 'Electrònica', 'Esports', 'Jardineria', 'Llibres'];

/** Disseny de dues columnes per a login i registre. El formulari va primer al DOM (el panell nomes es decoratiu). */
export function plantillaAcces(h1, form, { titol, text }) {
    return el('div', { class: 'acces' },
        el('div', { class: 'acces-form' }, h1, form),
        el('aside', { class: 'acces-art', 'aria-label': 'Sobre EcoTrade' },
            el('div', {},
                el('p', { class: 'acces-titol', text: titol }),
                el('p', { class: 'acces-text', text })),
            el('ul', { class: 'acces-cats', 'aria-hidden': 'true' },
                CATS.map((c) => el('li', { class: `cat-${c === 'Cuina i llar' ? 'cuina' : c.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '')}` }, iconaCategoria(c)))),
            el('p', { class: 'acces-nota' }, icona('check'), 'Gratuït i sense pagaments')));
}
