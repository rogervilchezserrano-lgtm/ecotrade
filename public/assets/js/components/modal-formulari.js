// Modal accessible amb un formulari (Bootstrap Modal: focus atrapat, Esc tanca, el focus torna a l'origen).
// Retorna una promesa amb el que torni `enviar` si s'ha confirmat, o null si s'ha cancel·lat.
import { crearCamp, mentreEnvia, mostrarErrorsServidor, validarFormulari } from '../forms.js';
import { el } from '../dom.js';

let comptador = 0;

/**
 * opcions: {
 *   titol, intro: [nodes o text], camps: [opcions de crearCamp + valor inicial opcional],
 *   textConfirmar, perill (bool),
 *   enviar: async (valors: {id: valor}) => resultat   // pot llancar ApiError (errors per camp o missatge)
 * }
 */
export function modalFormulari({ titol, intro = [], camps, textConfirmar, perill = false, enviar }) {
    return new Promise((resolve) => {
        const n = ++comptador;
        const idTitol = `mf-titol-${n}`;
        const idForm = `mf-form-${n}`;
        const origen = document.activeElement;
        let resultat = null;

        const creats = camps.map(({ valor, ...c }) => {
            const camp = crearCamp(c);
            if (valor !== undefined && valor !== null) { camp.input.value = valor; }
            return camp;
        });
        const avis = el('div', { class: 'alert alert-danger d-none', role: 'alert' });
        const form = el('form', { id: idForm, novalidate: true }, avis, creats.map((c) => c.grup));
        const boto = el('button', {
            type: 'submit', form: idForm, class: `btn ${perill ? 'btn-danger' : 'btn-primary'}`, text: textConfirmar,
        });

        const modalEl = el('div', {
            class: 'modal fade', tabindex: '-1', role: 'dialog', 'aria-labelledby': idTitol, 'aria-modal': 'true',
        },
        el('div', { class: 'modal-dialog modal-dialog-centered' },
            el('div', { class: 'modal-content' },
                el('div', { class: 'modal-header' },
                    el('h2', { class: 'modal-title h5', id: idTitol, text: titol }),
                    el('button', { type: 'button', class: 'btn-close', 'data-bs-dismiss': 'modal', 'aria-label': 'Tanca' })),
                el('div', { class: 'modal-body' },
                    intro.map((t) => (typeof t === 'string' ? el('p', { text: t }) : t)),
                    form),
                el('div', { class: 'modal-footer' },
                    el('button', { type: 'button', class: 'btn btn-outline-secondary', 'data-bs-dismiss': 'modal', text: 'Cancel·la' }),
                    boto))));

        document.body.append(modalEl);
        const modal = new window.bootstrap.Modal(modalEl);

        form.addEventListener('submit', async (ev) => {
            ev.preventDefault();
            avis.classList.add('d-none');
            if (!validarFormulari(form)) { return; }
            const valors = Object.fromEntries(creats.map((c) => [c.input.id, c.input.value]));
            await mentreEnvia(boto, async () => {
                try {
                    resultat = { valor: await enviar(valors) };
                    modal.hide();
                } catch (e) {
                    if (e.sessioCaducada) { modal.hide(); return; }
                    if (!mostrarErrorsServidor(form, e.errors)) {
                        avis.textContent = e.message;
                        avis.classList.remove('d-none');
                    }
                }
            });
        });

        modalEl.addEventListener('shown.bs.modal', () => { creats[0]?.input.focus(); });
        modalEl.addEventListener('hidden.bs.modal', () => {
            modal.dispose();
            modalEl.remove();
            if (origen instanceof HTMLElement && origen.isConnected) { origen.focus(); }
            resolve(resultat === null ? null : resultat.valor);
        });
        modal.show();
    });
}
