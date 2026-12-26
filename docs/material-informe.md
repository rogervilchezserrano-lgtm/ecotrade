# Material per al document de lliurament

Fragments de codi i respostes per a les preguntes de l'enunciat. Les referències de línia corresponen al codi del tag `v1.0.1`. Cada fragment principal té entre 10 i 40 línies; alguns complements són més curts.

## Pregunta 1. Taula resum

| Fila | Què cal marcar | Detall |
|---|---|---|
| Mètode d'autenticació | Usuari i contrasenya | Formulari amb correu i contrasenya (bcrypt amb `password_hash`), sessió PHP amb cookie `HttpOnly`, `SameSite=Lax` i `Secure`; límit d'intents persistent. Sense OAuth |
| Mètode d'autorització | Per codi (rol i propietat) | Rol `usuari`/`admin` més comprovació de propietat del recurs al Service (`assertOwnerOrAdmin`); resposta 401 o 403 en JSON |
| Capes amb seguretat de dades | Presentació, Negoci i Persistència (les tres) | Atributs HTML5 i `textContent` al client; `Validator` i `Sanitizer` als Services; PDO amb sentències preparades i restriccions de la BBDD |
| Model de navegació | SPA | Un únic `index.html` i un router per hash |
| Model de renderitzat | CSR | El HTML es genera al navegador a partir del JSON de l'API |
| Accés a persistència | DAO | Interfícies `*DAOInterface` i implementacions `MySQL*DAO` amb PDO |
| Accés a negoci | API REST | Endpoints JSON a `api/`; PUT i DELETE amb `X-HTTP-Method-Override` |
| Desplegament | InfinityFree (hosting compartit amb MySQL). **Altre:** GitHub Actions amb FTP automàtic | `deploy.yml` s'activa després d'un CI en verd |
| Control de versions | Git i GitHub (branques i pull requests). **Altre:** protecció de `main` i CI obligatori | Conventional Commits, una branca i un PR per fase |
| Usabilitat | Bootstrap 5, mobile-first i accessibilitat WCAG AA. **Altre:** feedback amb alertes, modals de confirmació i estats buits | Lighthouse 100/100 en accessibilitat |
| Altre | HTTPS amb redirecció i HSTS; PHPUnit (380 tests), PHPStan nivell 9, proves E2E amb Playwright, CI/CD amb GitHub Actions | Vegeu `docs/seguretat.md` |

## Pregunta 2. La part de codi més determinant del model d'autenticació

**`src/Services/AuthService.php`, línies 105-126**

```php
        $usuari = $this->dao->trobarPerEmail($email);
        // Es verifica sempre un hash (fals si no existeix) perque el temps de resposta no delati si l'email existeix.
        $correcte = password_verify($contrasenya, $usuari !== null ? $usuari->passwordHash : $this->hashFals());

        if ($usuari === null || !$correcte) {
            $this->intents->fallada(IntentService::LOGIN_EMAIL, $email);
            if ($ip !== '') {
                $this->intents->fallada(IntentService::LOGIN_IP, $ip);
            }
            throw new HttpException(401, self::MSG_CREDENCIALS);
        }
        if (!$usuari->actiu) {
            throw new HttpException(403, 'Aquest compte està desactivat.');
        }

        // Nomes es netegen els intents de l'email: els de la IP no, perque algu amb un compte propi no els reiniciï.
        $this->intents->neteja(IntentService::LOGIN_EMAIL, $email);
        $this->session->regenerar();
        $this->session->set(self::CLAU_USUARI, $usuari->id);
        $this->actual = $usuari;
        $this->actualCarregat = true;
        return $usuari;
```

`AuthService::login` és el punt on es decideix qui és una persona. Fa quatre coses importants:

1. **Verifica sempre un hash.** Si l'email no existeix s'usa un hash fals, de manera que `password_verify` triga el mateix i el temps de resposta no delata quins correus tenen compte.
2. **Missatge genèric.** Tant l'email inexistent com la contrasenya errònia donen el mateix 401 «Credencials incorrectes», i en tots dos casos es registra una errada al límit d'intents (taula `intents_login`, per email i per IP, comprovat abans en les línies 85-92).
3. **Cap sessió per a comptes desactivats**, tot i que la contrasenya sigui correcta (403).
4. **Contra la fixació de sessió:** `session_regenerate_id(true)` abans de desar l'id de la persona a la sessió.

La cookie que identifica la sessió es configura així:

**`src/Core/Session.php`, línies 20-32**

```php
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        session_name(self::NOM);
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => $https,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
```

`HttpOnly` impedeix que JavaScript la llegeixi (mitiga el robatori per XSS), `SameSite=Lax` impedeix que s'enviï en peticions creuades que no siguin navegació i `Secure` la limita a HTTPS. `use_strict_mode` rebutja identificadors de sessió que el servidor no ha creat.

## Pregunta 3. La part més determinant del model d'autorització

**`src/Services/AuthService.php`, línies 166-192**

```php
    /** @throws HttpException 401 si no hi ha sessio */
    public function requerirSessio(): Usuari
    {
        $usuari = $this->usuariActual();
        if ($usuari === null) {
            throw new HttpException(401, 'Cal iniciar sessió per fer aquesta acció.');
        }
        return $usuari;
    }

    /** @throws HttpException 401 sense sessio, 403 si no es admin */
    public function requerirAdmin(): Usuari
    {
        $usuari = $this->requerirSessio();
        if (!$usuari->esAdmin()) {
            throw new HttpException(403, 'No tens permisos per fer aquesta acció.');
        }
        return $usuari;
    }

    /** @throws HttpException 403 si no es la persona propietaria ni admin */
    public function assertOwnerOrAdmin(Usuari $usuari, int $idPropietari): void
    {
        if (!$usuari->esAdmin() && $usuari->id !== $idPropietari) {
            throw new HttpException(403, 'No tens permisos per fer aquesta acció.');
        }
    }
```

L'autorització és **per codi**, centralitzada a `AuthService`, i es comprova al servidor a cada petició (les guardes del router del client només són d'usabilitat):

- `requerirSessio()` dona 401 si no hi ha una persona activa a la sessió (a cada petició es rellegeix la persona, així que un compte desactivat perd l'accés al moment).
- `requerirAdmin()` afegeix la comprovació del rol i dona 403.
- `assertOwnerOrAdmin()` implementa la propietat d'un recurs (contra l'IDOR): només la persona propietària o admin pot continuar.

Cada controller crida `requerirSessio()` o `requerirAdmin()` abans de res, i els Services fan servir `assertOwnerOrAdmin()` per a les accions sobre recursos concrets. Per exemple, editar un recurs:

**`src/Services/RecursService.php`, línies 159-163**

```php
    public function actualitzar(int $id, Usuari $usuari, array $dades): Recurs
    {
        $previ = $this->obtenir($id, $usuari);
        $this->auth->assertOwnerOrAdmin($usuari, $previ->idPropietari);

```

Si Laura intenta editar el recurs 17 (de Marc), `assertOwnerOrAdmin` llança una `HttpException` 403 abans de validar res ni tocar la BBDD. La prova d'atac corresponent és a `docs/seguretat.md`.

## Pregunta 4. Securització de dades, per capes

### Capa de presentació (client)


**`public/assets/js/forms.js`, línies 109-137**

```js
/**
 * Valida els camps amb els atributs HTML5 i mostra un missatge al costat de cada un.
 * `extra` es una funcio opcional (form) => { idCamp: missatge } per a regles entre camps.
 * Retorna true si tot es correcte i posa el focus al primer camp erroni.
 */
export function validarFormulari(form, extra = null) {
    let primer = null;
    const inputs = [...form.querySelectorAll('input, select, textarea')];
    inputs.forEach(netejarError);

    for (const input of inputs) {
        if (!input.checkValidity()) {
            const clau = Object.keys(MISSATGES).find((k) => input.validity[k]);
            marcarError(input, clau ? MISSATGES[clau](input) : 'El valor no és vàlid.');
            primer ??= input;
        }
    }
    if (extra) {
        for (const [id, missatge] of Object.entries(extra(form))) {
            const input = form.querySelector(`#${CSS.escape(id)}`);
            if (input && !input.classList.contains('is-invalid')) {
                marcarError(input, missatge);
                primer ??= input;
            }
        }
    }
    if (primer) { primer.focus(); }
    return primer === null;
}
```

La validació del client fa servir els atributs HTML5 (`required`, `minlength`, `type="email"`, `min` a les dates) mitjançant `checkValidity()` i mostra un missatge al costat de cada camp. És només usabilitat: el servidor revalida tot. La defensa contra XSS és que tot el text de l'API es pinta amb `textContent` (el constructor `el()` de `dom.js`, línies 6-19) i no hi ha cap `innerHTML` amb dades externes.

### Capa de negoci (Services)

**`src/Services/RecursService.php`, línies 247-265**

```php
    private function validarCamps(array $dades): array
    {
        $titol = Sanitizer::text($dades['titol'] ?? '');
        $descripcio = Sanitizer::multilinia($dades['descripcio'] ?? '');
        $idCategoriaBrut = $dades['id_categoria'] ?? null;
        $idCategoria = Sanitizer::enter($idCategoriaBrut);

        $v = new Validator(['titol' => $titol, 'descripcio' => $descripcio]);
        $v->requerit('titol', 'El títol')->longitud('titol', 'El títol', 3, 100)
            ->requerit('descripcio', 'La descripció')->longitud('descripcio', 'La descripció', 10, 2000);
        $errors = $v->errors();
        if ($idCategoria <= 0) {
            $errors['id_categoria'] = 'Selecciona una categoria.';
        }
        if ($errors !== []) {
            throw new HttpException(422, 'Revisa els camps marcats.', $errors);
        }
        return [$titol, $descripcio, $idCategoria];
    }
```

El Service **sanea** (`Sanitizer::text` fa `strip_tags`, treu caràcters de control i normalitza espais) i **valida** (`Validator`: obligatori i longituds; l'id de categoria és un enter positiu) tot el que arriba, encara que el client ja ho hagi fet. Els errors surten com a 422 amb un missatge per camp. L'estat (ENUM) es valida a part a `validarEstat`.

### Capa de persistència (DAO)

**`src/DAO/MySQLRecursDAO.php`, línies 72-92**

```php
    private function condicions(array $filtres): array
    {
        // Cataleg public: sense baixes ni recursos de persones amb el compte desactivat (en reactivar-lo tornen a sortir).
        $where = ["r.estat <> 'baixa'", 'u.actiu = 1'];
        $params = [];
        if ($filtres['categoria'] !== null) {
            $where[] = 'r.id_categoria = :categoria';
            $params[':categoria'] = $filtres['categoria'];
        }
        if ($filtres['estat'] !== null) {
            $where[] = 'r.estat = :estat';
            $params[':estat'] = $filtres['estat'];
        }
        if ($filtres['q'] !== null && $filtres['q'] !== '') {
            $patro = '%' . addcslashes($filtres['q'], '%_\\') . '%';
            $where[] = '(r.titol LIKE :q_titol OR r.descripcio LIKE :q_descripcio)';
            $params[':q_titol'] = $patro;
            $params[':q_descripcio'] = $patro;
        }
        return [implode(' AND ', $where), $params];
    }
```

Cap valor d'entrada es concatena a l'SQL: els filtres entren com a paràmetres vinculats (`:categoria`, `:estat`, `:q_titol`) amb PDO en mode `EMULATE_PREPARES = false`, de manera que les sentències es preparen de veritat al servidor. Al `LIKE`, `addcslashes` neutralitza els comodins `%` i `_` que escrigui la persona. Les restriccions de la BBDD (NOT NULL, UNIQUE, CHECK, FK) són l'última barrera.

## Pregunta 5. Codi que mostra que l'aplicació és una SPA

**`public/assets/js/router.js`, línies 80-112**

```js
    for (const r of rutes) {
        const m = cami.match(r.regex);
        if (m) {
            vista = r.vista;
            opcions = r.opcions;
            r.noms.forEach((nom, i) => { params[nom] = decodeURIComponent(m[i + 1]); });
            break;
        }
    }

    // Guardes d'acces (nomes UX: el servidor torna a comprovar-ho tot)
    const u = usuariActual();
    if ((opcions.sessio || opcions.admin) && u === null) {
        retorn = rutaCompleta();
        mostrarAlerta('warning', 'Cal iniciar sessió per accedir a aquesta pàgina.');
        navegar('/login');
        return;
    }
    if (opcions.admin && !esAdmin()) {
        mostrarAlerta('danger', 'No tens permisos per accedir a aquesta pàgina.');
        navegar('/');
        return;
    }
    if (opcions.anonim && u !== null) {
        navegar('/');
        return;
    }

    // Cada resolucio pinta en un contenidor propi: si n'arriba una de nova, l'antiga queda orfe i no embruta la pantalla.
    const contenidor = document.createElement('div');
    arrel.replaceChildren(contenidor);
    try {
        await vista(params, contenidor);
```

Hi ha una sola pàgina HTML, `public/index.html`, amb un contenidor buit on es pinten les vistes:

**`public/index.html`, línies 47-48**

```html
    <main id="contingut" class="container flex-grow-1 py-4" tabindex="-1">
        <div id="app"></div>
```

I el punt d'entrada és un únic mòdul (`<script type="module" src="assets/js/app.js">`, línia 63). 
El router escolta `hashchange`, tria la vista que coincideix amb el fragment de la URL (`#/cataleg`, `#/recurs/12`...) i en substitueix el contingut de `#app` sense recarregar la pàgina. També aplica les guardes (ruta protegida porta a `#/login`) i, en acabar, mou el focus a l'`h1` i actualitza el títol de la pestanya.

## Pregunta 6. Codi que mostra el renderitzat al client (CSR)

**`public/assets/js/views/cataleg.js`, línies 86-121**

```js
    async function carregar() {
        const id = ++peticio;
        actualitzarUrl();
        zona.setAttribute('aria-busy', 'true');
        zona.replaceChildren(crearSpinner('Carregant recursos...'));

        const p = new URLSearchParams({ page: String(filtres.page), per_page: '12' });
        if (filtres.q) { p.set('q', filtres.q); }
        if (filtres.categoria) { p.set('categoria', filtres.categoria); }
        if (filtres.estat) { p.set('estat', filtres.estat); }

        try {
            const dades = await get(`recursos?${p}`);
            if (id !== peticio) { return; }
            filtres.page = dades.page;
            pintar(dades);
        } catch (e) {
            if (id !== peticio) { return; }
            resum.textContent = '';
            zona.replaceChildren(blocError(e));
        } finally {
            if (id === peticio) { zona.removeAttribute('aria-busy'); }
        }
    }

    function pintar(dades) {
        resum.textContent = dades.total === 1 ? '1 recurs trobat' : `${dades.total} recursos trobats`;
        if (dades.items.length === 0) {
            zona.replaceChildren(estatBuit());
            return;
        }
        const grid = el('div', { class: 'row row-cols-1 row-cols-md-2 row-cols-lg-3 row-cols-xl-4 g-3' },
            dades.items.map((r) => targetaRecurs(r)));
        zona.replaceChildren(grid);
        if (dades.pages > 1) { zona.append(paginacio(dades.page, dades.pages)); }
    }
```

El servidor no envia HTML: només JSON. La vista demana `api/recursos?...` amb `fetch` (via `get()` d'`api.js`), i amb la resposta construeix el DOM al navegador (`pintar`, que crea una targeta per recurs amb `targetaRecurs`). El `fetch` és a `public/assets/js/api.js`, línia 72, amb una ruta relativa (`api/${cami}`) perquè frontend i API comparteixen domini.

## Pregunta 7. Forma d'accedir a les dades (DAO)

El contracte (interfície) que veuen els Services:

**`src/DAO/RecursDAOInterface.php`, línies 14-25**

```php
interface RecursDAOInterface
{
    /**
     * Cataleg: exclou els recursos de baixa.
     *
     * @param array{categoria: ?int, estat: ?string, q: ?string} $filtres
     * @return list<Recurs>
     */
    public function llistar(array $filtres, int $limit, int $offset): array;

    /** @param array{categoria: ?int, estat: ?string, q: ?string} $filtres */
    public function comptar(array $filtres): int;
```

La implementació amb PDO i sentències preparades:

**`src/DAO/MySQLRecursDAO.php`, línies 37-50**

```php
    public function llistar(array $filtres, int $limit, int $offset): array
    {
        [$where, $params] = $this->condicions($filtres);
        $st = $this->pdo()->prepare(
            self::SELECT . " WHERE {$where} ORDER BY r.data_publicacio DESC, r.id_recurs DESC LIMIT :limit OFFSET :offset"
        );
        foreach ($params as $nom => $valor) {
            $st->bindValue($nom, $valor, is_int($valor) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $st->bindValue(':limit', $limit, PDO::PARAM_INT);
        $st->bindValue(':offset', $offset, PDO::PARAM_INT);
        $st->execute();
        return array_map(static fn (array $f): Recurs => Recurs::desDeFila($f), Resultat::files($st));
    }
```

El patró DAO separa la lògica de negoci de la forma d'accedir a les dades. Els Services depenen de `RecursDAOInterface` (no de MySQL), cosa que permet els tests unitaris amb DAO falsos en memòria (`tests/Support/MemRecursDAO.php`) i canviar la base de dades sense tocar el negoci. **Només els DAO contenen SQL**: aquí es veu el SQL amb paràmetres vinculats, el `JOIN` ja resolt a la constant `SELECT`, i la conversió de les files a objectes `Recurs`.
