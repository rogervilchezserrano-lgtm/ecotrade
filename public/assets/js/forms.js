// Ajudes de formularis: camps accessibles, validacio previa al client i errors del servidor.
// La validacio real es sempre al servidor; aixo nomes millora l'experiencia.
import { protegirCanvis } from './router.js';

/**
 * Crea un grup <div> amb <label for>, <input> i un bloc d'error associat amb aria-describedby.
 * opcions: { id, etiqueta, tipus, requerit, minlength, maxlength, autocomplete, ajuda, files, opcionsSelect, comptador }
 *   tipus 'textarea' (amb `files`) o 'select' (amb `opcionsSelect`: [{ valor, text }]).
 *   comptador: mostra "n / maxlength" i s'actualitza en escriure.
 */
export function crearCamp(opcions) {
    const {
        id, etiqueta, tipus = 'text', requerit = true, minlength, maxlength, autocomplete, ajuda,
        files = 5, opcionsSelect = [], comptador = false,
    } = opcions;

    const grup = document.createElement('div');
    grup.className = 'mb-3';

    const label = document.createElement('label');
    label.className = 'form-label';
    label.htmlFor = id;
    label.textContent = etiqueta;

    let input;
    if (tipus === 'textarea') {
        input = document.createElement('textarea');
        input.rows = files;
        input.className = 'form-control';
    } else if (tipus === 'select') {
        input = document.createElement('select');
        input.className = 'form-select';
        for (const { valor, text } of opcionsSelect) {
            const o = document.createElement('option');
            o.value = valor;
            o.textContent = text;
            input.append(o);
        }
    } else {
        input = document.createElement('input');
        input.className = 'form-control';
        input.type = tipus;
    }
    input.id = id;
    input.name = id;
    input.required = requerit;
    if (minlength) { input.minLength = minlength; }
    if (maxlength) { input.maxLength = maxlength; }
    if (autocomplete) { input.autocomplete = autocomplete; }

    const descripcions = [];
    grup.append(label, input);

    if (ajuda) {
        const small = document.createElement('div');
        small.className = 'form-text';
        small.id = `${id}-ajuda`;
        small.textContent = ajuda;
        descripcions.push(small.id);
        grup.append(small);
    }

    if (comptador && maxlength) {
        const c = document.createElement('div');
        c.className = 'form-text text-end';
        c.id = `${id}-comptador`;
        const act = () => { c.textContent = `${input.value.length} / ${maxlength}`; };
        input.addEventListener('input', act);
        act();
        descripcions.push(c.id);
        grup.append(c);
        input.comptadorActualitza = act; // per refrescar-lo quan s'omple per codi
    }

    const error = document.createElement('div');
    error.className = 'invalid-feedback';
    error.id = `${id}-error`;
    grup.append(error);
    descripcions.push(error.id);
    input.setAttribute('aria-describedby', descripcions.join(' '));

    return { grup, input };
}

const MISSATGES = {
    valueMissing: () => 'Aquest camp és obligatori.',
    typeMismatch: (i) => (i.type === 'email' ? 'Introdueix un correu electrònic vàlid.' : 'El valor no és vàlid.'),
    tooShort: (i) => `Ha de tenir almenys ${i.minLength} caràcters.`,
    tooLong: (i) => `No pot tenir més de ${i.maxLength} caràcters.`,
    rangeUnderflow: () => 'La data és massa antiga.',
    rangeOverflow: () => 'La data és massa llunyana.',
    badInput: () => 'El valor no és vàlid.',
};

export function marcarError(input, missatge) {
    input.classList.add('is-invalid');
    input.setAttribute('aria-invalid', 'true');
    const fb = document.getElementById(`${input.id}-error`);
    if (fb) { fb.textContent = missatge; }
}

export function netejarError(input) {
    input.classList.remove('is-invalid');
    input.removeAttribute('aria-invalid');
    const fb = document.getElementById(`${input.id}-error`);
    if (fb) { fb.textContent = ''; }
}

/**
 * Valida els camps amb els atributs HTML5 i mostra un missatge al costat de cada un.
 * `extra` es una funcio opcional (form) => { idCamp: missatge } per a regles entre camps.
 * Retorna true si tot es correcte i posa el focus al primer camp erroni.
 */
export function validarFormulari(form, extra = null) {
    let primer = null;
    const inputs = [...form.querySelectorAll('input, select, textarea')];
    inputs.forEach(netejarError);

    for (const input of inputs) {
        if (!input.checkValidity()) {
            const clau = Object.keys(MISSATGES).find((k) => input.validity[k]);
            marcarError(input, clau ? MISSATGES[clau](input) : 'El valor no és vàlid.');
            primer ??= input;
        }
    }
    if (extra) {
        for (const [id, missatge] of Object.entries(extra(form))) {
            const input = form.querySelector(`#${CSS.escape(id)}`);
            if (input && !input.classList.contains('is-invalid')) {
                marcarError(input, missatge);
                primer ??= input;
            }
        }
    }
    if (primer) { primer.focus(); }
    return primer === null;
}

/** Mostra els errors per camp que retorna l'API (422/409). Retorna true si n'ha pintat algun. */
export function mostrarErrorsServidor(form, errors) {
    let primer = null;
    for (const [camp, missatge] of Object.entries(errors || {})) {
        const input = form.querySelector(`#${CSS.escape(camp)}`);
        if (input) {
            marcarError(input, missatge);
            primer ??= input;
        }
    }
    if (primer) { primer.focus(); }
    return primer !== null;
}

/** Desactiva el boto mentre s'envia i el torna a activar al final. */
export async function mentreEnvia(boto, tasca) {
    const textOriginal = boto.textContent;
    boto.disabled = true;
    boto.setAttribute('aria-busy', 'true');
    boto.textContent = 'Enviant...';
    try {
        return await tasca();
    } finally {
        boto.disabled = false;
        boto.removeAttribute('aria-busy');
        boto.textContent = textOriginal;
    }
}

/**
 * Avisa en sortir de la pagina si el formulari te canvis sense desar.
 * Retorna { netejar() }: cal cridar-lo quan es desa be, abans de navegar.
 */
export function vigilarCanvis(...formularis) {
    let brut = false;
    const marcar = () => { brut = true; };
    formularis.forEach((f) => {
        f.addEventListener('input', marcar);
        f.addEventListener('change', marcar);
    });
    protegirCanvis(() => brut);
    return { netejar() { brut = false; } };
}
