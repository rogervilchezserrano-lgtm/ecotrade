import { iniciarSessio } from './auth.js';
import { iniciarNavbar } from './navbar.js';
import { afegirRuta, definirNoTrobada, iniciarRouter } from './router.js';
import { mostrarAlerta } from './ui.js';
import { vistaBenvinguda } from './views/benvinguda.js';
import { vistaLogin } from './views/login.js';
import { vistaNoTrobada } from './views/no-trobada.js';
import { vistaPerfil } from './views/perfil.js';
import { vistaRegistre } from './views/registre.js';

afegirRuta('/', vistaBenvinguda);
afegirRuta('/login', vistaLogin, { anonim: true });
afegirRuta('/registre', vistaRegistre, { anonim: true });
afegirRuta('/perfil', vistaPerfil, { sessio: true });
definirNoTrobada(vistaNoTrobada);

try {
    await iniciarSessio(); // token CSRF + persona de la sessio
} catch (e) {
    mostrarAlerta('danger', e.message, 0);
}
iniciarNavbar();
iniciarRouter();
