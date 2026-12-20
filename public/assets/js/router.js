// Router per hash: #/cataleg, #/recurs/12 ...
// afegirRuta('/recurs/:id', vista, { sessio: true, admin: true, anonim: true })
//   sessio: cal haver iniciat sessio (si no, redirigeix a #/login)
//   admin:  cal ser admin
//   anonim: nomes per a qui NO te sessio (login, registre)

import { esAdmin, usuariActual } from './auth.js';
import { mostrarAlerta } from './ui.js';

const rutes = [];
let rutaNoTrobada = null;
let retorn = null;

export function afegirRuta(patro, vista, opcions = {}) {
    const noms = [];
    const regex = new RegExp(
        '^' + patro.replace(/:([a-z_]+)/gi, (_, nom) => { noms.push(nom); return '([^/]+)'; }) + '$'
    );
    rutes.push({ patro, regex, noms, vista, opcions });
}

export function definirNoTrobada(vista) {
    rutaNoTrobada = vista;
}

export function rutaActual() {
    const hash = window.location.hash.replace(/^#/, '');
    return hash === '' ? '/' : hash.split('?')[0];
}

/** Parametres de la query dins del hash (#/cataleg?q=trepant&page=2). */
export function consultaActual() {
    const hash = window.location.hash.replace(/^#/, '');
    const pos = hash.indexOf('?');
    return new URLSearchParams(pos === -1 ? '' : hash.slice(pos + 1));
}

export function navegar(ruta) {
    window.location.hash = '#' + ruta;
}

/** Ruta a la qual tornar despres d'iniciar sessio (es consumeix en llegir-la). */
export function retornPendent() {
    const r = retorn;
    retorn = null;
    return r;
}

async function resoldre() {
    const cami = rutaActual();
    const contenidor = document.getElementById('app');
    let vista = rutaNoTrobada;
    let params = {};
    let opcions = {};

    for (const r of rutes) {
        const m = cami.match(r.regex);
        if (m) {
            vista = r.vista;
            opcions = r.opcions;
            r.noms.forEach((nom, i) => { params[nom] = decodeURIComponent(m[i + 1]); });
            break;
        }
    }

    // Guardes d'acces (nomes UX: el servidor torna a comprovar-ho tot)
    const u = usuariActual();
    if ((opcions.sessio || opcions.admin) && u === null) {
        retorn = cami;
        mostrarAlerta('warning', 'Cal iniciar sessió per accedir a aquesta pàgina.');
        navegar('/login');
        return;
    }
    if (opcions.admin && !esAdmin()) {
        mostrarAlerta('danger', 'No tens permisos per accedir a aquesta pàgina.');
        navegar('/');
        return;
    }
    if (opcions.anonim && u !== null) {
        navegar('/');
        return;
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
