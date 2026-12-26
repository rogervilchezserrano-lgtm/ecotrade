import { el } from '../dom.js';
import { badgeEstat } from './estat.js';
import { avatar, claveCategoria, iconaCategoria } from './icones.js';

/**
 * Targeta d'un recurs (columna del grid). Tot el text es pinta amb textContent.
 * Sense imatge: banda amb la icona i el color de la categoria (la categoria tambe va escrita).
 * opcions.accions: mostra el boto d'edicio (llistat "Els meus recursos").
 */
export function targetaRecurs(r, opcions = {}) {
    const idTitol = `recurs-${r.id}-titol`;
    const baixa = r.estat === 'baixa';
    const cat = claveCategoria(r.categoria.nom);

    const banda = el('div', { class: 'targeta-img' }, iconaCategoria(r.categoria.nom, 'ico-gran'), badgeEstat(r.estat));

    const titol = el('h2', { class: 'h5 card-title targeta-titol', id: idTitol },
        el('a', { class: 'stretched-link', href: `#/recurs/${r.id}`, text: r.titol }));

    const cos = el('div', { class: 'targeta-cos' },
        el('p', { class: 'targeta-cat categoria-badge', text: r.categoria.nom }),
        titol,
        el('p', { class: 'targeta-propietari' }, avatar(r.propietari.nom), el('span', { text: `Propietat de ${r.propietari.nom}` })));

    const targeta = el('article', {
        class: `card card-eco h-100 targeta-recurs cat-${cat}${baixa ? ' targeta-baixa' : ''}`,
        'aria-labelledby': idTitol,
    }, banda, cos);

    if (opcions.accions && !baixa) {
        targeta.classList.add('amb-accions');
        cos.append(el('a', { class: 'btn btn-outline-primary btn-sm targeta-accio align-self-start', href: `#/recursos/${r.id}/editar` },
            'Edita', el('span', { class: 'visually-hidden', text: ` ${r.titol}` })));
    }
    return el('div', { class: 'col' }, targeta);
}
