// Constructor de DOM segur: el text sempre entra com a node de text (mai com a HTML).

/**
 * el('div', { class: 'x', text: 'hola', 'aria-label': 'y' }, fill1, 'text', ...)
 * `class` i `text` tenen tractament propi; la resta s'afegeixen com a atributs (true = atribut buit).
 */
export function el(etiqueta, props = {}, ...fills) {
    const e = document.createElement(etiqueta);
    for (const [clau, valor] of Object.entries(props)) {
        if (valor === false || valor === null || valor === undefined) { continue; }
        if (clau === 'class') { e.className = valor; }
        else if (clau === 'text') { e.textContent = valor; }
        else { e.setAttribute(clau, valor === true ? '' : String(valor)); }
    }
    for (const fill of fills.flat(Infinity)) {
        if (fill !== null && fill !== undefined && fill !== false) { e.append(fill); }
    }
    return e;
}

/** "2026-12-20 19:03:22" -> "20/12/2026" */
export function formatData(valor) {
    const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(valor ?? ''));
    return m ? `${m[3]}/${m[2]}/${m[1]}` : '';
}

/** Data local com a "YYYY-MM-DD" (per als min/max dels <input type="date">). */
export function dataISO(data = new Date()) {
    const dos = (n) => String(n).padStart(2, '0');
    return `${data.getFullYear()}-${dos(data.getMonth() + 1)}-${dos(data.getDate())}`;
}

/** Suma `dies` a una data "YYYY-MM-DD" i retorna una altra "YYYY-MM-DD". */
export function afegirDies(iso, dies) {
    const [a, m, d] = iso.split('-').map(Number);
    return dataISO(new Date(a, m - 1, d + dies));
}

/**
 * Bloc d'error accessible per a una vista que no s'ha pogut carregar.
 * Admet un text o un error de l'API: si es de xarxa o del servidor (0, 5xx) afegeix "Torna-ho a provar".
 */
export function blocError(error, reintentar = null) {
    const missatge = typeof error === 'string' ? error : error.message;
    const boto = typeof error !== 'string' && error.reintentable
        ? el('button', { type: 'button', class: 'btn btn-outline-danger btn-sm mt-2 d-block', text: 'Torna-ho a provar' })
        : null;
    if (boto) {
        boto.addEventListener('click', () => (reintentar ? reintentar() : window.dispatchEvent(new CustomEvent('ecotrade:reintentar'))));
    }
    return el('div', { class: 'alert alert-danger', role: 'alert' }, el('div', { text: missatge }), boto);
}
