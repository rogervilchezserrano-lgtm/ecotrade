# Revisió final abans del lliurament: matriu de traçabilitat

Data: 26/12/2026. Llegenda: ✅ compleix, ⚠️ compleix amb una nota o amb una part pendent de verificar, ❌ no compleix.
Les referències són `fitxer:línia` del codi d'aquesta versió (v1.0.1). «Com s'ha comprovat» indica la prova: **PHPUnit** (380 tests), **E2E** (14 proves de Playwright a `tests/e2e`), **Revisió** (el recorregut complet de `tools/revisio_funcional.py` a 375, 768 i 1280 px: 129 passos correctes a local i 129 a producció), **Prod** (prova al servidor real) o **Lectura** (revisió del codi).

## Resultat de la revisió

- Correccions fetes durant la revisió (cada una amb el seu commit `fix:` o `docs:`):
  1. **Login després d'una sessió destruïda.** Si una persona és desactivada mentre navega, el catàleg llança dues peticions alhora; cada 401 destrueix la sessió i envia `Set-Cookie`, i la resposta tardana podia esborrar la cookie nova. El primer intent d'inici de sessió fallava amb «La sessió ha caducat o la petició no és vàlida». Ara `login()` renova el token CSRF abans d'enviar les credencials (`public/assets/js/auth.js:31`). Detectat pel recorregut de revisió; es comprova amb el pas «Compte desactivat: la sessió queda tancada (401) i el login dona 403».
  2. **Model de dades al README.** Faltava una secció que justifiqués les PK, FK i la política d'eliminació (requisit de l'enunciat). Afegida amb diagrama ER (`README.md`, «Model de dades»).
  3. **Excepció a «només els DAO tenen SQL».** `Database::ping()` fa un `SELECT 1` per a `api/health`; ara el README ho diu (`src/Core/Database.php:68`).
  4. **Resposta HTML en lloc de JSON.** Quan la cookie `__test` del desafiament anti-bots d'InfinityFree caduca, l'API respon 200 amb HTML i l'aplicació quedava trencada. Ara `api.js` recarrega la pàgina una sola vegada perquè el navegador resolgui el desafiament i, si persisteix, mostra «Torna-ho a provar» sense bucle (`public/assets/js/api.js`). Dues proves E2E noves.
  5. Comentari desfasat de `database/schema.sql` (parlava de `CURDATE()`; «avui» és un paràmetre injectat) i codificació trencada a `docs/accessibilitat.md`.
  6. El Gantt inclou la revisió final i la versió v1.0.1.
- Pendent, no de codi: l'autoavaluació (la fa la persona autora).

## 1. Enunciat: requisits obligatoris

| Requisit | Estat | On | Com s'ha comprovat |
|---|---|---|---|
| Estructura de 3 capes | ✅ | Presentació `public/assets/js`; Negoci `src/Controllers` + `src/Services`; Persistència `src/DAO`. Cablejat a `src/routes.php`. Cap SQL fora dels DAO (excepte `SELECT 1` de `Database::ping()`, `src/Core/Database.php:68`) | Lectura; PHPStan nivell 9; tests de Services amb DAO falsos (`tests/Support/Mem*DAO`) |
| Interfície coherent, responsiva, accessible i fàcil d'usar | ✅ | `public/index.html`, `public/assets/css/app.css`; informe a `docs/accessibilitat.md` (Lighthouse 100/100 a 10 vistes) | Revisió a 375, 768 i 1280 px sense scroll horitzontal; E2E a 375 px; captures a `docs/captures/` |
| BBDD amb 3 o més taules relacionades, PK/FK justificades | ✅ | `database/schema.sql` (4 taules del domini més `intents_login`); justificació a README «Model de dades» | Lectura; tests d'integració dels DAO sobre `ecotrade_test` (FK `RESTRICT` i `CHECK` verificats) |
| Validació de persona usuària | ✅ | Registre i login: `src/Services/AuthService.php:37` i `:83`; `password_hash` `:66`, `password_verify` `:107` | PHPUnit (`AuthServiceTest`); E2E login correcte i incorrecte; Revisió (registre, login, logout, teclat) |
| Llistat de registres | ✅ | Catàleg `public/assets/js/views/cataleg.js` (paginat, 12 per pàgina), `meus-recursos.js`, `prestecs.js`, admin | Revisió: filtre per categoria i estat, cerca, paginació, estat buit |
| Formularis per crear i modificar | ✅ | `views/recurs-form.js` (crear i editar), `views/perfil.js`, `views/admin.js` (categories) | E2E escenari 2; Revisió |
| Opció d'eliminar | ✅ | `DELETE api/recursos/{id}` (`src/Services/RecursService.php:204`): físic o baixa lògica; categories; baixa de persona | PHPUnit (`RecursServiceTest`); E2E (modal, esborrat físic, baixa lògica, rebuig amb préstec actiu); Revisió |
| Consultes que relacionen diverses taules | ✅ | JOIN de préstecs amb recurs, categoria i les dues persones: `src/DAO/MySQLPrestecDAO.php:18`; catàleg amb categoria i propietari/ària: `src/DAO/MySQLRecursDAO.php` | Tests d'integració; vista «Els meus préstecs» |
| Missatges d'operacions fetes i d'errors | ✅ | `public/assets/js/ui.js:23` (`role="alert"`), regió `aria-live` a `public/index.html:45`, errors per camp a `forms.js:140` | E2E (`alert-success`, `alert-danger`); Revisió: alerta verda o vermella a cada acció |

## 2. Enunciat: lògica de negoci

| Requisit | Estat | On | Com s'ha comprovat |
|---|---|---|---|
| Regles coherents, justificades i a la capa adequada | ✅ | Les 9 regles viuen als Services: propi, no disponible, dates i 30 dies (`PrestecService.php:26-27`), transacció i `FOR UPDATE` (`:109`), retornar (`:145`, `:149`), estat `prestat` bloquejat, eliminar (`RecursService.php:204`), email únic i compte inactiu (`AuthService`), màxim 3 actius (`:125`). Justificació al README «Decisions de disseny» | PHPUnit: `PrestecServiceTest`, `RecursServiceTest`, `AuthServiceTest`, `UsuariServiceTest`; concurrència real amb 2 processos (Fase 3); Revisió: límit de 3, doble devolució i eliminació amb préstec actiu |

## 3. Enunciat: seguretat

| Requisit | Estat | On | Com s'ha comprovat |
|---|---|---|---|
| Autenticació i autorització | ✅ | Sessió PHP amb cookie `HttpOnly`/`SameSite=Lax`/`Secure` (`src/Core/Session.php`); `requerirSessio` `:167`, `requerirAdmin` `:177`, `assertOwnerOrAdmin` `:187` (`AuthService.php`) | PHPUnit; Revisió: persona no admin a `#/admin`; `docs/seguretat.md` |
| Validació a presentació, negoci i persistència | ✅ | Client: atributs HTML5 i `validarFormulari` (`forms.js:114`). Negoci: `src/Core/Validator.php` i `Sanitizer.php`. Persistència: `NOT NULL`, `UNIQUE`, `ENUM`, `CHECK`, FK | `ValidatorTest`, `SanitizerTest`; Revisió (formulari buit, contrasenyes diferents, títol curt) |
| Gestió d'errors de connexió i de consulta | ✅ | `src/Core/ErrorHandler.php` (log amb `error_log`, 503 amable si cau la BBDD, `display_errors = 0`) | `ControllersTest`/`CoreTest`; Fase 4: 503 simulat a l'aplicació |
| No mostrar informació sensible ni tècnica | ✅ | Mai `password_hash` (`Usuari::aArray`); correu només per a la mateixa persona i admin; errors genèrics | PHPUnit; `docs/seguretat.md` (proves a local i producció) |
| SQL parametritzat | ✅ | PDO amb `ERRMODE_EXCEPTION` i `EMULATE_PREPARES = false` (`src/Core/Database.php:44-46`); sentències preparades a tots els DAO | Lectura de tots els DAO; intents d'injecció a `docs/seguretat.md` |
| Prevenció d'XSS | ✅ | Tot el text extern amb `textContent` o `el()` (`public/assets/js/dom.js:7`); `escapeHtml` (`ui.js:10`); CSP a `public/.htaccess:9` | Revisió: cap `innerHTML` amb dades externes (l'únic és el spinner estàtic); prova d'atac XSS a `docs/seguretat.md` |
| CSRF i cabeceres | ✅ | `src/Core/Csrf.php:50` (`hash_equals`); `X-Frame-Options`, `nosniff`, HSTS i CSP a `public/.htaccess` | PHPUnit (`CoreTest`); proves d'atac |

## 4. Enunciat: tecnologies

| Requisit | Estat | On | Com s'ha comprovat |
|---|---|---|---|
| HTML, CSS, Bootstrap, JavaScript | ✅ | HTML semàntic, Bootstrap 5.3.9 amb SRI, JavaScript vanilla amb mòduls ES, sense frameworks ni bundlers | Lectura |
| PHP amb POO | ✅ | Classes, interfícies i `declare(strict_types=1)` a tot `src/`; sense framework | PHPStan nivell 9 |
| MySQL | ✅ | `database/schema.sql`, PDO | Tests d'integració |

## 5. Enunciat: aplicació base (els 11 punts) i què hi hem afegit

| Punt de l'aplicació base | Estat | Implementació | Comprovació |
|---|---|---|---|
| Autenticació amb usuari i contrasenya | ✅ | `AuthService` (bcrypt, regeneració d'id, límit d'intents persistent a `IntentService`) | PHPUnit; Revisió |
| Autorització per codi | ✅ | Rol i propietat al Service | PHPUnit; Revisió |
| Validació a presentació i client | ✅ | `forms.js`, atributs HTML5 | Revisió |
| Protecció contra SQLi i XSS | ✅ | Vegeu bloc 3 | `docs/seguretat.md` |
| Saneament a la capa de negoci | ✅ | `Sanitizer` cridat des dels Services | `SanitizerTest` |
| Desplegament en hosting compartit | ✅ | https://ecotrade.ifree.page (InfinityFree, PHP 8.4) | Prod: `api/health` ok i portada carregada des d'un navegador real |
| MPA, aquí SPA | ✅ | Un sol `public/index.html` i router per hash (`public/assets/js/router.js`) | Revisió (rutes, 404, rutes protegides) |
| SSR, aquí CSR | ✅ | HTML generat al navegador a partir del JSON de l'API | Revisió (`public/assets/js/`: vistes i components pinten el DOM amb dades de l'API) |
| DAO | ✅ | `src/DAO/*DAOInterface.php` i `MySQL*DAO.php` | PHPUnit amb DAO en memòria i d'integració amb MySQL |
| Usabilitat (navegació, prevenció d'errors, feedback) | ✅ | Navbar, modals de confirmació, dates amb `min`, alertes, spinner, estats buits, avís de canvis sense desar | Revisió |
| Control de versions | ✅ | Git, una branca i un PR per fase, Conventional Commits, `main` protegida | Historial de GitHub |

## 6. Criteris d'avaluació de la Fase II: què va més enllà de l'aplicació base

| Criteri | Estat | Més enllà de la base |
|---|---|---|
| Autenticació i autorització | ✅ | Límit d'intents persistent (per email, per IP i per persona a la contrasenya), hash fals per igualar temps, sessió destruïda al moment si el compte es desactiva, cookie `Secure`, rols amb comprovació de propietat al Service |
| Seguretat de les dades | ✅ | CSRF amb `hash_equals`, CSP i HSTS, errors genèrics, auditoria OWASP amb proves d'atac a local i producció (`docs/seguretat.md`, `tools/proves_seguretat.py`) |
| Model de navegació | ✅ | SPA amb router per hash propi, rutes protegides, retorn a la ruta original després del login, focus a l'`h1` en canviar de ruta, 404 |
| Model de renderitzat | ✅ | CSR pur: l'HTML surt del JSON; text extern sempre amb `textContent` |
| Accés a persistència | ✅ | Patró DAO amb interfícies, PDO preparat, transaccions amb `SELECT ... FOR UPDATE` d'una sola taula i ordre de bloqueig fix |
| Accés a negoci (API REST) | ✅ | Contracte únic `{ok, data}` / `{ok, error, errors}`, codis 200-503 correctes, `X-HTTP-Method-Override` per les limitacions del hosting |
| Desplegament | ✅ | Desplegament automàtic per FTP després d'un CI en verd, paquet amb llista blanca, `config.php` generat des dels secrets, verificació de mides després de pujar |
| Control de versions | ✅ | `main` protegida (PR i dos checks obligatoris, també per a administració), una branca per funcionalitat |
| Usabilitat | ✅ | WCAG AA (Lighthouse 100), mobile-first, modals de confirmació, avís de canvis sense desar, errors al costat del camp |
| Impressió general | ✅ | Paleta pròpia, documentació completa (README, seguretat, accessibilitat), 380 tests, PHPStan nivell 9 |

## 7. Ampliacions de l'enunciat

| Ampliació | Estat | On | Com s'ha comprovat |
|---|---|---|---|
| PHPStan | ✅ | `phpstan.neon` (nivell 9, sense baseline, sobre `src`, `public/api` i `tests`) | `composer stan`: sense errors; job `PHP` del CI |
| PHPUnit | ✅ | `tests/Unit` i `tests/Integration`: 380 tests, 1.023 asserts; cobertura de línies 87,4 % (pcov, Fase 5) | `composer test`; 14 E2E amb Playwright |
| CI/CD amb GitHub Actions | ✅ | `.github/workflows/ci.yml` (lint, PHPStan, PHPUnit amb cobertura, E2E) i `deploy.yml` (FTP després del CI en verd) | Execucions de GitHub Actions; `composer check` en verd a local abans de fusionar |

## 8. Fase I: requisits funcionals, no funcionals, escenaris i model de dades

| Requisit | Estat | On | Com s'ha comprovat |
|---|---|---|---|
| RF01 Autenticació (registre amb confirmació, login, logout) | ✅ | `views/registre.js`, `views/login.js`, `AuthService` | E2E; Revisió: registre, correu repetit, login incorrecte i correcte, logout |
| RF02 Llistat i filtres (sense baixes; categoria, estat, text; targeta amb badge amb text) | ✅ | `views/cataleg.js`, `components/targeta-recurs.js`, `estat.js` | Revisió: filtres, cerca, paginació, estat buit |
| RF03 Crear recurs | ✅ | `views/recurs-form.js`, `RecursService::crear` (`:148`) | E2E escenari 2; Revisió |
| RF04 Modificar recurs (propietari/ària o admin) | ✅ | `RecursService.php:162` | E2E; PHPUnit; Revisió |
| RF05 Eliminar recurs amb modal | ✅ | `RecursService.php:204`, `components/modal-confirmacio.js` | E2E; Revisió: físic, baixa lògica i rebuig amb préstec actiu |
| RF06 Préstecs (demanar, 2 pestanyes, JOIN, retornar, admin ho veu tot) | ✅ | `PrestecService`, `views/prestecs.js`, `modal-prestec.js` | E2E escenari 1; Revisió: demanar, retornar des de les dues bandes, límit de 3, admin veu «Tots els préstecs» i un retardat |
| RF07 Feedback (alertes verdes i vermelles amb `role="alert"`/`aria-live`) | ✅ | `ui.js`, `index.html:45` | E2E i Revisió |
| RNF05 Temps de càrrega inferior a 2 s | ✅ | `docs/accessibilitat.md`: LCP entre 0,45 s i 0,64 s a escriptori i 1,57 s a mòbil estrangulat | Lighthouse (Fase 4); a producció la portada carrega i `api/health` respon |
| RNF01 Arquitectura: 3 capes estrictes amb POO | ✅ | Bloc 1 (3 capes) i bloc 4; classes, interfícies i `declare(strict_types=1)` a `src/` | PHPStan nivell 9; lectura; tests de Services amb DAO falsos |
| RNF02 Usabilitat i disseny responsiu (escriptori, tauleta, mòbil; mobile-first) | ✅ | `public/assets/css/app.css`, navbar plegable per sota de 992 px, graella de 1, 2 o 3-4 columnes, taules de préstecs que passen a targetes | Revisió a 375, 768 i 1280 px (sense scroll horitzontal); E2E a 375 px; captures |
| RNF03 Accessibilitat i ètica (contrast, `<label>` associades, navegació per teclat, llenguatge inclusiu) | ✅ | `docs/accessibilitat.md`: contrasts calculats, `label for` a tots els camps, «Salta al contingut», focus visible, pestanyes amb fletxes. Llenguatge inclusiu: «persona usuària», «propietari/ària», «Persones usuàries», «sol·licitant» | Lighthouse 100/100; Revisió: login complet només amb teclat, Maj+Tab fins a «Salta al contingut», focus a l'`h1` en canviar de ruta |
| RNF04 Seguretat (contrasenyes xifrades, entrades saneades contra XSS, sentències preparades contra SQLi) | ✅ | `password_hash`/`password_verify` (`AuthService.php:66`, `:107`); `Sanitizer` i `textContent`/`el()` (`dom.js:7`); PDO preparat (`Database.php:44-46`) | PHPUnit; `docs/seguretat.md` (SQLi i XSS a local i producció) |
| Escenari 1 de Laura Vila (demanar el trepant, alerta verda, retorn) | ✅ | Dades de prova i `tests/e2e/test_fluxos.py` | E2E; Revisió (mateix flux amb una persona de prova) |
| Escenari 2 de Laura Vila (publicar el trípode) | ✅ | Idem | E2E |
| Model de dades: 4 taules, PK, FK, restriccions i eliminació | ✅ | `database/schema.sql`; README «Model de dades» | Tests d'integració; lectura |

## 9. Correccions del professorat a la Fase I

| Correcció | Estat | On | Com s'ha comprovat |
|---|---|---|---|
| Polítiques d'eliminació coherents | ✅ | Totes les FK `RESTRICT`; persones amb `actiu`; recurs físic o baixa lògica (`RecursService.php:204`); README «Canvis respecte a la Fase I» | PHPUnit; Revisió: eliminació física, baixa lògica, rebuig amb préstec actiu, baixa de persona rebutjada amb préstecs i acceptada sense |
| Desplegament concretat a InfinityFree | ✅ | https://ecotrade.ifree.page; README «Desplegament a InfinityFree» | Prod (portada i `api/health`) |
| Nom EcoTrade a tot arreu | ✅ | Cap aparició d'altres noms al repositori | `git grep` (cap coincidència) |
| Pantalla mòbil | ✅ | Navbar plegable, targetes, taules que es converteixen en targetes | Revisió a 375 i 768 px; E2E 375 px |
| Pantalla de login | ✅ | `views/login.js` | E2E; Revisió |
| Missatge verd de l'escenari 1 | ✅ | `alertaExit('Préstec registrat! ...')` | E2E (`08-escenari1-prestat-alerta-verda.png`) |
| Confirmació abans d'eliminar | ✅ | `modal-confirmacio.js` | E2E; Revisió |
| Gantt fins al lliurament | ✅ | README «Planificació de la Fase II (Gantt)», amb la revisió final del 26/12 i el lliurament del 27/12 | Lectura |

## 10. Afirmacions del README

Cada afirmació del README s'ha contrastat amb el codi o amb una execució:

| Afirmació | Estat | Comprovació |
|---|---|---|
| Arquitectura en 3 capes, SPA i CSR, sense frameworks de PHP | ✅ | Lectura; el router, els DAO i l'autoloader són propis |
| Estructura de carpetes | ✅ | Comparada amb l'arbre real; `database/test-user.sql`, `tools/` i `docs/` hi són |
| Instal·lació local i comptes de prova | ✅ | Les 5 persones del seed i el compte desactivat funcionen (E2E i Revisió) |
| Desplegament, secrets i limitacions d'InfinityFree | ✅ | Fase 6; `tools/empaquetar.php` comparat amb el paquet (mateixos fitxers, cap fitxer ocult) |
| Contracte de l'API (taula de rutes) | ✅ | Les 26 rutes de la taula existeixen a `src/routes.php` (comparades una a una); es van provar amb `curl` a cada fase, amb `ControllersTest` i amb els E2E |
| Decisions de disseny (CSRF, override, límit d'intents, concurrència) | ✅ | Tests i proves de concurrència de la Fase 3 |
| «Només els DAO tenen SQL» | ⚠️ → ✅ | Excepció de `SELECT 1` documentada |
| 380 tests PHPUnit, 14 E2E, PHPStan nivell 9 | ✅ | `composer check` en verd en aquesta revisió |
| Lighthouse 100/100 | ✅ | `docs/accessibilitat.md` |
| «Revisat a 375, 768 i escriptori sense desplaçament horitzontal» | ✅ | El recorregut de revisió comprova `scrollWidth <= innerWidth` a les vistes principals de cada amplada |
| Verificació a producció amb captures | ✅ | `docs/captures/produccio/` |

## 11. Checklist de lliurament del professorat

| Punt | Estat | Detall |
|---|---|---|
| 1. Preguntes respondides | ✅ | Material preparat a part (fragments i línies del tag) |
| 2. URL de producció i de GitHub funcionen des de fora | ✅ | Producció: la portada carrega i `api/health` retorna `bbdd: ok` en un navegador sense sessió (`curl` queda bloquejat pel sistema anti-bots d'InfinityFree, ja documentat). GitHub: `https://github.com/rogervilchezserrano-lgtm/ecotrade` retorna 200 sense autenticar |
| 3. Professorat convidat | ✅ | `gh api repos/.../invitations`: dues invitacions pendents amb permís d'escriptura (usuaris `rvomer` i `AnaCC-UAB`, creades el 26/12/2026 a les 10:43 UTC). Cal que les acceptin; `gh` no pot associar cada compte amb el correu de l'invitat |
| 4. ZIP amb tot el codi | ✅ | `EcoTrade-entrega.zip` generat amb `git archive` des del tag v1.0.1, sense fitxers d'entorn |
| 5. Autoavaluació | ⚠️ | La fa la persona autora |

## Prova funcional a producció

Executada el 26/12/2026 contra https://ecotrade.ifree.page amb `tools/revisio_funcional.py --prod` i un navegador real (Microsoft Edge del sistema, via Playwright), a 375, 768 i 1280 px: **129 passos correctes de 129**. Les 150 captures són a [`docs/captures/revisio/`](captures/revisio/) (prefix = amplada, número d'ordre i nom del pas).

Cada amplada recorre: portada, ruta protegida, 404, teclat; registre (validació, contrasenyes diferents, correu repetit); login incorrecte, login amb teclat, logout; catàleg (filtres, cerca, estat buit, paginació), detall; crear, editar i eliminar un recurs (esborrat físic); segona persona que demana un recurs, error en eliminar-lo amb préstec actiu, devolució i baixa lògica; escenari 1, límit de 3 préstecs actius; sessió caducada; perfil (dades, contrasenya, baixa amb préstecs actius rebutjada); administració (accés denegat a una persona no admin, categories, desactivar amb préstecs rebutjat, tots els préstecs amb un de retardat); retorn dels préstecs, desactivar i reactivar, i baixa definitiva.

Una primera execució va donar 96 correctes de 129. La causa era del script, no de l'aplicació: per simular la sessió caducada esborrava també la cookie `__test` del sistema anti-bots d'InfinityFree i l'API passava a respondre HTML. Això va portar a fer l'aplicació robusta davant d'aquest cas (recarrega una vegada o mostra «Torna-ho a provar») i a esborrar només la cookie de sessió al script.

Després de cada execució es va netejar la BBDD amb un SQL i es va comprovar que quedava com el seed: `usuaris` 6, `categories` 6, `recursos` 17, `prestecs` 7, `intents_login` 0 i cap persona `revisio-...`.
