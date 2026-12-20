import { el } from '../dom.js';
import { badgeEstat } from './estat.js';

/**
 * Targeta d'un recurs (columna del grid). Tot el text es pinta amb textContent.
 * opcions.accions: mostra el boto d'edicio (llistat "Els meus recursos").
 */
export function targetaRecurs(r, opcions = {}) {
    const idTitol = `recurs-${r.id}-titol`;
    const baixa = r.estat === 'baixa';

    const titol = el('h2', { class: 'h5 card-title', id: idTitol },
        el('a', { class: 'stretched-link', href: `#/recurs/${r.id}`, text: r.titol }));

    const cos = el('div', { class: 'card-body' },
        el('div', { class: 'd-flex justify-content-between align-items-start gap-2 mb-2' },
            el('span', { class: 'badge text-bg-light border categoria-badge', text: r.categoria.nom }),
            badgeEstat(r.estat)),
        titol,
        el('p', { class: 'card-text small text-eco-gris mb-0', text: `Propietat de ${r.propietari.nom}` }));

    const targeta = el('article', {
        class: `card card-eco h-100 targeta-recurs${baixa ? ' targeta-baixa' : ''}`,
        'aria-labelledby': idTitol,
    }, cos);

    if (opcions.accions && !baixa) {
        targeta.append(el('div', { class: 'card-footer bg-transparent border-0 pt-0' },
            el('a', { class: 'btn btn-outline-primary btn-sm targeta-accio', href: `#/recursos/${r.id}/editar` },
                'Edita', el('span', { class: 'visually-hidden', text: ` ${r.titol}` }))));
    }
    return el('div', { class: 'col' }, targeta);
}
