// El meu perfil: dades, canvi de contrasenya i baixa del compte.
import { del, put } from '../api.js';
import { setUsuari, tancarSessioLocal, usuariActual } from '../auth.js';
import { modalFormulari } from '../components/modal-formulari.js';
import { el } from '../dom.js';
import { crearCamp, mentreEnvia, mostrarErrorsServidor, validarFormulari, vigilarCanvis } from '../forms.js';
import { navegar } from '../router.js';
import { alertaError, alertaExit } from '../ui.js';

export async function vistaPerfil(params, contenidor) {
    const u = usuariActual();

    // --- Dades personals ---
    const nom = crearCamp({ id: 'nom', etiqueta: 'Nom', maxlength: 60, autocomplete: 'given-name' });
    const cognoms = crearCamp({ id: 'cognoms', etiqueta: 'Cognoms', maxlength: 100, autocomplete: 'family-name' });
    nom.input.value = u.nom;
    cognoms.input.value = u.cognoms;
    const botoDades = el('button', { type: 'submit', class: 'btn btn-primary', text: 'Desa els canvis' });
    const formDades = el('form', { novalidate: true, 'aria-labelledby': 'perfil-dades-titol' },
        nom.grup, cognoms.grup, botoDades);

    const dades = el('dl', { class: 'row mb-3' },
        el('dt', { class: 'col-sm-4', text: 'Correu electrònic' }), el('dd', { class: 'col-sm-8', text: u.email }),
        el('dt', { class: 'col-sm-4', text: 'Rol' }),
        el('dd', { class: 'col-sm-8', text: u.rol === 'admin' ? 'Administració' : 'Persona usuària' }));

    // --- Contrasenya ---
    const actual = crearCamp({ id: 'contrasenya_actual', etiqueta: 'Contrasenya actual', tipus: 'password', maxlength: 128, autocomplete: 'current-password' });
    const nova = crearCamp({
        id: 'contrasenya_nova', etiqueta: 'Contrasenya nova', tipus: 'password', minlength: 8, maxlength: 72,
        autocomplete: 'new-password', ajuda: 'Mínim 8 caràcters.',
    });
    const confirmacio = crearCamp({
        id: 'contrasenya_confirmacio', etiqueta: 'Repeteix la contrasenya nova', tipus: 'password', maxlength: 72, autocomplete: 'new-password',
    });
    const botoPass = el('button', { type: 'submit', class: 'btn btn-primary', text: 'Canvia la contrasenya' });
    const formPass = el('form', { novalidate: true, 'aria-labelledby': 'perfil-pass-titol' },
        actual.grup, nova.grup, confirmacio.grup, botoPass);

    // --- Baixa ---
    const botoBaixa = el('button', { type: 'button', class: 'btn btn-outline-danger', text: 'Dóna\'m de baixa' });

    contenidor.append(
        el('h1', { class: 'h2 text-primary mb-3', text: 'El meu perfil' }),
        el('div', { class: 'row g-4' },
            el('div', { class: 'col-12 col-lg-6' },
                el('section', { class: 'card-eco p-4 h-100', 'aria-labelledby': 'perfil-dades-titol' },
                    el('h2', { class: 'h5 mb-3', id: 'perfil-dades-titol', text: 'Les teves dades' }), dades, formDades)),
            el('div', { class: 'col-12 col-lg-6' },
                el('section', { class: 'card-eco p-4 h-100', 'aria-labelledby': 'perfil-pass-titol' },
                    el('h2', { class: 'h5 mb-3', id: 'perfil-pass-titol', text: 'Canvia la contrasenya' }), formPass)),
            el('div', { class: 'col-12' },
                el('section', { class: 'card-eco p-4 border-danger-subtle', 'aria-labelledby': 'perfil-baixa-titol' },
                    el('h2', { class: 'h5 text-danger-emphasis', id: 'perfil-baixa-titol', text: 'Dóna\'t de baixa' }),
                    el('p', { class: 'mb-3', text: 'Desactivaràs el teu compte i tots els teus recursos deixaran d\'aparèixer al catàleg. Només ho pots fer si no tens cap préstec actiu.' }),
                    botoBaixa))));

    const vigilant = vigilarCanvis(formDades, formPass);

    formDades.addEventListener('submit', async (ev) => {
        ev.preventDefault();
        if (!validarFormulari(formDades)) { return; }
        await mentreEnvia(botoDades, async () => {
            try {
                const actualitzat = await put('usuaris/me', { nom: nom.input.value, cognoms: cognoms.input.value });
                setUsuari(actualitzat);
                vigilant.netejar();
                alertaExit('Les dades s\'han desat correctament.');
            } catch (e) {
                if (e.sessioCaducada) { return; }
                if (!mostrarErrorsServidor(formDades, e.errors)) { alertaError(e.message); }
            }
        });
    });

    const regles = (f) => (
        f.querySelector('#contrasenya_nova').value !== f.querySelector('#contrasenya_confirmacio').value
            ? { contrasenya_confirmacio: 'Les contrasenyes no coincideixen.' }
            : {}
    );
    formPass.addEventListener('submit', async (ev) => {
        ev.preventDefault();
        if (!validarFormulari(formPass, regles)) { return; }
        await mentreEnvia(botoPass, async () => {
            try {
                await put('usuaris/me/contrasenya', {
                    contrasenya_actual: actual.input.value,
                    contrasenya_nova: nova.input.value,
                    contrasenya_confirmacio: confirmacio.input.value,
                });
                formPass.reset();
                vigilant.netejar();
                alertaExit('La contrasenya s\'ha canviat correctament.');
            } catch (e) {
                if (e.sessioCaducada) { return; }
                if (!mostrarErrorsServidor(formPass, e.errors)) { alertaError(e.message); }
            }
        });
    });

    botoBaixa.addEventListener('click', async () => {
        const fet = await modalFormulari({
            titol: 'Vols donar-te de baixa?',
            intro: [
                'Abans de continuar, tingues en compte què passarà:',
                el('ul', {},
                    el('li', { text: 'El teu compte es desactivarà i no podràs tornar a iniciar la sessió.' }),
                    el('li', { text: 'Tots els teus recursos es donaran de baixa i desapareixeran del catàleg.' }),
                    el('li', { text: 'Es conservarà l\'historial de préstecs ja retornats.' }),
                    el('li', { text: 'No es pot desfer des de l\'aplicació: caldria contactar amb l\'administració.' })),
                'No et pots donar de baixa si tens préstecs actius, ni com a propietari/ària ni com a sol·licitant.',
            ],
            camps: [{ id: 'contrasenya', etiqueta: 'Escriu la contrasenya per confirmar', tipus: 'password', maxlength: 128, autocomplete: 'current-password' }],
            textConfirmar: 'Dóna\'m de baixa',
            perill: true,
            enviar: async (valors) => {
                await del('usuaris/me', { contrasenya: valors.contrasenya });
                return true;
            },
        });
        if (fet) {
            vigilant.netejar();
            await tancarSessioLocal();
            alertaExit('El teu compte s\'ha donat de baixa. Gràcies per haver format part d\'EcoTrade.');
            navegar('/');
        }
    });
}
