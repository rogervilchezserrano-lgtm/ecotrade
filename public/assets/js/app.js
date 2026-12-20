import { afegirRuta, definirNoTrobada, iniciarRouter } from './router.js';
import { vistaBenvinguda } from './views/benvinguda.js';
import { vistaNoTrobada } from './views/no-trobada.js';

afegirRuta('/', vistaBenvinguda);
definirNoTrobada(vistaNoTrobada);

iniciarRouter();
