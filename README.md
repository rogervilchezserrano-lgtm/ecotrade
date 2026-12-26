# EcoTrade

[![CI](https://github.com/rogervilchezserrano-lgtm/ecotrade/actions/workflows/ci.yml/badge.svg)](https://github.com/rogervilchezserrano-lgtm/ecotrade/actions/workflows/ci.yml)

EcoTrade és una plataforma web gratuïta per prestar i intercanviar recursos (eines, material esportiu, electrònica, llibres...) dins d'una comunitat. No hi ha pagaments: les persones publiquen allò que no fan servir i en demanen a canvi de la bona fe d'altres.

Projecte 2, Fase II de l'assignatura 104740 Programació d'Aplicacions en Tecnologia Web (UAB, Grau en Comunicació Interactiva). Autors: Víctor Peralta i Roger Vilchez.

**Producció:** https://ecotrade.ifree.page

## Continguts

1. [Arquitectura](#arquitectura)
2. [Model de dades](#model-de-dades)
3. [Estructura de carpetes](#estructura-de-carpetes)
4. [Instal·lació local](#installació-local)
5. [Desplegament a InfinityFree](#desplegament-a-infinityfree)
6. [Contracte de l'API](#contracte-de-lapi)
7. [Decisions de disseny](#decisions-de-disseny)
8. [Seguretat](#seguretat)
9. [Tests, anàlisi estàtica i CI](#tests-anàlisi-estàtica-i-ci)
10. [Canvis respecte a la Fase I](#canvis-respecte-a-la-fase-i)
11. [Ampliacions respecte a l'aplicació base](#ampliacions-respecte-a-laplicació-base)
12. [Planificació de la Fase II (Gantt)](#planificació-de-la-fase-ii-gantt)

## Arquitectura

SPA (un sol `index.html` amb un router per hash, `#/cataleg`, `#/recurs/12`...) renderitzada al navegador (CSR) a partir del JSON d'una API REST en PHP 8. Tres capes estrictes: Presentació, Negoci i Persistència. No s'usa cap framework de PHP: el router, els DAO i l'autoloader PSR-4 estan escrits a mà.

```mermaid
flowchart TB
    subgraph P["Presentació (navegador)"]
        SPA["SPA: index.html + JS (router per hash, vistes, components)"]
    end
    subgraph N["Negoci (PHP)"]
        FC["public/api/index.php (front controller, CSRF, errors)"]
        C["Controllers: reben la Request i retornen la Response"]
        S["Services: regles de negoci, Validator i Sanitizer"]
    end
    subgraph D["Persistència (PHP + MySQL)"]
        DAO["DAO (interfícies + MySQL*DAO, PDO i sentències preparades)"]
        DB[("MySQL: usuaris, categories, recursos, prestecs, intents_login")]
    end
    SPA -- "fetch JSON a api/... (GET, POST, PUT/DELETE amb override)" --> FC
    FC --> C --> S --> DAO --> DB
```

Regla de capes: els controllers només reben la petició, criden els Services i retornen la resposta. Els Services contenen les regles de negoci i el saneament. **Només els DAO tenen SQL** (l'única excepció és el `SELECT 1` de `Database::ping()`, que només comprova que la connexió viu per a `api/health`). El JavaScript de presentació no conté regles de negoci, només validació prèvia dels formularis.

## Model de dades

Cinc taules InnoDB (utf8mb4): quatre del domini, de la Fase I, i una de suport per al límit d'intents. Definició completa a [`database/schema.sql`](database/schema.sql).

```mermaid
erDiagram
    usuaris ||--o{ recursos : "publica (id_propietari)"
    categories ||--o{ recursos : "classifica (id_categoria)"
    recursos ||--o{ prestecs : "es presta (id_recurs)"
    usuaris ||--o{ prestecs : "demana (id_sollicitant)"
    usuaris {
        int id_usuari PK
        varchar email UK
        varchar password_hash
        enum rol
        tinyint actiu
    }
    categories {
        int id_categoria PK
        varchar nom UK
    }
    recursos {
        int id_recurs PK
        int id_categoria FK
        int id_propietari FK
        enum estat
    }
    prestecs {
        int id_prestec PK
        int id_recurs FK
        int id_sollicitant FK
        date data_inici
        date data_retorn_prev
        date data_retorn_real
        enum estat
    }
```

| Taula | Clau primària i úniques | Claus foranes (totes `ON DELETE RESTRICT`) | Per què |
|---|---|---|---|
| `usuaris` | `id_usuari`; `email` únic | cap | Identitat, rol i compte actiu o no. L'email únic és l'última barrera contra comptes duplicats |
| `categories` | `id_categoria`; `nom` únic | cap | Catàleg tancat gestionat per administració; evita categories repetides |
| `recursos` | `id_recurs` | `id_categoria` a `categories`, `id_propietari` a `usuaris` | Un recurs té exactament una categoria i una persona propietària. `RESTRICT`: no es pot esborrar una categoria amb recursos ni una persona que en tingui |
| `prestecs` | `id_prestec` | `id_recurs` a `recursos`, `id_sollicitant` a `usuaris` | Relació N:M entre persones i recursos al llarg del temps, amb dates i estat. `RESTRICT` conserva l'historial. `CHECK (data_retorn_prev >= data_inici)` com a última barrera de les dates |
| `intents_login` | `id_intent` | cap | Errades de login i de contrasenya per limitar la força bruta (només clau hash, no dades personals) |

Restriccions d'integritat: `NOT NULL` als camps obligatoris, `UNIQUE` (email, nom de categoria), `ENUM` (`rol`, `recursos.estat`, `prestecs.estat`), `CHECK` de dates i índexs compostos a `prestecs` per a les consultes de disponibilitat i del límit de 3 préstecs. **Què passa en eliminar:** cap `DELETE` en cascada. Les persones no s'esborren (`actiu = 0`), un recurs sense historial s'esborra físicament i amb historial passa a `baixa`, i una categoria amb recursos no es pot eliminar (409). Detall a [Decisions de disseny](#decisions-de-disseny).

## Estructura de carpetes

```
ecotrade/
├── public/                    # el que es desplega a htdocs/
│   ├── index.html             # shell de la SPA
│   ├── .htaccess              # capçaleres de seguretat, HTTPS, fitxers protegits
│   ├── assets/css/app.css
│   ├── assets/js/             # app.js, router.js, api.js, ui.js, auth.js, forms.js, navbar.js
│   │   ├── views/             # una vista per ruta (cataleg, recurs-detall, prestecs, perfil, admin...)
│   │   └── components/        # targeta-recurs, modal-prestec, modal-confirmacio, estat...
│   └── api/                   # index.php (front controller) i .htaccess
├── src/                       # no és públic (Require all denied a producció)
│   ├── Core/                  # Config, Database, Router, Request, Response, Session, Csrf, Validator, Sanitizer, ErrorHandler
│   ├── Models/                # Usuari, Categoria, Recurs, Prestec
│   ├── DAO/                   # *DAOInterface i MySQL*DAO (incloent MySQLIntentDAO)
│   ├── Services/              # AuthService, UsuariService, CategoriaService, RecursService, PrestecService, IntentService
│   ├── Controllers/
│   ├── routes.php             # rutes de l'API i cablejat de dependències
│   └── autoload.php           # autoloader PSR-4 propi (a producció no hi ha Composer)
├── config/config.example.php  # plantilla; config.php no es versiona
├── database/
│   ├── schema.sql             # DDL complet
│   ├── seed.sql               # dades de prova
│   └── migracions/            # canvis d'esquema per a bases de dades ja existents
├── tests/                     # Unit, Integration, e2e (Playwright), Support
├── tools/                     # empaquetar, generar SQL de producció, verificar FTP, proves de seguretat
├── docs/                      # accessibilitat.md, seguretat.md, captures/ (només al repositori de GitHub)
├── .github/workflows/         # ci.yml, deploy.yml, neteja-benvinguda.yml
├── dev-router.php             # servidor de desenvolupament (php -S)
└── composer.json, phpstan.neon, phpunit.xml
```

A InfinityFree, `htdocs/` conté el contingut de `public/` a l'arrel i `src/` i `config/` com a carpetes germanes amb un `.htaccess` `Require all denied`. `database/`, `tests/`, `docs/`, `vendor/` i la resta de fitxers de desenvolupament **no es pugen** al servidor. `public/api/index.php` detecta l'arrel del projecte (si hi ha `src/` dos nivells per sobre l'usa, i si no usa `htdocs/`), de manera que el mateix codi funciona en local i en producció sense tocar res.

## Instal·lació local

Requisits: PHP 8.2 o superior amb `pdo_mysql`, MySQL o MariaDB, i Composer (només per a desenvolupament).

1. Crea la base de dades i un usuari propi (exemple a MariaDB o MySQL):
   ```sql
   CREATE DATABASE ecotrade CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   CREATE USER 'ecotrade_app'@'localhost' IDENTIFIED BY 'la-teva-contrasenya';
   GRANT ALL PRIVILEGES ON ecotrade.* TO 'ecotrade_app'@'localhost';
   ```
2. Copia `config/config.example.php` a `config/config.php` i omple les credencials.
3. Importa `database/schema.sql` i després `database/seed.sql`.
4. Arrenca el servidor de desenvolupament des de l'arrel del repositori:
   ```
   php -S localhost:8000 dev-router.php
   ```
   `dev-router.php` envia `/api/*` a `public/api/index.php` i serveix els estàtics de `public/`; no depèn de `.htaccess`.
5. Obre `http://localhost:8000/` i comprova `http://localhost:8000/api/health`.

Si ja tenies una base de dades d'una versió anterior, no cal reimportar res: aplica només els fitxers de `database/migracions/` que et falten (són idempotents).

### Dades de prova (només desenvolupament)

Les contrasenyes del `seed.sql` són **només per a desenvolupament local** i són públiques en aquest repositori. A producció el compte d'administració té una contrasenya diferent, que no és al repositori.

| Compte | Correu | Contrasenya |
|---|---|---|
| Administració (només local) | admin@ecotrade.cat | Admin-2026 |
| Persones usuàries | marc@, laura@, pau@, aina@ `ecotrade.cat` | Usuari-2026 |
| Compte desactivat (demo) | jordi@ecotrade.cat | Usuari-2026 (el login dona 403) |

La persona de la Fase I és **Laura Vila** (estudiant en un pis compartit), `laura@ecotrade.cat`. Dos escenaris per a la demo:

1. **Demanar un recurs.** Laura inicia sessió, cerca el *Trepant percutor Bosch* (Eines, de Marc, disponible) i el demana amb una data d'inici i una de retorn (màxim 30 dies).
2. **Publicar un recurs.** Laura va a *Els meus recursos*, crea el *Trípode fotogràfic* (Electrònica) i el veu al catàleg. El seed no el conté perquè es pugui crear en directe.

## Desplegament a InfinityFree

URL de producció: **https://ecotrade.ifree.page** (PHP 8.4, MySQL d'InfinityFree, certificat SSL actiu, redirecció de HTTP a HTTPS i HSTS).

```mermaid
flowchart LR
    A[push / PR] --> B[CI: lint, PHPStan, PHPUnit, E2E]
    B -->|push a main i CI en verd| C[Deploy: tools/empaquetar.php]
    C --> D[Genera config.php des dels secrets]
    D --> E[FTP-Deploy-Action cap a htdocs/]
    E --> F[tools/verificar-ftp.php: comprova mides i repara]
    F --> G[(InfinityFree)]
    H[Run workflow manual] --> C
```

El workflow [`deploy.yml`](.github/workflows/deploy.yml) s'activa quan el CI d'un `push` a `main` acaba en verd (o a mà des de `main`, amb *Run workflow*) i desplega exactament el commit que ha passat el CI. Només es puja el paquet de producció (`php tools/empaquetar.php`, amb llista blanca de fitxers) i `config/config.php` es genera durant el desplegament a partir dels secrets; mai és al repositori.

| Secret de GitHub | Per a què |
|---|---|
| `FTP_SERVER`, `FTP_USERNAME`, `FTP_PASSWORD` | Pujada per FTP a `htdocs/` |
| `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS` | Es copien a `config/config.php` de producció |

### Posar en marxa o tornar a desplegar

1. Crear la BBDD a InfinityFree i importar `build/produccio.sql` al phpMyAdmin. Es genera amb `php tools/generar-sql-produccio.php` (esquema més dades de demo, amb una contrasenya nova per a l'admin; no porta `CREATE DATABASE` ni `USE`; el fitxer no es versiona).
2. Configurar els 7 secrets (`gh secret set NOM`).
3. Fer *push* a `main`, o a GitHub: *Actions > Deploy > Run workflow*.

Quan una versió canvia l'esquema, **la migració corresponent de `database/migracions/` s'ha d'importar al phpMyAdmin abans de fusionar**; el desplegament no toca mai les dades.

### Limitacions d'InfinityFree i com s'han resolt

| Limitació | Solució |
|---|---|
| Només GET i POST | PUT i DELETE s'envien com a POST amb `X-HTTP-Method-Override` (vegeu [decisions](#decisions-de-disseny)) |
| Sistema anti-bots (desafiament JS amb cookie) | Frontend i API al mateix domini i l'API es crida amb rutes relatives; el navegador ja té la cookie. `curl` queda bloquejat; per verificar s'usa un navegador real (Playwright) |
| Document root `htdocs/` | `src/` i `config/` dins `htdocs/` amb `Require all denied`; `database/` no es puja; el `.htaccess` també nega `.ftp-deploy-sync-state.json` |
| Sense Composer a producció | Autoloader PSR-4 propi (`src/autoload.php`) |
| Les rutes `api/*` no arriben al front controller | `public/api/.htaccess` les envia a `index.php` |
| Pujades FTP que de vegades deixen fitxers buits (observat: `src/Core/Config.php` amb 0 bytes) i timeouts | `tools/verificar-ftp.php` compara la mida de cada fitxer després de la pujada i torna a pujar els que no coincideixen; el workflow reintenta una vegada |

La documentació addicional (`docs/`: informes d'accessibilitat i de seguretat, matriu de revisió i captures) és al repositori de GitHub i no s'inclou al paquet de lliurament.

Verificació a producció amb un navegador real (portada, `api/health`, login, cicle complet de préstec i devolució, vista mòbil): captures a [`docs/captures/produccio/`](docs/captures/produccio/). Les proves de seguretat, a [`docs/seguretat.md`](docs/seguretat.md).

## Contracte de l'API

Base: `api/`. Totes les respostes són JSON: `{ "ok": true, "data": ... }` o `{ "ok": false, "error": "...", "errors": { "camp": "missatge" } }`, amb els codis HTTP 200, 201, 400, 401, 403, 404, 409, 422, 429, 500 i 503. Tota petició que no sigui GET porta la capçalera `X-CSRF-Token`.

| Mètode i ruta | Qui | Descripció |
|---|---|---|
| `GET api/health` | pública | Estat del servei i de la BBDD |
| `GET api/auth/csrf` | pública | Token CSRF de la sessió |
| `POST api/auth/register` | pública | `nom`, `cognoms`, `email`, `contrasenya` (8 o més), `contrasenya_confirmacio`. No inicia sessió. 409 si l'email ja existeix |
| `POST api/auth/login` | pública | `email`, `contrasenya`. 401 credencials incorrectes, 403 compte desactivat, 429 massa intents. Renova el token CSRF |
| `POST api/auth/logout` | sessió | Destrueix la sessió |
| `GET api/auth/me` | pública | Persona de la sessió o `data: null` |
| `GET api/categories` | sessió | Llistat amb `num_recursos` |
| `POST api/categories` | admin | `nom`, `descripcio` |
| `PUT api/categories/{id}` | admin | Edita una categoria |
| `DELETE api/categories/{id}` | admin | 409 si té recursos |
| `GET api/recursos?categoria=&estat=&q=&page=` | sessió | Catàleg paginat (sense baixes ni recursos de persones desactivades) |
| `GET api/recursos/meus` | sessió | Els recursos propis |
| `GET api/recursos/{id}` | sessió | Detall, amb `pot_sollicitar` i el préstec actual |
| `POST api/recursos` | sessió | `titol`, `descripcio`, `id_categoria`, `estat` inicial |
| `PUT api/recursos/{id}` | propietari/ària o admin | Edita. L'estat `prestat` no es pot canviar a mà (409) |
| `DELETE api/recursos/{id}` | propietari/ària o admin | Eliminació física o baixa lògica segons l'historial (vegeu [decisions](#decisions-de-disseny)); 409 amb préstec actiu |
| `GET api/prestecs?rol=sollicitant\|propietari&estat=` | sessió | Els préstecs de la persona (admin: tots, sense `rol`) |
| `POST api/prestecs` | sessió | `id_recurs`, `data_inici`, `data_retorn_prev`. En transacció i amb `SELECT ... FOR UPDATE` |
| `PUT api/prestecs/{id}/retorn` | propietari/ària, sol·licitant o admin | Marca el préstec com a retornat |
| `PUT api/usuaris/me` | sessió | Edita `nom` i `cognoms` |
| `PUT api/usuaris/me/contrasenya` | sessió | `contrasenya_actual`, `contrasenya_nova`, `contrasenya_confirmacio`. 422 si l'actual no és correcta; 429 massa intents |
| `DELETE api/usuaris/me` | sessió | Baixa voluntària; cos: `contrasenya`. 409 amb préstecs actius; 429 massa intents |
| `GET api/usuaris?q=` | admin | Llistat amb correu, rol, `actiu`, `num_recursos` i `prestecs_actius` |
| `PUT api/usuaris/{id}/estat` | admin | `{ "actiu": true \| false }`. Mai sobre el compte propi; 409 amb préstecs actius |

L'API no retorna mai `password_hash`, i el correu només el veu la mateixa persona i l'admin.

## Decisions de disseny

- **Method override.** InfinityFree només admet GET i POST. L'API té semàntica REST, però el client envia PUT i DELETE com a `POST` amb `X-HTTP-Method-Override: PUT|DELETE`. `Request` la llegeix (només sobre POST) i el router usa el mètode real; en local els mètodes reals també funcionen.
- **CSRF.** Un token per sessió (`GET api/auth/csrf`) que el client envia a `X-CSRF-Token` en tota petició no GET. Es verifica globalment al front controller, abans de despatxar, amb `hash_equals`. Es renova en iniciar sessió. Si falla i no hi ha sessió (cookie caducada), es respon 401 perquè el client ho tracti com a sessió caducada.
- **Autenticació.** `password_hash` (bcrypt) i `password_verify` (amb un hash fals si l'email no existeix, perquè el temps de resposta no el delati), `session_regenerate_id(true)` en iniciar sessió, cookie `HttpOnly`, `SameSite=Lax` i `Secure` si hi ha HTTPS, i missatge genèric «Credencials incorrectes».
- **Límit d'intents persistent.** Taula `intents_login` (DAO i `IntentService`): 5 errades en 5 minuts per email i 20 per IP al login, i 5 per persona a la contrasenya del perfil (compartit entre canvi de contrasenya i baixa). No s'esquiva esborrant la cookie. Les claus es desen com a SHA-256.
- **Autorització.** Per codi: `requerirSessio()`, `requerirAdmin()` i `assertOwnerOrAdmin()`, amb 401 o 403 en JSON. La comprovació de propietat és al Service.
- **Política d'eliminació.** Les persones usuàries no s'esborren: la baixa voluntària posa `actiu = 0` i tots els seus recursos en `baixa`; la desactivació per admin només posa `actiu = 0` i els recursos s'amaguen mentre la persona estigui inactiva (en reactivar-la tot torna). Tots els FK són `RESTRICT`. Eliminar un recurs: amb un préstec actiu es rebutja (409); sense cap préstec a l'historial s'esborra físicament; amb préstecs ja retornats es fa una baixa lògica (`estat = 'baixa'`). Ho decideix el Service, no la BBDD.
- **«Retardat» no es desa.** L'estat `retardat` es calcula (`actiu` amb `data_retorn_prev` anterior a avui) i «avui» surt d'un rellotge injectable, fix a `Europe/Madrid`, que es passa com a paràmetre a les consultes.
- **Concurrència.** Crear un préstec bloqueja primer la fila de la persona sol·licitant i després la del recurs (ordre fix) amb `FOR UPDATE` d'una sola taula. Això evita dobles préstecs i fa complir el límit de 3 préstecs actius. Un deadlock o un temps d'espera de bloqueig respon 409.
- **Errors.** Mai es mostren traces, SQL ni credencials: un handler global registra el detall al log del servidor i respon `{ "ok": false, "error": "..." }` amb el codi correcte (503 si cau la BBDD).
- **Baixa voluntària i desactivació per admin**, en una taula:

  | | Baixa voluntària (`DELETE api/usuaris/me`) | Desactivació per admin (`PUT api/usuaris/{id}/estat`) |
  |---|---|---|
  | Compte | `actiu = 0` | `actiu = 0` (reversible) |
  | Recursos | tots a `baixa` | no canvien d'estat; s'amaguen mentre la persona estigui inactiva |
  | Préstecs actius (com a propietari/ària o sol·licitant) | 409 | 409 |
  | Reactivar | un admin pot reactivar el compte, però els recursos continuen de baixa | tot torna a aparèixer tal com estava |

  Una persona desactivada perd l'accés al moment: a cada petició es comprova que el compte continuï actiu i, si no, es destrueix la sessió i es respon 401.
- **Accessibilitat.** WCAG AA: HTML semàntic, `label for`, focus visible, enllaç «Salta al contingut», contrastos calculats, `aria-live` a les alertes i focus a l'`h1` en canviar de ruta. L'informe amb Lighthouse (100 en accessibilitat i bones pràctiques a totes les vistes) és a [`docs/accessibilitat.md`](docs/accessibilitat.md).
- **Mobile-first.** Bootstrap 5, navbar plegable (per sota de 992 px), targetes en graella (1, 2 o 3 columnes) i taules de préstecs que es converteixen en targetes. Revisat a 375, 768 i escriptori sense desplaçament horitzontal.
- **Ambigüitats.** Quan l'enunciat era ambigu s'ha triat l'opció més simple que el compleix: per exemple, el límit d'intents compta errades en una finestra lliscant en lloc de mantenir un estat de bloqueig, i el registre no inicia sessió automàticament.

## Seguretat

Resum per capes (detall i proves d'atac a [`docs/seguretat.md`](docs/seguretat.md)):

| Capa | Controls |
|---|---|
| Presentació | Atributs HTML5 (`required`, `minlength`, `type="email"`, `min` a les dates), validació amb missatges per camp, botó desactivat mentre s'envia. Tot el que ve de l'API es pinta amb `textContent` o amb el constructor `el()`; no hi ha cap `innerHTML` amb dades externes |
| Negoci | `Validator` (tipus, longituds, format de l'email, dates, ENUM) i `Sanitizer` (trim, normalització, treure etiquetes); tot es revalida al servidor |
| Persistència | PDO amb `ERRMODE_EXCEPTION`, `EMULATE_PREPARES = false` i sentències preparades sempre; restriccions de la BBDD (NOT NULL, UNIQUE, CHECK, FK) com a última barrera |

A més: CSRF a tota petició no GET, control d'accés per rol i propietat, límit d'intents persistent, capçaleres (`Content-Security-Policy` amb Bootstrap des del CDN i SRI, `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`, `Permissions-Policy`, HSTS) i `src/` i `config/` bloquejats a producció.

## Tests, anàlisi estàtica i CI

| Ordre | Què fa |
|---|---|
| `composer test` | PHPUnit complet (380 tests): unitaris més integració |
| `composer test:unit` | Només `tests/Unit` (Services, Core i controllers amb DAO falsos en memòria; no necessita BBDD) |
| `composer test:integration` | Només `tests/Integration` (DAO MySQL i Services sobre la BBDD de proves) |
| `composer test:e2e` | 14 proves de punta a punta amb Playwright (`tests/e2e`) |
| `composer stan` | PHPStan, nivell 9, sense baseline |
| `composer lint` | `php -l` a tots els fitxers PHP |
| `composer check` | `lint` + `stan` + `test` + `test:e2e` |

Les proves d'atac de seguretat són a part: `python tools/proves_seguretat.py <url> [prod]` (veure [`docs/seguretat.md`](docs/seguretat.md)).

### BBDD de proves

Els tests d'integració i els E2E fan servir una BBDD pròpia, `ecotrade_test`, que mai és la de desenvolupament. Es **recrea sola** (DROP + CREATE + `schema.sql` + `seed.sql`) abans de la suite; cada test d'integració s'executa dins d'una transacció que es desfà al final (inclosa la taula d'intents), i cada test E2E torna a partir del seed. Per seguretat, el nom de la BBDD ha d'acabar en `_test`.

1. Crea la BBDD i l'usuari de proves (un cop, com a `root`; l'usuari només té permisos sobre `ecotrade_test`):
   ```
   mysql -u root -p < database/test-user.sql
   ```
2. La configuració va per variables d'entorn (no es toca `config/config.php`). Si no les defineixes, s'usen els valors per defecte de `tests/bootstrap.php`:

   | Variable | Per defecte |
   |---|---|
   | `ECOTRADE_DB_HOST` | `127.0.0.1` |
   | `ECOTRADE_DB_PORT` | `3306` |
   | `ECOTRADE_DB_NAME` | `ecotrade_test` |
   | `ECOTRADE_DB_USER` | `ecotrade_test` |
   | `ECOTRADE_DB_PASS` | `ecotrade_test_pw` (només per a la BBDD de proves) |

### Proves E2E

Python 3.11 o superior i Playwright (Chromium). Un cop:

```
python -m venv .venv-e2e
.venv-e2e/Scripts/python -m pip install -r tests/e2e/requirements.txt    # Linux/Mac: .venv-e2e/bin/python
.venv-e2e/Scripts/python -m playwright install chromium
```

`composer test:e2e` arrenca `php -S` amb `dev-router.php` sobre `ecotrade_test`, executa els escenaris (login correcte i incorrecte, els dos escenaris de la Fase I, eliminar amb modal, ruta protegida, vista a 375 px sense desplaçament horitzontal) i deixa les captures a [`docs/captures/`](docs/captures/).

### Integració contínua

[`ci.yml`](.github/workflows/ci.yml) s'executa a cada `push` i `pull request`, amb PHP 8.4 (la versió d'InfinityFree) i un servei MariaDB: el job **PHP** fa lint, PHPStan i PHPUnit amb cobertura (pcov), i el job **E2E** executa Playwright i puja captures i informes com a artefactes. La branca `main` està protegida: només s'hi arriba amb un pull request amb tots dos jobs en verd, també els administradors, i sense force-push.

## Canvis respecte a la Fase I

Recull de cada correcció del professorat i de com s'ha resolt a la Fase II.

| Correcció a la Fase I | Com s'ha resolt |
|---|---|
| **Polítiques d'eliminació incoherents.** El RF05 permetia eliminar un recurs sense préstec actiu, però la FK amb `RESTRICT` ho impedia si n'havia tingut algun (encara que ja estigués retornat), i en eliminar una persona se n'eliminaven els recursos en cascada, que no es podien esborrar amb préstecs. | Les persones no s'esborren: `actiu = 0` (no es pot iniciar sessió) i, en la baixa voluntària, els recursos passen a `baixa`. Cap persona amb préstecs actius es pot donar de baixa. Totes les FK són `RESTRICT`. Eliminar un recurs: amb préstec actiu es rebutja; sense historial és un DELETE físic; amb préstecs retornats és una baixa lògica (`estat = 'baixa'`). Ho decideix el Service dins d'una transacció amb bloqueig. L'estat `baixa` s'afegeix a l'ENUM de `recursos.estat`. |
| **Desplegament a InfinityFree.** | Producció a https://ecotrade.ifree.page amb desplegament automàtic per FTP des de GitHub Actions després d'un CI en verd. Per les limitacions del hosting (només GET i POST, anti-bots, `htdocs/`) s'usa `X-HTTP-Method-Override`, frontend i API al mateix domini i carpetes protegides amb `.htaccess`. |
| **Faltava la pantalla de login** als prototipus. | Vistes de login i registre, rutes protegides que redirigeixen a `#/login`, navbar que canvia segons la sessió i el rol, i sessió caducada amb retorn a la ruta original. |
| **Faltava la versió mòbil** (es deia mobile-first). | Disseny mobile-first amb Bootstrap 5: navbar plegable, targetes en graella i taules de préstecs que es converteixen en targetes. Provat a 375 px (E2E sense desplaçament horitzontal) i a 768 px. |
| **Faltaven els missatges d'èxit i d'error.** | Alertes de Bootstrap (verd i vermell) amb `role="alert"` i regió `aria-live` per a cada operació i cada error, errors per camp als formularis i estats buits amb crida a l'acció. |
| **Faltava la confirmació abans d'eliminar.** | Modal de confirmació per eliminar un recurs, donar-se de baixa i marcar un préstec com a retornat, amb focus gestionat i tancament amb Esc. |
| **Coherència del nom.** | L'aplicació es diu sempre **EcoTrade** (a la documentació, la interfície, el codi i el repositori). |
| **Coherència de la persona.** | La persona de la Fase I és **Laura Vila** a tota l'aplicació: les dades de prova, els escenaris de la demo i els tests E2E. |
| **Planificació.** | Diagrama de Gantt de la Fase II amb dates reals (vegeu més avall). |

## Ampliacions respecte a l'aplicació base

L'aplicació de partida és un monòlit MPA amb renderitzat al servidor, amb la nota limitada. Aquestes són les ampliacions que s'hi han fet:

| Ampliació | Què s'ha fet |
|---|---|
| **SPA** | Un únic `index.html` i un router per hash en JavaScript, sense frameworks |
| **CSR** | El HTML es genera al navegador a partir del JSON de l'API; el text extern es pinta amb `textContent` |
| **API REST** | Endpoints en PHP amb semàntica REST, format JSON únic i codis HTTP correctes; PUT i DELETE amb `X-HTTP-Method-Override` |
| **3 capes i DAO** | Presentació, Negoci (Services) i Persistència (DAO amb PDO, interfícies i sentències preparades); només els DAO tenen SQL |
| **Autenticació i autorització** | Sessió PHP amb cookie `HttpOnly`/`SameSite`/`Secure`, bcrypt, regeneració d'id, límit d'intents persistent; rol i propietat comprovats al Service |
| **Seguretat de dades** | Validació i saneament a cada capa, CSRF, capçaleres (CSP, HSTS...), errors genèrics i proves d'atac documentades |
| **Tests** | 380 tests PHPUnit (unitaris amb DAO falsos i d'integració sobre MySQL) i 14 proves E2E amb Playwright |
| **PHPStan** | Nivell 9 sense baseline |
| **CI/CD** | GitHub Actions: CI (lint, PHPStan, PHPUnit, E2E) i desplegament automàtic per FTP a InfinityFree després d'un CI en verd |
| **Control de versions** | Una branca i un PR per fase, Conventional Commits i protecció de la branca `main` (PR i CI obligatoris, també per als administradors, sense force-push) |
| **HTTPS** | Certificat actiu, redirecció de HTTP a HTTPS, cookie `Secure` i HSTS |
| **Accessibilitat i usabilitat** | WCAG AA (Lighthouse 100/100 en accessibilitat i bones pràctiques), alertes, spinner, estats buits, modals de confirmació i avís de canvis sense desar |

## Planificació de la Fase II (Gantt)

```mermaid
gantt
    title Fase II d'EcoTrade
    dateFormat YYYY-MM-DD
    axisFormat %d/%m
    section Desenvolupament
    Fase 0, entorn, esquelet, BBDD i Core        :f0, 2026-12-20, 1d
    Fase 1, autenticació                          :f1, 2026-12-20, 1d
    Fase 2, categories i recursos                 :f2, 2026-12-20, 1d
    Fase 3, préstecs                              :f3, 2026-12-20, 1d
    Fase 4, perfil, administració i accessibilitat :f4, 2026-12-21, 1d
    Fase 5, PHPUnit, PHPStan i CI                 :f5, 2026-12-21, 3d
    section Desplegament i revisió
    Fase 6, desplegament a InfinityFree           :f6, 2026-12-23, 1d
    Fase 7, seguretat, revisió final i README     :f7, 2026-12-23, 1d
    Revisió i redacció del document               :doc, 2026-12-25, 2d
    Revisió final de lliurament i versió v1.0.1   :rev, 2026-12-26, 1d
    Millores visuals i versió v1.0.2              :vis, 2026-12-26, 1d
    section Fites
    Lliurament                                    :milestone, 2026-12-27, 0d
```

| Fase | Data |
|---|---|
| 0 a 3 | 20/12/2026 |
| 4 | 21/12/2026 |
| 5 | del 21 al 23/12/2026 |
| 6 i 7 | 23/12/2026 |
| Revisió i redacció del document | del 25 al 26/12/2026 |
| Revisió final de lliurament i versió v1.0.1 | 26/12/2026 |
| Millores visuals i versió v1.0.2 | 26/12/2026 |
| Lliurament | 27/12/2026 |
