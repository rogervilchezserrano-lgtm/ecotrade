"""
Revisio funcional completa d'EcoTrade amb un navegador real (Playwright) a 3 amplades: 375, 768 i 1280 px.

    python tools/revisio_funcional.py <url> [--prod] [--out docs/captures/revisio] [--widths 375,768,1280]

Recorre com ho faria una persona avaluadora: registre, login correcte i incorrecte, logout, cataleg amb filtres,
cerca i paginacio, detall, crear/editar/eliminar recursos (esborrat fisic i baixa logica), prestec (escenari 1),
devolucio, limit de 3 prestecs, perfil (dades, contrasenya, baixa amb prestecs actius), panell d'administracio,
sessio caducada, 404 i navegacio nomes amb teclat.

Les credencials del compte d'administracio NO es posen al codi: es llegeixen de la variable d'entorn
ECOTRADE_ADMIN_PASS (correu: ECOTRADE_ADMIN_EMAIL, per defecte admin@ecotrade.cat). Sense ella, es salta el bloc
d'administracio. Les persones de prova es creen amb correus revisio-<etiqueta>@exemple.invalid i amb contrasenyes
aleatories; al final es donen de baixa i es treuen els recursos que s'han creat. El que no es pot esborrar des de
l'aplicacio (usuaris donats de baixa, prestecs retornats, recursos en baixa) queda registrat al final amb el SQL de neteja.
"""
from __future__ import annotations

import argparse
import os
import re
import secrets
import sys
import time
from contextlib import contextmanager
from datetime import date, timedelta
from pathlib import Path

from playwright.sync_api import Page, expect, sync_playwright

ALTURES = {375: 812, 768: 1024, 1280: 800}
RESULTATS: list[tuple[str, str, bool, str]] = []
CREATS: dict[str, list] = {"usuaris": [], "recursos": [], "categories": [], "prestecs": []}


class Ctx:
    def __init__(self, base: str, prod: bool, out: Path, ample: int, etiqueta: str):
        self.base, self.prod, self.out, self.ample, self.etiqueta = base, prod, out, ample, etiqueta
        self.n = 0
        self.recup: dict = {}  # pagina -> funcio que deixa la sessio com ha d'estar si un pas ha fallat

    def shot(self, pg: Page, nom: str, full: bool = False) -> None:
        self.n += 1
        self.out.mkdir(parents=True, exist_ok=True)
        pg.screenshot(path=str(self.out / f"{self.ample}-{self.n:02d}-{nom}.png"), full_page=full)


def registrar(ample: int, nom: str, ok: bool, detall: str = "") -> None:
    RESULTATS.append((str(ample), nom, ok, detall))
    print(f"[{ample}] {'OK  ' if ok else 'FALLA'} {nom}{' - ' + detall if detall else ''}", flush=True)


@contextmanager
def pas(c: Ctx, pg: Page, nom: str):
    try:
        yield
        registrar(c.ample, nom, True)
    except Exception as e:  # noqa: BLE001 - es vol continuar amb la resta de la revisio
        registrar(c.ample, nom, False, ((str(e) or repr(e)).splitlines() or [repr(e)])[0][:200])
        try:
            c.shot(pg, "ERROR-" + re.sub(r"\W+", "-", nom)[:40])
        except Exception:  # noqa: BLE001
            pass
        rec = c.recup.get(pg)
        if rec:  # que un fallo no arrossegui els passos seguents
            try:
                rec()
            except Exception as e2:  # noqa: BLE001
                print(f"      (no s'ha pogut recuperar la sessio: {str(e2).splitlines()[0][:120] if str(e2) else repr(e2)})", flush=True)


def obrir_pagina(browser, c: Ctx, ample: int):
    ctx = browser.new_context(
        viewport={"width": ample, "height": ALTURES[ample]}, locale="ca-ES", timezone_id="Europe/Madrid",
        is_mobile=ample < 768, has_touch=ample < 768,
    )
    ctx.set_default_timeout(8000)
    pg = ctx.new_page()
    pg.goto(c.base + "/")
    if c.prod and "?i=1" not in pg.url:  # primera carrega = desafiament anti-bots d'InfinityFree
        pg.goto(c.base + "/")
    pg.wait_for_load_state("networkidle")
    pg.locator("h1").first.wait_for()
    return ctx, pg


def anar(pg: Page, c: Ctx, ruta: str) -> None:
    """Canvia de ruta i espera que la vista nova (un h1 nou) estigui pintada."""
    if pg.evaluate("window.location.hash") == "#" + ruta:
        pg.evaluate("window.onbeforeunload = null")
        pg.reload()
        pg.wait_for_load_state("networkidle")
        pg.locator("h1").first.wait_for()
        pg.wait_for_timeout(400)
        return
    pg.evaluate("document.querySelectorAll('h1').forEach(h => h.setAttribute('data-vell', '1'))")
    pg.evaluate("r => { window.location.hash = '#' + r; }", ruta)
    for _ in range(80):
        boto = pg.get_by_role("button", name="Surt sense desar")
        if boto.count() and boto.first.is_visible():  # avis de canvis sense desar del formulari
            try:
                boto.first.click(no_wait_after=True, timeout=2000)
            except Exception:  # noqa: BLE001 - el modal ja s'ha tancat
                pass
        if pg.locator("h1:not([data-vell])").count():
            break
        pg.wait_for_timeout(100)
    pg.locator("h1:not([data-vell])").first.wait_for()
    pg.wait_for_load_state("networkidle")
    pg.wait_for_timeout(400)  # deixa que acabi de pintar (el router pot repintar si hi ha hagut l'avis de canvis)


def obrir_menu(pg: Page, c: Ctx) -> None:
    if c.ample < 992:
        boto = pg.locator("button.navbar-toggler")
        if boto.get_attribute("aria-expanded") != "true":
            boto.click()
            pg.locator("#navbarNav, .navbar-collapse").first.wait_for(state="visible")


def alerta(pg: Page, tipus: str, text: str | None = None):
    loc = pg.locator(f"#alertes .alert-{tipus}")
    return loc.filter(has_text=text) if text else loc


def api(pg: Page, metode: str, cami: str, cos=None, token=None):
    return pg.evaluate(
        """async ([metode, cami, cos, token]) => {
            const h = {Accept: 'application/json'};
            const o = {credentials: 'same-origin', headers: h, method: metode === 'GET' ? 'GET' : 'POST'};
            if (metode !== 'GET' && metode !== 'POST') h['X-HTTP-Method-Override'] = metode;
            if (token && metode !== 'GET') h['X-CSRF-Token'] = token;
            if (cos !== null) { h['Content-Type'] = 'application/json'; o.body = JSON.stringify(cos); }
            const r = await fetch('/api/' + cami, o);
            const t = await r.text(); let d; try { d = JSON.parse(t); } catch (e) { d = t; }
            return [r.status, d];
        }""",
        [metode, cami, cos, token],
    )


def dia(n: int) -> str:
    return (date.today() + timedelta(days=n)).isoformat()


def registrar_persona(pg: Page, c: Ctx, nom: str, email: str, clau: str, captures: bool = False) -> None:
    anar(pg, c, "/registre")
    if captures:
        c.shot(pg, "registre-buit")
        # validacio al client: formulari buit i contrasenyes diferents
        pg.get_by_role("button", name="Crea el compte").click()
        expect(pg.locator(".invalid-feedback:visible").first).to_be_visible()
        c.shot(pg, "registre-validacio")
    pg.get_by_label("Nom", exact=True).fill(nom)
    pg.get_by_label("Cognoms").fill("Revisio Prova")
    pg.get_by_label("Correu electrònic").fill(email)
    pg.get_by_label("Contrasenya", exact=True).fill(clau)
    pg.get_by_label("Repeteix la contrasenya").fill(clau + "x" if captures else clau)
    pg.get_by_role("button", name="Crea el compte").click()
    if captures:
        expect(pg.locator("#contrasenya_confirmacio")).to_have_attribute("aria-invalid", "true")
        c.shot(pg, "registre-contrasenyes-diferents")
        pg.get_by_label("Repeteix la contrasenya").fill(clau)
        pg.get_by_role("button", name="Crea el compte").click()
    expect(alerta(pg, "success").first).to_be_visible()
    expect(pg).to_have_url(re.compile(r"#/login"))
    CREATS["usuaris"].append(email)


def iniciar(pg: Page, c: Ctx, email: str, clau: str, teclat: bool = False) -> None:
    anar(pg, c, "/login")
    if teclat:
        pg.get_by_label("Correu electrònic").focus()
        pg.keyboard.type(email)
        pg.keyboard.press("Tab")
        pg.keyboard.type(clau)
        pg.keyboard.press("Enter")
    else:
        pg.get_by_label("Correu electrònic").fill(email)
        pg.get_by_label("Contrasenya").fill(clau)
        pg.get_by_role("button", name="Inicia la sessió").click()
    expect(alerta(pg, "success", "Hola").first).to_be_visible()
    expect(pg.get_by_role("heading", name="Catàleg de recursos")).to_be_visible()


def sortir(pg: Page, c: Ctx) -> None:
    obrir_menu(pg, c)
    pg.get_by_role("button", name=re.compile(r"^Surt")).locator("visible=true").first.click()
    expect(pg.get_by_role("heading", name="Inicia la sessió")).to_be_visible()


def sense_scroll(pg: Page, nom: str, ample: int) -> None:
    mides = pg.evaluate("[document.documentElement.scrollWidth, window.innerWidth]")
    assert mides[0] <= mides[1], f"scroll horitzontal a {nom}: {mides[0]} > {mides[1]}"


def sollicitar(pg: Page, c: Ctx, id_recurs: int, dies: int = 7, captures: bool = False) -> None:
    anar(pg, c, f"/recurs/{id_recurs}")
    pg.get_by_role("button", name="Sol·licita el préstec").click()
    modal = pg.get_by_role("dialog")
    modal.get_by_label("Data d'inici").fill(dia(0))
    modal.get_by_label("Data de retorn prevista").fill(dia(dies))
    if captures:
        c.shot(pg, "prestec-modal-dates")
    modal.get_by_role("button", name="Continua").click()
    expect(modal.get_by_text("Pas 2 de 2")).to_be_visible()
    if captures:
        c.shot(pg, "prestec-modal-resum")
    modal.get_by_role("button", name="Confirma el préstec").click()


def tornar(pg: Page, c: Ctx, titol: str, pestanya: str, captures: bool = False) -> None:
    anar(pg, c, "/prestecs")
    pg.get_by_role("tab", name=pestanya).click()
    pg.get_by_role("button", name=f"Marca com a retornat: {titol}").locator("visible=true").first.click()
    dialeg = pg.get_by_role("dialog")
    if captures:
        c.shot(pg, "prestec-confirmacio-retorn")
    dialeg.get_by_role("button", name="Sí, ja s'ha retornat").click()
    expect(alerta(pg, "success", "retornat").first).to_be_visible()


def assegurar_sessio(pg: Page, c: Ctx, email: str, claus: list) -> None:
    """Despres d'un pas fallit: recarrega (descarta modals i estats a mitges) i, si no hi ha sessio, torna a entrar."""
    pg.evaluate("window.onbeforeunload = null")
    pg.goto(c.base + "/#/cataleg")
    pg.reload()
    pg.wait_for_load_state("networkidle")
    pg.locator("h1").first.wait_for()
    st, d = api(pg, "GET", "auth/me")
    if st == 200 and isinstance(d, dict) and d.get("data"):
        return
    for clau in claus:
        tk = api(pg, "GET", "auth/csrf")[1]["data"]["token"]
        st, _ = api(pg, "POST", "auth/login", {"email": email, "contrasenya": clau}, tk)
        if st == 200:
            pg.reload()
            pg.wait_for_load_state("networkidle")
            return
        if st != 401:
            break


def recurs_disponibles(pg: Page, excloure_propietari: str, n: int) -> list[dict]:
    st, d = api(pg, "GET", "recursos?estat=disponible&per_page=50")
    assert st == 200, f"GET recursos {st}"
    triats = [r for r in d["data"]["items"] if r["propietari"]["nom"] != excloure_propietari]
    assert len(triats) >= n, f"calen {n} recursos disponibles i n'hi ha {len(triats)}"
    return triats[:n]


def recorregut(browser, base: str, prod: bool, out: Path, ample: int, admin_clau: str | None, admin_email: str) -> None:
    etiqueta = f"{ample}-{int(time.time()) % 100000}"
    c = Ctx(base, prod, out, ample, etiqueta)
    nomT, nomU = f"Revisio{ample}", f"Segona{ample}"
    emailT, emailU = f"revisio-{etiqueta}@exemple.invalid", f"revisio-b-{etiqueta}@exemple.invalid"
    clauT, clauU = "Rv!" + secrets.token_urlsafe(12), "Rv!" + secrets.token_urlsafe(12)
    clauT2 = "Rv!" + secrets.token_urlsafe(12)
    ctx, pg = obrir_pagina(browser, c, ample)
    ctx2, pg2 = obrir_pagina(browser, c, ample)  # segona persona

    # ------------------------------------------------------------- publica, 404, teclat
    with pas(c, pg, "Portada sense sessio, sense scroll horitzontal"):
        sense_scroll(pg, "portada", ample)
        c.shot(pg, "portada")
    with pas(c, pg, "Ruta protegida redirigeix a login"):
        anar(pg, c, "/prestecs")
        expect(pg).to_have_url(re.compile(r"#/login"))
        c.shot(pg, "ruta-protegida-login")
    with pas(c, pg, "Pagina 404"):
        anar(pg, c, "/aixo-no-existeix")
        expect(pg.get_by_role("heading", name="Pàgina no trobada")).to_be_visible()
        c.shot(pg, "404")
    with pas(c, pg, "Teclat: l'enllac 'Salta al contingut' es assolible i el focus va a l'h1 en canviar de ruta"):
        anar(pg, c, "/login")
        pg.locator("h1").first.focus()
        trobat = False
        for _ in range(15):  # Maj+Tab fins arribar al primer element de la pagina
            pg.keyboard.press("Shift+Tab")
            if "salta" in pg.evaluate("document.activeElement.textContent").lower():
                trobat = True
                break
        assert trobat, "no s'arriba a 'Salta al contingut' amb Maj+Tab"
        c.shot(pg, "teclat-salta-al-contingut")
        anar(pg, c, "/registre")
        pg.wait_for_timeout(300)
        assert pg.evaluate("document.activeElement.tagName") == "H1", pg.evaluate("document.activeElement.tagName")

    # ------------------------------------------------------------- registre i login
    with pas(c, pg, "Registre amb validacio al client i alerta verda"):
        registrar_persona(pg, c, nomT, emailT, clauT, captures=True)
        c.shot(pg, "registre-ok-alerta")
    with pas(c, pg, "Registre amb correu repetit dona error"):
        anar(pg, c, "/registre")
        pg.get_by_label("Nom", exact=True).fill(nomT)
        pg.get_by_label("Cognoms").fill("Repetit")
        pg.get_by_label("Correu electrònic").fill(emailT)
        pg.get_by_label("Contrasenya", exact=True).fill(clauT)
        pg.get_by_label("Repeteix la contrasenya").fill(clauT)
        pg.get_by_role("button", name="Crea el compte").click()
        expect(pg.locator(".invalid-feedback:visible, #alertes .alert-danger").first).to_be_visible()
        c.shot(pg, "registre-correu-repetit")
    with pas(c, pg, "Login incorrecte: alerta vermella generica"):
        anar(pg, c, "/login")
        pg.get_by_label("Correu electrònic").fill(emailT)
        pg.get_by_label("Contrasenya").fill("contrasenya-equivocada")
        pg.get_by_role("button", name="Inicia la sessió").click()
        expect(alerta(pg, "danger", "Credencials incorrectes").first).to_be_visible()
        expect(alerta(pg, "danger").first).to_have_attribute("role", "alert")
        c.shot(pg, "login-incorrecte")
    with pas(c, pg, "Login correcte nomes amb teclat"):
        iniciar(pg, c, emailT, clauT, teclat=True)
        c.shot(pg, "login-correcte-cataleg")
    with pas(c, pg, "Logout i nou login"):
        sortir(pg, c)
        c.shot(pg, "logout")
        iniciar(pg, c, emailT, clauT)
    credT = [clauT]
    c.recup[pg] = lambda: assegurar_sessio(pg, c, emailT, credT)

    # ------------------------------------------------------------- cataleg
    with pas(c, pg, "Cataleg: targetes, sense scroll horitzontal"):
        anar(pg, c, "/cataleg")
        pg.locator(".targeta-recurs").first.wait_for()
        sense_scroll(pg, "cataleg", ample)
        c.shot(pg, "cataleg")
    with pas(c, pg, "Cataleg: filtres per categoria i estat"):
        total_text = pg.locator("#cataleg-resum, [aria-live]").first
        sel = pg.locator("#filtre-categoria")
        opcions = sel.locator("option").all_text_contents()
        assert len(opcions) > 2, "no hi ha categories"
        sel.select_option(index=1)
        pg.wait_for_timeout(900)
        pg.locator("#cataleg-zona").wait_for()
        c.shot(pg, "cataleg-filtre-categoria")
        pg.locator("#filtre-estat").select_option("prestat")
        pg.wait_for_timeout(900)
        c.shot(pg, "cataleg-filtre-estat")
        sel.select_option(index=0)
        pg.locator("#filtre-estat").select_option(index=0)
        pg.wait_for_timeout(900)
    with pas(c, pg, "Cataleg: cerca per text i estat buit"):
        pg.locator("#filtre-q").fill("percutor")
        pg.wait_for_timeout(1200)
        assert pg.locator(".targeta-recurs").count() >= 1
        c.shot(pg, "cataleg-cerca")
        pg.locator("#filtre-q").fill("zzzz-no-existeix-zzzz")
        pg.wait_for_timeout(1200)
        expect(pg.get_by_text("No hi ha cap recurs que coincideixi")).to_be_visible()
        c.shot(pg, "cataleg-cerca-buida")
        pg.get_by_role("button", name="Neteja els filtres").click()
        pg.wait_for_timeout(900)
    with pas(c, pg, "Cataleg: paginacio (12 per pagina)"):
        anar(pg, c, "/cataleg")
        pg.locator(".targeta-recurs").first.wait_for()
        pag = pg.get_by_role("navigation", name="Paginació del catàleg")
        if pag.count() == 0:
            raise AssertionError("no hi ha paginacio: calen mes de 12 recursos al cataleg")
        pag.get_by_role("link", name="Pàgina següent").or_(pag.get_by_role("button", name="Pàgina següent")).first.click()
        pg.wait_for_timeout(900)
        assert "page=2" in pg.url
        c.shot(pg, "cataleg-pagina-2")
    with pas(c, pg, "Detall d'un recurs"):
        anar(pg, c, "/cataleg")
        pg.locator(".targeta-recurs").first.wait_for()
        pg.locator(".targeta-recurs a.stretched-link").first.click()
        pg.get_by_role("link", name=re.compile("Torna al catàleg")).first.wait_for()
        sense_scroll(pg, "detall", ample)
        c.shot(pg, "detall")

    # ------------------------------------------------------------- recursos: crear, editar, eliminar
    idA = idB = None
    with pas(c, pg, "Crear recurs (alerta verda) i validacio de formulari"):
        anar(pg, c, "/recursos/nou")
        pg.get_by_label("Títol").fill("ab")
        pg.get_by_role("button", name="Publica", exact=True).click()
        expect(pg.locator("#titol")).to_have_attribute("aria-invalid", "true")
        c.shot(pg, "recurs-validacio")
        pg.get_by_label("Títol").fill(f"Recurs de revisio A {etiqueta}")
        pg.get_by_label("Descripció").fill("Recurs temporal de la revisio final. S'esborra al final de la prova.")
        pg.get_by_label("Categoria").select_option(index=1)
        pg.get_by_role("button", name="Publica", exact=True).click()
        expect(alerta(pg, "success", "publicat correctament").first).to_be_visible()
        c.shot(pg, "recurs-creat")
        anar(pg, c, "/meus-recursos")
        pg.get_by_role("link", name=f"Recurs de revisio A {etiqueta}", exact=True).wait_for()
        idA = int(pg.get_by_role("link", name=f"Recurs de revisio A {etiqueta}", exact=True).get_attribute("href").rsplit("/", 1)[1])
        CREATS["recursos"].append(idA)
        c.shot(pg, "meus-recursos")
    with pas(c, pg, "Editar recurs"):
        anar(pg, c, f"/recursos/{idA}/editar")
        pg.get_by_label("Títol").fill(f"Recurs de revisio A editat {etiqueta}")
        pg.get_by_label("Estat").select_option(label="No disponible")
        pg.get_by_role("button", name="Desa els canvis").click()
        expect(alerta(pg, "success", "canvis s'han desat").first).to_be_visible()
        c.shot(pg, "recurs-editat")
    with pas(c, pg, "Eliminar recurs sense historial: modal i esborrat fisic"):
        anar(pg, c, f"/recurs/{idA}")
        pg.get_by_role("button", name="Elimina").click()
        dialeg = pg.get_by_role("dialog")
        expect(dialeg).to_contain_text("Eliminar el recurs")
        c.shot(pg, "recurs-eliminar-modal")
        dialeg.get_by_role("button", name="Cancel·la").click()
        expect(dialeg).to_have_count(0)
        pg.get_by_role("button", name="Elimina").click()
        pg.get_by_role("dialog").get_by_role("button", name="Sí, elimina").click()
        expect(alerta(pg, "success", "eliminat definitivament").first).to_be_visible()
        c.shot(pg, "recurs-eliminat-fisic")
        CREATS["recursos"].remove(idA)

    with pas(c, pg, "Crear recurs B (per a la baixa logica)"):
        anar(pg, c, "/recursos/nou")
        pg.get_by_label("Títol").fill(f"Recurs de revisio B {etiqueta}")
        pg.get_by_label("Descripció").fill("Recurs temporal per comprovar la baixa logica. S'esborra al final.")
        pg.get_by_label("Categoria").select_option(index=1)
        pg.get_by_role("button", name="Publica", exact=True).click()
        expect(alerta(pg, "success", "publicat correctament").first).to_be_visible()
        anar(pg, c, "/meus-recursos")
        idB = int(pg.get_by_role("link", name=f"Recurs de revisio B {etiqueta}", exact=True).get_attribute("href").rsplit("/", 1)[1])
        CREATS["recursos"].append(idB)

    # ------------------------------------------------------------- segona persona demana B (escenari 1 des de l'altra banda)
    with pas(c, pg2, "Segona persona: registre, login i demana el recurs B (alerta verda)"):
        registrar_persona(pg2, c, nomU, emailU, clauU)
        iniciar(pg2, c, emailU, clauU)
        c.recup[pg2] = lambda: assegurar_sessio(pg2, c, emailU, [clauU])
        sollicitar(pg2, c, idB, captures=False)
        expect(alerta(pg2, "success", "Préstec registrat").first).to_be_visible()
        expect(pg2.locator(".badge-estat", has_text="Prestat")).to_be_visible()
        expect(pg2.get_by_role("button", name="Sol·licita el préstec")).to_have_count(0)
    with pas(c, pg, "Propietari/aria no pot eliminar un recurs amb prestec actiu (error)"):
        anar(pg, c, f"/recurs/{idB}")
        pg.get_by_role("button", name="Elimina").click()
        pg.get_by_role("dialog").get_by_role("button", name="Sí, elimina").click()
        expect(alerta(pg, "danger", "préstec actiu").first).to_be_visible()
        c.shot(pg, "recurs-eliminar-error-prestec-actiu")
    with pas(c, pg, "El recurs propi no mostra el boto de demanar prestec"):
        expect(pg.get_by_role("button", name="Sol·licita el préstec")).to_have_count(0)
    with pas(c, pg2, "Segona persona retorna el recurs B"):
        tornar(pg2, c, f"Recurs de revisio B {etiqueta}", "Els que he demanat")
    with pas(c, pg, "Eliminar recurs amb historial: baixa logica"):
        anar(pg, c, f"/recurs/{idB}")
        pg.get_by_role("button", name="Elimina").click()
        pg.get_by_role("dialog").get_by_role("button", name="Sí, elimina").click()
        expect(alerta(pg, "success", "donat de baixa").first).to_be_visible()
        c.shot(pg, "recurs-baixa-logica")

    # ------------------------------------------------------------- escenari 1 i limit de 3
    triats: list[dict] = []
    with pas(c, pg, "Escenari 1: demana un recurs d'una altra persona (alerta verda, estat Prestat)"):
        triats = recurs_disponibles(pg, nomT, 4)
        sollicitar(pg, c, triats[0]["id"], captures=True)
        expect(alerta(pg, "success", "Préstec registrat").first).to_be_visible()
        expect(pg.locator(".badge-estat", has_text="Prestat")).to_be_visible()
        c.shot(pg, "escenari1-prestat-alerta-verda")
    with pas(c, pg, "Els meus prestecs: pestanya 'Els que he demanat' (taula o targetes)"):
        anar(pg, c, "/prestecs")
        expect(pg.get_by_role("link", name=triats[0]["titol"], exact=True).locator("visible=true").first).to_be_visible()
        sense_scroll(pg, "prestecs", ample)
        c.shot(pg, "prestecs-demanats")
        pg.get_by_role("tab", name="Els que he deixat").click()
        pg.wait_for_timeout(500)
        c.shot(pg, "prestecs-deixats")
    with pas(c, pg, "Pestanyes de prestecs amb fletxes del teclat"):
        pg.get_by_role("tab", name="Els que he demanat").focus()
        pg.keyboard.press("ArrowRight")
        expect(pg.get_by_role("tab", name="Els que he deixat")).to_have_attribute("aria-selected", "true")
    with pas(c, pg, "Limit de 3 prestecs actius: el 4t es rebutja amb error"):
        sollicitar(pg, c, triats[1]["id"])
        expect(alerta(pg, "success", "Préstec registrat").first).to_be_visible()
        sollicitar(pg, c, triats[2]["id"])
        expect(alerta(pg, "success", "Préstec registrat").first).to_be_visible()
        sollicitar(pg, c, triats[3]["id"])
        expect(pg.locator(".modal .alert-danger, .modal .invalid-feedback:visible, #alertes .alert-danger").first).to_be_visible()
        c.shot(pg, "limit-3-prestecs-error")
        pg.get_by_role("button", name=re.compile("Cancel·la|Tanca")).first.click()

    # ------------------------------------------------------------- sessio caducada
    with pas(c, pg, "Sessio caducada: sense cookie, l'accio porta a login amb avis"):
        # Nomes la cookie de sessio d'EcoTrade: la cookie __test del desafiament anti-bots d'InfinityFree s'ha de conservar.
        pg.context.clear_cookies(name="ecotrade_sid")
        anar(pg, c, "/cataleg")
        pg.wait_for_timeout(1500)
        pg.locator("#filtre-q, #email").first.wait_for()
        if "#/login" not in pg.url:
            pg.locator("#filtre-q").fill("trepant")
            pg.wait_for_timeout(1500)
        expect(pg).to_have_url(re.compile(r"#/login"))
        c.shot(pg, "sessio-caducada")
        iniciar(pg, c, emailT, clauT)

    # ------------------------------------------------------------- perfil
    with pas(c, pg, "Perfil: editar dades (alerta verda)"):
        anar(pg, c, "/perfil")
        sense_scroll(pg, "perfil", ample)
        c.shot(pg, "perfil")
        pg.get_by_label("Nom", exact=True).fill(nomT + "Ed")
        pg.get_by_role("button", name="Desa els canvis").click()
        expect(alerta(pg, "success", "dades s'han desat").first).to_be_visible()
        c.shot(pg, "perfil-dades-desades")
    with pas(c, pg, "Perfil: canviar contrasenya (error amb l'actual incorrecta i exit)"):
        clauT_vella = clauT
        credT[:] = [clauT, clauT2]  # si el pas falla despres del canvi, es prova amb les dues
        pg.get_by_label("Contrasenya actual").fill("no-es-aquesta")
        pg.get_by_label("Contrasenya nova", exact=True).fill(clauT2)
        pg.get_by_label("Repeteix la contrasenya nova").fill(clauT2)
        pg.get_by_role("button", name="Canvia la contrasenya").click()
        expect(pg.locator("#contrasenya_actual")).to_have_attribute("aria-invalid", "true")
        c.shot(pg, "perfil-contrasenya-error")
        pg.get_by_label("Contrasenya actual").fill(clauT)
        pg.get_by_role("button", name="Canvia la contrasenya").click()
        expect(alerta(pg, "success", "contrasenya s'ha canviat").first).to_be_visible()
        clauT = clauT2
        credT[:] = [clauT2, clauT_vella]
    with pas(c, pg, "Perfil: baixa amb prestecs actius dona error"):
        anar(pg, c, "/perfil")
        pg.get_by_role("button", name="Dóna'm de baixa").click()
        dialeg = pg.get_by_role("dialog")
        expect(dialeg).to_contain_text("Vols donar-te de baixa?")
        c.shot(pg, "perfil-baixa-modal")
        dialeg.get_by_label("Escriu la contrasenya per confirmar").fill(clauT)
        dialeg.get_by_role("button", name="Dóna'm de baixa").click()
        expect(pg.locator(".modal .alert-danger, .modal .invalid-feedback:visible, #alertes .alert-danger").first).to_be_visible()
        c.shot(pg, "perfil-baixa-error-prestecs-actius")
        pg.get_by_role("button", name=re.compile("Cancel·la")).first.click()

    # ------------------------------------------------------------- administracio
    if admin_clau:
        ctx3, pg3 = obrir_pagina(browser, c, ample)
        nom_cat = f"Revisio {etiqueta}"
        with pas(c, pg3, "Admin: login i enllac Administracio visible nomes per a admin"):
            iniciar(pg3, c, admin_email, admin_clau)
            c.recup[pg3] = lambda: assegurar_sessio(pg3, c, admin_email, [admin_clau])
            obrir_menu(pg3, c)
            expect(pg3.get_by_role("link", name=re.compile("Administració"))).to_be_visible()
            pg3.keyboard.press("Escape")
        with pas(c, pg, "Persona no admin: #/admin no es pot veure"):
            anar(pg, c, "/admin")
            assert not pg.get_by_role("heading", name="Administració").count(), "una persona no admin veu el panell"
            c.shot(pg, "admin-denegat-no-admin")
        with pas(c, pg3, "Admin: categories (crear, editar, eliminar) amb alertes"):
            anar(pg3, c, "/admin")
            pg3.get_by_role("button", name="Nova categoria").click()
            pg3.get_by_role("dialog").get_by_label("Nom").fill(nom_cat)
            pg3.get_by_role("dialog").get_by_role("button", name="Crea la categoria").click()
            expect(alerta(pg3, "success", "categoria s'ha creat").first).to_be_visible()
            CREATS["categories"].append(nom_cat)
            c.shot(pg3, "admin-categories")
            pg3.get_by_role("button", name=f"Edita {nom_cat}").click()
            pg3.get_by_role("dialog").get_by_label("Nom").fill(nom_cat + " ed")
            pg3.get_by_role("dialog").get_by_role("button", name="Desa els canvis").click()
            expect(alerta(pg3, "success", "actualitzat").first).to_be_visible()
            pg3.get_by_role("button", name=f"Elimina {nom_cat} ed").click()
            pg3.get_by_role("dialog").get_by_role("button", name="Elimina").click()
            expect(alerta(pg3, "success", "eliminat").first).to_be_visible()
            CREATS["categories"].remove(nom_cat)
        with pas(c, pg3, "Admin: no es pot desactivar una persona amb prestecs actius (error)"):
            anar(pg3, c, "/admin")
            pg3.get_by_role("tab", name="Persones usuàries").click()
            pg3.get_by_label("Cerca una persona").fill(emailT.split("@")[0])
            pg3.wait_for_timeout(1500)
            c.shot(pg3, "admin-persones")
            pg3.get_by_role("button", name=re.compile(rf"Desactiva el compte de {nomT}Ed")).locator("visible=true").first.click()
            pg3.get_by_role("dialog").get_by_role("button", name="Desactiva").click()
            expect(alerta(pg3, "danger", "préstecs actius").first).to_be_visible()
            c.shot(pg3, "admin-desactivar-error-prestecs-actius")
        with pas(c, pg3, "Admin: tots els prestecs, amb algun de retardat (si n'hi ha al seed)"):
            anar(pg3, c, "/prestecs?pestanya=tots")
            pg3.get_by_role("tab", name="Tots els préstecs").click()
            pg3.wait_for_timeout(900)
            c.shot(pg3, "admin-tots-els-prestecs")
            pg3.locator("#filtre-estat").select_option("retardat")
            pg3.wait_for_timeout(900)
            c.shot(pg3, "prestec-retardat")
            assert pg3.get_by_text(re.compile("Retardat", re.I)).locator("visible=true").count() >= 1, "no hi ha cap prestec retardat"
    else:
        registrar(ample, "Bloc d'administracio", False, "omes: falta ECOTRADE_ADMIN_PASS")

    # ------------------------------------------------------------- tornar els prestecs i baixa definitiva
    with pas(c, pg, "Retorn dels 3 prestecs (modal de confirmacio): queden com a Retornat"):
        for r in triats[:3]:
            tornar(pg, c, r["titol"], "Els que he demanat", captures=(r is triats[0]))
        anar(pg, c, "/prestecs")
        expect(pg.get_by_role("button", name=re.compile("Marca com a retornat"))).to_have_count(0)
        expect(pg.locator(".badge", has_text="Retornat").locator("visible=true")).to_have_count(3)
        c.shot(pg, "prestecs-retornats")
    if admin_clau:
        with pas(c, pg3, "Admin: desactivar la persona (sense prestecs) i reactivar-la"):
            anar(pg3, c, "/admin")
            pg3.get_by_role("tab", name="Persones usuàries").click()
            pg3.get_by_label("Cerca una persona").fill(emailT.split("@")[0])
            pg3.wait_for_timeout(1500)
            pg3.get_by_role("button", name=re.compile(rf"Desactiva el compte de {nomT}Ed")).locator("visible=true").first.click()
            pg3.get_by_role("dialog").get_by_role("button", name="Desactiva").click()
            expect(alerta(pg3, "success", "desactivat").first).to_be_visible()
            c.shot(pg3, "admin-desactivada")
        with pas(c, pg, "Compte desactivat: la sessio queda tancada (401) i el login dona 403"):
            anar(pg, c, "/cataleg")
            pg.wait_for_timeout(1500)
            if "#/login" not in pg.url:
                pg.locator("#filtre-q").fill("a")
                pg.wait_for_timeout(1500)
            expect(pg).to_have_url(re.compile(r"#/login"))
            pg.get_by_label("Correu electrònic").fill(emailT)
            pg.get_by_label("Contrasenya").fill(clauT)
            pg.get_by_role("button", name="Inicia la sessió").click()
            expect(alerta(pg, "danger", "desactivat").first).to_be_visible()
            c.shot(pg, "login-compte-desactivat")
        with pas(c, pg3, "Admin: reactivar el compte"):
            pg3.get_by_role("button", name=re.compile(rf"Reactiva el compte de {nomT}Ed")).locator("visible=true").first.click()
            pg3.get_by_role("dialog").get_by_role("button", name="Reactiva").click()
            expect(alerta(pg3, "success", "reactivat").first).to_be_visible()
        with pas(c, pg, "Despres de reactivar, la persona pot tornar a entrar"):
            iniciar(pg, c, emailT, clauT)
        ctx3.close()
    c.recup.pop(pg, None)  # despres de la baixa no s'ha de tornar a entrar
    c.recup.pop(pg2, None)
    with pas(c, pg, "Perfil: baixa definitiva sense prestecs (alerta verda) i login posterior dona 403"):
        anar(pg, c, "/perfil")
        pg.get_by_role("button", name="Dóna'm de baixa").click()
        dialeg = pg.get_by_role("dialog")
        dialeg.get_by_label("Escriu la contrasenya per confirmar").fill(clauT)
        dialeg.get_by_role("button", name="Dóna'm de baixa").click()
        expect(alerta(pg, "success", "donat de baixa").first).to_be_visible()
        c.shot(pg, "perfil-baixa-feta")
        iniciar_fallit = pg
        anar(pg, c, "/login")
        iniciar_fallit.get_by_label("Correu electrònic").fill(emailT)
        iniciar_fallit.get_by_label("Contrasenya").fill(clauT)
        iniciar_fallit.get_by_role("button", name="Inicia la sessió").click()
        expect(alerta(pg, "danger").first).to_be_visible()
    with pas(c, pg2, "Segona persona: baixa definitiva"):
        anar(pg2, c, "/perfil")
        pg2.get_by_role("button", name="Dóna'm de baixa").click()
        dialeg = pg2.get_by_role("dialog")
        dialeg.get_by_label("Escriu la contrasenya per confirmar").fill(clauU)
        dialeg.get_by_role("button", name="Dóna'm de baixa").click()
        expect(alerta(pg2, "success", "donat de baixa").first).to_be_visible()
    ctx.close()
    ctx2.close()


def llançar_navegador(p):
    """Obre Chromium. Si el predeterminat no arrenca, prova variants i navegadors del sistema i explica el motiu."""
    intents = [
        ("Chromium de Playwright", {}),
        ("Chromium sense GPU", {"args": ["--disable-gpu", "--disable-dev-shm-usage"]}),
        ("Chromium sense sandbox", {"args": ["--no-sandbox", "--disable-gpu"]}),
        ("Microsoft Edge del sistema", {"channel": "msedge"}),
        ("Google Chrome del sistema", {"channel": "chrome"}),
    ]
    errors = []
    for nom, opcions in intents:
        try:
            br = p.chromium.launch(**opcions)
            if errors:
                print(f"Navegador obert amb: {nom}", flush=True)
            return br
        except Exception as e:  # noqa: BLE001
            errors.append((nom, f"{type(e).__name__}: {e}".strip() or repr(e)))
    import platform
    import shutil
    print("\nNo s'ha pogut obrir cap navegador. Diagnostic:", file=sys.stderr)
    print(f"  Python {platform.python_version()} a {sys.executable}", file=sys.stderr)
    print(f"  Executable de Chromium: {p.chromium.executable_path} (existeix: {os.path.exists(p.chromium.executable_path)})", file=sys.stderr)
    print(f"  PLAYWRIGHT_BROWSERS_PATH={os.environ.get('PLAYWRIGHT_BROWSERS_PATH')!r}  LOCALAPPDATA={os.environ.get('LOCALAPPDATA')!r}", file=sys.stderr)
    print(f"  Edge: {shutil.which('msedge')}  Chrome: {shutil.which('chrome')}", file=sys.stderr)
    for nom, e in errors:
        print(f"  - {nom}: {e[:300] or '(missatge buit)'}", file=sys.stderr)
    print("  Per veure el detall: $env:DEBUG='pw:browser*'  i torna a executar-ho.", file=sys.stderr)
    sys.exit(2)


def main() -> int:
    ap = argparse.ArgumentParser()
    ap.add_argument("url")
    ap.add_argument("--prod", action="store_true")
    ap.add_argument("--out", default="docs/captures/revisio")
    ap.add_argument("--widths", default="375,768,1280")
    a = ap.parse_args()
    base = a.url.rstrip("/")
    admin_clau = os.environ.get("ECOTRADE_ADMIN_PASS") or None
    admin_email = os.environ.get("ECOTRADE_ADMIN_EMAIL", "admin@ecotrade.cat")
    out = Path(a.out)
    with sync_playwright() as p:
        br = llançar_navegador(p)
        for w in [int(x) for x in a.widths.split(",")]:
            print(f"=== Amplada {w}px ===", flush=True)
            recorregut(br, base, a.prod, out, w, admin_clau, admin_email)
        br.close()
    falles = [r for r in RESULTATS if not r[2]]
    print(f"\n{len(RESULTATS) - len(falles)} correctes, {len(falles)} amb problemes de {len(RESULTATS)}")
    for r in falles:
        print(f"  [{r[0]}] {r[1]}: {r[3]}")
    print("\nPersones creades (donades de baixa):", ", ".join(CREATS["usuaris"]) or "-")
    print("Neteja pendent a la BBDD (phpMyAdmin): vegeu el SQL que dona l'assistent.")
    return 1 if falles else 0


if __name__ == "__main__":
    sys.exit(main())
