import { get } from '../api.js';
import { estatBuit } from '../components/estat-buit.js';
import { targetaRecurs } from '../components/targeta-recurs.js';
import { blocError, el } from '../dom.js';
import { crearSpinner } from '../ui.js';

export async function vistaMeusRecursos(params, contenidor) {
    contenidor.append(
        el('div', { class: 'd-flex flex-wrap justify-content-between align-items-center gap-2 mb-3' },
            el('h1', { class: 'h2 text-primary mb-0', text: 'Els meus recursos' }),
            el('a', { class: 'btn btn-primary', href: '#/recursos/nou', text: 'Publica un recurs' })));
    const zona = el('div', {}, crearSpinner('Carregant els teus recursos...'));
    contenidor.append(zona);

    try {
        const recursos = await get('recursos/meus');
        if (recursos.length === 0) {
            zona.replaceChildren(estatBuit({
                icona: 'generic', text: 'Encara no has publicat cap recurs.',
                accio: el('a', { class: 'btn btn-primary', href: '#/recursos/nou', text: 'Publica el teu primer recurs' }),
            }));
            return;
        }
        const baixes = recursos.filter((r) => r.estat === 'baixa').length;
        const nota = baixes > 0
            ? el('p', { class: 'text-eco-gris small', text: `Els recursos "De baixa" ja no apareixen al catàleg; es conserven pel seu historial de préstecs.` })
            : null;
        zona.replaceChildren(...(nota ? [nota] : []), el('div', { class: 'row row-cols-1 row-cols-md-2 row-cols-lg-3 row-cols-xl-4 g-3' },
            recursos.map((r) => targetaRecurs(r, { accions: true }))));
    } catch (e) {
        zona.replaceChildren(blocError(e));
    }
}
