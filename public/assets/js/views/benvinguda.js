import { get } from '../api.js';
import { usuariActual } from '../auth.js';
import { icona, iconaCategoria } from '../components/icones.js';
import { el } from '../dom.js';
import { navegar } from '../router.js';

const NS = 'http://www.w3.org/2000/svg';
const CATEGORIES = [
    { clau: 'eines', nom: 'Eines' }, { clau: 'cuina', nom: 'Cuina i llar' }, { clau: 'electronica', nom: 'Electrònica' },
    { clau: 'esports', nom: 'Esports' }, { clau: 'jardineria', nom: 'Jardineria' }, { clau: 'llibres', nom: 'Llibres' },
];

function svg(nom, atributs, ...fills) {
    const e = document.createElementNS(NS, nom);
    for (const [k, v] of Object.entries(atributs)) { e.setAttribute(k, String(v)); }
    e.append(...fills);
    return e;
}

/** Il·lustracio: les sis categories en cercle, unides per fletxes d'intercanvi al voltant del logotip. */
function ilustracio() {
    const c = 210; const r = 142;
    const punt = (graus, radi) => {
        const a = (graus * Math.PI) / 180;
        return [(c + radi * Math.cos(a)).toFixed(1), (c + radi * Math.sin(a)).toFixed(1)];
    };
    const fills = [
        svg('circle', { cx: c, cy: c, r, fill: 'none', stroke: '#c4dccb', 'stroke-width': 2, 'stroke-dasharray': '3 9', 'stroke-linecap': 'round' }),
        svg('circle', { cx: c, cy: c, r: 190, fill: '#fff', opacity: '.55' }),
    ];
    CATEGORIES.forEach((cat, k) => {
        const base = -90 + 60 * k;
        const [x1, y1] = punt(base + 24, r);
        const [x2, y2] = punt(base + 36, r);
        fills.push(svg('path', { d: `M${x1} ${y1} A${r} ${r} 0 0 1 ${x2} ${y2}`, fill: 'none', stroke: '#1f6f43', 'stroke-width': 5, 'stroke-linecap': 'round' }));
        fills.push(svg('path', { d: 'M-9 -9 L5 0 L-9 9', transform: `translate(${x2} ${y2}) rotate(${base + 36 + 90})`, fill: 'none', stroke: '#1f6f43', 'stroke-width': 5, 'stroke-linecap': 'round', 'stroke-linejoin': 'round' }));
    });
    CATEGORIES.forEach((cat, k) => {
        const [x, y] = punt(-90 + 60 * k + 0, r).map(Number);
        const node = svg('g', { class: `cat-${cat.clau}` }, svg('circle', { cx: x, cy: y, r: 43, class: 'art-fons', stroke: '#fff', 'stroke-width': 5 }));
        const ic = iconaCategoria(cat.nom, 'art-ico');
        ic.setAttribute('x', String(x - 21)); ic.setAttribute('y', String(y - 21));
        ic.setAttribute('width', '42'); ic.setAttribute('height', '42');
        node.append(ic);
        fills.push(node);
    });
    fills.push(svg('circle', { cx: c, cy: c, r: 62, fill: '#14532d' }));
    fills.push(svg('g', { transform: 'translate(176 176) scale(1.06)' },
        svg('path', { d: 'M32 6c-11 4-17 13-15 25 9 1 17-3 20-12 1-4 0-9-5-13z', fill: '#fff' }),
        svg('path', { d: 'M20 40c4-9 9-15 16-20', fill: 'none', stroke: '#14532d', 'stroke-width': 3, 'stroke-linecap': 'round' }),
        svg('path', { d: 'M14 44h30M38 37l7 7-7 7', fill: 'none', stroke: '#f2b705', 'stroke-width': 4, 'stroke-linecap': 'round', 'stroke-linejoin': 'round' })));
    return svg('svg', {
        class: 'heroi-art', viewBox: '0 0 420 420', role: 'img',
        'aria-label': 'Sis categories de recursos (eines, cuina, electrònica, esports, jardineria i llibres) en cercle, unides per fletxes d\'intercanvi al voltant del logotip d\'EcoTrade',
    }, ...fills);
}

function promesa(nomIcona, text) {
    return el('li', {}, icona(nomIcona), text);
}

export async function vistaBenvinguda(params, contenidor) {
    if (usuariActual() !== null) {
        navegar('/cataleg'); // l'inici d'una persona amb sessio es el cataleg
        return;
    }

    const heroi = el('section', { class: 'heroi', 'aria-labelledby': 'h-portada' },
        el('div', { class: 'heroi-in' },
            el('div', {},
                el('h1', { id: 'h-portada', text: 'El que tu no fas servir, algú de la comunitat ho necessita.' }),
                el('p', { class: 'lead', text: 'EcoTrade és el catàleg per prestar i demanar eines, material esportiu, electrònica i llibres. Gratuït i sense pagaments.' }),
                el('div', { class: 'heroi-accions' },
                    el('a', { class: 'btn btn-primary btn-lg', href: '#/registre', text: 'Crea el teu compte' }),
                    el('a', { class: 'btn btn-outline-primary btn-lg bg-white', href: '#/login', text: 'Ja tinc compte' })),
                el('ul', { class: 'heroi-promeses' },
                    promesa('check', 'Sense pagaments'),
                    promesa('rellotge', 'Préstecs de 30 dies com a màxim'),
                    promesa('escut', 'Les teves dades, protegides'))),
            ilustracio()));

    const passos = el('section', { class: 'seccio', 'aria-labelledby': 'h-com' },
        el('h2', { id: 'h-com', text: 'Com funciona' }),
        el('ol', { class: 'passos' },
            pas('Publica el que pots deixar', 'Descriu l\'eina, el llibre o l\'aparell i tria en quina categoria va.'),
            pas('Demana el que et falta', 'Tria les dates d\'inici i de retorn. Un préstec dura 30 dies com a màxim.'),
            pas('Retorna\'l i marca\'l com a retornat', 'Qui deixa i qui demana ho poden tancar. El recurs torna a estar disponible.')));

    const categories = el('section', { class: 'seccio pt-0', 'aria-labelledby': 'h-cat' },
        el('h2', { id: 'h-cat', text: 'Què hi trobaràs' }),
        el('ul', { class: 'categories-graella list-unstyled p-0 m-0' },
            CATEGORIES.map((c) => el('li', { class: `cat-${c.clau} cat-tessel` }, iconaCategoria(c.nom), el('span', { text: c.nom })))));

    contenidor.append(heroi, passos, categories);
    estatDelServei();
}

function pas(titol, text) {
    return el('li', { class: 'pas' }, el('h3', { text: titol }), el('p', { text }));
}

/** Linia discreta al peu: l'estat del servei ja no ocupa la portada. */
async function estatDelServei() {
    const linia = document.getElementById('estat-servei');
    if (!linia) { return; }
    linia.hidden = false;
    linia.textContent = 'Estat del servei: comprovant...';
    window.addEventListener('hashchange', () => { linia.hidden = true; linia.textContent = ''; }, { once: true });
    try {
        const dades = await get('health');
        linia.textContent = dades.bbdd === 'ok'
            ? 'Estat del servei: tot funciona correctament.'
            : 'Estat del servei: el servei respon, però la base de dades té problemes.';
    } catch (e) {
        linia.textContent = `Estat del servei: ${e.message}`;
    }
}
