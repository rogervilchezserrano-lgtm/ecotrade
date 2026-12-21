// Router per hash: #/cataleg, #/recurs/12 ...
// afegirRuta('/recurs/:id', vista, { sessio: true, admin: true, anonim: true })
//   sessio: cal haver iniciat sessio (si no, redirigeix a #/login i hi torna despres)
//   admin:  cal ser admin
//   anonim: nomes per a qui NO te sessio (login, registre)
//
// Tambe: titol de la pestanya i focus a l'h1 a cada canvi de ruta, vista 404, errors de xarxa amb
// "Torna-ho a provar" i avis de canvis sense desar (protegirCanvis).

import { esAdmin, usuariActual } from './auth.js';
import { mostrarAlerta } from './ui.js';

const rutes = [];
let rutaNoTrobada = null;
let retorn = null;
let generacio = 0; // cada resolucio de ruta te el seu numero: les antigues no toquen la pantalla
let protegida = null; // () => bool: la vista actual te canvis sense desar
let hashAnterior = window.location.hash;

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

/** Ruta completa (amb la query) tal com esta ara a la barra d'adreces. */
export function rutaCompleta() {
    const hash = window.location.hash.replace(/^#/, '');
    return hash === '' ? '/' : hash;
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

export function recordarRetorn(ruta) {
    retorn = ruta;
}

/** La vista diu si te canvis sense desar; el router demana confirmacio abans de marxar. */
export function protegirCanvis(funcio) {
    protegida = funcio;
}

export function reintentarRuta() {
    return resoldre();
}

async function resoldre() {
    const mia = ++generacio;
    protegida = null;
    hashAnterior = window.location.hash;
    const cami = rutaActual();
    const arrel = document.getElementById('app');
    let vista = rutaNoTrobada;
    const params = {};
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
        retorn = rutaCompleta();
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

    // Cada resolucio pinta en un contenidor propi: si n'arriba una de nova, l'antiga queda orfe i no embruta la pantalla.
    const contenidor = document.createElement('div');
    arrel.replaceChildren(contenidor);
    try {
        await vista(params, contenidor);
    } catch (e) {
        if (mia !== generacio || e.sessioCaducada) { return; } // ja s'ha redirigit a #/login
        console.error(e);
        contenidor.replaceChildren(blocErrorRuta(e));
    }
    if (mia !== generacio) { return; }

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

function blocErrorRuta(e) {
    const h1 = document.createElement('h1');
    h1.className = 'h2';
    h1.textContent = e.reintentable ? 'No hem pogut carregar la pàgina' : 'Ha passat alguna cosa inesperada';

    const alerta = document.createElement('div');
    alerta.className = 'alert alert-danger';
    alerta.setAttribute('role', 'alert');
    const text = document.createElement('p');
    text.className = 'mb-2';
    text.textContent = e.reintentable && e.message
        ? e.message
        : 'No s\'ha pogut carregar aquesta pàgina. Torna-ho a provar.';
    const boto = document.createElement('button');
    boto.type = 'button';
    boto.className = 'btn btn-outline-danger btn-sm';
    boto.textContent = 'Torna-ho a provar';
    boto.addEventListener('click', () => { resoldre(); });
    alerta.append(text, boto);

    const fragment = document.createDocumentFragment();
    fragment.append(h1, alerta);
    return fragment;
}

function marcarMenuActiu(cami) {
    document.querySelectorAll('[data-ruta]').forEach((a) => {
        const actiu = a.dataset.ruta === cami;
        a.classList.toggle('active', actiu);
        if (actiu) { a.setAttribute('aria-current', 'page'); } else { a.removeAttribute('aria-current'); }
    });
}

async function alCanviarHash() {
    if (protegida && protegida()) {
        const nou = window.location.hash;
        // Es torna a la ruta anterior (replaceState no genera hashchange) i es demana confirmacio.
        window.history.replaceState(null, '', hashAnterior || '#/');
        const { confirmar } = await import('./components/modal-confirmacio.js');
        const marxar = await confirmar({
            titol: 'Tens canvis sense desar',
            missatge: 'Si surts d\'aquesta pàgina, perdràs els canvis que has fet. Vols sortir igualment?',
            textConfirmar: 'Surt sense desar',
            textCancelar: 'Continua editant',
        });
        if (marxar) {
            protegida = null;
            window.location.hash = nou;
        }
        return;
    }
    resoldre();
}

export function iniciarRouter() {
    window.addEventListener('hashchange', alCanviarHash);
    window.addEventListener('ecotrade:reintentar', () => { resoldre(); });
    window.addEventListener('beforeunload', (ev) => {
        if (protegida && protegida()) {
            ev.preventDefault();
            ev.returnValue = '';
        }
    });
    return resoldre();
}
