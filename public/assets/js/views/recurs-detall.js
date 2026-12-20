import { del, get } from '../api.js';
import { usuariActual, esAdmin } from '../auth.js';
import { badgeEstat, badgePrestec } from '../components/estat.js';
import { confirmar } from '../components/modal-confirmacio.js';
import { demanarPrestec } from '../components/modal-prestec.js';
import { blocError, el, formatData } from '../dom.js';
import { navegar } from '../router.js';
import { alertaError, mostrarAlerta, crearSpinner } from '../ui.js';

export async function vistaRecursDetall(params, contenidor) {
    const zona = el('div', {}, crearSpinner('Carregant el recurs...'));
    contenidor.append(zona);
    await pintar(params, zona, false);
}

/** Carrega el recurs i el pinta a `zona`. Es torna a cridar despres de demanar un prestec (estat real, sense recarregar). */
async function pintar(params, zona, enfocarTitol) {
    let r;
    try {
        r = await get(`recursos/${encodeURIComponent(params.id)}`);
    } catch (e) {
        zona.replaceChildren(
            el('h1', { class: 'h2', text: e.status === 404 ? 'Recurs no trobat' : 'No s\'ha pogut carregar el recurs' }),
            blocError(e.message),
            el('a', { class: 'btn btn-outline-primary', href: '#/cataleg', text: 'Torna al catàleg' }));
        return;
    }

    const u = usuariActual();
    const esMeu = u !== null && u.id === r.propietari.id;
    const potGestionar = esMeu || esAdmin();
    const baixa = r.estat === 'baixa';

    const accions = el('div', { class: 'd-flex flex-wrap gap-2 mt-4' });

    if (potGestionar && !baixa) {
        accions.append(el('a', { class: 'btn btn-outline-primary', href: `#/recursos/${r.id}/editar`, text: 'Edita' }));
        const botoEliminar = el('button', { type: 'button', class: 'btn btn-outline-danger', text: 'Elimina' });
        botoEliminar.addEventListener('click', async () => {
            const ok = await confirmar({
                titol: 'Eliminar el recurs',
                missatge: `Segur que vols eliminar "${r.titol}"? Si ja s'ha prestat alguna vegada, es donarà de baixa i es conservarà l'historial.`,
                textConfirmar: 'Sí, elimina',
            });
            if (!ok) { return; }
            botoEliminar.disabled = true;
            try {
                const resultat = await del(`recursos/${r.id}`);
                mostrarAlerta('success', resultat.missatge, 9000);
                navegar(esMeu ? '/meus-recursos' : '/cataleg');
            } catch (e) {
                alertaError(e.message);
                botoEliminar.disabled = false;
                botoEliminar.focus();
            }
        });
        accions.append(botoEliminar);
    }

    if (r.pot_sollicitar) {
        const botoSollicitar = el('button', { type: 'button', class: 'btn btn-primary', id: 'btn-sollicitar', text: 'Sol·licita el préstec' });
        botoSollicitar.addEventListener('click', async () => {
            const { prestec, obsolet } = await demanarPrestec(r);
            if (prestec === null) {
                if (obsolet) { await pintar(params, zona, false); } // algu l'ha demanat abans: es mostra l'estat real
                return;
            }
            botoSollicitar.disabled = true;
            mostrarAlerta('success', `Préstec registrat! Retorna-ho abans del ${formatData(prestec.data_retorn_prev)}.`, 9000);
            await pintar(params, zona, true);
        });
        accions.append(botoSollicitar);
    }

    const prestecActual = r.prestec_actual;
    const infoPrestec = prestecActual === null || prestecActual === undefined ? null : el('div', { class: 'alert alert-warning d-flex flex-wrap align-items-center gap-2', role: 'note' },
        el('span', { text: `Prestat fins al ${formatData(prestecActual.data_retorn_prev)}.` }),
        prestecActual.estat === 'retardat' ? badgePrestec('retardat') : null,
        prestecActual.sollicitant ? el('span', { text: `Sol·licitant: ${prestecActual.sollicitant.nom}.` }) : null,
        prestecActual.sollicitant ? el('a', { href: '#/prestecs', text: 'Gestiona els préstecs' }) : null);

    const dada = (etiqueta, ...valor) => [el('dt', { class: 'col-sm-4', text: etiqueta }), el('dd', { class: 'col-sm-8' }, valor)];

    const targeta = el('article', { class: 'card-eco p-4' },
        el('div', { class: 'd-flex flex-wrap justify-content-between align-items-start gap-2 mb-3' },
            el('h1', { class: 'h2 text-primary mb-0', text: r.titol }),
            badgeEstat(r.estat)),
        infoPrestec,
        baixa ? el('div', { class: 'alert alert-secondary', role: 'note', text: 'Aquest recurs està de baixa: ja no apareix al catàleg.' }) : null,
        el('p', { class: 'descripcio-recurs', text: r.descripcio }),
        el('dl', { class: 'row mb-0' },
            dada('Categoria', r.categoria.nom),
            dada('Propietari/ària', r.propietari.nom),
            dada('Publicat el', formatData(r.data_publicacio))),
        accions);

    zona.replaceChildren(
        el('nav', { 'aria-label': 'Camí de navegació', class: 'mb-3' },
            el('a', { href: '#/cataleg', text: '← Torna al catàleg' })),
        targeta);

    if (enfocarTitol) {
        const h1 = zona.querySelector('h1');
        if (h1) { h1.tabIndex = -1; h1.focus(); }
    }
}
