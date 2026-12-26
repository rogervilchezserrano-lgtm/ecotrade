// Els meus prestecs: pestanyes accessibles (demanats / deixats / tots per a admin), filtre per estat,
// taula en escriptori i targetes en mobil.
import { get, put } from '../api.js';
import { esAdmin, usuariActual } from '../auth.js';
import { badgePrestec } from '../components/estat.js';
import { iconaCategoria, icona, claveCategoria } from '../components/icones.js';
import { estatBuit as estatBuitIcona } from '../components/estat-buit.js';
import { confirmar } from '../components/modal-confirmacio.js';
import { blocError, el, formatData } from '../dom.js';
import { consultaActual } from '../router.js';
import { alertaError, alertaExit, crearSpinner } from '../ui.js';

const FILTRES = [
    { valor: '', text: 'Tots els estats' },
    { valor: 'actiu', text: 'Actius' },
    { valor: 'retardat', text: 'Retardats' },
    { valor: 'retornat', text: 'Retornats' },
];

const PESTANYES = [
    { id: 'demanats', text: 'Els que he demanat', rol: 'sollicitant', buit: 'Encara no has demanat cap recurs.' },
    { id: 'deixats', text: 'Els que he deixat', rol: 'propietari', buit: 'Encara no has deixat cap recurs a ningú.' },
];
const PESTANYA_ADMIN = { id: 'tots', text: 'Tots els préstecs', rol: null, buit: 'Encara no hi ha cap préstec.' };

/** Dies de retard respecte a avui (nomes visual: l'estat 'retardat' el calcula el servidor). */
function diesRetard(p) {
    if (p.estat !== 'retardat') { return 0; }
    const [a, m, d] = String(p.data_retorn_prev).slice(0, 10).split('-').map(Number);
    const avui = new Date();
    const ms = new Date(avui.getFullYear(), avui.getMonth(), avui.getDate()) - new Date(a, m - 1, d);
    return Math.max(0, Math.round(ms / 86400000));
}

export async function vistaPrestecs(params, contenidor) {
    const pestanyes = esAdmin() ? [...PESTANYES, PESTANYA_ADMIN] : PESTANYES;
    let actual = 0;
    let filtre = '';

    const select = el('select', { class: 'form-select', id: 'filtre-estat' },
        FILTRES.map((f) => el('option', { value: f.valor, text: f.text })));
    const llista = el('div', { class: 'nav nav-tabs', role: 'tablist', 'aria-label': 'Tipus de préstecs' });
    const panell = el('div', { role: 'tabpanel', tabindex: '0', class: 'pt-3' });

    const botons = pestanyes.map((p, i) => {
        const b = el('button', {
            type: 'button', class: 'nav-link', role: 'tab', id: `pestanya-${p.id}`, 'aria-controls': 'panell-prestecs', text: p.text,
        });
        b.addEventListener('click', () => triar(i, false));
        b.addEventListener('keydown', (e) => {
            const n = pestanyes.length;
            const dest = { ArrowRight: (i + 1) % n, ArrowLeft: (i - 1 + n) % n, Home: 0, End: n - 1 }[e.key];
            if (dest !== undefined) {
                e.preventDefault();
                triar(dest, true);
            }
        });
        return b;
    });
    llista.append(...botons);
    panell.id = 'panell-prestecs';

    select.addEventListener('change', () => { filtre = select.value; carregar(); });

    contenidor.append(
        el('h1', { class: 'h2 text-primary mb-3', text: 'Els meus préstecs' }),
        llista,
        el('div', { class: 'row align-items-end g-2 mt-2' },
            el('div', { class: 'col-12 col-sm-6 col-md-4' },
                el('label', { class: 'form-label mb-1', for: 'filtre-estat', text: 'Filtra per estat' }), select)),
        panell);

    function triar(i, moureFocus) {
        actual = i;
        botons.forEach((b, j) => {
            b.classList.toggle('active', j === i);
            b.setAttribute('aria-selected', String(j === i));
            b.tabIndex = j === i ? 0 : -1;
        });
        panell.setAttribute('aria-labelledby', botons[i].id);
        if (moureFocus) { botons[i].focus(); }
        carregar();
    }

    async function carregar() {
        const pestanya = pestanyes[actual];
        const consulta = new URLSearchParams();
        if (pestanya.rol) { consulta.set('rol', pestanya.rol); }
        if (filtre) { consulta.set('estat', filtre); }
        panell.setAttribute('aria-busy', 'true');
        panell.replaceChildren(crearSpinner('Carregant els préstecs...'));
        try {
            const prestecs = await get(`prestecs${consulta.size ? `?${consulta}` : ''}`);
            panell.replaceChildren(prestecs.length === 0 ? estatBuit(pestanya) : pintarLlista(prestecs, pestanya));
        } catch (e) {
            panell.replaceChildren(blocError(e));
        } finally {
            panell.removeAttribute('aria-busy');
        }
    }

    function estatBuit(pestanya) {
        const missatge = filtre ? 'No hi ha cap préstec amb aquest estat.' : pestanya.buit;
        return estatBuitIcona({
            icona: 'rellotge', text: missatge, accio: el('a', { class: 'btn btn-primary', href: '#/cataleg', text: 'Explora el catàleg' }),
        });
    }

    function potRetornar(p) {
        const u = usuariActual();
        return p.estat !== 'retornat' && u !== null && (esAdmin() || u.id === p.propietari.id || u.id === p.sollicitant.id);
    }

    async function retornar(p, boto) {
        const ok = await confirmar({
            titol: 'Marcar com a retornat',
            missatge: `Confirmes que «${p.recurs.titol}» s'ha retornat? El recurs tornarà a estar disponible.`,
            textConfirmar: 'Sí, ja s\'ha retornat',
            perill: false,
        });
        if (!ok) { return; }
        boto.disabled = true;
        try {
            await put(`prestecs/${p.id}/retorn`);
            alertaExit(`«${p.recurs.titol}» marcat com a retornat.`);
            await carregar();
        } catch (e) {
            alertaError(e.message);
            boto.disabled = false;
            boto.focus();
        }
    }

    function celaRetorn(p) {
        if (!potRetornar(p)) { return '-'; }
        const boto = el('button', { type: 'button', class: 'btn btn-sm btn-outline-primary', 'aria-label': `Marca com a retornat: ${p.recurs.titol}`, text: 'Marca com a retornat' });
        boto.addEventListener('click', () => retornar(p, boto));
        return boto;
    }

    function pintarLlista(prestecs, pestanya) {
        const tots = pestanya.rol === null;
        const enllac = (p) => el('a', { href: `#/recurs/${p.recurs.id}`, text: p.recurs.titol });
        // Quina persona mostrem: en "demanats" la propietaria, en "deixats" la sol·licitant, a "tots" les dues.
        const persones = (p) => (tots
            ? `${p.propietari.nom} → ${p.sollicitant.nom}`
            : (pestanya.rol === 'sollicitant' ? p.propietari.nom : p.sollicitant.nom));
        const etiquetaPersona = tots ? 'Propietari/ària → sol·licitant' : (pestanya.rol === 'sollicitant' ? 'Propietari/ària' : 'Sol·licitant');
        const real = (p) => (p.data_retorn_real ? formatData(p.data_retorn_real) : '-');

        const retards = prestecs.filter((p) => p.estat === 'retardat').length;
        const avis = retards === 0 ? null : el('div', { class: 'avis-retard', role: 'note' }, icona('alerta'),
            el('span', { text: retards === 1
                ? 'Hi ha 1 préstec amb retard. Cal retornar el recurs com abans millor.'
                : `Hi ha ${retards} préstecs amb retard. Cal retornar els recursos com abans millor.` }));
        const retard = (p) => { const d = diesRetard(p); return d > 0 ? el('span', { class: 'retard-text', text: d === 1 ? '1 dia de retard' : `${d} dies de retard` }) : null; };
        const recurs = (p) => el('div', { class: 'celda-recurs' },
            el('span', { class: `ico-cercle cat-${claveCategoria(p.categoria.nom)}` }, iconaCategoria(p.categoria.nom)),
            el('div', {}, enllac(p), el('small', { text: p.categoria.nom })));
        const dates = (p) => el('div', {},
            el('div', { text: `${formatData(p.data_inici)} → ${formatData(p.data_retorn_prev)}` }),
            p.data_retorn_real ? el('small', { class: 'text-eco-gris', text: `Retornat el ${real(p)}` }) : null);

        const taula = el('div', { class: 'd-none d-lg-block card-eco overflow-hidden' }, el('div', { class: 'table-responsive' },
            el('table', { class: 'table align-middle mb-0 taula-prestecs', 'aria-label': `${pestanya.text}: ${prestecs.length} préstecs` },
                el('thead', {}, el('tr', {},
                    ['Recurs', etiquetaPersona, 'Dates (inici → retorn previst)', 'Estat', 'Acció']
                        .map((t) => el('th', { scope: 'col', text: t })))),
                el('tbody', {}, prestecs.map((p) => el('tr', { class: p.estat === 'retardat' ? 'fila-retardada' : null },
                    el('th', { scope: 'row', class: 'fw-semibold' }, recurs(p)),
                    el('td', { text: persones(p) }),
                    el('td', {}, dates(p)),
                    el('td', {}, badgePrestec(p.estat), retard(p) ? el('div', {}, retard(p)) : null),
                    el('td', {}, celaRetorn(p))))))));

        const targetes = el('div', { class: 'd-lg-none d-grid gap-3' }, prestecs.map((p) => {
            const dada = (t, v) => [el('dt', { class: 'col-5 fw-normal text-eco-gris', text: t }), el('dd', { class: 'col-7 mb-1', text: v })];
            return el('article', { class: `card-eco p-3${p.estat === 'retardat' ? ' targeta-prestec-retardat' : ''}` },
                el('div', { class: 'd-flex justify-content-between align-items-start gap-2 mb-2' },
                    el('h2', { class: 'h6 mb-0' }, recurs(p)), badgePrestec(p.estat)),
                retard(p) ? el('p', { class: 'mb-2' }, retard(p)) : null,
                el('dl', { class: 'row mb-2' },
                    dada(etiquetaPersona, persones(p)),
                    dada('Inici', formatData(p.data_inici)),
                    dada('Retorn previst', formatData(p.data_retorn_prev)),
                    p.data_retorn_real ? dada('Retornat el', real(p)) : null),
                potRetornar(p) ? celaRetorn(p) : null);
        }));

        return el('div', {}, avis, taula, targetes);
    }

    // ?pestanya=tots obre directament "Tots els préstecs" (acces rapid des del panell admin)
    const inicial = pestanyes.findIndex((p) => p.id === consultaActual().get('pestanya'));
    triar(Math.max(0, inicial), false);
}
