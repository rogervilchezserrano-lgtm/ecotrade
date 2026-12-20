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

    contenidor.append(h1, p, enllac);
}
