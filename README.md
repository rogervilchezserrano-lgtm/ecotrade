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
| Persones usuàries | marc@, laia@, pau@, aina@ `ecotrade.cat` | Usuari-2026 |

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
