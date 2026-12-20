// Modal accessible per demanar un prestec: pas 1 (dates) i pas 2 (resum abans de confirmar).
// Retorna una promesa amb { prestec, obsolet }: prestec es el prestec creat (o null si es cancel·la) i
// obsolet es true si el servidor ha respost 409 (l'estat del recurs ja no es el que mostrava la pagina).
import { post } from '../api.js';
import { afegirDies, dataISO, el, formatData } from '../dom.js';
import { crearCamp, marcarError, mentreEnvia, mostrarErrorsServidor, validarFormulari } from '../forms.js';

const DURADA_MAXIMA = 30;
let comptador = 0;

function dies(inici, retorn) {
    const ms = new Date(`${retorn}T00:00:00`) - new Date(`${inici}T00:00:00`);
    return Math.round(ms / 86400000);
}

export function demanarPrestec(recurs) {
    return new Promise((resolve) => {
        const n = ++comptador;
        const idTitol = `modal-prestec-titol-${n}`;
        const origen = document.activeElement;
        const avui = dataISO();
        let resultat = null;
        let obsolet = false;
        let pas = 1;

        const inici = crearCamp({ id: 'data_inici', etiqueta: 'Data d\'inici', tipus: 'date', ajuda: 'No pot ser anterior a avui.' });
        const retorn = crearCamp({
            id: 'data_retorn_prev', etiqueta: 'Data de retorn prevista', tipus: 'date',
            ajuda: `Com a màxim ${DURADA_MAXIMA} dies després de l'inici.`,
        });
        inici.input.min = avui;
        inici.input.value = avui;

        const ajustarRetorn = () => {
            const base = inici.input.value || avui;
            retorn.input.min = base;
            retorn.input.max = afegirDies(base, DURADA_MAXIMA);
        };
        ajustarRetorn();
        inici.input.addEventListener('change', ajustarRetorn);

        const errorGeneral = el('div', { class: 'alert alert-danger d-none', role: 'alert', id: 'prestec-error-general' });
        const resum = el('dl', { class: 'row mb-0' });
        const titolPas1 = el('h3', { class: 'h6 text-eco-gris', tabindex: '-1', text: 'Pas 1 de 2: tria les dates' });
        const titolPas2 = el('h3', { class: 'h6 text-eco-gris', tabindex: '-1', text: 'Pas 2 de 2: revisa el préstec' });
        const pas1 = el('div', {}, titolPas1, inici.grup, retorn.grup);
        const pas2 = el('div', { hidden: true }, titolPas2, resum);

        const botoCancelar = el('button', { type: 'button', class: 'btn btn-outline-secondary', 'data-bs-dismiss': 'modal', text: 'Cancel·la' });
        const botoContinuar = el('button', { type: 'submit', class: 'btn btn-primary', text: 'Continua' });
        const botoEnrere = el('button', { type: 'button', class: 'btn btn-outline-secondary', hidden: true, text: 'Enrere' });
        const botoConfirmar = el('button', { type: 'button', class: 'btn btn-primary', hidden: true, text: 'Confirma el préstec' });

        const form = el('form', { novalidate: true, 'aria-labelledby': idTitol },
            el('div', { class: 'modal-body' },
                el('p', { class: 'mb-3' }, 'Recurs: ', el('strong', { text: recurs.titol })),
                errorGeneral, pas1, pas2),
            el('div', { class: 'modal-footer' }, botoCancelar, botoEnrere, botoContinuar, botoConfirmar));

        const modalEl = el('div', { class: 'modal fade', tabindex: '-1', role: 'dialog', 'aria-labelledby': idTitol, 'aria-modal': 'true' },
            el('div', { class: 'modal-dialog modal-dialog-centered' },
                el('div', { class: 'modal-content' },
                    el('div', { class: 'modal-header' },
                        el('h2', { class: 'modal-title h5', id: idTitol, text: 'Sol·licita el préstec' }),
                        el('button', { type: 'button', class: 'btn-close', 'data-bs-dismiss': 'modal', 'aria-label': 'Tanca' })),
                    form)));

        document.body.append(modalEl);
        const modal = new window.bootstrap.Modal(modalEl);

        const mostrarError = (missatge) => {
            errorGeneral.textContent = missatge;
            errorGeneral.classList.toggle('d-none', missatge === '');
        };

        const anarAPas = (nou) => {
            pas = nou;
            pas1.hidden = nou !== 1;
            pas2.hidden = nou !== 2;
            botoContinuar.hidden = nou !== 1;
            botoEnrere.hidden = nou !== 2;
            botoConfirmar.hidden = nou !== 2;
            (nou === 1 ? titolPas1 : titolPas2).focus();
        };

        // Missatges concrets (el navegador nomes diu "massa antiga/llunyana").
        const afinarMissatges = () => {
            if (inici.input.validity.rangeUnderflow) {
                marcarError(inici.input, 'La data d\'inici no pot ser anterior a avui.');
            }
            if (retorn.input.validity.rangeUnderflow) {
                marcarError(retorn.input, 'La data de retorn no pot ser anterior a la d\'inici.');
            } else if (retorn.input.validity.rangeOverflow) {
                marcarError(retorn.input, `El préstec no pot durar més de ${DURADA_MAXIMA} dies.`);
            }
        };

        form.addEventListener('submit', (e) => {
            e.preventDefault();
            mostrarError('');
            ajustarRetorn();
            if (!validarFormulari(form)) {
                afinarMissatges();
                return;
            }
            resum.replaceChildren(
                el('dt', { class: 'col-5', text: 'Propietari/ària' }), el('dd', { class: 'col-7', text: recurs.propietari.nom }),
                el('dt', { class: 'col-5', text: 'Des del' }), el('dd', { class: 'col-7', text: formatData(inici.input.value) }),
                el('dt', { class: 'col-5', text: 'Retorna abans del' }), el('dd', { class: 'col-7', text: formatData(retorn.input.value) }),
                el('dt', { class: 'col-5', text: 'Durada' }),
                el('dd', { class: 'col-7 mb-0', text: `${dies(inici.input.value, retorn.input.value)} dies` }));
            anarAPas(2);
        });

        botoEnrere.addEventListener('click', () => { mostrarError(''); anarAPas(1); inici.input.focus(); });

        botoConfirmar.addEventListener('click', async () => {
            mostrarError('');
            await mentreEnvia(botoConfirmar, async () => {
                try {
                    resultat = await post('prestecs', {
                        id_recurs: recurs.id,
                        data_inici: inici.input.value,
                        data_retorn_prev: retorn.input.value,
                    });
                    modal.hide();
                } catch (err) {
                    // 422: errors per camp (es torna al pas 1). 409 i la resta: missatge dins el modal.
                    anarAPas(1);
                    obsolet ||= err.status === 409;
                    mostrarError(err.message);
                    mostrarErrorsServidor(form, err.errors); // el focus va al primer camp amb error, si n'hi ha
                }
            });
        });

        modalEl.addEventListener('shown.bs.modal', () => inici.input.focus());
        modalEl.addEventListener('hidden.bs.modal', () => {
            modal.dispose();
            modalEl.remove();
            if (origen instanceof HTMLElement && origen.isConnected) { origen.focus(); }
            resolve({ prestec: resultat, obsolet });
        });
        modal.show();
    });
}
