// Utilitats de presentacio: escapat, alertes i spinner.
import { icona } from './components/icones.js';

const ICONES_ALERTA = { success: 'check', danger: 'alerta', warning: 'alerta', info: 'info' };

/**
 * Escapa text abans d'inserir-lo en HTML. Ara mateix tot el que ve de l'API es pinta amb textContent / el() (dom.js)
 * i no hi ha cap innerHTML amb dades externes; aquesta funcio queda com a defensa en profunditat si algun dia en cal.
 */
export function escapeHtml(valor) {
    return String(valor ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

/**
 * Mostra una alerta de Bootstrap (verd = exit, vermell = error) que es tanca sola.
 * tipus: 'success' | 'danger' | 'warning' | 'info'
 */
export function mostrarAlerta(tipus, missatge, mil = 6000) {
    const contenidor = document.getElementById('alertes');
    const alerta = document.createElement('div');
    alerta.className = `alert alert-${tipus} alert-dismissible fade show`;
    alerta.setAttribute('role', 'alert');

    const text = document.createElement('span');
    text.textContent = missatge; // textContent: mai innerHTML amb dades externes

    const tancar = document.createElement('button');
    tancar.type = 'button';
    tancar.className = 'btn-close';
    tancar.setAttribute('aria-label', 'Tanca l\'alerta');
    tancar.addEventListener('click', () => alerta.remove());

    alerta.append(icona(ICONES_ALERTA[tipus] ?? 'info', 'ico alerta-ico'), text, tancar);
    contenidor.appendChild(alerta);

    if (mil > 0) {
        setTimeout(() => alerta.remove(), mil);
    }
    return alerta;
}

export const alertaExit = (m) => mostrarAlerta('success', m);
export const alertaError = (m) => mostrarAlerta('danger', m, 9000);

/** Retorna un element spinner accessible. */
export function crearSpinner(etiqueta = 'Carregant...') {
    const div = document.createElement('div');
    div.className = 'd-flex justify-content-center py-5';
    div.innerHTML = '<div class="spinner-border text-primary" role="status"><span class="visually-hidden"></span></div>';
    div.querySelector('.visually-hidden').textContent = etiqueta;
    return div;
}
