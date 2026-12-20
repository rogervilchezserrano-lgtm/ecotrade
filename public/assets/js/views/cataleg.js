import { get } from '../api.js';
import { targetaRecurs } from '../components/targeta-recurs.js';
import { blocError, el } from '../dom.js';
import { consultaActual, rutaActual } from '../router.js';
import { crearSpinner } from '../ui.js';

const RETARD_CERCA_MS = 350;

export async function vistaCataleg(params, contenidor) {
    const consulta = consultaActual();
    const filtres = {
        q: consulta.get('q') ?? '',
        categoria: consulta.get('categoria') ?? '',
        estat: consulta.get('estat') ?? '',
        page: Math.max(1, parseInt(consulta.get('page') ?? '1', 10) || 1),
    };
    let peticio = 0; // ignora respostes antigues si n'hi ha de mes noves
    let temporitzador = null;

    // Capcalera
    const capcalera = el('div', { class: 'd-flex flex-wrap justify-content-between align-items-center gap-2 mb-3' },
        el('h1', { class: 'h2 text-primary mb-0', text: 'Catàleg de recursos' }),
        el('a', { class: 'btn btn-primary', href: '#/recursos/nou', text: 'Publica un recurs' }));

    // Filtres
    const inputQ = el('input', { type: 'search', class: 'form-control', id: 'filtre-q', maxlength: 100, autocomplete: 'off', placeholder: 'Títol o descripció' });
    inputQ.value = filtres.q;
    const selCategoria = el('select', { class: 'form-select', id: 'filtre-categoria' }, el('option', { value: '', text: 'Totes les categories' }));
    const selEstat = el('select', { class: 'form-select', id: 'filtre-estat' },
        el('option', { value: '', text: 'Tots els estats' }),
        el('option', { value: 'disponible', text: 'Disponible' }),
        el('option', { value: 'prestat', text: 'Prestat' }),
        el('option', { value: 'no_disponible', text: 'No disponible' }));
    selEstat.value = filtres.estat;

    const formFiltres = el('form', { class: 'card-eco p-3 mb-3', role: 'search', 'aria-label': 'Filtres del catàleg' },
        el('div', { class: 'row g-2' },
            el('div', { class: 'col-12 col-md-5' }, el('label', { class: 'form-label', for: 'filtre-q', text: 'Cerca' }), inputQ),
            el('div', { class: 'col-6 col-md-4' }, el('label', { class: 'form-label', for: 'filtre-categoria', text: 'Categoria' }), selCategoria),
            el('div', { class: 'col-6 col-md-3' }, el('label', { class: 'form-label', for: 'filtre-estat', text: 'Estat' }), selEstat)));
    formFiltres.addEventListener('submit', (ev) => { ev.preventDefault(); canviarFiltres(); });

    const resum = el('p', { class: 'text-eco-gris mb-2', role: 'status' });
    const zona = el('div', { id: 'cataleg-zona' });
    contenidor.append(capcalera, formFiltres, resum, zona);

    // Categories (si falla, el catàleg segueix funcionant sense aquest filtre)
    try {
        const categories = await get('categories');
        for (const c of categories) { selCategoria.append(el('option', { value: String(c.id), text: c.nom })); }
        selCategoria.value = filtres.categoria;
    } catch {
        selCategoria.disabled = true;
    }

    function canviarFiltres() {
        filtres.q = inputQ.value.trim();
        filtres.categoria = selCategoria.value;
        filtres.estat = selEstat.value;
        filtres.page = 1;
        carregar();
    }

    inputQ.addEventListener('input', () => {
        clearTimeout(temporitzador);
        temporitzador = setTimeout(canviarFiltres, RETARD_CERCA_MS);
    });
    selCategoria.addEventListener('change', canviarFiltres);
    selEstat.addEventListener('change', canviarFiltres);

    function hiHaFiltres() {
        return filtres.q !== '' || filtres.categoria !== '' || filtres.estat !== '';
    }

    function actualitzarUrl() {
        if (rutaActual() !== '/cataleg') { return; } // l'usuari ja ha marxat: no tocar el hash
        const p = new URLSearchParams();
        if (filtres.q) { p.set('q', filtres.q); }
        if (filtres.categoria) { p.set('categoria', filtres.categoria); }
        if (filtres.estat) { p.set('estat', filtres.estat); }
        if (filtres.page > 1) { p.set('page', String(filtres.page)); }
        const text = p.toString();
        history.replaceState(null, '', `#/cataleg${text ? `?${text}` : ''}`); // no dispara hashchange
    }

    async function carregar() {
        const id = ++peticio;
        actualitzarUrl();
        zona.setAttribute('aria-busy', 'true');
        zona.replaceChildren(crearSpinner('Carregant recursos...'));

        const p = new URLSearchParams({ page: String(filtres.page), per_page: '12' });
        if (filtres.q) { p.set('q', filtres.q); }
        if (filtres.categoria) { p.set('categoria', filtres.categoria); }
        if (filtres.estat) { p.set('estat', filtres.estat); }

        try {
            const dades = await get(`recursos?${p}`);
            if (id !== peticio) { return; }
            filtres.page = dades.page;
            pintar(dades);
        } catch (e) {
            if (id !== peticio) { return; }
            resum.textContent = '';
            zona.replaceChildren(blocError(e.message));
        } finally {
            if (id === peticio) { zona.removeAttribute('aria-busy'); }
        }
    }

    function pintar(dades) {
        resum.textContent = dades.total === 1 ? '1 recurs trobat' : `${dades.total} recursos trobats`;
        if (dades.items.length === 0) {
            zona.replaceChildren(estatBuit());
            return;
        }
        const grid = el('div', { class: 'row row-cols-1 row-cols-md-2 row-cols-lg-3 row-cols-xl-4 g-3' },
            dades.items.map((r) => targetaRecurs(r)));
        zona.replaceChildren(grid);
        if (dades.pages > 1) { zona.append(paginacio(dades.page, dades.pages)); }
    }

    function estatBuit() {
        if (hiHaFiltres()) {
            const neteja = el('button', { type: 'button', class: 'btn btn-outline-primary', text: 'Neteja els filtres' });
            neteja.addEventListener('click', () => {
                inputQ.value = '';
                selCategoria.value = '';
                selEstat.value = '';
                canviarFiltres();
                inputQ.focus();
            });
            return el('div', { class: 'text-center card-eco p-4' },
                el('p', { class: 'mb-3', text: 'No hi ha cap recurs que coincideixi amb els filtres.' }), neteja);
        }
        return el('div', { class: 'text-center card-eco p-4' },
            el('p', { class: 'mb-3', text: 'Encara no hi ha cap recurs publicat. Pots ser la primera persona!' }),
            el('a', { class: 'btn btn-primary', href: '#/recursos/nou', text: 'Publica un recurs' }));
    }

    function paginacio(actual, total) {
        const ul = el('ul', { class: 'pagination justify-content-center flex-wrap mt-4' });
        const afegir = (text, pagina, { actiu = false, desactivat = false, etiqueta = null } = {}) => {
            const boto = el('button', {
                type: 'button',
                class: 'page-link',
                'aria-label': etiqueta,
                'aria-current': actiu ? 'page' : false,
                disabled: desactivat,
                text,
            });
            if (!desactivat && !actiu) {
                boto.addEventListener('click', () => {
                    filtres.page = pagina;
                    carregar().then(() => formFiltres.scrollIntoView({ block: 'start' }));
                });
            }
            ul.append(el('li', { class: `page-item${actiu ? ' active' : ''}${desactivat ? ' disabled' : ''}` }, boto));
        };
        afegir('Anterior', actual - 1, { desactivat: actual === 1, etiqueta: 'Pàgina anterior' });
        for (let n = Math.max(1, actual - 2); n <= Math.min(total, actual + 2); n++) {
            afegir(String(n), n, { actiu: n === actual, etiqueta: `Pàgina ${n}` });
        }
        afegir('Següent', actual + 1, { desactivat: actual === total, etiqueta: 'Pàgina següent' });
        return el('nav', { 'aria-label': 'Paginació del catàleg' }, ul);
    }

    await carregar();
}
