import { login } from '../auth.js';
import { crearCamp, mentreEnvia, mostrarErrorsServidor, validarFormulari } from '../forms.js';
import { plantillaAcces } from '../components/acces.js';
import { navegar, retornPendent } from '../router.js';
import { alertaError, alertaExit } from '../ui.js';

export async function vistaLogin(params, contenidor) {
    const h1 = document.createElement('h1');
    h1.className = 'h2 mb-3';
    h1.textContent = 'Inicia la sessió';

    const form = document.createElement('form');
    form.noValidate = true; // els missatges els pintem nosaltres, camp per camp

    const email = crearCamp({ id: 'email', etiqueta: 'Correu electrònic', tipus: 'email', maxlength: 150, autocomplete: 'email' });
    const pass = crearCamp({ id: 'contrasenya', etiqueta: 'Contrasenya', tipus: 'password', autocomplete: 'current-password' });

    const boto = document.createElement('button');
    boto.type = 'submit';
    boto.className = 'btn btn-primary w-100';
    boto.textContent = 'Inicia la sessió';

    const peu = document.createElement('p');
    peu.className = 'mt-3 mb-0';
    peu.append('Encara no tens compte? ');
    const enllac = document.createElement('a');
    enllac.href = '#/registre';
    enllac.textContent = 'Registra\'t';
    peu.append(enllac, '.');

    form.append(email.grup, pass.grup, boto, peu);
    contenidor.append(plantillaAcces(h1, form, { titol: 'Torna a la comunitat', text: 'Consulta el catàleg, gestiona els teus préstecs i publica el que pots deixar.' }));

    form.addEventListener('submit', async (ev) => {
        ev.preventDefault();
        if (!validarFormulari(form)) { return; }
        await mentreEnvia(boto, async () => {
            try {
                const u = await login(email.input.value, pass.input.value);
                alertaExit(`Hola, ${u.nom}! Has iniciat la sessió.`);
                navegar(retornPendent() || '/cataleg');
            } catch (e) {
                if (!mostrarErrorsServidor(form, e.errors)) { alertaError(e.message); }
                pass.input.value = '';
            }
        });
    });
}
