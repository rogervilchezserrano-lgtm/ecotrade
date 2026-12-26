import { el } from '../dom.js';
import { icona } from './icones.js';

/** Estat buit amb icona: explica que passa i ofereix una accio (cap element nou fora del contracte dels tests). */
export function estatBuit({ icona: nomIcona = 'generic', text, accio = null }) {
    return el('div', { class: 'text-center card-eco p-4 p-md-5 estat-buit' },
        el('span', { class: 'estat-buit-ico' }, icona(nomIcona, 'ico')),
        el('p', { class: 'mb-3', text }),
        accio);
}
