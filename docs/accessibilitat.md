# Accessibilitat, qualitat i rendiment (Fase 4)

Auditoria feta en local (`php -S localhost:8000 dev-router.php`) amb Lighthouse (Chrome headless) sobre les vistes reals de la SPA, incloses les que requereixen sessió (s'ha enviat la cookie de sessió de Laura i d'admin). Escriptori, tret que s'indiqui el contrari.

## Puntuacions Lighthouse

| Vista | Ruta | Accessibilitat | Bones pràctiques | Rendiment | LCP |
|---|---|---|---|---|---|
| Inici (sense sessió) | `#/` | 100 | 100 | 100 | 0.62 s |
| Inicia la sessió | `#/login` | 100 | 100 | 100 | 0.46 s |
| Registre | `#/registre` | 100 | 100 | 100 | 0.51 s |
| Catàleg (escriptori) | `#/cataleg` | 100 | 100 | 100 | 0.45 s |
| Catàleg (mòbil, 4x CPU + 4G lenta) | `#/cataleg` | 100 | 100 | 91 | 1.57 s |
| Detall de recurs | `#/recurs/17` | 100 | 100 | 100 | 0.47 s |
| Els meus recursos | `#/meus-recursos` | 100 | 100 | 100 | 0.45 s |
| Els meus préstecs | `#/prestecs` | 100 | 100 | 100 | 0.49 s |
| El meu perfil | `#/perfil` | 100 | 100 | 100 | 0.64 s |
| Administració (admin) | `#/admin` | 100 | 100 | 100 | 0.46 s |

Totes les auditories d'accessibilitat i bones pràctiques han passat.

Notes:
- La versió de mòbil és l'emulació per defecte de Lighthouse (CPU 4x més lenta i xarxa 4G lenta). El LCP continua per sota dels 2 s de RNF05; la nota de rendiment baixa a 91 només amb aquest estrangulament.
- La primera passada va detectar un error real que s'ha corregit: l'enllaç actiu del menú sortia en negre sobre verd (contrast 2,3:1) perquè Bootstrap defineix el color de `.nav-link.active` amb una variable pròpia. Ara totes les puntuacions d'accessibilitat són 100.

## Contrast de colors (calculat amb els colors reals de `app.css`)

Fórmula de WCAG 2.1 (luminància relativa). Mínim 4,5:1 per a text normal i 3:1 per a components i indicadors de foco (1.4.11).

| Parella | Contrast | Mínim | Resultat |
|---|---|---|---|
| text principal | 13.90:1 | 4.5:1 | Compleix |
| text principal / blanc | 14.84:1 | 4.5:1 | Compleix |
| gris (text-eco-gris) / fons | 6.82:1 | 4.5:1 | Compleix |
| gris / blanc | 7.28:1 | 4.5:1 | Compleix |
| gris / footer | 6.40:1 | 4.5:1 | Compleix |
| enllaÃ§ verd / fons | 5.76:1 | 4.5:1 | Compleix |
| enllaÃ§ verd / blanc | 6.15:1 | 4.5:1 | Compleix |
| enllaÃ§ hover | 8.53:1 | 4.5:1 | Compleix |
| boto primari | 6.15:1 | 4.5:1 | Compleix |
| boto primari hover | 9.11:1 | 4.5:1 | Compleix |
| navbar | 9.11:1 | 4.5:1 | Compleix |
| badge disponible | 9.11:1 | 4.5:1 | Compleix |
| badge prestat | 8.23:1 | 4.5:1 | Compleix |
| badge no disponible | 8.33:1 | 4.5:1 | Compleix |
| badge baixa | 10.31:1 | 4.5:1 | Compleix |
| badge prestec actiu | 8.49:1 | 4.5:1 | Compleix |
| badge retardat | 6.47:1 | 4.5:1 | Compleix |
| error de formulari #b02a37 / blanc | 6.50:1 | 4.5:1 | Compleix |
| error de formulari #b02a37 / fons | 6.08:1 | 4.5:1 | Compleix |
| btn outline danger #b02a37 / blanc | 6.50:1 | 4.5:1 | Compleix |
| vora dels camps #767676 / blanc (1.4.11) | 4.54:1 | 3:1 | Compleix |
| text danger-emphasis | 13.65:1 | 4.5:1 | Compleix |
| focus nou #1d4ed8 / blanc | 6.70:1 | 3:1 | Compleix |
| focus nou / fons | 6.28:1 | 3:1 | Compleix |
| focus blanc / navbar | 9.11:1 | 3:1 | Compleix |
| fila retardada text / #fef2f2 | 13.57:1 | 4.5:1 | Compleix |

Canvis fets per aquesta auditoria: el vermell d'error de Bootstrap (`#dc3545`, 4,24:1 sobre el fons de la pàgina) passa a `#b02a37`; l'anell de foco passa de `#f59e0b` (2,15:1 sobre blanc) a `#1d4ed8`; els camps de formulari tenen una vora `#767676` perquè es vegin (3:1).

## Revisió manual

- Un sol `h1` per vista i jerarquia sense salts (revisat amb script a totes les rutes); `document.title` = «h1 · EcoTrade»; el focus va a l'`h1` en canviar de ruta.
- Estructura: `header`, `nav` amb `aria-label`, `main` i `footer`. Enllaç «Salta al contingut» funcional (amb router per hash calia interceptar el clic perquè `#contingut` no es llegís com una ruta 404).
- Camps: `label for` a tots, `aria-invalid` i `aria-describedby` apuntant al missatge d'error; el focus va al primer camp erroni.
- Modals (Bootstrap Modal): focus atrapat, Esc tanca, el focus torna a l'element d'origen, `aria-labelledby`. Les accions destructives porten el focus al botó segur.
- Alertes amb `role="alert"` dins d'una regió `aria-live`; l'estat mai depèn només del color (badge amb text).
- Teclat: pestanyes amb fletxes/Inici/Fi, tot enllaç i botó assolible, focus visible a tot arreu.
- Avís de canvis sense desar (modal accessible i `beforeunload`).

## Rendiment (RNF05, < 2 s)

- Scripts amb `defer` (Bootstrap) i mòdul ES (diferit per naturalesa); `preconnect` al CDN.
- Una càrrega inicial fa 2 peticions (`auth/csrf` i `auth/me`), seqüencials a propòsit: si anessin en paral·lel sense cookie es crearien dues sessions i el token no coincidiria.
- Índexs a `prestecs`: `(id_recurs, estat)` i `(id_sollicitant, estat)` per a `teActiu`, `trobarActiuDelRecurs` i `comptarActius` (comprovat amb `EXPLAIN`: tipus `ref`).
