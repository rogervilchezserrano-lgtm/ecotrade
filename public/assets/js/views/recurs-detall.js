import { del, get } from '../api.js';
import { usuariActual, esAdmin } from '../auth.js';
import { badgeEstat, badgePrestec } from '../components/estat.js';
import { avatar, claveCategoria, iconaCategoria } from '../components/icones.js';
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
            blocError(e),
            el('a', { class: 'btn btn-outline-primary', href: '#/cataleg', text: 'Torna al catàleg' }));
        return;
    }

    const u = usuariActual();
    const esMeu = u !== null && u.id === r.propietari.id;
    const potGestionar = esMeu || esAdmin();
    const baixa = r.estat === 'baixa';

    const accions = el('div', { class: 'd-flex flex-wrap gap-2 mt-3' });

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

    // El contingut va primer al DOM i el panell d'accions despres (ordre de foco: llegir i, despres, actuar).
    const principal = el('article', { class: `card-eco detall-principal cat-${claveCategoria(r.categoria.nom)}` },
        el('div', { class: 'detall-img' }, iconaCategoria(r.categoria.nom, 'ico-gran')),
        el('div', { class: 'p-4' },
            el('h1', { class: 'h2 text-primary mb-3', text: r.titol }),
            baixa ? el('div', { class: 'alert alert-secondary', role: 'note', text: 'Aquest recurs està de baixa: ja no apareix al catàleg.' }) : null,
            el('p', { class: 'descripcio-recurs', text: r.descripcio }),
            el('dl', { class: 'row mb-0' },
                dada('Categoria', r.categoria.nom),
                dada('Propietari/ària', r.propietari.nom),
                dada('Publicat el', formatData(r.data_publicacio)))));

    const panell = el('aside', { class: 'card-eco detall-panell', 'aria-label': 'Estat i accions del recurs' },
        el('div', {}, badgeEstat(r.estat)),
        el('div', { class: 'detall-propietari' },
            avatar(r.propietari.nom, 'avatar-lg'),
            el('div', {}, el('small', { text: 'Propietat de' }), el('strong', { text: r.propietari.nom }))),
        infoPrestec,
        accions);

    zona.replaceChildren(
        el('nav', { 'aria-label': 'Camí de navegació', class: 'mb-3' },
            el('a', { href: '#/cataleg', text: '← Torna al catàleg' })),
        el('div', { class: 'detall' }, principal, panell));

    if (enfocarTitol) {
        const h1 = zona.querySelector('h1');
        if (h1) { h1.tabIndex = -1; h1.focus(); }
    }
}
