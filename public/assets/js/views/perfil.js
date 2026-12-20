import { usuariActual } from '../auth.js';

// Versio inicial del perfil (fase 1): dades de la persona. La baixa es fa a la fase 4.
export async function vistaPerfil(params, contenidor) {
    const u = usuariActual();

    const h1 = document.createElement('h1');
    h1.className = 'h2 mb-3';
    h1.textContent = 'El meu perfil';

    const llista = document.createElement('dl');
    llista.className = 'card-eco p-4 row mx-0';
    llista.style.maxWidth = '32rem';

    const dades = [
        ['Nom', u.nom],
        ['Cognoms', u.cognoms],
        ['Correu electrònic', u.email],
        ['Rol', u.rol === 'admin' ? 'Administració' : 'Persona usuària'],
    ];
    for (const [etiqueta, valor] of dades) {
        const dt = document.createElement('dt');
        dt.className = 'col-sm-5';
        dt.textContent = etiqueta;
        const dd = document.createElement('dd');
        dd.className = 'col-sm-7';
        dd.textContent = valor;
        llista.append(dt, dd);
    }

    contenidor.append(h1, llista);
}
