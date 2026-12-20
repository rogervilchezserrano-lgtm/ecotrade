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
    }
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
    } catch {
        throw new ApiError(resposta.status, 'El servidor ha enviat una resposta no vàlida.');
    }

    if (!resposta.ok || !dades.ok) {
        throw new ApiError(resposta.status, dades.error || 'S\'ha produït un error.', dades.errors || {});
    }
    return dades.data;
}

export const get = (cami) => api('GET', cami);
export const post = (cami, cos) => api('POST', cami, cos);
export const put = (cami, cos) => api('PUT', cami, cos);
export const del = (cami) => api('DELETE', cami);
