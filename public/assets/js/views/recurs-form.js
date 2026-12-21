import { get, post, put } from '../api.js';
import { esAdmin, usuariActual } from '../auth.js';
import { blocError, el } from '../dom.js';
import { crearCamp, mentreEnvia, mostrarErrorsServidor, validarFormulari, vigilarCanvis } from '../forms.js';
import { navegar } from '../router.js';
import { alertaError, alertaExit, crearSpinner } from '../ui.js';

export const vistaRecursNou = (params, contenidor) => formulariRecurs(contenidor, null);

export async function vistaRecursEditar(params, contenidor) {
    const espera = crearSpinner('Carregant el recurs...');
    contenidor.append(espera);
    let recurs;
    try {
        recurs = await get(`recursos/${encodeURIComponent(params.id)}`);
    } catch (e) {
        espera.replaceChildren(el('h1', { class: 'h2', text: 'No es pot editar el recurs' }), blocError(e),
            el('a', { class: 'btn btn-outline-primary', href: '#/meus-recursos', text: 'Els meus recursos' }));
        return;
    }
    const u = usuariActual();
    if (recurs.estat === 'baixa' || (u.id !== recurs.propietari.id && !esAdmin())) {
        alertaError(recurs.estat === 'baixa'
            ? 'Aquest recurs està de baixa i no es pot modificar.'
            : 'No tens permisos per modificar aquest recurs.');
        navegar(`/recurs/${recurs.id}`);
        return;
    }
    espera.remove();
    await formulariRecurs(contenidor, recurs);
}

/** Formulari reutilitzable: crea (recurs === null) o edita. */
async function formulariRecurs(contenidor, recurs) {
    const edicio = recurs !== null;
    const h1 = el('h1', { class: 'h2 mb-3', text: edicio ? 'Edita el recurs' : 'Publica un recurs' });

    let categories;
    try {
        categories = await get('categories');
    } catch (e) {
        contenidor.append(h1, blocError(e));
        return;
    }

    const form = el('form', { class: 'card-eco p-4', novalidate: true });
    form.style.maxWidth = '40rem';

    const titol = crearCamp({ id: 'titol', etiqueta: 'Títol', minlength: 3, maxlength: 100, comptador: true });
    const descripcio = crearCamp({
        id: 'descripcio', etiqueta: 'Descripció', tipus: 'textarea', files: 6, minlength: 10, maxlength: 2000, comptador: true,
        ajuda: 'Explica l\'estat del recurs, què inclou i qualsevol condició de préstec.',
    });
    const categoria = crearCamp({
        id: 'id_categoria', etiqueta: 'Categoria', tipus: 'select',
        opcionsSelect: [{ valor: '', text: 'Selecciona una categoria' }, ...categories.map((c) => ({ valor: String(c.id), text: c.nom }))],
    });

    const prestat = edicio && recurs.estat === 'prestat';
    const estat = crearCamp({
        id: 'estat', etiqueta: 'Estat', tipus: 'select',
        opcionsSelect: prestat
            ? [{ valor: 'prestat', text: 'Prestat' }]
            : [{ valor: 'disponible', text: 'Disponible' }, { valor: 'no_disponible', text: 'No disponible' }],
        ajuda: prestat ? 'L\'estat només canvia quan es retorna el recurs.' : null,
    });
    estat.input.disabled = prestat;

    if (edicio) {
        titol.input.value = recurs.titol;
        descripcio.input.value = recurs.descripcio;
        categoria.input.value = String(recurs.categoria.id);
        estat.input.value = recurs.estat;
        titol.input.comptadorActualitza?.();
        descripcio.input.comptadorActualitza?.();
    }

    const boto = el('button', { type: 'submit', class: 'btn btn-primary', text: edicio ? 'Desa els canvis' : 'Publica' });
    const cancelar = el('a', { class: 'btn btn-outline-secondary', href: edicio ? `#/recurs/${recurs.id}` : '#/cataleg', text: 'Cancel·la' });

    form.append(titol.grup, descripcio.grup, categoria.grup, estat.grup, el('div', { class: 'd-flex gap-2' }, boto, cancelar));
    contenidor.append(h1, form);
    const vigilant = vigilarCanvis(form);

    form.addEventListener('submit', async (ev) => {
        ev.preventDefault();
        if (!validarFormulari(form)) { return; }
        await mentreEnvia(boto, async () => {
            const cos = {
                titol: titol.input.value,
                descripcio: descripcio.input.value,
                id_categoria: categoria.input.value,
                estat: estat.input.value, // un <select> desactivat no s'envia sol: es llegeix directament
            };
            try {
                const desat = edicio ? await put(`recursos/${recurs.id}`, cos) : await post('recursos', cos);
                vigilant.netejar();
                alertaExit(edicio ? 'Els canvis s\'han desat correctament.' : 'El recurs s\'ha publicat correctament.');
                navegar(`/recurs/${desat.id}`);
            } catch (e) {
                if (!mostrarErrorsServidor(form, e.errors)) { alertaError(e.message); }
            }
        });
    });
}
