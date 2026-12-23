# EcoTrade

[![CI](https://github.com/rogervilchezserrano-lgtm/ecotrade/actions/workflows/ci.yml/badge.svg)](https://github.com/rogervilchezserrano-lgtm/ecotrade/actions/workflows/ci.yml)

Plataforma web gratuïta per prestar i intercanviar recursos (eines, material esportiu, electrònica, llibres...) dins d'una comunitat. Projecte 2, Fase II de l'assignatura 104740 (UAB). Autors: Víctor Peralta i Roger Vilchez.

**Producció:** https://ecotrade.ifree.page

> README provisional (Fase 0). El README complet (arquitectura, API, Gantt, canvis respecte a la Fase I...) es completa a la fase 7.

## Arquitectura

SPA (un sol `index.html` amb router per hash), renderitzat al navegador (CSR) i API REST en PHP 8 que retorna JSON. Tres capes: Presentació, Negoci (Services) i Persistència (DAO amb PDO sobre MySQL). Sense frameworks de PHP; autoloader PSR-4 propi.

## Instal·lació local

Requisits: PHP 8.2+ amb `pdo_mysql`, MySQL o MariaDB, Composer (només per a desenvolupament).

1. Crea la base de dades i un usuari propi (exemple a MariaDB/MySQL):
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

## Dades de prova (només desenvolupament)

Les contrasenyes del `seed.sql` són **només per a desenvolupament local** i són públiques en aquest repositori. **A producció el compte admin tindrà una contrasenya diferent** (no s'importarà el seed tal qual).

| Compte | Correu | Contrasenya |
|---|---|---|
| Administració | admin@ecotrade.cat | Admin-2026 |
| Persones usuàries | marc@, laura@, pau@, aina@ `ecotrade.cat` | Usuari-2026 |
| Compte desactivat (demo) | jordi@ecotrade.cat | Usuari-2026 (el login dona 403) |

### Escenaris de la Fase I per a la demo

La persona de la Fase I és **Laura Vila** (estudiant, pis compartit): `laura@ecotrade.cat`.

1. **Escenari 1, demanar un recurs.** Laura inicia sessió, cerca el *Trepant percutor Bosch* (categoria Eines, de Marc, disponible) i el demana amb una data d'inici i una de retorn (màxim 30 dies).
2. **Escenari 2, publicar un recurs.** Laura va a *Els meus recursos*, crea el *Trípode fotogràfic* (Electrònica) i el veu al catàleg. El seed no el conté perquè es pugui crear en directe.

Per tornar a l'estat inicial de la demo cal reimportar `database/seed.sql` (el seed no esborra dades: buida abans les quatre taules).

## Baixa voluntària i desactivació per admin

| | Baixa voluntària (`DELETE api/usuaris/me`) | Desactivació per admin (`PUT api/usuaris/{id}/estat`) |
|---|---|---|
| Compte | `actiu = 0` | `actiu = 0` (reversible) |
| Recursos | tots a `baixa` | **no canvien d'estat**: s'amaguen del catàleg, del detall i dels préstecs mentre la persona propietària estigui inactiva |
| Préstecs actius (com a propietari/ària o sol·licitant) | 409 | 409 |
| Reactivar | no hi ha camí d'usuari (un admin pot reactivar el compte, però els recursos continuen de baixa) | tot torna a aparèixer tal com estava |

Una persona desactivada perd l'accés al moment: a cada petició es comprova que el compte continuï actiu i, si no, es destrueix la sessió i es respon 401.

## API de la Fase 4 (perfil i administració)

| Mètode i ruta | Qui | Descripció |
|---|---|---|
| `PUT api/usuaris/me` | sessió | Edita `nom` i `cognoms` |
| `PUT api/usuaris/me/contrasenya` | sessió | `contrasenya_actual`, `contrasenya_nova` (≥ 8), `contrasenya_confirmacio`. Actual incorrecta: 422. Regenera l'id de sessió |
| `DELETE api/usuaris/me` | sessió | Baixa voluntària. Cos: `contrasenya`. 409 amb préstecs actius |
| `GET api/usuaris?q=` | admin | Llistat amb correu, rol, `actiu`, data d'alta, `num_recursos` i `prestecs_actius` |
| `PUT api/usuaris/{id}/estat` | admin | Cos: `{ "actiu": true|false }`. Mai sobre el compte propi; 409 amb préstecs actius |
| `GET api/categories` | sessió | Ara inclou `num_recursos` (tots els estats, també baixa, igual que la FK RESTRICT) |

## Estructura a InfinityFree

El document root és `htdocs/` i no es pot pujar per sobre. El desplegament fa:

```
htdocs/
├── index.html, assets/, .htaccess   <- contingut de public/
├── api/index.php, api/.htaccess     <- public/api/ (el .htaccess envia api/* al front controller)
├── src/        (+ .htaccess "Require all denied")
└── config/     (+ .htaccess "Require all denied"; config.php el genera el desplegament)
```

`database/`, `tests/`, `docs/`, `vendor/` i la resta de fitxers de desenvolupament **no es pugen** al servidor.

`public/api/index.php` detecta l'arrel del projecte: si existeix `src/` dos nivells per sobre (local) l'usa; si no, usa `htdocs/`. El mateix codi funciona en local i a InfinityFree.

## Desplegament a InfinityFree (Fase 6)

URL de producció: **https://ecotrade.ifree.page** (PHP 8.4, MySQL de InfinityFree, certificat SSL actiu i redirecció de HTTP a HTTPS).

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

El workflow [`deploy.yml`](.github/workflows/deploy.yml) s'activa quan el CI d'un `push` a `main` acaba en verd (o a mà des de `main` amb *Run workflow*). Desplega exactament el commit que ha passat el CI. Només es puja el paquet de producció (`php tools/empaquetar.php`, llista blanca de fitxers) i `config/config.php` es genera durant el desplegament; mai és al repositori.

### Secrets de GitHub necessaris (sense valors)

| Secret | Per a què |
|---|---|
| `FTP_SERVER`, `FTP_USERNAME`, `FTP_PASSWORD` | Pujada per FTP a `htdocs/` |
| `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS` | Es copien a `config/config.php` de producció |

### Posar en marxa o tornar a desplegar

1. Crear la BBDD a InfinityFree i importar `build/produccio.sql` al phpMyAdmin (es genera amb `php tools/generar-sql-produccio.php`: esquema + dades de demo, amb una contrasenya nova per a l'admin; no té `CREATE DATABASE` ni `USE`; el fitxer no es versiona).
2. Configurar els 7 secrets (`gh secret set NOM`).
3. Fer *push* a `main`, o a GitHub: *Actions > Deploy > Run workflow*.

Per esborrar els fitxers de benvinguda d'InfinityFree hi ha el workflow manual `neteja-benvinguda.yml` (llista `htdocs/` i només esborra els fitxers que se li indiquen).

### Limitacions de InfinityFree i com s'han resolt

| Limitació | Solució |
|---|---|
| Només GET i POST | PUT i DELETE s'envien com a POST amb `X-HTTP-Method-Override` (vegeu la secció següent) |
| Sistema anti-bots (desafiament JS amb cookie) | Frontend i API al mateix domini i l'API es crida amb rutes relatives; el navegador ja té la cookie. `curl` queda bloquejat; per verificar es fa servir un navegador real (Playwright) |
| Document root `htdocs/` | `src/` i `config/` dins `htdocs/` amb `Require all denied`; `database/` no es puja; el `.htaccess` també nega `.ftp-deploy-sync-state.json` |
| Sense Composer a producció | Autoloader PSR-4 propi (`src/autoload.php`) |
| Sense `mod_rewrite` explícit per a l'API | `public/api/.htaccess` envia `api/*` a `index.php` |
| Pujades FTP que de vegades deixen fitxers buits (observat: `src/Core/Config.php` amb 0 bytes) | `tools/verificar-ftp.php` compara la mida de cada fitxer després de la pujada i torna a pujar els que no coincideixen |

### Comptes de demostració

| Persona | Correu | Contrasenya |
|---|---|---|
| Laura Vila | laura@ecotrade.cat | Usuari-2026 |
| Marc Soler | marc@ecotrade.cat | Usuari-2026 |

El compte d'administració té una contrasenya pròpia que no es publica aquí (consta al document de lliurament).

### Verificació a producció

Fetes amb un navegador real (Playwright, mode *headless*); captures a [`docs/captures/produccio/`](docs/captures/produccio/): portada, `api/health` (BBDD connectada), inici de sessió, cicle complet de préstec i devolució entre dues persones, vista mòbil. `/src/`, `/config/`, `/config/config.php`, `/composer.json` i `/.ftp-deploy-sync-state.json` responen 403 i `/database/`, `/tests/` responen 404. La cookie de sessió surt `Secure`, `HttpOnly` i `SameSite=Lax`.

## PUT i DELETE a InfinityFree

El hosting només admet GET i POST. L'API té semàntica REST, però el client envia PUT i DELETE com a `POST` amb la capçalera `X-HTTP-Method-Override: PUT|DELETE`. `Request` la llegeix (només sobre POST) i el router usa el mètode real.

## Accessibilitat i qualitat (Fase 4)

L'informe amb les puntuacions de Lighthouse (accessibilitat, bones pràctiques i rendiment de cada vista), els contrastos calculats amb els colors reals i la revisió manual és a [`docs/accessibilitat.md`](docs/accessibilitat.md).

Errors globals al client: un 401 en qualsevol petició (sessió caducada o compte desactivat) porta a `#/login` amb l'avís «La teva sessió ha caducat» i, després d'iniciar sessió, es torna a la ruta original; un error de xarxa o un 503 mostren un missatge amb el botó «Torna-ho a provar»; les rutes inexistents mostren la vista 404. Els formularis avisen en sortir amb canvis sense desar.

## Tests, anàlisi estàtica i CI (Fase 5)

### Scripts de Composer

| Ordre | Què fa |
|---|---|
| `composer test` | PHPUnit complet: unitaris + integració |
| `composer test:unit` | Només `tests/Unit` (Services, Core i controllers amb DAO falsos en memòria; no necessita BBDD) |
| `composer test:integration` | Només `tests/Integration` (DAO MySQL i Services sobre la BBDD de proves) |
| `composer test:e2e` | Proves de punta a punta amb Playwright (`tests/e2e`) |
| `composer stan` | PHPStan, nivell 9, sense baseline |
| `composer lint` | `php -l` a tots els fitxers PHP |
| `composer check` | `lint` + `stan` + `test` + `test:e2e` |

### BBDD de proves

Els tests d'integració i els E2E fan servir una BBDD pròpia, `ecotrade_test`, que mai és la de desenvolupament. Es **recrea sola** (DROP + CREATE + `schema.sql` + `seed.sql`) abans de la suite; cada test d'integració s'executa dins d'una transacció (amb `SAVEPOINT` per a les transaccions dels DAO) que es desfà al final, i cada test E2E torna a partir del seed. Per seguretat, el nom de la BBDD ha d'acabar en `_test`.

1. Crea la BBDD i l'usuari de proves (un cop, com a `root`; l'usuari només té permisos sobre `ecotrade_test`):
   ```
   mysql -u root -p < database/test-user.sql
   ```
2. La configuració va per variables d'entorn (no es toca `config/config.php`). Si no les defineixes, es fan servir els valors per defecte de `tests/bootstrap.php`:

   | Variable | Per defecte |
   |---|---|
   | `ECOTRADE_DB_HOST` | `127.0.0.1` |
   | `ECOTRADE_DB_PORT` | `3306` |
   | `ECOTRADE_DB_NAME` | `ecotrade_test` |
   | `ECOTRADE_DB_USER` | `ecotrade_test` |
   | `ECOTRADE_DB_PASS` | `ecotrade_test_pw` (només per a la BBDD de proves) |

   `Core\Config` aplica aquestes variables per sobre de `config.php` (i funciona sense aquest fitxer), cosa que fa servir també el CI.

### Proves E2E

Python 3.11+ i Playwright (Chromium). Un cop:

```
python -m venv .venv-e2e
.venv-e2e/Scripts/python -m pip install -r tests/e2e/requirements.txt    # Linux/Mac: .venv-e2e/bin/python
.venv-e2e/Scripts/python -m playwright install chromium
```

`composer test:e2e` arrenca `php -S` amb `dev-router.php` sobre `ecotrade_test`, executa els escenaris (login correcte i incorrecte, escenari 1 i 2 de la Fase I, eliminar amb modal, ruta protegida, vista a 375 px sense scroll horitzontal) i deixa les captures dels passos clau a [`docs/captures/`](docs/captures/). Les captures porten la data del dia en què s'han generat.

### Cobertura

Amb l'extensió `pcov` (o Xdebug) carregada: `vendor/bin/phpunit --coverage-text`. El CI la calcula amb pcov i la mostra al resum del job.

### Integració contínua

[`.github/workflows/ci.yml`](.github/workflows/ci.yml) s'executa a cada `push` i `pull request`, amb PHP 8.4 i un servei MariaDB:

- **PHP**: `composer lint`, PHPStan (nivell 9), PHPUnit (unit + integració) amb cobertura (resum al job i informe com a artefacte).
- **E2E**: Playwright amb Chromium; les captures i l'informe HTML/JUnit es pugen com a artefactes.

El CI s'executa amb PHP 8.4, la versió que té InfinityFree (8.4.29 en comprovar-ho; `composer.json` demana PHP >= 8.2). La branca `main` està protegida: només s'hi arriba amb un pull request amb el CI en verd.
