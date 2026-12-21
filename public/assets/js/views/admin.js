// Panell d'administracio (#/admin, nomes rol admin; l'API ho torna a comprovar):
// gestio de categories i llistat de persones usuaries.
import { del, get, post, put } from '../api.js';
import { usuariActual } from '../auth.js';
import { confirmar } from '../components/modal-confirmacio.js';
import { modalFormulari } from '../components/modal-formulari.js';
import { blocError, el, formatData } from '../dom.js';
import { alertaError, alertaExit, crearSpinner } from '../ui.js';

const PESTANYES = [
    { id: 'categories', text: 'Categories' },
    { id: 'persones', text: 'Persones usuàries' },
];

export async function vistaAdmin(params, contenidor) {
    let actual = 0;
    const panell = el('div', { role: 'tabpanel', id: 'panell-admin', tabindex: '0', class: 'pt-3' });
    const llista = el('div', { class: 'nav nav-tabs', role: 'tablist', 'aria-label': 'Seccions d\'administració' });

    const botons = PESTANYES.map((p, i) => {
        const b = el('button', { type: 'button', class: 'nav-link', role: 'tab', id: `pestanya-admin-${p.id}`, 'aria-controls': 'panell-admin', text: p.text });
        b.addEventListener('click', () => triar(i, false));
        b.addEventListener('keydown', (e) => {
            const n = PESTANYES.length;
            const dest = { ArrowRight: (i + 1) % n, ArrowLeft: (i - 1 + n) % n, Home: 0, End: n - 1 }[e.key];
            if (dest !== undefined) {
                e.preventDefault();
                triar(dest, true);
            }
        });
        return b;
    });
    llista.append(...botons);

    contenidor.append(
        el('h1', { class: 'h2 text-primary mb-2', text: 'Administració' }),
        el('div', { class: 'mb-3' },
            el('a', { class: 'btn btn-outline-primary', href: '#/prestecs?pestanya=tots', text: 'Veure tots els préstecs' })),
        llista,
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
        panell.replaceChildren();
        (i === 0 ? pintarCategories : pintarPersones)(panell);
    }

    triar(0, false);
}

// ---------------------------------------------------------------- Categories

async function pintarCategories(panell) {
    const zona = el('div', {}, crearSpinner('Carregant les categories...'));
    const nova = el('button', { type: 'button', class: 'btn btn-primary', text: 'Nova categoria' });
    panell.append(
        el('div', { class: 'd-flex flex-wrap justify-content-between align-items-center gap-2 mb-3' },
            el('h2', { class: 'h4 mb-0', text: 'Categories de recursos' }), nova),
        zona);

    const camps = (c) => [
        { id: 'nom', etiqueta: 'Nom', maxlength: 60, valor: c?.nom },
        { id: 'descripcio', etiqueta: 'Descripció (opcional)', requerit: false, maxlength: 255, valor: c?.descripcio },
    ];

    async function formulari(categoria) {
        const edicio = Boolean(categoria);
        const fet = await modalFormulari({
            titol: edicio ? 'Edita la categoria' : 'Nova categoria',
            camps: camps(categoria),
            textConfirmar: edicio ? 'Desa els canvis' : 'Crea la categoria',
            enviar: async (v) => {
                const cos = { nom: v.nom, descripcio: v.descripcio };
                if (edicio) { await put(`categories/${categoria.id}`, cos); } else { await post('categories', cos); }
                return true;
            },
        });
        if (fet) {
            alertaExit(edicio ? 'La categoria s\'ha actualitzat.' : 'La categoria s\'ha creat.');
            carregar();
        }
    }

    nova.addEventListener('click', () => formulari(null));

    async function eliminar(c, boto) {
        const ok = await confirmar({
            titol: 'Eliminar la categoria',
            missatge: `Vols eliminar la categoria «${c.nom}»? Aquesta acció no es pot desfer.`,
            textConfirmar: 'Elimina',
        });
        if (!ok) { return; }
        boto.disabled = true;
        try {
            await del(`categories/${c.id}`);
            alertaExit('La categoria s\'ha eliminat.');
            carregar();
        } catch (e) {
            if (e.sessioCaducada) { return; }
            alertaError(e.status === 409
                ? `${e.message} Per poder-la eliminar, primer cal moure els recursos a una altra categoria o eliminar-los.`
                : e.message);
            boto.disabled = false;
            boto.focus();
        }
    }

    async function carregar() {
        let categories;
        try {
            categories = await get('categories');
        } catch (e) {
            if (!e.sessioCaducada) { zona.replaceChildren(blocError(e, carregar)); }
            return;
        }
        if (categories.length === 0) {
            zona.replaceChildren(el('div', { class: 'card-eco p-4 text-center' },
                el('p', { class: 'mb-0', text: 'Encara no hi ha cap categoria. Crea\'n una per començar.' })));
            return;
        }
        const files = categories.map((c) => {
            const editar = el('button', { type: 'button', class: 'btn btn-sm btn-outline-primary', 'aria-label': `Edita ${c.nom}`, text: 'Edita' });
            const elimina = el('button', { type: 'button', class: 'btn btn-sm btn-outline-danger', 'aria-label': `Elimina ${c.nom}`, text: 'Elimina' });
            editar.addEventListener('click', () => formulari(c));
            elimina.addEventListener('click', () => eliminar(c, elimina));
            return el('tr', {},
                el('th', { scope: 'row', text: c.nom }),
                el('td', { text: c.descripcio || '-' }),
                el('td', { class: 'text-end', text: String(c.num_recursos) }),
                el('td', { class: 'text-end text-nowrap' }, el('div', { class: 'd-flex gap-2 justify-content-end' }, editar, elimina)));
        });
        zona.replaceChildren(
            el('div', { class: 'card-eco' },
                el('div', { class: 'table-responsive' },
                    el('table', { class: 'table align-middle mb-0 tabla-amplia' },
                        el('caption', { class: 'visually-hidden', text: 'Categories amb el nombre de recursos' }),
                        el('thead', {}, el('tr', {},
                            el('th', { scope: 'col', text: 'Nom' }),
                            el('th', { scope: 'col', text: 'Descripció' }),
                            el('th', { scope: 'col', class: 'text-end', text: 'Recursos' }),
                            el('th', { scope: 'col', class: 'text-end', text: 'Accions' }))),
                        el('tbody', {}, files)))),
            el('p', { class: 'form-text mt-2', text: 'El nombre de recursos inclou els que estan de baixa. Una categoria només es pot eliminar si no en té cap.' }));
    }

    carregar();
}

// ---------------------------------------------------------------- Persones usuaries

async function pintarPersones(panell) {
    const jo = usuariActual();
    const cerca = el('input', {
        type: 'search', class: 'form-control', id: 'cerca-persones', maxlength: '100',
        placeholder: 'Nom, cognoms o correu', autocomplete: 'off',
    });
    const resum = el('p', { class: 'text-eco-gris small mb-2', 'aria-live': 'polite' });
    const zona = el('div', {}, crearSpinner('Carregant les persones usuàries...'));
    panell.append(
        el('h2', { class: 'h4', text: 'Persones usuàries' }),
        el('div', { class: 'row g-2 mb-2' },
            el('div', { class: 'col-12 col-md-6 col-lg-4' },
                el('label', { class: 'form-label', for: 'cerca-persones', text: 'Cerca una persona' }), cerca)),
        resum, zona);

    let peticio = 0;
    let temporitzador = null;
    cerca.addEventListener('input', () => {
        clearTimeout(temporitzador);
        temporitzador = setTimeout(carregar, 300);
    });

    async function canviarEstat(p, activar, boto) {
        const ok = await confirmar({
            titol: activar ? 'Reactivar el compte' : 'Desactivar el compte',
            missatge: activar
                ? `Vols reactivar el compte de ${p.nom} ${p.cognoms}? Podrà tornar a iniciar la sessió i els seus recursos tornaran a aparèixer al catàleg.`
                : `Vols desactivar el compte de ${p.nom} ${p.cognoms}? Perdrà l'accés immediatament i els seus recursos s'amagaran del catàleg fins que es reactivi. No es pot fer si té préstecs actius.`,
            textConfirmar: activar ? 'Reactiva' : 'Desactiva',
            perill: !activar,
        });
        if (!ok) { return; }
        boto.disabled = true;
        try {
            await put(`usuaris/${p.id}/estat`, { actiu: activar });
            alertaExit(activar ? 'El compte s\'ha reactivat.' : 'El compte s\'ha desactivat.');
            carregar();
        } catch (e) {
            if (e.sessioCaducada) { return; }
            alertaError(e.message);
            boto.disabled = false;
            boto.focus();
        }
    }

    async function carregar() {
        const id = ++peticio;
        const q = cerca.value.trim();
        let persones;
        try {
            persones = await get(`usuaris${q ? `?q=${encodeURIComponent(q)}` : ''}`);
        } catch (e) {
            if (id === peticio && !e.sessioCaducada) { zona.replaceChildren(blocError(e, carregar)); }
            return;
        }
        if (id !== peticio) { return; }
        resum.textContent = `${persones.length} ${persones.length === 1 ? 'persona' : 'persones'}`;
        if (persones.length === 0) {
            zona.replaceChildren(el('div', { class: 'card-eco p-4 text-center' },
                el('p', { class: 'mb-0', text: q ? 'Cap persona coincideix amb la cerca.' : 'Encara no hi ha persones usuàries.' })));
            return;
        }
        const files = persones.map((p) => {
            let accio = el('span', { class: 'text-eco-gris', text: p.id === jo.id ? 'Tu' : '' });
            if (p.id !== jo.id) {
                accio = el('button', {
                    type: 'button', class: `btn btn-sm ${p.actiu ? 'btn-outline-danger' : 'btn-outline-primary'}`,
                    'aria-label': `${p.actiu ? 'Desactiva' : 'Reactiva'} el compte de ${p.nom} ${p.cognoms}`,
                    text: p.actiu ? 'Desactiva' : 'Reactiva',
                });
                accio.addEventListener('click', () => canviarEstat(p, !p.actiu, accio));
            }
            return el('tr', {},
                el('th', { scope: 'row', class: 'fw-semibold', text: `${p.nom} ${p.cognoms}` }),
                el('td', { class: 'text-break', text: p.email }),
                el('td', { text: p.rol === 'admin' ? 'Administració' : 'Persona usuària' }),
                el('td', {}, el('span', { class: `badge badge-estat ${p.actiu ? 'estat-disponible' : 'estat-no-disponible'}`, text: p.actiu ? 'Activa' : 'Desactivada' })),
                el('td', { text: formatData(p.data_alta) }),
                el('td', { class: 'text-end', text: String(p.num_recursos) }),
                el('td', { class: 'text-end', text: String(p.prestecs_actius) }),
                el('td', { class: 'text-end' }, accio));
        });
        zona.replaceChildren(el('div', { class: 'card-eco' },
            el('div', { class: 'table-responsive' },
                el('table', { class: 'table align-middle mb-0 tabla-amplia' },
                    el('caption', { class: 'visually-hidden', text: 'Persones usuàries' }),
                    el('thead', {}, el('tr', {},
                        el('th', { scope: 'col', text: 'Nom' }),
                        el('th', { scope: 'col', text: 'Correu electrònic' }),
                        el('th', { scope: 'col', text: 'Rol' }),
                        el('th', { scope: 'col', text: 'Compte' }),
                        el('th', { scope: 'col', text: 'Alta' }),
                        el('th', { scope: 'col', class: 'text-end', text: 'Recursos' }),
                        el('th', { scope: 'col', class: 'text-end', text: 'Préstecs actius' }),
                        el('th', { scope: 'col', class: 'text-end', text: 'Accions' }))),
                    el('tbody', {}, files)))));
    }

    carregar();
}
