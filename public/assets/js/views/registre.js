import { registre } from '../auth.js';
import { crearCamp, mentreEnvia, mostrarErrorsServidor, validarFormulari, vigilarCanvis } from '../forms.js';
import { plantillaAcces } from '../components/acces.js';
import { navegar } from '../router.js';
import { alertaError, alertaExit } from '../ui.js';

export async function vistaRegistre(params, contenidor) {
    const h1 = document.createElement('h1');
    h1.className = 'h2 mb-3';
    h1.textContent = 'Crea el teu compte';

    const form = document.createElement('form');
    form.noValidate = true;

    const nom = crearCamp({ id: 'nom', etiqueta: 'Nom', maxlength: 60, autocomplete: 'given-name' });
    const cognoms = crearCamp({ id: 'cognoms', etiqueta: 'Cognoms', maxlength: 100, autocomplete: 'family-name' });
    const email = crearCamp({ id: 'email', etiqueta: 'Correu electrònic', tipus: 'email', maxlength: 150, autocomplete: 'email' });
    const pass = crearCamp({
        id: 'contrasenya', etiqueta: 'Contrasenya', tipus: 'password', minlength: 8, maxlength: 72,
        autocomplete: 'new-password', ajuda: 'Mínim 8 caràcters.',
    });
    const conf = crearCamp({
        id: 'contrasenya_confirmacio', etiqueta: 'Repeteix la contrasenya', tipus: 'password',
        maxlength: 72, autocomplete: 'new-password',
    });

    const boto = document.createElement('button');
    boto.type = 'submit';
    boto.className = 'btn btn-primary w-100';
    boto.textContent = 'Crea el compte';

    const peu = document.createElement('p');
    peu.className = 'mt-3 mb-0';
    peu.append('Ja tens compte? ');
    const enllac = document.createElement('a');
    enllac.href = '#/login';
    enllac.textContent = 'Inicia la sessió';
    peu.append(enllac, '.');

    form.append(nom.grup, cognoms.grup, email.grup, pass.grup, conf.grup, boto, peu);
    contenidor.append(plantillaAcces(h1, form, { titol: 'Uneix-te a EcoTrade', text: 'Crea el teu compte en un minut i comparteix amb la comunitat el que no fas servir.' }));
    const vigilant = vigilarCanvis(form);

    const regles = (f) => (
        f.querySelector('#contrasenya').value !== f.querySelector('#contrasenya_confirmacio').value
            ? { contrasenya_confirmacio: 'Les contrasenyes no coincideixen.' }
            : {}
    );

    form.addEventListener('submit', async (ev) => {
        ev.preventDefault();
        if (!validarFormulari(form, regles)) { return; }
        await mentreEnvia(boto, async () => {
            try {
                await registre({
                    nom: nom.input.value,
                    cognoms: cognoms.input.value,
                    email: email.input.value,
                    contrasenya: pass.input.value,
                    contrasenya_confirmacio: conf.input.value,
                });
                vigilant.netejar();
                alertaExit('Compte creat correctament. Ja pots iniciar la sessió.');
                navegar('/login');
            } catch (e) {
                if (!mostrarErrorsServidor(form, e.errors)) { alertaError(e.message); }
            }
        });
    });
}
