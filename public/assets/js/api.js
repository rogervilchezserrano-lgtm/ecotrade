// Client de l'API. La presentacio nomes parla amb api/ (mateix domini, ruta relativa).
// InfinityFree nomes admet GET i POST: PUT i DELETE s'envien com a POST + X-HTTP-Method-Override.

let tokenCsrf = null;

export function setCsrfToken(token) {
    tokenCsrf = token;
}

export class ApiError extends Error {
    constructor(status, missatge, errors = {}) {
        super(missatge);
        this.status = status;
        this.errors = errors;
        this.sessioCaducada = false;
    }

    /** Error de xarxa o del servidor: te sentit oferir "Torna-ho a provar". */
    get reintentable() {
        return this.status === 0 || this.status >= 500;
    }
}

// Un 401 en qualsevol peticio (menys les d'autenticacio) vol dir sessio caducada o compte desactivat.
let alCaducar = null;
const SENSE_GESTIO_401 = ['auth/login', 'auth/register', 'auth/me', 'auth/csrf', 'auth/logout'];

export function alSessioCaducada(funcio) {
    alCaducar = funcio;
}

const CLAU_RECARREGA = 'ecotrade:recarrega-desafiament';

/** Marca que ja s'ha recarregat per un desafiament anti-bots. Retorna false si ja s'havia fet (o no es pot recordar). */
function marcarRecarrega() {
    try {
        if (sessionStorage.getItem(CLAU_RECARREGA) === '1') { return false; }
        sessionStorage.setItem(CLAU_RECARREGA, '1');
        return true;
    } catch {
        return false; // sense sessionStorage no es pot garantir que no hi hagi bucle
    }
}

function netejarRecarrega() {
    try { sessionStorage.removeItem(CLAU_RECARREGA); } catch { /* res a netejar */ }
}

export async function api(metode, cami, cos = null) {
    metode = metode.toUpperCase();
    const capcaleres = { Accept: 'application/json' };
    const opcions = { credentials: 'same-origin', headers: capcaleres };

    if (metode === 'GET') {
        opcions.method = 'GET';
    } else {
        opcions.method = 'POST';
        if (metode !== 'POST') {
            capcaleres['X-HTTP-Method-Override'] = metode;
        }
        if (tokenCsrf) {
            capcaleres['X-CSRF-Token'] = tokenCsrf;
        }
        if (cos !== null) {
            capcaleres['Content-Type'] = 'application/json';
            opcions.body = JSON.stringify(cos);
        }
    }

    let resposta;
    try {
        resposta = await fetch(`api/${cami}`, opcions);
    } catch {
        throw new ApiError(0, 'No hem pogut connectar amb el servidor. Comprova la connexió.');
    }

    let dades = null;
    try {
        dades = await resposta.json();
        netejarRecarrega();
    } catch {
        if (resposta.ok && (resposta.headers.get('content-type') || '').includes('text/html')) {
            // Una resposta 200 en HTML en lloc de JSON: el desafiament anti-bots del hosting (la seva cookie ha caducat).
            // Es recarrega la pagina una sola vegada perque el navegador el resolgui; si persisteix, error amable.
            if (marcarRecarrega()) {
                window.location.reload();
                return new Promise(() => {}); // la pagina s'esta recarregant: no continuïs
            }
            throw new ApiError(0, 'No hem pogut carregar les dades perquè el servidor ha demanat una comprovació de seguretat. Torna-ho a provar.');
        }
        throw new ApiError(resposta.status || 500, resposta.status === 503
            ? 'El servei no està disponible ara mateix. Torna-ho a provar d\'aquí a una estona.'
            : 'El servidor ha enviat una resposta no vàlida.');
    }

    if (!resposta.ok || !dades.ok) {
        const error = new ApiError(resposta.status, dades.error || 'S\'ha produït un error.', dades.errors || {});
        if (resposta.status === 401 && alCaducar && !SENSE_GESTIO_401.includes(cami)) {
            error.sessioCaducada = true;
            alCaducar();
        }
        throw error;
    }
    return dades.data;
}

export const get = (cami) => api('GET', cami);
export const post = (cami, cos) => api('POST', cami, cos);
export const put = (cami, cos) => api('PUT', cami, cos);
export const del = (cami, cos = null) => api('DELETE', cami, cos);
