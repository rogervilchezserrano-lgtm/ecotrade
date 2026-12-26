import { icona } from '../components/icones.js';

export async function vistaNoTrobada(params, contenidor) {
    const h1 = document.createElement('h1');
    h1.className = 'h2';
    h1.textContent = 'Pàgina no trobada';

    const p = document.createElement('p');
    p.textContent = 'La pàgina que busques no existeix o s\'ha mogut.';

    const enllac = document.createElement('a');
    enllac.className = 'btn btn-primary';
    enllac.href = '#/';
    enllac.textContent = 'Torna a l\'inici';

    const caixa = document.createElement('div');
    caixa.className = 'text-center card-eco p-4 p-md-5 estat-buit';
    const ico = document.createElement('span');
    ico.className = 'estat-buit-ico';
    ico.append(icona('cerca', 'ico'));
    caixa.append(ico, h1, p, enllac);
    contenidor.append(caixa);
}
