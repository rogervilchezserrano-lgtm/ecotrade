// Router per hash: #/cataleg, #/recurs/12 ...
// rutes: [{ patro: '/recurs/:id', vista: async (params, contenidor) => {...}, titol: '...' }]

const rutes = [];
let rutaNoTrobada = null;

export function afegirRuta(patro, vista) {
    const noms = [];
    const regex = new RegExp(
        '^' + patro.replace(/:([a-z_]+)/gi, (_, nom) => { noms.push(nom); return '([^/]+)'; }) + '$'
    );
    rutes.push({ patro, regex, noms, vista });
}

export function definirNoTrobada(vista) {
    rutaNoTrobada = vista;
}

export function rutaActual() {
    const hash = window.location.hash.replace(/^#/, '');
    return hash === '' ? '/' : hash.split('?')[0];
}

export function navegar(ruta) {
    window.location.hash = '#' + ruta;
}

async function resoldre() {
    const cami = rutaActual();
    const contenidor = document.getElementById('app');
    let vista = rutaNoTrobada;
    let params = {};

    for (const r of rutes) {
        const m = cami.match(r.regex);
        if (m) {
            vista = r.vista;
            r.noms.forEach((nom, i) => { params[nom] = decodeURIComponent(m[i + 1]); });
            break;
        }
    }

    contenidor.replaceChildren();
    try {
        await vista(params, contenidor);
    } catch (e) {
        console.error(e);
        const alerta = document.createElement('div');
        alerta.className = 'alert alert-danger';
        alerta.setAttribute('role', 'alert');
        alerta.textContent = 'No s\'ha pogut carregar aquesta pàgina. Torna-ho a provar.';
        contenidor.replaceChildren(alerta);
    }

    // Accessibilitat: titol de la pestanya i focus a l'h1 de la vista
    const h1 = contenidor.querySelector('h1');
    if (h1) {
        document.title = `${h1.textContent} · EcoTrade`;
        h1.setAttribute('tabindex', '-1');
        h1.focus({ preventScroll: false });
    } else {
        document.title = 'EcoTrade';
    }
    marcarMenuActiu(cami);
}

function marcarMenuActiu(cami) {
    document.querySelectorAll('[data-ruta]').forEach((a) => {
        const actiu = a.dataset.ruta === cami;
        a.classList.toggle('active', actiu);
        if (actiu) { a.setAttribute('aria-current', 'page'); } else { a.removeAttribute('aria-current'); }
    });
}

export function iniciarRouter() {
    window.addEventListener('hashchange', resoldre);
    return resoldre();
}
