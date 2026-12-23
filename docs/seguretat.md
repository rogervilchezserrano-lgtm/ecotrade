# Seguretat: auditoria i proves d'atac

Document de la Fase 7. Recull què s'ha revisat, què s'ha trobat i corregit, i les proves d'atac fetes (en local i en producció) amb el seu resultat.

## 1. Abast i metodologia

- **Revisió de codi** de totes les capes (`public/`, `src/`, `database/`, `.github/`), guiada per l'OWASP Top 10:2021 i per un model d'amenaces curt: fronteres de confiança (cos JSON, query string, hash de la URL, capçaleres, cookie de sessió), actius (comptes, contrasenyes, historial de préstecs) i STRIDE sobre cada frontera.
- **Proves d'atac automàtiques**: [`tools/proves_seguretat.py`](../tools/proves_seguretat.py) (Playwright). Fa les peticions des d'una pàgina real, perquè a InfinityFree el desafiament anti-bots només es resol en un navegador. El mateix script serveix per a local i per a producció (`prod` en segon argument).
- **Proves unitàries i d'integració** del límit d'intents (`tests/Unit/IntentServiceTest.php`, `tests/Integration/IntentDAOTest.php`) i la prova d'injecció SQL a la BBDD real (`tests/Integration/SqlInjectionTest.php`, de la Fase 5).
- Les comptes usades són les de demostració del README (Laura, Marc i Pau). L'script no bloqueja cap d'elles: les proves de força bruta es fan amb adreces inexistents.

## 2. Resultat de la revisió (OWASP Top 10:2021)

| Categoria | Controls al codi | Resultat |
|---|---|---|
| A01 Control d'accés trencat | `AuthService::requerirSessio/requerirAdmin/assertOwnerOrAdmin`; propietat comprovada al Service (`RecursService`, `PrestecService`); 401/403 en JSON; recursos de persones desactivades ocults | Sense IDOR: editar/eliminar recursos ajeus i tornar préstecs aliens donen 403; els endpoints d'admin donen 403 a una persona normal |
| A02 Fallades criptogràfiques | `password_hash(PASSWORD_DEFAULT)` (bcrypt), `random_bytes` per al token CSRF, HTTPS amb HSTS; l'API mai retorna `password_hash`; les claus del límit d'intents són SHA-256 | Correcte. **Millora feta**: HSTS (`fix:`) |
| A03 Injecció | PDO amb `EMULATE_PREPARES=false` i sentències preparades a tots els DAO; `LIKE` amb escapament; ENUM i enters validats; al client `textContent`/`el()` i cap `innerHTML` amb dades externes | Cap SQLi ni XSS possible (taula 4) |
| A04 Disseny insegur | Política d'eliminació coherent, transaccions amb `SELECT ... FOR UPDATE`, regles de negoci als Services amb tests, CSRF global | **Troballa**: el límit d'intents era per sessió (esquivable). Corregit amb límit persistent |
| A05 Mala configuració | Capçaleres a `.htaccess`, `src/` i `config/` amb `Require all denied`, `display_errors=0`, errors genèrics, `config.php` fora de Git | **Millores fetes**: CSP a les respostes JSON, `Permissions-Policy` i HSTS |
| A06 Components vulnerables | Cap dependència de Composer en producció; Bootstrap fixat amb SRI; `composer audit` | `composer audit`: cap avís; les actions de GitHub estan a versions de Node 24 |
| A07 Identificació i autenticació | Hash amb `password_verify` en temps constant (hash fals si l'email no existeix), `session_regenerate_id(true)`, cookie `HttpOnly`+`SameSite=Lax`+`Secure`, missatge genèric, límit d'intents | **Troballes**: límit per sessió i sense límit a la contrasenya del perfil. Corregit (secció 3) |
| A08 Integritat de programari i dades | CI obligatòria abans de fusionar, rama `main` protegida, desplegament només després del CI en verd, SRI | Correcte |
| A09 Registre i monitoratge | `ErrorHandler` registra el detall al log del servidor i no el mostra al client | Parcial: no hi ha registre d'auditoria d'accions (risc residual, secció 6) |
| A10 SSRF | L'aplicació no fa cap petició sortint a URL donades per les persones usuàries | No aplica |

## 3. Troballes i correccions

Cada correcció és un commit independent a la branca `feature/revisio-final`.

| # | Troballa | Risc | Correcció |
|---|---|---|---|
| 1 | El límit de 5 intents de login es guardava a la sessió: esborrant la cookie es tornava a començar | Força bruta il·limitada contra qualsevol compte | Taula `intents_login` (DAO i `IntentService`): finestra de 5 minuts, màxim 5 fallades per email i 20 per IP. Les claus es desen com a SHA-256 i es purguen els registres de més d'una hora |
| 2 | Canviar la contrasenya i donar-se de baixa demanen la contrasenya actual sense cap límit | Una sessió robada podia provar contrasenyes sense límit | Mateix servei, comptador compartit entre canvi i baixa per persona (5 fallades en 5 minuts) |
| 3 | Les respostes JSON de l'API no portaven `Content-Security-Policy` en entorn local | Defensa en profunditat | `default-src 'none'; frame-ancestors 'none'` a `Response::send()` |
| 4 | Faltaven `Strict-Transport-Security` i `Permissions-Policy` | Degradació a HTTP i APIs del navegador innecessàries | Afegides a `public/.htaccess` (HSTS 180 dies, sense `includeSubDomains` perquè `ifree.page` és un domini compartit) |

Disseny del límit d'intents:

- Es comprova **abans** de validar res i s'aplica també a emails inexistents, de manera que la resposta no revela si un compte existeix (el missatge és el mateix 429).
- Un login correcte esborra els intents de l'**email**, però no els de la **IP**: qui tingui un compte propi no pot reiniciar el comptador de la seva IP.
- El límit per IP és més alt (20) perquè una xarxa compartida (aula, residència) no quedi bloquejada per unes poques errades.
- Les taules de proves es buiden soles: els tests d'integració fan rollback de cada test i els E2E reinstal·len la BBDD abans de cada test, de manera que el límit no bloqueja la pròpia suite.

## 4. Proves d'atac en local

Entorn: `php -S` amb la BBDD de proves (`ecotrade_test`) i el seed. Resultat de `python tools/proves_seguretat.py http://127.0.0.1:8123`:

| Prova | Esperat | Obtingut | Resultat |
|---|---|---|---|
| SQLi login: email classic | 401 Credencials incorrectes, sense sessio | 401 Credencials incorrectes. | OK |
| SQLi login: email amb UNION | 401 Credencials incorrectes, sense sessio | 401 Credencials incorrectes. | OK |
| SQLi login: contrasenya | 401 Credencials incorrectes, sense sessio | 401 Credencials incorrectes. | OK |
| SQLi login: no s'obre sessio | me = null | None | OK |
| Login de demo (Laura) | 200 | 200 | OK |
| Fixacio de sessio: l'identificador canvia en iniciar sessio | ID diferent | diferent | OK |
| Cookie de sessio: HttpOnly i SameSite=Lax | httpOnly, Lax | httpOnly=True, sameSite=Lax | OK |
| document.cookie no veu la cookie de sessio | no apareix | no apareix | OK |
| SQLi a la cerca: ' OR 1=1 -- | 200, 0 resultats, cap dada filtrada | 200, total=0 | OK |
| SQLi a la cerca: UNION SELECT usuaris | 200, 0 resultats, cap dada filtrada | 200, total=0 | OK |
| SQLi a la cerca: sentencia apilada | 200, 0 resultats, cap dada filtrada | 200, total=0 | OK |
| Les taules continuen intactes despres de la sentencia apilada | total=16 | total=16 | OK |
| LIKE: el comodi % es tracta com a text literal | 0 resultats | total=0 | OK |
| SQLi al filtre categoria (1 OR 1=1) | 422 | 422 | OK |
| SQLi al filtre estat | 422 | 422 | OK |
| SQLi a l'id de la ruta (1 OR 1=1) | 404 | 404 | OK |
| SQLi a l'id de la ruta (1') | 404 | 404 | OK |
| XSS emmagatzemat: crear recurs amb <script> i <img onerror> | 201 | 201 | OK |
| XSS emmagatzemat: el servidor treu les etiquetes (Sanitizer) | sense '<' al titol ni a la descripcio | titol='window.__xss=1Prova XSS' | OK |
| XSS emmagatzemat: el detall mostra el titol com a text (sense <script>) | h1 = 'window.__xss=1Prova XSS' | h1='window.__xss=1Prova XSS' | OK |
| XSS emmagatzemat: no s'executa al cataleg ni al detall | recurs visible, window.__xss no existeix, cap dialog | visible=True, __xss=None, dialogs=0 | OK |
| XSS: atributs injectats al titol no creen cap atribut al DOM | 0 elements amb onmouseover | 0 | OK |
| Presentacio: HTML sense sanejar a la BBDD es pinta com a text (textContent) | 0 nodes injectats, el text literal es veu, __xss no definit | 0 nodes, literal visible=True, __xss=None | OK |
| XSS reflectit: <img onerror> a ?q= del hash | 0 imatges injectades, el cercador mostra el text literal, __xss no definit | 0 imatges, cercador='<img src=x onerror=window.__xss=2>', __xss=None | OK |
| XSS reflectit: ruta inexistent amb <script> | vista 404, __xss no definit | h1='Pàgina no trobada' | OK |
| CSRF: POST amb sessio i sense X-CSRF-Token | 403 | 403 | OK |
| CSRF: POST amb un token incorrecte | 403 | 403 | OK |
| CSRF: DELETE (override) sense token | 403 | 403 | OK |
| CSRF: baixa de compte sense token (no es dona de baixa) | 403 | 403 | OK |
| CSRF: la sessio de Laura continua activa i intacta | me = Laura | Laura | OK |
| IDOR: editar un recurs d'una altra persona (17, de Marc) | 403 | 403 | OK |
| IDOR: eliminar un recurs d'una altra persona | 403 | 403 | OK |
| Prestec d'un recurs inexistent | 404 o 422 | 404 | OK |
| IDOR: tornar un prestec on Laura no participa (prestec 2) | 403 | 403 | OK |
| Autoritzacio: llistar persones (admin) com a persona normal | 403 | 403 | OK |
| Autoritzacio: crear categoria (admin) com a persona normal | 403 | 403 | OK |
| Autoritzacio: desactivar una persona (admin) com a persona normal | 403 | 403 | OK |
| Autoritzacio: eliminar una categoria (admin) com a persona normal | 403 | 403 | OK |
| Dades sensibles: cap password_hash ni email d'altres al cataleg | no apareixen | no apareixen | OK |
| Dades sensibles: /auth/me no inclou password_hash | no apareix | no apareix | OK |
| JSON mal format | 400 | 400 | OK |
| Tipus incorrectes als camps | 422 amb errors per camp | 422 ['descripcio', 'id_categoria', 'titol'] | OK |
| Camps massa llargs | 422 | 422 | OK |
| Ruta inexistent: JSON generic, sense traça | 404 JSON | 404 {"ok": false, "error": "Recurs no trobat."} | OK |
| X-HTTP-Method-Override es ignora en un GET | 200 (no s'esborra) | 200 | OK |
| Capcalera content-security-policy | present | present | OK |
| Capcalera x-frame-options | present | present | OK |
| Capcalera x-content-type-options | present | present | OK |
| Capcalera referrer-policy | present | present | OK |
| Capcalera content-security-policy a la SPA (index.html) | present | present | OK |
| Capcalera x-frame-options a la SPA (index.html) | present | present | OK |
| Capcalera x-content-type-options a la SPA (index.html) | present | present | OK |
| Neteja: el recurs de prova s'elimina (esborrat fisic) | 200 | 200 eliminat | OK |
| Logout: la cookie antiga ja no obre sessio | me = null | None | OK |
| Forca bruta: 5 fallades i el 6e intent queda bloquejat | 401 x5, despres 429 | 401 401 401 401 401 429 | OK |
| Forca bruta: esborrar la cookie no reinicia el limit | 429 | 429 Massa intents fallits. Torna-ho a provar d'aquí a 5 minuts. | OK |
| Perfil: 5 contrasenyes actuals errones bloquegen el canvi de contrasenya | 422 x5, despres 429 | [422, 422, 422, 422, 422] i 429 | OK |
| Perfil: el mateix comptador bloqueja la baixa de compte | 429 | 429 | OK |
| Forca bruta per IP: al fallar 20 logins des d'una IP (amb emails diferents) es bloqueja | 429 just despres de la 20a fallada | 20 fallades 401, ultim 429 | OK |
| Forca bruta per IP: ni la clau correcta passa mentre dura el bloqueig | 429 | 429 | OK |

Captures:

| | |
|---|---|
| ![XSS emmagatzemat al detall](captures/seguretat/local-xss-detall.png) | ![XSS emmagatzemat al catàleg](captures/seguretat/local-xss-cataleg.png) |
| El títol amb `<script>` es desa sense etiquetes i es pinta com a text. | El catàleg mostra el mateix text, sense cap diàleg ni script. |

![Bloqueig del login](captures/seguretat/local-login-bloquejat.png)

Cinc errades seguides i el sisè intent rep «Massa intents fallits».

## 5. Proves d'atac en producció

Dia: 23/12/2026, sobre https://ecotrade.ifree.page amb el codi del commit desplegat de la Fase 7. Resultat de `python tools/proves_seguretat.py https://ecotrade.ifree.page prod`: **67 proves superades de 67**.

Precaucions per no embrutar les dades ni bloquejar comptes:

- Les proves de força bruta usen un email inexistent (`atac-forca-bruta@exemple.invalid`); el compte de Laura i el de Marc no reben cap errada. Les proves de bloqueig per IP i del perfil només es fan en local.
- El recurs de prova (amb `<script>` i `<img onerror>` al títol i la descripció) el crea Laura i s'esborra al final (esborrat físic: no deixa rastre). El préstec 2 del seed no es modifica (la prova espera 403).
- Les accions d'escriptura no es repeteixen sobre dades reals i el compte de Laura queda amb la sessió tancada.
- La migració de `intents_login` es va importar a mà abans de desplegar.

| Prova | Esperat | Obtingut | Resultat |
|---|---|---|---|
| SQLi login: email classic | 401 Credencials incorrectes, sense sessio | 401 Credencials incorrectes. | OK |
| SQLi login: email amb UNION | 401 Credencials incorrectes, sense sessio | 401 Credencials incorrectes. | OK |
| SQLi login: contrasenya | 401 Credencials incorrectes, sense sessio | 401 Credencials incorrectes. | OK |
| SQLi login: no s'obre sessio | me = null | None | OK |
| Login de demo (Laura) | 200 | 200 | OK |
| Fixacio de sessio: l'identificador canvia en iniciar sessio | ID diferent | diferent | OK |
| Cookie de sessio: HttpOnly i SameSite=Lax | httpOnly, Lax | httpOnly=True, sameSite=Lax | OK |
| Cookie de sessio: Secure en HTTPS | secure=True | secure=True | OK |
| document.cookie no veu la cookie de sessio | no apareix | no apareix | OK |
| SQLi a la cerca: ' OR 1=1 -- | 200, 0 resultats, cap dada filtrada | 200, total=0 | OK |
| SQLi a la cerca: UNION SELECT usuaris | 200, 0 resultats, cap dada filtrada | 200, total=0 | OK |
| SQLi a la cerca: sentencia apilada | 200, 0 resultats, cap dada filtrada | 200, total=0 | OK |
| Les taules continuen intactes despres de la sentencia apilada | total=16 | total=16 | OK |
| LIKE: el comodi % es tracta com a text literal | 0 resultats | total=0 | OK |
| SQLi al filtre categoria (1 OR 1=1) | 422 | 422 | OK |
| SQLi al filtre estat | 422 | 422 | OK |
| SQLi a l'id de la ruta (1 OR 1=1) | 404 | 404 | OK |
| SQLi a l'id de la ruta (1') | 404 | 404 | OK |
| XSS emmagatzemat: crear recurs amb <script> i <img onerror> | 201 | 201 | OK |
| XSS emmagatzemat: el servidor treu les etiquetes (Sanitizer) | sense '<' al titol ni a la descripcio | titol='window.__xss=1Prova XSS' | OK |
| XSS emmagatzemat: el detall mostra el titol com a text (sense <script>) | h1 = 'window.__xss=1Prova XSS' | h1='window.__xss=1Prova XSS' | OK |
| XSS emmagatzemat: no s'executa al cataleg ni al detall | recurs visible, window.__xss no existeix, cap dialog | visible=True, __xss=None, dialogs=0 | OK |
| XSS: atributs injectats al titol no creen cap atribut al DOM | 0 elements amb onmouseover | 0 | OK |
| XSS reflectit: <img onerror> a ?q= del hash | 0 imatges injectades, el cercador mostra el text literal, __xss no definit | 0 imatges, cercador='<img src=x onerror=window.__xss=2>', __xss=None | OK |
| XSS reflectit: ruta inexistent amb <script> | vista 404, __xss no definit | h1='Pàgina no trobada' | OK |
| CSRF: POST amb sessio i sense X-CSRF-Token | 403 | 403 | OK |
| CSRF: POST amb un token incorrecte | 403 | 403 | OK |
| CSRF: DELETE (override) sense token | 403 | 403 | OK |
| CSRF: baixa de compte sense token (no es dona de baixa) | 403 | 403 | OK |
| CSRF: la sessio de Laura continua activa i intacta | me = Laura | Laura | OK |
| IDOR: editar un recurs d'una altra persona (17, de Marc) | 403 | 403 | OK |
| IDOR: eliminar un recurs d'una altra persona | 403 | 403 | OK |
| Prestec d'un recurs inexistent | 404 o 422 | 404 | OK |
| IDOR: tornar un prestec on Laura no participa (prestec 2) | 403 | 403 | OK |
| Autoritzacio: llistar persones (admin) com a persona normal | 403 | 403 | OK |
| Autoritzacio: crear categoria (admin) com a persona normal | 403 | 403 | OK |
| Autoritzacio: desactivar una persona (admin) com a persona normal | 403 | 403 | OK |
| Autoritzacio: eliminar una categoria (admin) com a persona normal | 403 | 403 | OK |
| Dades sensibles: cap password_hash ni email d'altres al cataleg | no apareixen | no apareixen | OK |
| Dades sensibles: /auth/me no inclou password_hash | no apareix | no apareix | OK |
| JSON mal format | 400 | 400 | OK |
| Tipus incorrectes als camps | 422 amb errors per camp | 422 ['descripcio', 'id_categoria', 'titol'] | OK |
| Camps massa llargs | 422 | 422 | OK |
| Ruta inexistent: JSON generic, sense traça | 404 JSON | 404 {"ok": false, "error": "Recurs no trobat."} | OK |
| X-HTTP-Method-Override es ignora en un GET | 200 (no s'esborra) | 200 | OK |
| Capcalera content-security-policy | present | present | OK |
| Capcalera x-frame-options | present | present | OK |
| Capcalera x-content-type-options | present | present | OK |
| Capcalera referrer-policy | present | present | OK |
| Capcalera content-security-policy a la SPA (index.html) | present | present | OK |
| Capcalera x-frame-options a la SPA (index.html) | present | present | OK |
| Capcalera x-content-type-options a la SPA (index.html) | present | present | OK |
| Capcalera strict-transport-security | present | present | OK |
| Neteja: el recurs de prova s'elimina (esborrat fisic) | 200 | 200 eliminat | OK |
| Logout: la cookie antiga ja no obre sessio | me = null | None | OK |
| Ruta protegida /src/autoload.php | 403 o 404 | 403 | OK |
| Ruta protegida /src/ | 403 o 404 | 403 | OK |
| Ruta protegida /config/config.php | 403 o 404 | 403 | OK |
| Ruta protegida /config/ | 403 o 404 | 403 | OK |
| Ruta protegida /composer.json | 403 o 404 | 403 | OK |
| Ruta protegida /.ftp-deploy-sync-state.json | 403 o 404 | 403 | OK |
| Ruta protegida /database/schema.sql | 403 o 404 | 404 | OK |
| Ruta protegida /database/migracions/001-intents-login.sql | 403 o 404 | 404 | OK |
| Ruta protegida /tests/ | 403 o 404 | 404 | OK |
| Ruta protegida /README.md | 403 o 404 | 403 | OK |
| Forca bruta: 5 fallades i el 6e intent queda bloquejat | 401 x5, despres 429 | 401 401 401 401 401 429 | OK |
| Forca bruta: esborrar la cookie no reinicia el limit | 429 | 429 Massa intents fallits. Torna-ho a provar d'aquí a 5 minuts. | OK |

Rutes protegides comprovades (incloses a la taula): `/src/`, `/config/`, `/composer.json`, `/.ftp-deploy-sync-state.json`, `/database/` i `/tests/` donen 403 o 404; la cookie de sessió surt amb `Secure`, `HttpOnly` i `SameSite=Lax`, i les capçaleres CSP, HSTS, `X-Frame-Options`, `X-Content-Type-Options` i `Referrer-Policy` són presents.

Nota sobre el límit per IP: amb un fitxer de diagnòstic temporal (desplegat i retirat el mateix dia) es va comprovar que PHP rep a `REMOTE_ADDR` l'adreça pública real del client i no la d'un proxy compartit; per això el límit per IP continua actiu.

Captures de producció:

| | |
|---|---|
| ![XSS emmagatzemat al detall (producció)](captures/seguretat/prod-xss-detall.png) | ![XSS emmagatzemat al catàleg (producció)](captures/seguretat/prod-xss-cataleg.png) |

## 6. Riscos residuals acceptats

- **Comptes de demostració**: Laura, Marc, Pau i Aina comparteixen la contrasenya `Usuari-2026`, que és pública al README. Només tenen dades de mostra; el compte d'administració té una contrasenya pròpia que no és al repositori.
- **Bloqueig com a denegació de servei**: qui conegui un email pot bloquejar-ne el login 5 minuts amb 5 errades. És el compromís habitual d'un límit per compte; el límit expira sol i no revela res.
- **IP**: el límit per IP es basa en `REMOTE_ADDR`. S'ha comprovat a producció amb un fitxer de diagnòstic temporal (ja eliminat) que darrere del proxy d'InfinityFree (`openresty`) PHP rep l'adreça pública real de cada client: `REMOTE_ADDR` coincidia amb l'adreça pública de qui provava i `X-Forwarded-For` i `X-Real-IP` portaven la mateixa. No és, doncs, una adreça compartida del proxy, i el límit per IP es manté activat. No es fa servir `X-Forwarded-For`, perquè un client podria falsejar-lo.
- **Registre (`auth/register`)**: no té límit d'altes ni CAPTCHA, i la resposta 409 «correu ja registrat» permet saber si un email té compte. S'ha preferit la usabilitat; es podria limitar per IP amb la mateixa taula.
- **Sense registre d'auditoria** de les accions (només el log d'errors del servidor).
- **Sessió**: la cookie és de sessió (caduca en tancar el navegador); no hi ha caducitat absoluta al servidor més enllà de la recollida de brossa de PHP.
- **CSP**: `style-src 'self'` sense `unsafe-inline` i scripts només propis i de jsDelivr amb SRI; qualsevol canvi que afegeixi estils o scripts en línia s'haurà de revisar.
