// Modal de confirmacio accessible basat en Bootstrap Modal (focus atrapat, Esc tanca).
// Retorna una promesa: true si es confirma, false si es cancel·la o es tanca.
import { el } from '../dom.js';
import { icona } from './icones.js';

let comptador = 0;

export function confirmar({ titol, missatge, textConfirmar = 'Confirma', textCancelar = 'Cancel·la', perill = true }) {
    return new Promise((resolve) => {
        const n = ++comptador;
        const idTitol = `modal-titol-${n}`;
        const idCos = `modal-cos-${n}`;
        const origen = document.activeElement; // el focus hi torna en tancar
        let resultat = false;

        const botoConfirmar = el('button', {
            type: 'button',
            class: `btn ${perill ? 'btn-danger' : 'btn-primary'}`,
            text: textConfirmar,
        });
        const modalEl = el('div', {
            class: `modal fade${perill ? ' modal-perill' : ''}`, tabindex: '-1', role: 'dialog', 'aria-labelledby': idTitol, 'aria-describedby': idCos, 'aria-modal': 'true',
        },
        el('div', { class: 'modal-dialog modal-dialog-centered' },
            el('div', { class: 'modal-content' },
                el('div', { class: 'modal-header' },
                    el('h2', { class: 'modal-title h5 d-flex align-items-center gap-2', id: idTitol }, perill ? icona('alerta', 'ico text-danger-eco') : null, titol),
                    el('button', { type: 'button', class: 'btn-close', 'data-bs-dismiss': 'modal', 'aria-label': 'Tanca' })),
                el('div', { class: 'modal-body', id: idCos, text: missatge }),
                el('div', { class: 'modal-footer' },
                    el('button', { type: 'button', class: 'btn btn-outline-secondary', 'data-bs-dismiss': 'modal', text: textCancelar }),
                    botoConfirmar))));

        document.body.append(modalEl);
        const modal = new window.bootstrap.Modal(modalEl); // Bootstrap: foco atrapat + Esc

        botoConfirmar.addEventListener('click', () => {
            resultat = true;
            modal.hide();
        });
        modalEl.addEventListener('shown.bs.modal', () => {
            // El focus va al boto segur (cancel·lar) quan l'accio es destructiva.
            (perill ? modalEl.querySelector('.modal-footer .btn-outline-secondary') : botoConfirmar).focus();
        });
        modalEl.addEventListener('hidden.bs.modal', () => {
            modal.dispose();
            modalEl.remove();
            if (origen instanceof HTMLElement && origen.isConnected) { origen.focus(); }
            resolve(resultat);
        });
        modal.show();
    });
}
