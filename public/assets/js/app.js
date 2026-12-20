import { iniciarSessio } from './auth.js';
import { iniciarNavbar } from './navbar.js';
import { afegirRuta, definirNoTrobada, iniciarRouter } from './router.js';
import { mostrarAlerta } from './ui.js';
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
definirNoTrobada(vistaNoTrobada);

try {
    await iniciarSessio(); // token CSRF + persona de la sessio
} catch (e) {
    mostrarAlerta('danger', e.message, 0);
}
iniciarNavbar();
iniciarRouter();
