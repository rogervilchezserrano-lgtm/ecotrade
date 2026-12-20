// Estat de sessio al client. No conte regles de negoci: el servidor decideix tot.
import { get, post, setCsrfToken } from './api.js';

let usuari = null;
const oients = [];

export const usuariActual = () => usuari;
export const esAdmin = () => usuari !== null && usuari.rol === 'admin';

export function setUsuari(u) {
    usuari = u;
    oients.forEach((f) => f(u));
}

export function alCanviarUsuari(f) {
    oients.push(f);
}

async function carregarCsrf() {
    const dades = await get('auth/csrf');
    setCsrfToken(dades.token);
}

/** Obte el token CSRF i la persona de la sessio (si n'hi ha). */
export async function iniciarSessio() {
    await carregarCsrf();
    setUsuari(await get('auth/me'));
}

export async function login(email, contrasenya) {
    const dades = await post('auth/login', { email, contrasenya });
    setCsrfToken(dades.csrf);
    setUsuari(dades.usuari);
    return dades.usuari;
}

export async function registre(camps) {
    return post('auth/register', camps);
}

export async function logout() {
    await post('auth/logout');
    setUsuari(null);
    await carregarCsrf(); // la sessio s'ha destruit: cal un token nou
}
