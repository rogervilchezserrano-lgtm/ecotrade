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

/** Bloc d'error accessible per a una vista que no s'ha pogut carregar. */
export function blocError(missatge) {
    return el('div', { class: 'alert alert-danger', role: 'alert', text: missatge });
}
