// Navbar dinamica segons la sessio i el rol. Tot el text es posa amb textContent.
import { alCanviarUsuari, esAdmin, logout, usuariActual } from './auth.js';
import { navegar, rutaActual } from './router.js';
import { alertaError, alertaExit } from './ui.js';

function item(text, ruta) {
    const li = document.createElement('li');
    li.className = 'nav-item';
    const a = document.createElement('a');
    a.className = 'nav-link';
    a.href = `#${ruta}`;
    a.dataset.ruta = ruta;
    a.textContent = text;
    li.append(a);
    return li;
}

export function pintarNavbar() {
    const esquerra = document.getElementById('menu-esquerra');
    const dreta = document.getElementById('menu-dreta');
    const u = usuariActual();

    esquerra.replaceChildren(...(u === null
        ? [item('Inici', '/')]
        : [
            item('Catàleg', '/cataleg'), item('Els meus recursos', '/meus-recursos'), item('Els meus préstecs', '/prestecs'),
            ...(esAdmin() ? [item('Administració', '/admin')] : []),
        ]));
    dreta.replaceChildren();

    if (u === null) {
        dreta.append(item('Inicia la sessió', '/login'), item('Registra\'t', '/registre'));
    } else {
        dreta.append(item('El meu perfil', '/perfil'));

        const li = document.createElement('li');
        li.className = 'nav-item ms-md-2';
        const boto = document.createElement('button');
        boto.type = 'button';
        boto.className = 'btn btn-outline-light btn-sm mt-1 mt-md-0';
        boto.textContent = `Surt (${u.nom})`;
        boto.addEventListener('click', async () => {
            boto.disabled = true;
            try {
                await logout();
                alertaExit('Has tancat la sessió.');
                navegar('/login');
            } catch (e) {
                alertaError(e.message);
                boto.disabled = false;
            }
        });
        li.append(boto);
        dreta.append(li);
    }

    // Marca l'enllac actiu (el router ho torna a fer a cada canvi de ruta)
    const cami = rutaActual();
    document.querySelectorAll('[data-ruta]').forEach((a) => {
        const actiu = a.dataset.ruta === cami;
        a.classList.toggle('active', actiu);
        if (actiu) { a.setAttribute('aria-current', 'page'); }
    });
}

export function iniciarNavbar() {
    pintarNavbar();
    alCanviarUsuari(pintarNavbar);
}
