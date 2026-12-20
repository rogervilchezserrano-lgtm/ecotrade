import { get } from '../api.js';
import { usuariActual } from '../auth.js';
import { navegar } from '../router.js';
import { crearSpinner } from '../ui.js';

export async function vistaBenvinguda(params, contenidor) {
    if (usuariActual() !== null) {
        navegar('/cataleg'); // l'inici d'una persona amb sessio es el cataleg
        return;
    }
    const h1 = document.createElement('h1');
    h1.className = 'h2 text-primary';
    h1.textContent = 'Et donem la benvinguda a EcoTrade';

    const intro = document.createElement('p');
    intro.className = 'lead';
    intro.textContent = 'Presta i intercanvia eines, material esportiu, electrònica i llibres amb la teva comunitat. És gratuït i sense pagaments.';

    const targeta = document.createElement('section');
    targeta.className = 'card-eco p-3 mt-4';
    targeta.setAttribute('aria-labelledby', 'estat-titol');
    const h2 = document.createElement('h2');
    h2.id = 'estat-titol';
    h2.className = 'h5';
    h2.textContent = 'Estat del servei';
    const estat = document.createElement('div');
    estat.append(crearSpinner('Comprovant l\'estat del servei...'));
    targeta.append(h2, estat);

    contenidor.append(h1, intro, targeta);

    const missatge = document.createElement('p');
    missatge.className = 'mb-0';
    try {
        const dades = await get('health');
        missatge.textContent = dades.bbdd === 'ok'
            ? 'El servei i la base de dades funcionen correctament.'
            : 'El servei respon, però la base de dades té problemes.';
        missatge.classList.add(dades.bbdd === 'ok' ? 'text-success' : 'text-danger');
    } catch (e) {
        missatge.textContent = e.message;
        missatge.classList.add('text-danger');
    }
    estat.replaceChildren(missatge);
}
