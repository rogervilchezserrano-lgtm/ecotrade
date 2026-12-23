"""Proves d'atac contra EcoTrade (local o produccio) amb Playwright. Imprimeix una taula en Markdown.

Les peticions es fan des de dins d'una pagina (fetch), perque a InfinityFree el desafiament anti-bots
nomes es resol en un navegador. Escriu poques dades i les neteja: el recurs de prova s'esborra al final.

Us:
    python tools/proves_seguretat.py http://127.0.0.1:8000            # local (inclou proves de limit d'intents)
    python tools/proves_seguretat.py https://ecotrade.ifree.page prod # produccio (no bloqueja cap compte de demo)

Prerequisit: pip install playwright; playwright install chromium. Les cuentes son les de demo del README.
"""
from __future__ import annotations

import json
import os
import subprocess
import sys

from playwright.sync_api import Page, sync_playwright

BASE = sys.argv[1].rstrip("/") if len(sys.argv) > 1 else "http://127.0.0.1:8000"
PROD = len(sys.argv) > 2 and sys.argv[2] == "prod"
CLAU_DEMO = "Usuari-2026"
RESULTATS: list[tuple[str, str, str, bool]] = []
FALLADES_LOGIN = [0]  # logins fallits (401) fets des d'aquesta IP durant la bateria


def registre(nom: str, esperat: str, obtingut: str, ok: bool) -> None:
    RESULTATS.append((nom, esperat, obtingut, ok))


def obrir(browser):
    ctx = browser.new_context()
    pg = ctx.new_page()
    pg.goto(BASE + "/")
    if "?i=1" not in pg.url and PROD:
        pg.goto(BASE + "/")
    pg.wait_for_load_state("networkidle")
    return ctx, pg


def ap(pg: Page, metode: str, cami: str, cos=None, token=None, brut=None, capcaleres=None):
    """fetch des de la pagina. Retorna (status, json|text, capcaleres de resposta)."""
    r = _fetch(pg, metode, cami, cos, token, brut, capcaleres)
    if cami == "auth/login" and r[0] == 401:
        FALLADES_LOGIN[0] += 1
    return r


def _fetch(pg: Page, metode, cami, cos, token, brut, capcaleres):
    return pg.evaluate(
        """async ([metode, cami, cos, token, brut, extra]) => {
            const h = {Accept: 'application/json', ...(extra || {})};
            const o = {credentials: 'same-origin', headers: h, method: metode === 'GET' ? 'GET' : 'POST'};
            if (metode !== 'GET' && metode !== 'POST') h['X-HTTP-Method-Override'] = metode;
            if (token && metode !== 'GET') h['X-CSRF-Token'] = token;
            if (brut !== null) { h['Content-Type'] = 'application/json'; o.body = brut; }
            else if (cos !== null) { h['Content-Type'] = 'application/json'; o.body = JSON.stringify(cos); }
            const r = await fetch('/api/' + cami, o);
            const t = await r.text();
            let d; try { d = JSON.parse(t); } catch (e) { d = t; }
            return [r.status, d, Object.fromEntries(r.headers.entries())];
        }""",
        [metode, cami, cos, token, brut, capcaleres],
    )


def anar(pg: Page, ruta: str) -> None:
    """Obre una ruta de la SPA amb una carrega completa (l'estat de sessio del client es llegeix en arrencar)."""
    pg.goto(f"{BASE}/")
    pg.reload()
    pg.wait_for_load_state("networkidle")
    pg.evaluate("ruta => { window.location.hash = '#' + ruta; }", ruta)
    pg.wait_for_timeout(1200)


def csrf(pg: Page) -> str:
    return ap(pg, "GET", "auth/csrf")[1]["data"]["token"]


def login(pg: Page, email: str, clau: str = CLAU_DEMO):
    t = csrf(pg)
    st, d, _ = ap(pg, "POST", "auth/login", {"email": email, "contrasenya": clau}, t)
    return st, d, (d["data"]["csrf"] if st == 200 else None)


def main() -> int:
    with sync_playwright() as p:
        br = p.chromium.launch()

        # --- 1. SQLi al login (compte inexistent: no compta cap fallada contra Laura ni Marc) ---
        ctx, pg = obrir(br)
        t = csrf(pg)
        for nom, email, clau in [
            ("SQLi login: email classic", "' OR '1'='1' -- ", "x"),
            ("SQLi login: email amb UNION", "x' UNION SELECT 1,2,3,4,5,6,7,8 -- ", "x"),
            ("SQLi login: contrasenya", "sqli-prova@exemple.invalid", "' OR 1=1 -- "),
        ]:
            st, d, _ = ap(pg, "POST", "auth/login", {"email": email, "contrasenya": clau}, t)
            registre(nom, "401 Credencials incorrectes, sense sessio", f"{st} {d.get('error') if isinstance(d, dict) else d}", st == 401)
        st, d, _ = ap(pg, "GET", "auth/me")
        registre("SQLi login: no s'obre sessio", "me = null", str(d.get("data")), d.get("data") is None)
        ctx.close()

        # --- 2. Sessio de Laura: SQLi a cerca i ruta, XSS, CSRF, IDOR ---
        ctx, pg = obrir(br)
        cookie_abans = next((c["value"] for c in ctx.cookies() if c["name"] == "ecotrade_sid"), None)
        st, d, tk = login(pg, "laura@ecotrade.cat")
        registre("Login de demo (Laura)", "200", str(st), st == 200)
        cookie_despres = next((c["value"] for c in ctx.cookies() if c["name"] == "ecotrade_sid"), None)
        registre("Fixacio de sessio: l'identificador canvia en iniciar sessio", "ID diferent", "diferent" if cookie_abans != cookie_despres else "igual", cookie_abans != cookie_despres)

        galeta = next(c for c in ctx.cookies() if c["name"] == "ecotrade_sid")
        registre("Cookie de sessio: HttpOnly i SameSite=Lax", "httpOnly, Lax", f"httpOnly={galeta['httpOnly']}, sameSite={galeta['sameSite']}", galeta["httpOnly"] and galeta["sameSite"] == "Lax")
        if PROD:
            registre("Cookie de sessio: Secure en HTTPS", "secure=True", f"secure={galeta['secure']}", galeta["secure"] is True)
        registre("document.cookie no veu la cookie de sessio", "no apareix", "no apareix" if "ecotrade_sid" not in pg.evaluate("document.cookie") else "apareix", "ecotrade_sid" not in pg.evaluate("document.cookie"))

        _, tot, _ = ap(pg, "GET", "recursos?per_page=50")
        total = tot["data"]["total"]
        for nom, q in [
            ("SQLi a la cerca: ' OR 1=1 --", "' OR 1=1 -- "),
            ("SQLi a la cerca: UNION SELECT usuaris", "' UNION SELECT id_usuari,email,password_hash,1,1,1,1,1,1,1 FROM usuaris -- "),
            ("SQLi a la cerca: sentencia apilada", "'; DROP TABLE recursos; -- "),
        ]:
            st, d, _ = ap(pg, "GET", "recursos?q=" + pg.evaluate("q => encodeURIComponent(q)", q))
            text = json.dumps(d)
            net = st == 200 and d["data"]["total"] == 0 and "$2y$" not in text and "password_hash" not in text
            registre(nom, "200, 0 resultats, cap dada filtrada", f"{st}, total={d['data']['total'] if st == 200 else '-'}", net)
        _, tot2, _ = ap(pg, "GET", "recursos?per_page=50")
        registre("Les taules continuen intactes despres de la sentencia apilada", f"total={total}", f"total={tot2['data']['total']}", tot2["data"]["total"] == total)
        st, d, _ = ap(pg, "GET", "recursos?q=%25")
        registre("LIKE: el comodi % es tracta com a text literal", "0 resultats", f"total={d['data']['total']}", d["data"]["total"] == 0)
        for nom, cami, esperat in [
            ("SQLi al filtre categoria (1 OR 1=1)", "recursos?categoria=1%20OR%201=1", 422),
            ("SQLi al filtre estat", "recursos?estat=disponible'%20OR%20'1'='1", 422),
            ("SQLi a l'id de la ruta (1 OR 1=1)", "recursos/1%20OR%201=1", 404),
            ("SQLi a l'id de la ruta (1')", "recursos/1'", 404),
        ]:
            st, d, _ = ap(pg, "GET", cami)
            registre(nom, str(esperat), str(st), st == esperat)

        # --- XSS emmagatzemat ---
        xss_t = "<script>window.__xss=1</script>Prova XSS"
        xss_d = '<img src=x onerror="window.__xss=1"> descripcio de prova per a la bateria d\'atacs <b onmouseover=1>negreta</b>'
        _, cats, _ = ap(pg, "GET", "categories")
        cat = cats["data"][0]["id_categoria"] if "id_categoria" in cats["data"][0] else cats["data"][0]["id"]
        st, d, _ = ap(pg, "POST", "recursos", {"titol": xss_t, "descripcio": xss_d, "id_categoria": cat, "estat": "disponible"}, tk)
        registre("XSS emmagatzemat: crear recurs amb <script> i <img onerror>", "201", str(st), st == 201)
        idr = d["data"]["id"] if st == 201 else None
        if idr:
            r = d["data"]
            net = "<" not in r["titol"] and "<" not in r["descripcio"]
            registre("XSS emmagatzemat: el servidor treu les etiquetes (Sanitizer)", "sense '<' al titol ni a la descripcio", f"titol={r['titol']!r}", net)
            alertes = []
            pg.on("dialog", lambda dlg: (alertes.append(dlg.message), dlg.dismiss()))
            anar(pg, f"/recurs/{idr}")
            h1 = pg.inner_text("h1")
            registre("XSS emmagatzemat: el detall mostra el titol com a text (sense <script>)", "h1 = 'window.__xss=1Prova XSS'", f"h1={h1!r}", "Prova XSS" in h1 and pg.evaluate("document.querySelectorAll('main script').length") == 0)
            anar(pg, "/cataleg?q=Prova%20XSS")
            trobat = pg.evaluate("document.body.innerText.includes('Prova XSS')")
            registre("XSS emmagatzemat: no s'executa al cataleg ni al detall", "recurs visible, window.__xss no existeix, cap dialog", f"visible={trobat}, __xss={pg.evaluate('window.__xss')}, dialogs={len(alertes)}", trobat and pg.evaluate("window.__xss") is None and not alertes)
            # Text amb parentesis angulars que strip_tags deixa passar: s'ha de pintar com a text
            st, d2, _ = ap(pg, "PUT", f"recursos/{idr}", {"titol": 'x" onmouseover="window.__xss=1" a<5 i b>3', "descripcio": "descripcio de prova per a la bateria d'atacs", "id_categoria": cat}, tk)
            anar(pg, f"/recurs/{idr}")
            n = pg.evaluate("document.querySelectorAll('[onmouseover]').length")
            registre("XSS: atributs injectats al titol no creen cap atribut al DOM", "0 elements amb onmouseover", str(n), n == 0)

        if not PROD:
            # Defensa a la capa de presentacio: HTML que NO ha passat pel Sanitizer (inserit directament a la BBDD de proves).
            php = ("$p=new PDO('mysql:host='.getenv('ECOTRADE_DB_HOST').';dbname='.getenv('ECOTRADE_DB_NAME'),getenv('ECOTRADE_DB_USER'),getenv('ECOTRADE_DB_PASS'));"
                   "$p->exec(\"UPDATE recursos SET titol='<img src=x onerror=window.__xss=9>Trepant', descripcio='<script>window.__xss=9</script><b>negreta</b>' WHERE id_recurs=1\");")
            env = {**os.environ, "ECOTRADE_DB_HOST": "127.0.0.1", "ECOTRADE_DB_NAME": "ecotrade_test", "ECOTRADE_DB_USER": "ecotrade_test", "ECOTRADE_DB_PASS": "ecotrade_test_pw"}
            subprocess.run(["php", "-r", php], check=True, env=env)
            anar(pg, "/cataleg")
            n1 = pg.evaluate("document.querySelectorAll('img[src=\"x\"], main script').length")
            anar(pg, "/recurs/1")
            n2 = pg.evaluate("document.querySelectorAll('img[src=\"x\"], main script, main b').length")
            visible = pg.evaluate("document.body.innerText.includes('<img src=x')")
            registre("Presentacio: HTML sense sanejar a la BBDD es pinta com a text (textContent)", "0 nodes injectats, el text literal es veu, __xss no definit", f"{n1 + n2} nodes, literal visible={visible}, __xss={pg.evaluate('window.__xss')}", n1 + n2 == 0 and visible and pg.evaluate("window.__xss") is None)

        # XSS reflectit (parametre del hash)
        alertes = []
        anar(pg, "/cataleg?q=%3Cimg%20src%3Dx%20onerror%3Dwindow.__xss%3D2%3E")
        n = pg.evaluate("document.querySelectorAll('img[src=\"x\"]').length")
        valor = pg.evaluate("document.querySelector('#q, input[type=search]')?.value ?? null")
        registre("XSS reflectit: <img onerror> a ?q= del hash", "0 imatges injectades, el cercador mostra el text literal, __xss no definit", f"{n} imatges, cercador={valor!r}, __xss={pg.evaluate('window.__xss')}", n == 0 and valor is not None and "<img" in valor and pg.evaluate("window.__xss") is None)
        anar(pg, "/%3Cscript%3Ewindow.__xss%3D3%3C%2Fscript%3E")
        registre("XSS reflectit: ruta inexistent amb <script>", "vista 404, __xss no definit", f"h1={pg.inner_text('h1')!r}", pg.evaluate("window.__xss") is None)

        # --- CSRF ---
        base = {"titol": "Prova CSRF", "descripcio": "descripcio de prova per a la bateria d'atacs", "id_categoria": cat}
        st, d, _ = ap(pg, "POST", "recursos", base, None)
        registre("CSRF: POST amb sessio i sense X-CSRF-Token", "403", str(st), st == 403)
        st, d, _ = ap(pg, "POST", "recursos", base, "0" * 64)
        registre("CSRF: POST amb un token incorrecte", "403", str(st), st == 403)
        st, d, _ = ap(pg, "DELETE", f"recursos/{idr or 1}", None, None)
        registre("CSRF: DELETE (override) sense token", "403", str(st), st == 403)
        st, d, _ = ap(pg, "POST", "usuaris/me", {"contrasenya": CLAU_DEMO}, None, capcaleres={"X-HTTP-Method-Override": "DELETE"})
        registre("CSRF: baixa de compte sense token (no es dona de baixa)", "403", str(st), st == 403)
        st, d, _ = ap(pg, "GET", "auth/me")
        registre("CSRF: la sessio de Laura continua activa i intacta", "me = Laura", str(d["data"]["nom"]) if d.get("data") else "null", bool(d.get("data")) and d["data"]["nom"] == "Laura")

        # --- IDOR / autoritzacio ---
        st, d, _ = ap(pg, "PUT", "recursos/17", {"titol": "Manipulat", "descripcio": "descripcio de prova per a la bateria d'atacs", "id_categoria": cat}, tk)
        registre("IDOR: editar un recurs d'una altra persona (17, de Marc)", "403", str(st), st == 403)
        st, d, _ = ap(pg, "DELETE", "recursos/17", None, tk)
        registre("IDOR: eliminar un recurs d'una altra persona", "403", str(st), st == 403)
        st, d, _ = ap(pg, "POST", "prestecs", {"id_recurs": 999999, "data_inici": "2999-01-01", "data_retorn_prev": "2999-01-02"}, tk)
        registre("Prestec d'un recurs inexistent", "404 o 422", str(st), st in (404, 422))
        # Prestec 2 del seed: Aina el demana a Pau; Laura no hi participa (no pot tornar-lo).
        st, d, _ = ap(pg, "PUT", "prestecs/2/retorn", {}, tk)
        registre("IDOR: tornar un prestec on Laura no participa (prestec 2)", "403", str(st), st == 403)
        for nom, metode, cami, cos in [
            ("Autoritzacio: llistar persones (admin)", "GET", "usuaris", None),
            ("Autoritzacio: crear categoria (admin)", "POST", "categories", {"nom": "Intrusa"}),
            ("Autoritzacio: desactivar una persona (admin)", "PUT", "usuaris/4/estat", {"actiu": False}),
            ("Autoritzacio: eliminar una categoria (admin)", "DELETE", "categories/1", None),
        ]:
            st, d, _ = ap(pg, metode, cami, cos, tk)
            registre(nom + " com a persona normal", "403", str(st), st == 403)

        # Exposicio de dades
        _, llista, _ = ap(pg, "GET", "recursos?per_page=50")
        text = json.dumps(llista)
        registre("Dades sensibles: cap password_hash ni email d'altres al cataleg", "no apareixen", "no apareixen" if "password_hash" not in text and "@" not in text else "apareixen", "password_hash" not in text and "@" not in text)
        _, me, _ = ap(pg, "GET", "auth/me")
        registre("Dades sensibles: /auth/me no inclou password_hash", "no apareix", "no apareix" if "password_hash" not in json.dumps(me) else "apareix", "password_hash" not in json.dumps(me))

        # Entrada mal formada
        st, d, _ = ap(pg, "POST", "recursos", None, tk, brut="{no es json")
        registre("JSON mal format", "400", str(st), st == 400)
        st, d, _ = ap(pg, "POST", "recursos", {"titol": ["x"], "descripcio": 5, "id_categoria": "abc"}, tk)
        registre("Tipus incorrectes als camps", "422 amb errors per camp", f"{st} {sorted(d.get('errors', {}))}", st == 422)
        st, d, _ = ap(pg, "POST", "recursos", {"titol": "A" * 5000, "descripcio": "B" * 100000, "id_categoria": cat}, tk)
        registre("Camps massa llargs", "422", str(st), st == 422)
        st, d, hd = ap(pg, "GET", "ruta/que/no/existeix")
        registre("Ruta inexistent: JSON generic, sense traça", "404 JSON", f"{st} {json.dumps(d)[:80]}", st == 404 and "Stack" not in json.dumps(d) and ".php" not in json.dumps(d))
        st, d, hd = ap(pg, "GET", "recursos/1", None, None, capcaleres={"X-HTTP-Method-Override": "DELETE"})
        registre("X-HTTP-Method-Override es ignora en un GET", "200 (no s'esborra)", str(st), st == 200)

        # Capcaleres
        st, d, hd = ap(pg, "GET", "health")
        for h in ("content-security-policy", "x-frame-options", "x-content-type-options", "referrer-policy"):
            registre(f"Capcalera {h}", "present", "present" if h in hd else "ABSENT", h in hd)
        # Amb un parametre nou per saltar-se la memoria cau del navegador (una resposta revalidada no porta totes les capcaleres).
        resp = pg.goto(BASE + "/?cap=1")
        if PROD:  # la primera carrega pot ser el desafiament anti-bots (sense les capcaleres de l'aplicacio)
            resp = pg.goto(BASE + "/?cap=2")
        hd2 = resp.all_headers()
        for h in ("content-security-policy", "x-frame-options", "x-content-type-options"):
            registre(f"Capcalera {h} a la SPA (index.html)", "present", "present" if h in hd2 else "ABSENT", h in hd2)
        if PROD:
            registre("Capcalera strict-transport-security", "present", "present" if "strict-transport-security" in hd2 else "ABSENT", "strict-transport-security" in hd2)

        # Neteja del recurs de prova
        pg.goto(BASE + "/")
        pg.wait_for_load_state("networkidle")
        if idr:
            tk = csrf(pg)
            st, d, _ = ap(pg, "DELETE", f"recursos/{idr}", None, tk)
            registre("Neteja: el recurs de prova s'elimina (esborrat fisic)", "200", f"{st} {d['data'].get('accio') if st == 200 else d}", st == 200)

        # Logout i reutilitzacio de la cookie
        valor = next(c for c in ctx.cookies() if c["name"] == "ecotrade_sid")
        tk = csrf(pg)
        ap(pg, "POST", "auth/logout", {}, tk)
        ctx2 = br.new_context()
        ctx2.add_cookies([{**valor, "domain": valor["domain"], "path": "/"}])
        pg2 = ctx2.new_page()
        pg2.goto(BASE + "/")
        pg2.wait_for_load_state("networkidle")
        _, me2, _ = ap(pg2, "GET", "auth/me")
        registre("Logout: la cookie antiga ja no obre sessio", "me = null", str(me2.get("data")), me2.get("data") is None)
        ctx2.close()
        ctx.close()

        # --- Rutes i fitxers protegits (nomes tenen sentit en produccio amb Apache) ---
        if PROD:
            ctx, pg = obrir(br)
            for cami in ["/src/autoload.php", "/src/", "/config/config.php", "/config/", "/composer.json",
                         "/.ftp-deploy-sync-state.json", "/database/schema.sql", "/database/migracions/001-intents-login.sql",
                         "/tests/", "/README.md"]:
                r = pg.goto(BASE + cami)
                registre(f"Ruta protegida {cami}", "403 o 404", str(r.status), r.status in (403, 404))
            ctx.close()

        # --- Limit d'intents persistent ---
        ctx, pg = obrir(br)
        fals = "atac-forca-bruta@exemple.invalid"
        t = csrf(pg)
        codis = [ap(pg, "POST", "auth/login", {"email": fals, "contrasenya": "mala"}, t)[0] for _ in range(6)]
        registre("Forca bruta: 5 fallades i el 6e intent queda bloquejat", "401 x5, despres 429", " ".join(map(str, codis)), codis == [401] * 5 + [429])
        ctx.close()
        ctx, pg = obrir(br)  # cookie esborrada: context nou
        t = csrf(pg)
        st, d, _ = ap(pg, "POST", "auth/login", {"email": fals, "contrasenya": "mala"}, t)
        registre("Forca bruta: esborrar la cookie no reinicia el limit", "429", f"{st} {d.get('error')}", st == 429)
        ctx.close()

        if not PROD:
            # Contrasenya actual del perfil: compte de Pau (del seed), no afecta Laura ni Marc.
            ctx, pg = obrir(br)
            _, _, tk = login(pg, "pau@ecotrade.cat")
            nova = {"contrasenya_nova": "Nova-clau-123", "contrasenya_confirmacio": "Nova-clau-123"}
            codis = [ap(pg, "PUT", "usuaris/me/contrasenya", {"contrasenya_actual": "mala", **nova}, tk)[0] for _ in range(5)]
            st, d, _ = ap(pg, "PUT", "usuaris/me/contrasenya", {"contrasenya_actual": CLAU_DEMO, **nova}, tk)
            registre("Perfil: 5 contrasenyes actuals errones bloquegen el canvi de contrasenya", "422 x5, despres 429", f"{codis} i {st}", codis == [422] * 5 and st == 429)
            st, d, _ = ap(pg, "DELETE", "usuaris/me", {"contrasenya": CLAU_DEMO}, tk)
            registre("Perfil: el mateix comptador bloqueja la baixa de compte", "429", str(st), st == 429)
            ctx.close()

        if not PROD:
            # IP: 20 fallades amb emails diferents. Nomes en local (en produccio bloquejaria la IP de qui prova).
            ctx, pg = obrir(br)
            t = csrf(pg)
            codis = []
            for i in range(25):
                codis.append(ap(pg, "POST", "auth/login", {"email": f"prova{i}@exemple.invalid", "contrasenya": "mala"}, t)[0])
                if codis[-1] == 429:
                    break
            registre("Forca bruta per IP: al fallar 20 logins des d'una IP (amb emails diferents) es bloqueja", "429 just despres de la 20a fallada", f"{FALLADES_LOGIN[0]} fallades 401, ultim {codis[-1]}", codis[-1] == 429 and FALLADES_LOGIN[0] == 20)
            st, d, _ = ap(pg, "POST", "auth/login", {"email": "laura@ecotrade.cat", "contrasenya": CLAU_DEMO}, t)
            registre("Forca bruta per IP: ni la clau correcta passa mentre dura el bloqueig", "429", str(st), st == 429)
            ctx.close()
            # Contrasenya del perfil: compte d'admin del seed (no afecta Laura ni Marc) amb IP bloquejada no aplica al perfil
        br.close()

    amplada = max(len(r[0]) for r in RESULTATS)
    print("| Prova | Esperat | Obtingut | Resultat |")
    print("|---|---|---|---|")
    for nom, esp, obt, ok in RESULTATS:
        print(f"| {nom} | {esp} | {obt.replace('|', '/')} | {'OK' if ok else 'FALLA'} |")
    fallides = [r for r in RESULTATS if not r[3]]
    print(f"\n{len(RESULTATS) - len(fallides)}/{len(RESULTATS)} proves superades", file=sys.stderr)
    return 1 if fallides else 0


if __name__ == "__main__":
    sys.exit(main())
