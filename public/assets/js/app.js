import { alSessioCaducada } from './api.js';
import { carregarCsrf, iniciarSessio, setUsuari, usuariActual } from './auth.js';
import { iniciarNavbar } from './navbar.js';
import { afegirRuta, definirNoTrobada, iniciarRouter, navegar, recordarRetorn, rutaCompleta } from './router.js';
import { mostrarAlerta } from './ui.js';
import { vistaAdmin } from './views/admin.js';
import { vistaCataleg } from './views/cataleg.js';
import { vistaBenvinguda } from './views/benvinguda.js';
import { vistaLogin } from './views/login.js';
import { vistaNoTrobada } from './views/no-trobada.js';
import { vistaMeusRecursos } from './views/meus-recursos.js';
import { vistaPrestecs } from './views/prestecs.js';
import { vistaPerfil } from './views/perfil.js';
import { vistaRecursDetall } from './views/recurs-detall.js';
import { vistaRecursEditar, vistaRecursNou } from './views/recurs-form.js';
import { vistaRegistre } from './views/registre.js';

afegirRuta('/', vistaBenvinguda);
afegirRuta('/login', vistaLogin, { anonim: true });
afegirRuta('/registre', vistaRegistre, { anonim: true });
afegirRuta('/cataleg', vistaCataleg, { sessio: true });
afegirRuta('/recurs/:id', vistaRecursDetall, { sessio: true });
afegirRuta('/meus-recursos', vistaMeusRecursos, { sessio: true });
afegirRuta('/recursos/nou', vistaRecursNou, { sessio: true });
afegirRuta('/recursos/:id/editar', vistaRecursEditar, { sessio: true });
afegirRuta('/prestecs', vistaPrestecs, { sessio: true });
afegirRuta('/perfil', vistaPerfil, { sessio: true });
afegirRuta('/admin', vistaAdmin, { admin: true });
definirNoTrobada(vistaNoTrobada);

// Un 401 en qualsevol peticio (sessio caducada o compte desactivat): a #/login amb avis i, despres del login,
// es torna a la ruta on era la persona.
alSessioCaducada(async () => {
    if (usuariActual() === null) { return; } // ja s'ha gestionat (hi pot haver diverses peticions alhora)
    recordarRetorn(rutaCompleta());
    setUsuari(null);
    mostrarAlerta('warning', 'La teva sessió ha caducat. Torna a iniciar sessió per continuar.', 12000);
    navegar('/login');
    try { await carregarCsrf(); } catch { /* es tornara a demanar en iniciar sessio */ }
});

try {
    await iniciarSessio(); // token CSRF + persona de la sessio
} catch (e) {
    mostrarAlerta('danger', e.message, 0);
}
iniciarNavbar();
iniciarRouter();

// "Salta al contingut": amb un router per hash, l'ancora #contingut es llegiria com una ruta (404).
// Es captura el clic i es mou el focus directament al <main>.
document.querySelector('.skip-link').addEventListener('click', (ev) => {
    ev.preventDefault();
    const main = document.getElementById('contingut');
    main.focus();
    main.scrollIntoView();
});
