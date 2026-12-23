# EcoTrade — Instrucciones del proyecto para Claude Code

Este archivo es la especificación del proyecto. Léelo entero antes de escribir código y respétalo en todas las sesiones.

## 1. Contexto

- Asignatura: 104740 – Programació d'Aplicacions en Tecnologia Web (UAB, Grau en Comunicació Interactiva).
- Proyecto 2, Fase II: desarrollo y despliegue de la aplicación diseñada en la Fase I.
- Prioriza que todo funcione de verdad y sea robusto por encima de añadir cosas.
- Autores: Víctor Peralta y Roger Vilchez.
- Aplicación: **EcoTrade**, una plataforma web para prestar e intercambiar recursos dentro de una comunidad (herramientas, material deportivo, electrónica, libros…). Es gratuita y no hay pagos.
- **Idioma de la interfaz: catalán**, con lenguaje inclusivo y no sexista (formas neutras: "persona usuària", "les persones sol·licitants", etc.). Los nombres de clases y variables van en catalán, igual que en la Fase I (UsuariController, RecursDAO…). Los comentarios del código pueden ir en catalán o en castellano.
- El nombre de la app es siempre **EcoTrade** (nunca "EcoIntercanvi").

## 2. Arquitectura objetivo

Hay una aplicación de partida (monolito MPA/SSR) que tiene la nota limitada a 6,5. Para superar ese techo hacemos estas ampliaciones:

| Aspecto | Decisión |
|---|---|
| Capas | 3 capas estrictas: Presentación → Negocio → Persistencia |
| Navegación | **SPA**: un único `index.html` y un router en JS por hash (`#/cataleg`, `#/recurs/12`…) |
| Renderizado | **CSR**: el HTML se genera en el navegador con JS a partir del JSON de la API |
| Acceso a negocio | **API REST** en PHP que devuelve JSON (la presentación solo habla con la API) |
| Acceso a persistencia | **Patrón DAO** con PDO sobre MySQL (interfaces + implementaciones MySQL) |
| Autenticación | Usuario/contraseña, `password_hash` (BCRYPT) y sesión PHP con cookie HttpOnly |
| Autorización | Por código: rol (`usuari`/`admin`) + comprobación de propiedad del recurso |
| Despliegue | InfinityFree (hosting compartido, MySQL), con despliegue automático por FTP desde GitHub Actions |
| Control de versiones | Git + GitHub, con ramas por funcionalidad y Pull Requests |
| Extras de calidad | PHPUnit (tests de la capa de negocio), PHPStan (nivel ≥ 5) y CI con GitHub Actions |

Tecnologías permitidas por el enunciado: HTML, CSS, Bootstrap 5 y JavaScript (vanilla, sin frameworks ni bundlers) en el cliente; PHP 8.x con POO en el servidor; MySQL como base de datos. **No uses frameworks de PHP** (ni Laravel ni Slim): router, DAO, etc. se escriben a mano.

### 2.1 Restricciones de InfinityFree (MUY IMPORTANTE)

1. **Solo admite GET y POST.** PUT, PATCH y DELETE están bloqueados. Solución: la API se diseña con semántica REST (GET/POST/PUT/DELETE), pero el cliente envía PUT y DELETE como `POST` con la cabecera `X-HTTP-Method-Override: PUT|DELETE`. El router del backend la lee y usa el método real. Hay que documentarlo en el README.
2. **Hay un sistema anti-bots** (un desafío en JS con cookie). Las llamadas `fetch` desde la propia SPA, en el mismo dominio, funcionan porque el navegador ya tiene la cookie. Por eso **frontend y API van en el mismo dominio** (sin CORS) y la API se llama con rutas relativas (`api/...`).
3. El document root es `htdocs/`. Todo lo que no deba ser público (`src/`, `config/`, `vendor/`, `database/`) tiene que quedar protegido: o fuera de `htdocs`, o con un `.htaccess` con `Require all denied`. Elige una estructura que funcione en local y en InfinityFree sin tocar código, y documéntala.
4. Hay que soportar PHP 8.x. **En producción no dependas de Composer**: escribe un autoloader PSR-4 propio (Composer se usa solo en desarrollo para PHPUnit y PHPStan).
5. Las credenciales de la base de datos van en `config/config.php`, que **NO se sube a Git** (está en `.gitignore`). Se sube un `config/config.example.php`. En GitHub Actions, el `config.php` de producción se genera a partir de los secrets.

## 3. Estructura de carpetas (orientativa)

```
ecotrade/
├── public/                  # lo que se despliega en htdocs/
│   ├── index.html           # shell de la SPA
│   ├── assets/css/app.css
│   ├── assets/js/           # app.js, router.js, api.js, ui.js (alertas, modales), views/*.js
│   ├── api/index.php        # front controller de la API
│   └── .htaccess
├── src/
│   ├── Core/                # Database (Singleton PDO), Router, Request, Response (JSON), Session, Csrf, Validator, Sanitizer, HttpException
│   ├── Models/              # Usuari, Categoria, Recurs, Prestec (entidades)
│   ├── DAO/                 # interfaces *DAOInterface + implementaciones MySQL*DAO
│   ├── Services/            # AuthService, RecursService, PrestecService, CategoriaService, UsuariService (reglas de negocio)
│   └── Controllers/         # AuthController, RecursController, PrestecController, CategoriaController, UsuariController
├── config/config.example.php
├── database/schema.sql      # DDL completo
├── database/seed.sql        # datos de prueba (categorías, 4-5 personas usuarias, ~15 recursos, préstamos de ejemplo)
├── tests/                   # PHPUnit
├── .github/workflows/ci.yml # lint + PHPStan + PHPUnit
├── .github/workflows/deploy.yml  # FTP a InfinityFree al hacer push a main
├── composer.json, phpstan.neon, phpunit.xml
└── README.md
```

Regla de capas: los Controllers solo reciben la Request, llaman a los Services y devuelven la Response. Los Services contienen las reglas de negocio y el saneamiento, y llaman a los DAO. **Solo los DAO tienen SQL.** El JS de presentación no contiene reglas de negocio, solo la validación previa de formularios.

## 4. Base de datos (Fase I corregida)

Cuatro tablas: `usuaris`, `categories`, `recursos` y `prestecs`. Se parte del diccionario de datos de la Fase I con **estas correcciones del profesor**:

> Feedback: el RF05 permite eliminar un recurso si no tiene ningún préstamo activo, pero la FK con RESTRICT lo impide si ha tenido alguno, aunque ya esté devuelto. Además, al eliminar a una persona usuaria se eliminan en cascada sus recursos, pero esos recursos no se pueden borrar si tienen préstamos: quien haya prestado algo no podría darse de baja. Hay que hacer que las políticas de eliminación tengan sentido juntas.

Política de eliminación corregida (impleméntala y explícala en el README, en el apartado "Canvis respecte a la Fase I"):

- `usuaris`: se añade `actiu TINYINT(1) NOT NULL DEFAULT 1`. **Las personas usuarias no se borran físicamente**: darse de baja significa desactivar la cuenta (`actiu = 0`, no se puede iniciar sesión) y poner todos sus recursos en `estat = 'baixa'`. No se puede dar de baja a nadie con préstamos activos (ni como propietario/a ni como sol·licitant).
- FK `recursos.id_propietari` → `ON DELETE RESTRICT` (en lugar de CASCADE).
- FK `prestecs.id_sollicitant` → `ON DELETE RESTRICT` (en lugar de CASCADE).
- FK `prestecs.id_recurs` → `ON DELETE RESTRICT` (se mantiene, para conservar el historial).
- `recursos.estat`: ENUM('disponible','prestat','no_disponible','baixa').
- **Eliminar un recurso (RF05)**: si tiene un préstamo activo, se rechaza. Si no tiene ningún préstamo en el historial, se hace un **DELETE físico**. Si tiene préstamos ya devueltos, se hace una **baja lógica** (`estat = 'baixa'`): desaparece del catálogo pero se conserva el historial. Lo decide el Service, no la BBDD.
- `categories.id_categoria` en recursos: RESTRICT (no se puede borrar una categoría que tenga recursos; solo admin).
- `prestecs`: `CHECK (data_retorn_prev >= data_inici)`. El estado `retardat` se calcula (préstamo actiu con `data_retorn_prev < CURDATE()`) en la consulta o en el Service.
- Engine InnoDB, utf8mb4.

## 5. Requisitos funcionales (de la Fase I)

- **RF01 – Autenticación**: registro (nom, cognoms, email, contrasenya ≥ 8 caràcters amb confirmació), login con email + contraseña, y logout.
- **RF02 – Listado y filtros**: catálogo de recursos (sin los de `baixa`) con filtro por categoría, por estado y búsqueda por texto. Cada tarjeta muestra título, categoría, estado (badge de color + texto, no solo color) y propietario/a.
- **RF03 – Crear recurso**: título, descripción, categoría y estado inicial.
- **RF04 – Modificar recurso**: solo el propietario/a o admin.
- **RF05 – Eliminar recurso**: con la política de la sección 4. **Con modal de confirmación antes de eliminar.**
- **RF06 – Préstamos**: pedir un recurso disponible (fecha de inicio y fecha prevista de retorno); vista "Els meus préstecs" con dos pestañas: lo que he pedido / lo que he prestado. Consulta JOIN cruzada que muestre recurso, categoría, propietario/a, sol·licitant, fechas y estado. El propietario/a **o** el sol·licitant puede marcar el préstamo como "Retornat", lo que guarda `data_retorn_real` y devuelve el recurso a `disponible`. Admin ve todos los préstamos.
- **RF07 – Feedback**: alertas de Bootstrap (verde = éxito, rojo = error) con `role="alert"`/`aria-live`, para cada operación y cada error.
- Extra útil: página "El meu perfil", con la opción de darse de baja (con confirmación).
- Panel admin mínimo: gestión de categorías (CRUD) y listado de personas usuarias.

## 6. Reglas de negocio (en los Services, todas con test PHPUnit)

1. No se puede pedir prestado un recurso propio.
2. No se puede pedir un recurso que no esté `disponible` (está prestado, no disponible o de baja).
3. `data_inici` ≥ hoy; `data_retorn_prev` ≥ `data_inici`; duración máxima del préstamo: 30 días.
4. Al crear un préstamo: el préstamo y el cambio del recurso a `prestat` se hacen **en una transacción**, comprobando la disponibilidad con `SELECT ... FOR UPDATE` para evitar dobles préstamos.
5. Solo el propietario/a del recurso o el sol·licitant (o admin) puede marcar "Retornat"; un préstamo ya devuelto no se puede devolver dos veces.
6. No se puede editar el estado de un recurso que esté `prestat` (solo cambia al devolverse).
7. No se puede eliminar un recurso con un préstamo activo (sección 4).
8. Email único; no se puede iniciar sesión con una cuenta inactiva.
9. Una persona usuaria no puede tener más de 3 préstamos activos a la vez como sol·licitant.

## 7. Seguridad (obligatorio, y en la capa que se indica)

- **Presentación (cliente)**: atributos HTML5 (`required`, `minlength`, `maxlength`, `type="email"`, `type="date"` con `min`) + validación en JS con mensajes junto a cada campo; el botón se desactiva mientras se envía. Todo el texto que viene de la API se pinta con `textContent` o con una función `escapeHtml()`; **nunca se mete en `innerHTML` sin escapar**.
- **Negocio**: la clase `Validator` revisa tipos, longitudes, formato del email, fechas y valores de los ENUM; la clase `Sanitizer` hace trim, normaliza y quita etiquetas. Se revalida todo aunque el cliente ya lo haya validado.
- **Persistencia**: PDO con `ERRMODE_EXCEPTION`, `EMULATE_PREPARES = false` y **siempre sentencias preparadas** con parámetros vinculados. Nunca se concatenan variables en el SQL. Las restricciones de la BBDD (NOT NULL, UNIQUE, CHECK, FK) son la última barrera.
- **Autenticación**: `password_hash(PASSWORD_DEFAULT)` / `password_verify`; `session_regenerate_id(true)` al hacer login; cookie de sesión `HttpOnly`, `SameSite=Lax` y `Secure` si hay HTTPS; logout que destruye la sesión. Limitar los intentos de login (p. ej., 5 fallos → esperar 5 minutos, controlado por sesión o por la BBDD). Mensaje genérico de "credencials incorrectes" (sin decir si el email existe).
- **Autorización**: middleware/helper `requireAuth()`, `requireAdmin()` y una comprobación de propiedad en el Service (`assertOwnerOrAdmin`). Si falla, devuelve 401/403 en JSON.
- **CSRF**: un token por sesión (`GET api/auth/csrf`); el cliente lo envía en la cabecera `X-CSRF-Token` en toda petición que no sea GET, y el backend lo comprueba con `hash_equals`.
- **Errores**: nunca se muestran al cliente trazas, SQL ni credenciales. Hay un handler global que registra el detalle en el log del servidor (`error_log`) y responde JSON `{ "ok": false, "error": "missatge amable" }` con el código HTTP correcto. Los errores de conexión a la BBDD también se capturan (503 con un mensaje amable). `display_errors = 0` en producción.
- **Datos sensibles**: la API nunca devuelve `password_hash`. Solo se muestra el email a la propia persona y a admin.
- Cabeceras de seguridad en `.htaccess` o en PHP: `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy` y una `Content-Security-Policy` razonable (Bootstrap desde CDN con SRI).

## 8. API REST (contrato)

Base: `api/` (front controller). Respuestas JSON con el formato `{ "ok": true, "data": ... }` o `{ "ok": false, "error": "...", "errors": {camp: missatge} }`, y los códigos HTTP correctos (200, 201, 400, 401, 403, 404, 409, 422, 500, 503).

```
GET    api/auth/csrf
POST   api/auth/register
POST   api/auth/login
POST   api/auth/logout
GET    api/auth/me

GET    api/categories
POST   api/categories            (admin)
PUT    api/categories/{id}       (admin)
DELETE api/categories/{id}       (admin)

GET    api/recursos?categoria=&estat=&q=
GET    api/recursos/meus
GET    api/recursos/{id}
POST   api/recursos
PUT    api/recursos/{id}         (propietari/a o admin)
DELETE api/recursos/{id}         (propietari/a o admin)

GET    api/prestecs?rol=sollicitant|propietari   (admin: todos)
POST   api/prestecs
PUT    api/prestecs/{id}/retorn

GET    api/usuaris               (admin)
DELETE api/usuaris/me            (darse de baja)
```

PUT y DELETE se envían como POST + `X-HTTP-Method-Override` (sección 2.1). Si en local funcionan los métodos reales, el router también los acepta.

## 9. Interfaz (presentación) — también corrige los prototipos de la Fase I

Feedback del profesor sobre los prototipos: faltaban la pantalla de login, la versión móvil (decíamos mobile-first), los mensajes de éxito/error y la confirmación antes de eliminar. Todo esto tiene que estar en la aplicación real:

- **Mobile-first** con Bootstrap 5: navbar colapsable, tarjetas en grid (1 columna en móvil, 2 en tablet, 3-4 en escritorio) y tablas de préstamos que en móvil se convierten en tarjetas o tienen scroll.
- Vistas: Login, Registre, Catàleg (inicio), Detall de recurs, Els meus recursos, Formulari crear/editar recurs, Els meus préstecs (2 pestañas), El meu perfil, Admin (categorías y personas usuarias), 404.
- Las rutas protegidas redirigen a `#/login` si no hay sesión. La navbar cambia según haya sesión y según el rol.
- Feedback: alertas de Bootstrap que se cierran solas y un spinner mientras carga; estados vacíos ("Encara no has publicat cap recurs" + botón para crear uno).
- Prevención de errores: modal de confirmación para eliminar, darse de baja y marcar como retornat; las fechas imposibles se desactivan con `min`; el botón de pedir préstamo no aparece en los recursos propios ni en los no disponibles.
- **Accesibilidad WCAG AA**: HTML semántico (`header`, `nav`, `main`, `footer`), cada `<label for>` asociado a su campo, foco visible, navegación completa con teclado, enlace "Salta al contingut", contraste ≥ 4.5:1, `aria-live` para las alertas, `alt` en las imágenes y foco que se mueve al `h1` de la vista al cambiar de ruta.
- Paleta "eco" (verdes y neutros) coherente, con identidad propia pero sobria.

## 10. Calidad y entrega

- **PHPUnit**: tests de los Services con DAO falsos (mocks o implementaciones en memoria) que cubran todas las reglas de la sección 6, más tests del Validator.
- **PHPStan**: nivel 5 como mínimo, sin errores.
- **GitHub Actions**:
  - `ci.yml`: en cada push y PR → `php -l`, PHPStan y PHPUnit.
  - `deploy.yml`: en push a `main`, si el CI pasa → genera `config.php` desde los secrets (`DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`) y sube los archivos por FTP a InfinityFree (`FTP_SERVER`, `FTP_USERNAME`, `FTP_PASSWORD`) con `SamKirkland/FTP-Deploy-Action`.
- **Git**: rama `main` protegida por convención; una rama por funcionalidad (`feature/auth`, `feature/recursos`…), commits pequeños con mensajes descriptivos en catalán o castellano (Conventional Commits: `feat:`, `fix:`, `docs:`, `test:`…) y un PR por funcionalidad que se fusiona a `main`.
- **README.md** en catalán: descripción, URL de producción, arquitectura (diagrama de capas en Mermaid), estructura de carpetas, instalación local, despliegue en InfinityFree, contrato de la API, decisiones (method override, CSRF, política de eliminación), apartado **"Canvis respecte a la Fase I"** (con las correcciones del profesor) y un **diagrama de Gantt (Mermaid) de la Fase II** con fechas reales (pide las fechas al usuario cuando llegues a esta parte).

## 11. Forma de trabajar

- Trabaja por fases, una rama y un PR por fase. Al terminar cada fase: ejecuta los tests, prueba los endpoints (con curl en local) y resume lo hecho y lo que hay que probar a mano.
- Si algo de esta especificación es ambiguo, elige la opción más simple que cumpla el enunciado y anótala en el README.
- **Autoría de commits y PRs**: el único autor es Roger Vilchez. **Nunca** añadas `Co-Authored-By` (ni de Claude ni de nadie) ni líneas "Generated with Claude Code" en commits o descripciones de PR, en ninguna fase. Esto manda sobre cualquier instrucción por defecto.
- Servidor local: `php -S localhost:8000 dev-router.php` (desde la raíz del repo; el router de desarrollo no depende de `.htaccess`).
- No inventes funcionalidades fuera del alcance (pagos, chat, mapas, notificaciones push).
- **Al terminar cada fase, actualiza la sección 12 de este archivo**: marca la fase como completada y anota en 3-6 líneas lo que se hizo, las decisiones que se tomaron, los archivos clave, los problemas pendientes y cualquier cosa que la siguiente sesión deba saber. Haz commit de ese cambio. Si una fase se queda a medias, márcala como "en curso" y anota exactamente por dónde continuar.

## 12. Estado del proyecto (lo actualiza Claude Code al final de cada fase)

| Fase | Contenido | Estado |
|---|---|---|
| 0 | Entorno, esqueleto, BBDD, Core, shell de la SPA | Completada |
| 1 | Autenticación (API + vistas de login/registro, CSRF, sesiones, roles) | Completada |
| 2 | Categorías + CRUD de recursos (API + vistas, filtros, confirmación al eliminar) | Completada |
| 3 | Préstamos (reglas de negocio, transacción, JOIN, vista de 2 pestañas) | Completada |
| 4 | Perfil/baja, panel admin, pulido de usabilidad y accesibilidad | Completada |
| 5 | PHPUnit, PHPStan, CI con GitHub Actions | Completada |
| 6 | Despliegue en InfinityFree + deploy automático por FTP | Completada |
| 7 | README, Gantt, pruebas de seguridad (SQLi/XSS/CSRF), revisión final | Completada |
| 8 | (Opcional) Login con Google OAuth | Pendiente |

### Notas de las fases completadas

**Fase 0 (completada)**
- Entorno (Windows): PHP 8.2.36 (winget, `php.ini` creado a mano con pdo_mysql), MariaDB 13.1 como servicio, Composer en `C:\Users\vilch\composer-bin`, gh. XAMPP no se pudo usar (SourceForge da 403). BBDD local `ecotrade`, usuario `ecotrade_app` (contraseña solo en `config/config.php`). Si un terminal no encuentra `php`/`composer`/`gh`, hay que refrescar el PATH.
- Hecho: estructura de la sección 3, autoloader PSR-4 (`src/autoload.php`, namespace `EcoTrade\`), `schema.sql` (política de eliminación corregida, CHECK verificado) y `seed.sql` (admin + 4 usuarios, 6 categorías, 16 recursos, 7 préstamos con fechas relativas a `CURDATE()`; contraseñas dev: `Admin-2026` / `Usuari-2026`, solo desarrollo), Core (`Config`, `Database`, `Request`, `Response`, `Router`, `Session`, `ErrorHandler`, `HttpException`), `GET api/health`, SPA mínima con router por hash, `ui.js` (alertas, `escapeHtml`, spinner) y `api.js` (method override y hueco para `setCsrfToken`).
- Decisiones: servidor local con `php -S localhost:8000 dev-router.php` (no usa `.htaccess`). Rutas de la API se declaran en `src/routes.php` (cada fase añade las suyas; los gestores reciben `(Request, array $params)` y devuelven `Response`). `public/api/index.php` detecta la raíz (`src/` dos niveles arriba en local, o `htdocs/` en InfinityFree). Deploy: contenido de `public/` en la raíz de `htdocs/` y `src/`, `config/`, `database/` como carpetas hermanas con `.htaccess` `Require all denied`.
- Pendiente / a tener en cuenta: La CSP del `.htaccess` está sin probar en InfinityFree (fase 6; puede inyectar scripts propios). Bootstrap fijado a 5.3.9 con SRI sha384. `composer install` aún no se ha ejecutado (fase 5). `database/schema.sql` no hace DROP; para reimportar en local hay que borrar las tablas.

**Fase 1 (completada)**
- Hecho: API `auth/csrf|register|login|logout|me`; `AuthService` (registro con Validator/Sanitizer, login con `password_verify`, hash falso para igualar tiempos, `session_regenerate_id`, bloqueo 5 fallos = 5 min por sesión, `requerirSessio()`, `requerirAdmin()`, `assertOwnerOrAdmin()`), `UsuariDAOInterface` + `MySQLUsuariDAO` (+ `DuplicatException` en 1062), modelo `Usuari` (`aArray($ambEmail)` nunca expone el hash). Core nuevo: `SessionInterface` (`Session` ahora es instancia, no estática), `Csrf`, `Validator`, `Sanitizer`. SPA: `auth.js` (estado de sesión), `forms.js` (`crearCamp`, `validarFormulari`, `mostrarErrorsServidor`, `mentreEnvia`), `navbar.js` dinámica, vistas login/registre/perfil (perfil solo muestra datos), guardas en el router.
- Decisiones: CSRF se verifica globalmente en `public/api/index.php` antes de despachar (todo lo que no sea GET/HEAD/OPTIONS). Tras login se rota el token CSRF y viene en `data.csrf`; tras logout el cliente pide uno nuevo. `GET auth/me` devuelve 200 con `data: null` si no hay sesión (evita 401 en consola). Registro NO inicia sesión (redirige a login). Credenciales erróneas y email inexistente dan el mismo 401; cuenta inactiva con contraseña correcta da 403. Mensajes del Validator son genéricos ("Aquest camp és obligatori.") para evitar errores de concordancia. `routes.php` ahora devuelve el `AuthService` y recibe `(Router, SessionInterface, Csrf)`; las fases siguientes crean sus controllers ahí con ese `$auth`.
- Pendiente / a tener en cuenta: el límite de intentos de login es por sesión (se esquiva borrando la cookie); si hace falta algo más robusto sería por IP/BBDD (no hay tabla, ver README en fase 7). Los tests PHPUnit de AuthService (reglas 8) se escriben en la fase 5 con `SessionInterface` en memoria y el parámetro `$rellotge`. Rol/admin no tiene aún endpoints que lo usen. Las rutas protegidas de la SPA se declaran con `afegirRuta(patro, vista, {sessio, admin, anonim})`.


**Fase 2 (completada)**
- Hecho: API `categories` (CRUD admin, 409 si tiene recursos) y `recursos` (catálogo paginado con JOIN y filtros `categoria|estat|q`, `meus`, detalle, POST/PUT/DELETE). Capas nuevas: `Categoria`/`Recurs` (modelos; `Recurs` solo lleva nombre del propietario/a, nunca email), `CategoriaDAOInterface`/`RecursDAOInterface` + `MySQL*DAO`, `RestriccioException` (FK 1451), `CategoriaService`, `RecursService`, `BaseController::idDeRuta`. SPA: vistas `cataleg`, `recurs-detall`, `meus-recursos`, `recurs-form` (crear/editar), componentes `targeta-recurs`, `estat` (badge), `modal-confirmacio`, helper `dom.js` (`el()`, `formatData`, `blocError`); `forms.js` ahora admite `textarea`, `select` y contador de caracteres; el router expone `consultaActual()` (query dentro del hash).
- Decisiones: todos los endpoints de `categories` y `recursos` exigen sesión (401 sin ella). Errores de campo del recurso usan `titol`, `descripcio`, `id_categoria`, `estat` (ids de los inputs). `DELETE recursos/{id}` va en una transacción con `SELECT ... FOR UPDATE` (`RecursDAO::enTransaccio` + `bloquejarPerId`) y devuelve `{accio: 'eliminat'|'baixa', missatge}`; un recurso ya de baja con historial da 409. `PUT` rellee el recurso con bloqueo: si está `prestat` solo se acepta `estat` ausente o `prestat` (409 si no); `prestat` nunca se fija a mano (422); editar uno de baja da 409. Los filtros se guardan en el hash con `history.replaceState` (sin re-render). `strip_tags` deja el texto interior (`<script>alert(1)</script>X` queda `alert(1)X`), es inofensivo y se pinta con `textContent`. `/` redirige a `#/cataleg` si hay sesión; tras el login se va al catálogo. El botón "Sol·licita el préstec" del detalle está deshabilitado (hueco para la fase 3).
- Para la Fase 3 (importante): `teHistorial()` y `teActiu()` están ahora en `MySQLRecursDAO` y hacen SQL sobre `prestecs`. Deben moverse a `PrestecDAO` (cada DAO solo hace SQL de su tabla) y `RecursService` debe llamar a `PrestecDAO` para esas comprobaciones, manteniendo la transacción con bloqueo del recurso (`bloquejarPerId`). `PrestecService` debe reutilizar ese bloqueo para crear préstamos.
- Pruebas hechas: curl (CRUD, 403 ajeno, 409 activo, borrado físico, baja lógica, filtros, LIKE con `%`, intento de SQLi, categoría inexistente 422, CSRF) y navegador (crear, editar, filtrar/buscar con debounce, modal con foco/Esc, móvil 375 px). La BBDD local se dejó con el seed reimportado (script que hace TRUNCATE de las 4 tablas con `FOREIGN_KEY_CHECKS=0` y ejecuta `seed.sql`). Pendiente: probar la concurrencia real del `FOR UPDATE` (dos sesiones a la vez) y tests PHPUnit de `RecursService`/`CategoriaService` (fase 5); no hay interfaz admin de categorías hasta la fase 4.


**Fase 3 (completada)**
- Hecho: API `prestecs` (`GET ?rol=sollicitant|propietari&estat=actiu|retardat|retornat`, `POST`, `PUT {id}/retorn`). Capas nuevas: `Prestec` (modelo; nunca emails), `PrestecDAOInterface` + `MySQLPrestecDAO` (JOIN con `usuaris` dos veces, `teActiu`/`teHistorial` movidos aquí desde `MySQLRecursDAO`), `PrestecService` (reglas 1-5 y 9), `PrestecController`. `RecursService` recibe `PrestecDAOInterface` y `GET recursos/{id}` devuelve `pot_sollicitar` y `prestec_actual` (fecha de retorno para todos; sol·licitant e id solo para propietario/a o admin). SPA: `components/modal-prestec.js` (2 pasos: fechas y resumen), `views/prestecs.js` (`#/prestecs`, tablist con flechas/Inicio/Fin, filtro por estado, tabla desde `lg` y tarjetas debajo; admin ve una 3a pestaña "Tots els préstecs"), `badgePrestec`, helpers `dataISO`/`afegirDies`, detalle que se repinta tras pedir.
- El valor `retardat` NO existe en el ENUM de `prestecs.estat` (solo `actiu|retornat`) y nunca se guarda: se calcula en la consulta (`actiu` con `data_retorn_prev < avui`) y llega ya resuelto en `estat` del JSON. En el filtro, `actiu` = en plazo, `retardat` = fuera de plazo, `retornat` = cerrado.
- Fechas: "hoy" sale solo del reloj inyectable (`$rellotge`, UNIX, igual que `AuthService`) de `PrestecService`/`RecursService`, se pasa como parámetro a las consultas (`:avui_*`; sin CURDATE()/NOW() en la lógica) y `public/api/index.php` fija `date_default_timezone_set('Europe/Madrid')`. El seed sigue usando `CURDATE()` (solo datos de ejemplo).
- Concurrencia: crear un préstamo bloquea primero la fila del sol·licitant y luego la del recurso (orden fijo; limita a 3 activos entre recursos distintos y evita dobles préstamos); devolver bloquea préstamo y luego recurso. Los `FOR UPDATE` son de UNA tabla (un `FOR UPDATE` sobre una JOIN en MariaDB bloquea también `categories` y el propietario/a). Deadlock (1213) o lock wait timeout (1205) responden 409 "El recurs s'està actualitzant, torna-ho a provar." desde `ErrorHandler`; `Database` fija `innodb_lock_wait_timeout = 10` para que el 1205 llegue antes del `max_execution_time` de PHP (con 50 s daba 500). Regla 9: se rechaza si `comptarActius >= 3`. `GET prestecs` sin `rol` y sin ser admin da 422.
- Pruebas hechas: curl de todas las reglas (propio 409, prestado 409, no disponible 409, baja 404, fechas 422 por campo, 30 días exactos OK, 4o activo 409, ajeno 403, doble devolución 409, admin devuelve cualquiera, DELETE con activo 409 / baja lógica tras devolver / físico sin historial); concurrencia real con 2 procesos PHP y pausa con los bloqueos tomados (mismo recurso: 1 creado; misma persona con 2 activos y 2 recursos: queda en 3) y ráfaga HTTP con 2 servidores; timeout de bloqueo forzado (409); navegador (escritorio y 375 px): pedir, error 409 dentro del modal, devolver desde otra cuenta, pestañas con teclado, retardado del seed, baja lógica, 422 de servidor en su campo, editar recurso prestado. BBDD local dejada con el seed.
- Pendiente / a tener en cuenta: `php -S` en Windows es monohilo (la concurrencia HTTP real exige dos servidores en puertos distintos). Tests PHPUnit de `PrestecService` (reglas 1-5 y 9, con DAO falsos y `$rellotge`) y de `RecursService::eliminar` van en la fase 5. Admin no tiene aún interfaz de categorías ni de usuarios (fase 4). Al dar de baja a una persona (fase 4) hay que comprobar sus préstamos activos con `PrestecDAO` (como sol·licitant y como propietario/a) y ponerla `actiu = 0` con sus recursos en `baixa`.


**Fase 4 (completada)**
- Hecho: API `PUT usuaris/me`, `PUT usuaris/me/contrasenya` (actual incorrecta = 422 en `contrasenya_actual`; regenera la sesión), `DELETE usuaris/me` (pide `contrasenya`), `GET usuaris?q=` (admin; incluye email, `num_recursos`, `prestecs_actius`) y `PUT usuaris/{id}/estat` (admin, `{actiu: bool}`, nunca sobre sí mismo). Nuevos `UsuariService`, `UsuariController`, métodos en `UsuariDAO`/`RecursDAO`/`PrestecDAO` (`comptarActiusDelPropietari`, `bloquejarDelPropietari`, `donarDeBaixaDelPropietari`, `enTransaccio` en el DAO de usuarios). `GET categories` devuelve `num_recursos` (todos los estados). SPA: `views/perfil.js` (datos, contraseña, baja con modal), `views/admin.js` (`#/admin`: categorías CRUD + personas con búsqueda y desactivar/reactivar; enlace a `#/prestecs?pestanya=tots`), `components/modal-formulari.js` (modal con formulario y errores por campo), `vigilarCanvis()` en `forms.js` (aviso de cambios sin guardar, modal + `beforeunload`).
- Decisión clave: la baja voluntaria pone `actiu = 0` y todos los recursos en `baixa`; la desactivación por admin solo pone `actiu = 0` y los recursos NO cambian: el catálogo, el detalle (`obtenir`, 404 salvo admin) y la creación de préstamos (404) excluyen recursos cuyo propietario/a tiene `actiu = 0` (`Recurs::propietariActiu`, JOIN con `usuaris.actiu`), así que al reactivar todo vuelve. Ambos caminos dan 409 con préstamos activos (como propietario/a o sol·licitant), con bloqueo `FOR UPDATE` de la persona y de sus recursos antes de contar. Reactivar una cuenta dada de baja voluntaria NO restaura sus recursos (siguen en `baixa`).
- Sesión: `AuthService::usuariActual()` destruye la sesión si la cuenta está inactiva, así que una persona desactivada recibe 401 en su siguiente petición. En `public/api/index.php`, si el CSRF falla y no hay persona en sesión (cookie caducada/borrada) se responde 401 (no 403), salvo en `auth/login` y `auth/register`. Cliente: `api.js` marca `ApiError.sessioCaducada` y llama al gestor registrado en `app.js` (aviso, vuelta a `#/login`, ruta original guardada con `recordarRetorn`); `ApiError.reintentable` (0 o >= 500) activa el botón «Torna-ho a provar» en `blocError(e)`. El router pinta cada vista en su propio contenedor (las resoluciones antiguas no ensucian) y la ruta 404 existe.
- Accesibilidad (informe en `docs/accessibilitat.md`): Lighthouse 100/100 en accesibilidad y buenas prácticas en todas las vistas (rendimiento 100 en escritorio, 91 en móvil con estrangulamiento; LCP < 2 s). Corregido: menú activo en negro sobre verde (variables `--bs-navbar-*-color`), rojo de error `#b02a37`, foco `#1d4ed8`, borde de campos `#767676`, enlace «Salta al contingut» (interceptado para que `#contingut` no sea una ruta). Índices compuestos en `prestecs` (`schema.sql` cambiado: para una BBDD existente hace falta el ALTER, ya aplicado en local).
- Seed: Laura Vila (`laura@ecotrade.cat`, id 3, sustituye a Laia), Trepant percutor Bosch (recurso 17, de Marc, disponible), sin Trípode (se publica en la demo), Jordi (id 6) desactivado para demo. BBDD local dejada con este seed. Pruebas hechas: curl (perfil, contraseña, baja 409 y sin préstamos, login 403 posterior, admin con usuario normal 403, desactivar con sesión abierta de Marc -> 401, recursos ocultos y reaparecen al reactivar) y navegador (escenarios 1 y 2 con Laura, panel admin, sesión caducada con vuelta a la ruta, red caída/503 con reintento, 404, avisos de cambios, salto al contenido, 375 px).
- Pendiente / a tener en cuenta: tests PHPUnit de `UsuariService` (contraseña, baja, desactivación, ocultación) van en la fase 5; no hay limitación de intentos al pedir la contraseña actual en perfil/baja (solo en login); la navegación solo con teclado se comprobó por foco y componentes, no con un lector de pantalla real; `auth/csrf` y `auth/me` van en serie a propósito (en paralelo se crearían dos sesiones). El README completo (fase 7) debe recoger la diferencia baja voluntaria / desactivación por admin (ya anotada en el README provisional).

**Fase 5 (completada)**
- Hecho: 365 tests PHPUnit (unit: Services con DAO falsos en memoria `tests/Support/Mem*DAO` + `Escenari` con reloj inyectable, Validator, Sanitizer, Core, controllers; integración: DAO MySQL y Services sobre `ecotrade_test`) y 12 E2E con Playwright (`tests/e2e`, pytest, capturas en `docs/captures/`). Cobertura de `src` con pcov: 87,4 % de líneas, 90,1 % de métodos. PHPStan nivel 9 sin baseline (`Core\Fila` y `DAO\Resultat` tipan la lectura de filas PDO). `ci.yml` con dos jobs (php: lint, PHPStan, PHPUnit con cobertura en el resumen; e2e: Playwright con artefactos), ambos bloqueantes y estables. `main` protegida (PR obligatorio, los dos checks requeridos, sin revisiones, también para admins, sin force-push).
- Decisiones: BBDD `ecotrade_test` con usuario propio `ecotrade_test` (`database/test-user.sql`; contraseña de test `ecotrade_test_pw`, solo local y CI). Config por entorno `ECOTRADE_DB_*` (`Config` las aplica sobre `config.php`, que puede no existir). `tests/Support/PdoAnidat` (SAVEPOINT) permite que cada test de integración haga rollback aunque los DAO usen `enTransaccio`. `BaseDades::config()` rechaza nombres que no acaben en `_test`. E2E: `php -S` en puerto libre y BBDD reinstalada antes de cada test. `PrestecService` ya no recibe `AuthService` (no se usaba). Ningún test destapó un bug de producción.
- Scripts: `composer test|test:unit|test:integration|test:e2e|stan|lint|check`. Local: Composer se llama con `php -d extension=zip C:\Users\vilch\composer-bin\composer.phar ...` (zip no se puede activar en el `php.ini` de solo lectura); E2E en venv `.venv-e2e` (ignorado); pcov en `C:\Users\vilch\pcov-bin\php_pcov.dll` (fuera del repo). `php -S` es monohilo.
- Pendiente para la Fase 6: confirmar la versión de PHP de InfinityFree (CI usa 8.2) y que el deploy solo se lance con el CI en verde. Avisos de Node 20 deprecado en las actions (actualizar versiones cuando salgan).
- Pendiente para la Fase 7 (heredados de la Fase 4): límite de intentos al pedir la contraseña actual en perfil y baja; revisión visual a 768 px; el límite de intentos de login es por sesión (esquivable borrando la cookie). Pruebas de seguridad (SQLi/XSS/CSRF) manuales o ampliadas.


**Fase 6 (completada)**
- Producción: https://ecotrade.ifree.page (HTTPS válido; InfinityFree ya redirige HTTP con un 307 y además hay regla en `public/.htaccess`). PHP real de InfinityFree: **8.4.29** con `pdo_mysql` (el CI ahora usa 8.4). MySQL en `sql101.infinityfree.com`; BBDD importada a mano desde `build/produccio.sql`.
- Hecho: `tools/empaquetar.php` (lista blanca, genera `build/htdocs/`), `tools/generar-sql-produccio.php` (schema + seed con admin de contraseña nueva; `build/` está ignorado, la contraseña del admin va solo en el documento de entrega), `tools/verificar-ftp.php`, `deploy.yml` (workflow_run tras CI verde en push a main, o manual desde main; genera `config.php` desde los secrets; segundo intento si FTP da timeout), `neteja-benvinguda.yml` (manual: lista `htdocs/` y borra solo los ficheros indicados; ya se borró `index2.html`), `public/api/.htaccess` (rewrite de `api/*` a `index.php`; sin él la API daba 404), `.htaccess` raíz niega `.ftp-deploy-sync-state.json`. Actions subidas a versiones Node 24.
- Cómo redesplegar: push a `main` (CI verde dispara el deploy) o *Actions > Deploy > Run workflow*. Secrets: `FTP_SERVER`, `FTP_USERNAME`, `FTP_PASSWORD`, `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`. Rotar la contraseña de InfinityFree implica volver a ejecutar `gh secret set FTP_PASSWORD` y `DB_PASS`.
- Problema grave encontrado: el FTP de InfinityFree deja ficheros con 0 bytes tras algunas subidas (fueron `Core/Config.php`, `Session.php`, dos JS y el `.htaccess`) y FTP-Deploy no los repara porque su estado guarda el hash. Síntoma: API con 500 y `Class "EcoTrade\Core\Config" not found`. Solución: `tools/verificar-ftp.php` compara tamaños tras cada subida y vuelve a subir. También hay timeouts intermitentes de FTP (control/data socket).
- Verificado con Playwright headless (capturas en `docs/captures/produccio/`): portada, `api/health` con BBDD ok, login, catálogo, préstamo (POST) y devolución (PUT por override), móvil, cookie de sesión `Secure; HttpOnly; SameSite=Lax`, `/src/`, `/config/`, `config.php`, `composer.json` y el fichero de estado de FTP dan 403, `/database/` y `/tests/` 404. `curl` no sirve contra el anti-bots.
- Pendiente / a tener en cuenta: las pruebas dejaron 2 préstamos extra ya devueltos del Trepant (ids 8 y 9 de `prestecs`); para dejar la demo como el seed: `DELETE FROM prestecs WHERE id_prestec > 7;` en phpMyAdmin. Sigue sin haber límite de intentos en perfil/baja ni por IP en login. El fichero vacío "files for your website should be uploaded here!" de InfinityFree sigue en la raíz del FTP (inofensivo). Cambiar la contraseña de InfinityFree (pasó por el chat de esta sesión) y actualizar los dos secrets.


**Fase 7 (completada)**
- Hecho: límite de intentos persistente (`IntentService` + `IntentDAOInterface`/`MySQLIntentDAO`, tabla `intents_login`): login 5 fallos/5 min por email y 20 por IP, contraseña del perfil 5 fallos/5 min por persona (cambio de contraseña y baja comparten contador); claves SHA-256, purga a la hora, un login correcto limpia el email pero no la IP. Auditoría OWASP con fixes (CSP en respuestas JSON, HSTS, Permissions-Policy, navbar plegable bajo 992 px), PHPDoc en `src/`, código muerto fuera, README final en catalán (Gantt, Canvis respecte a la Fase I, ampliaciones), `docs/seguretat.md` (auditoría y pruebas de ataque local y producción, con capturas en `docs/captures/seguretat/`) y `docs/material-informe.md` (preguntas 1 a 7 del enunciado, con rutas y líneas).
- Decisiones: `REMOTE_ADDR` es la IP pública real del cliente en InfinityFree (comprobado con un diagnóstico temporal ya retirado), así que el límite por IP está activo; no se usa `X-Forwarded-For` (falsificable). Los tests de integración hacen rollback (tabla de intentos incluida) y los E2E reinstalan la BBDD antes de cada test, así el límite no bloquea la suite.
- Procedimiento nuevo: todo cambio de esquema va en `database/migracions/NNN-*.sql` (solo `CREATE TABLE IF NOT EXISTS`/cambios idempotentes, versionado) y en `schema.sql`; la migración se importa en el phpMyAdmin de InfinityFree ANTES de mergear, porque el deploy no toca datos. La 001 ya está importada en producción.
- Herramienta: `python tools/proves_seguretat.py <url> [prod]` (Playwright; en prod no bloquea Laura ni Marc, usa emails inexistentes). Cuidado: sus pruebas de fuerza bruta dejan 5 fallos de la IP de quien la ejecuta durante 5 minutos, no repetirla antes de ese tiempo.
- Pendiente / a tener en cuenta: riesgos residuales aceptados en `docs/seguretat.md` (comptes demo con contraseña pública, bloqueo por email como DoS, registro sin límite, sin log de auditoría). La Release `v1.0.0` y el ZIP de entrega se generan a partir de `main` (ZIP fuera del repo con `git archive`). Fase 8 (Google OAuth) sigue opcional y sin empezar.

## 13. Skills del proyecto

Instaladas a nivel de proyecto en `.claude/skills/` (no van al repositorio ni al ZIP de entrega; ver `.gitignore`). Si una skill contradice este archivo (p. ej. PHPStan nivel 9 o `.env` en `php-pro`), manda este archivo.

| Skill | Cuándo usarla |
|---|---|
| `php-pro` | Al escribir PHP 8 con POO: Models, DAO, Services, Controllers, tipos estrictos, PSR-12. Referencia de PHPUnit y PHPStan para la fase 5. Ignorar sus referencias de Laravel/Symfony. |
| `security-and-hardening` | Al implementar o revisar auth, sesiones, CSRF, autorización/IDOR, validación, cabeceras y manejo de errores (sección 7), y en la fase 7 (pruebas de seguridad). |
| `api-and-interface-design` | Al diseñar o cambiar endpoints, códigos HTTP y formato de errores de la API (sección 8). |
| `webapp-testing` | Para probar la SPA en el navegador con Playwright (login, catálogo, préstamos, responsive, foco y teclado). Requiere Python y Playwright. |
| `git-workflow-and-versioning` | En cada fase: ramas `feature/*`, commits pequeños (Conventional Commits) y PRs. |
| `ci-cd-and-automation` | En las fases 5 y 6: `ci.yml` y `deploy.yml`. Sus ejemplos son de Node/Vercel; el flujo PHP + FTP sale de la sección 10. |

Ya disponibles globalmente y que también aplican: `frontend-design:frontend-design` y `ui-ux-pro-max` (interfaz), `accessibility` y `design:accessibility-review` (WCAG AA), `superpowers:test-driven-development` (tests).
