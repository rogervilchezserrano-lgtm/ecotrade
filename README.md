# EcoTrade

Plataforma web gratuïta per prestar i intercanviar recursos (eines, material esportiu, electrònica, llibres...) dins d'una comunitat. Projecte 2, Fase II de l'assignatura 104740 (UAB). Autors: Víctor Peralta i Roger Vilchez.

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
├── api/index.php, api/.htaccess     <- public/api/
├── src/        (+ .htaccess "Require all denied")
├── config/     (+ .htaccess "Require all denied"; config.php el genera el CI)
└── database/   (+ .htaccess "Require all denied")
```

`public/api/index.php` detecta l'arrel del projecte: si existeix `src/` dos nivells per sobre (local) l'usa; si no, usa `htdocs/`. El mateix codi funciona en local i a InfinityFree.

## PUT i DELETE a InfinityFree

El hosting només admet GET i POST. L'API té semàntica REST, però el client envia PUT i DELETE com a `POST` amb la capçalera `X-HTTP-Method-Override: PUT|DELETE`. `Request` la llegeix (només sobre POST) i el router usa el mètode real.

## Accessibilitat i qualitat (Fase 4)

L'informe amb les puntuacions de Lighthouse (accessibilitat, bones pràctiques i rendiment de cada vista), els contrastos calculats amb els colors reals i la revisió manual és a [`docs/accessibilitat.md`](docs/accessibilitat.md).

Errors globals al client: un 401 en qualsevol petició (sessió caducada o compte desactivat) porta a `#/login` amb l'avís «La teva sessió ha caducat» i, després d'iniciar sessió, es torna a la ruta original; un error de xarxa o un 503 mostren un missatge amb el botó «Torna-ho a provar»; les rutes inexistents mostren la vista 404. Els formularis avisen en sortir amb canvis sense desar.
