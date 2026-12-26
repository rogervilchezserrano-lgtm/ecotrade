"""
Proves de punta a punta en un navegador real (Chromium via Playwright) sobre la BBDD de proves.
Persones del seed: Marc (marc@ecotrade.cat, propietari del trepant percutor), Laura (laura@ecotrade.cat).
Contrasenya de les persones usuaries del seed: Usuari-2026.
"""
import re

from playwright.sync_api import expect

from conftest import CAPTURES, dia

MARC = "marc@ecotrade.cat"
LAURA = "laura@ecotrade.cat"


def alerta(page, tipus, text=None):
    """Alertes d'un tipus (opcionalment, la que conte el text: n'hi pot haver de les accions anteriors)."""
    loc = page.locator(f"#alertes .alert-{tipus}")
    return loc.filter(has_text=text) if text else loc


# ---------------------------------------------------------------- login

def test_login_correcte(page, base_url, captura):
    page.goto(f"{base_url}/#/login")
    captura("01-login")
    page.get_by_label("Correu electrònic").fill(LAURA)
    page.get_by_label("Contrasenya").fill("Usuari-2026")
    page.get_by_role("button", name="Inicia la sessió").click()

    expect(alerta(page, "success", "Hola, Laura").first).to_be_visible()
    expect(alerta(page, "success").first).to_have_attribute("role", "alert")
    expect(page).to_have_url(re.compile(r"#/cataleg"))
    expect(page.get_by_role("button", name="Surt (Laura)")).to_be_visible()
    expect(page.get_by_role("heading", name="Catàleg de recursos")).to_be_visible()
    captura("02-login-correcte-cataleg")


def test_login_incorrecte(page, base_url, captura):
    page.goto(f"{base_url}/#/login")
    page.get_by_label("Correu electrònic").fill(LAURA)
    page.get_by_label("Contrasenya").fill("contrasenya-equivocada")
    page.get_by_role("button", name="Inicia la sessió").click()

    expect(alerta(page, "danger", "Credencials incorrectes").first).to_be_visible()
    expect(page).to_have_url(re.compile(r"#/login"))
    expect(page.get_by_role("button", name="Surt", exact=False)).to_have_count(0)
    captura("03-login-incorrecte")


def test_compte_desactivat_no_pot_entrar(page, base_url):
    page.goto(f"{base_url}/#/login")
    page.get_by_label("Correu electrònic").fill("jordi@ecotrade.cat")
    page.get_by_label("Contrasenya").fill("Usuari-2026")
    page.get_by_role("button", name="Inicia la sessió").click()

    expect(alerta(page, "danger", "desactivat").first).to_be_visible()


def test_ruta_protegida_redirigeix_al_login(page, base_url, captura):
    page.goto(f"{base_url}/#/prestecs")

    expect(page).to_have_url(re.compile(r"#/login"))
    expect(page.get_by_role("heading", name="Inicia la sessió")).to_be_visible()
    captura("04-ruta-protegida-redirigeix-a-login")


def test_despres_del_login_es_torna_a_la_ruta_demanada(page, base_url, entrar):
    page.goto(f"{base_url}/#/prestecs")
    page.get_by_label("Correu electrònic").fill(LAURA)
    page.get_by_label("Contrasenya").fill("Usuari-2026")
    page.get_by_role("button", name="Inicia la sessió").click()

    expect(page.get_by_role("heading", name="Els meus préstecs")).to_be_visible()


# ---------------------------------------------------------------- escenari 1

def test_escenari_1_laura_demana_el_trepant_i_marc_el_marca_com_a_retornat(page, base_url, entrar, sortir, captura):
    entrar(LAURA)

    # Laura busca el trepant de Marc al cataleg
    page.locator("#filtre-q").fill("percutor")
    page.get_by_role("link", name="Trepant percutor Bosch", exact=True).click()
    expect(page.get_by_role("heading", name="Trepant percutor Bosch", level=1)).to_be_visible()
    expect(page.get_by_text("Disponible").first).to_be_visible()
    captura("05-escenari1-detall-disponible")

    # Demana el prestec (2 passos)
    page.get_by_role("button", name="Sol·licita el préstec").click()
    modal = page.get_by_role("dialog")
    modal.get_by_label("Data d'inici").fill(dia(0))
    modal.get_by_label("Data de retorn prevista").fill(dia(7))
    captura("06-escenari1-modal-dates")
    modal.get_by_role("button", name="Continua").click()
    expect(modal.get_by_text("Pas 2 de 2")).to_be_visible()
    captura("07-escenari1-modal-resum")
    modal.get_by_role("button", name="Confirma el préstec").click()

    # Alerta verda i estat "Prestat"
    expect(alerta(page, "success", "Préstec registrat").first).to_be_visible()
    expect(page.locator(".badge-estat", has_text="Prestat")).to_be_visible()
    expect(page.get_by_role("button", name="Sol·licita el préstec")).to_have_count(0)
    captura("08-escenari1-prestat-alerta-verda")

    # Laura ho veu a "Els meus prestecs"
    page.goto(f"{base_url}/#/prestecs")
    expect(page.get_by_role("link", name="Trepant percutor Bosch", exact=True)).to_be_visible()
    captura("09-escenari1-prestecs-laura")
    sortir()

    # Marc ho marca com a retornat
    entrar(MARC)
    page.goto(f"{base_url}/#/prestecs")
    page.get_by_role("tab", name="Els que he deixat").click()
    page.get_by_role("button", name="Marca com a retornat: Trepant percutor Bosch").click()
    dialeg = page.get_by_role("dialog")
    expect(dialeg).to_contain_text("Marcar com a retornat")
    captura("10-escenari1-confirmacio-retorn")
    dialeg.get_by_role("button", name="Sí, ja s'ha retornat").click()

    expect(alerta(page, "success", "marcat com a retornat").first).to_be_visible()
    captura("11-escenari1-retornat")

    # El recurs torna a estar disponible
    page.goto(f"{base_url}/#/recurs/17")
    expect(page.locator(".badge-estat", has_text="Disponible")).to_be_visible()


# ---------------------------------------------------------------- escenari 2

def test_escenari_2_laura_publica_el_tripode_i_l_edita(page, base_url, entrar, captura):
    entrar(LAURA)
    page.goto(f"{base_url}/#/recursos/nou")
    expect(page.get_by_role("heading", name="Publica un recurs")).to_be_visible()

    page.get_by_label("Títol").fill("Trípode fotogràfic")
    page.get_by_label("Descripció").fill("Trípode d'alumini de 1,6 m amb rotula de bola i bossa de transport.")
    page.get_by_label("Categoria").select_option(label="Electrònica")
    captura("12-escenari2-formulari-publicar")
    page.get_by_role("button", name="Publica", exact=True).click()
    expect(alerta(page, "success", "publicat correctament").first).to_be_visible()

    # Apareix a "Els meus recursos"
    page.goto(f"{base_url}/#/meus-recursos")
    expect(page.get_by_role("link", name="Trípode fotogràfic", exact=True)).to_be_visible()
    captura("13-escenari2-meus-recursos")

    # L'edita
    page.get_by_role("link", name=re.compile("Edita.*Trípode fotogràfic")).click()
    expect(page.get_by_role("heading", name="Edita el recurs")).to_be_visible()
    page.get_by_label("Títol").fill("Trípode fotogràfic de carboni")
    page.get_by_label("Estat").select_option(label="No disponible")
    page.get_by_role("button", name="Desa els canvis").click()
    expect(alerta(page, "success", "canvis s'han desat").first).to_be_visible()

    page.goto(f"{base_url}/#/meus-recursos")
    expect(page.get_by_role("link", name="Trípode fotogràfic de carboni", exact=True)).to_be_visible()
    expect(page.locator(".badge-estat", has_text="No disponible").first).to_be_visible()
    captura("14-escenari2-editat")


def test_formulari_mostra_errors_de_validacio_al_costat_del_camp(page, base_url, entrar, captura):
    entrar(LAURA)
    page.goto(f"{base_url}/#/recursos/nou")
    page.get_by_label("Títol").fill("ab")
    page.get_by_role("button", name="Publica", exact=True).click()

    expect(page.locator("#titol")).to_have_attribute("aria-invalid", "true")
    expect(page.locator(".invalid-feedback:visible").first).to_be_visible()
    captura("15-validacio-formulari")


# ---------------------------------------------------------------- eliminar amb modal

def test_eliminar_recurs_sense_historial_demana_confirmacio_i_l_esborra(page, base_url, entrar, captura):
    entrar(MARC)
    page.goto(f"{base_url}/#/recurs/2")  # Joc de claus fixes: cap prestec
    expect(page.get_by_role("heading", name="Joc de claus fixes", level=1)).to_be_visible()

    # Cancel·lar no elimina res
    page.get_by_role("button", name="Elimina").click()
    dialeg = page.get_by_role("dialog")
    expect(dialeg).to_contain_text("Eliminar el recurs")
    captura("16-eliminar-modal-confirmacio")
    dialeg.get_by_role("button", name="Cancel·la").click()
    expect(dialeg).to_have_count(0)
    page.goto(f"{base_url}/#/meus-recursos")
    expect(page.get_by_role("link", name="Joc de claus fixes", exact=True)).to_be_visible()

    # Confirmar l'elimina definitivament
    page.get_by_role("link", name="Joc de claus fixes", exact=True).click()
    page.get_by_role("button", name="Elimina").click()
    page.get_by_role("dialog").get_by_role("button", name="Sí, elimina").click()
    expect(alerta(page, "success", "eliminat definitivament").first).to_be_visible()
    expect(page.get_by_role("link", name="Joc de claus fixes", exact=True)).to_have_count(0)
    captura("17-eliminar-fet")


def test_eliminar_recurs_amb_historial_el_dona_de_baixa(page, base_url, entrar):
    entrar(MARC)
    page.goto(f"{base_url}/#/recurs/3")  # Escala: te un prestec retornat al seed
    page.get_by_role("button", name="Elimina").click()
    page.get_by_role("dialog").get_by_role("button", name="Sí, elimina").click()

    expect(alerta(page, "success", "donat de baixa").first).to_be_visible()


def test_no_es_pot_eliminar_un_recurs_amb_prestec_actiu(page, base_url, entrar):
    entrar(LAURA)
    page.goto(f"{base_url}/#/recurs/1")  # Trepant sense fil: prestat a Marc
    page.get_by_role("button", name="Elimina").click()
    page.get_by_role("dialog").get_by_role("button", name="Sí, elimina").click()

    expect(alerta(page, "danger", "préstec actiu").first).to_be_visible()


# ---------------------------------------------------------------- Els meus recursos sense text espuri

def test_els_meus_recursos_no_mostra_el_text_null(page, base_url, entrar):
    entrar(MARC)
    page.goto(f"{base_url}/#/meus-recursos")
    expect(page.get_by_role("heading", name="Els meus recursos")).to_be_visible()
    page.locator(".targeta-recurs").first.wait_for()
    contingut = page.locator("#app").inner_text()
    assert not re.search(r"\bnull\b", contingut), f"Apareix el text 'null' a Els meus recursos: {contingut[:200]!r}"


# ---------------------------------------------------------------- responsive 375 px

def test_vista_mobil_sense_scroll_horitzontal(browser, base_url):
    CAPTURES.mkdir(parents=True, exist_ok=True)
    context = browser.new_context(
        viewport={"width": 375, "height": 812}, locale="ca-ES", timezone_id="Europe/Madrid",
        is_mobile=True, has_touch=True, device_scale_factor=2,
    )
    page = context.new_page()
    try:
        def sense_scroll(nom):
            page.wait_for_load_state("networkidle")
            ample = page.evaluate("[document.documentElement.scrollWidth, window.innerWidth]")
            assert ample[0] <= ample[1], f"{nom}: scroll horitzontal ({ample[0]} > {ample[1]})"

        page.goto(f"{base_url}/#/login")
        page.get_by_role("heading", name="Inicia la sessió").wait_for()
        sense_scroll("login")
        page.screenshot(path=str(CAPTURES / "18-mobil-login.png"))

        page.get_by_label("Correu electrònic").fill(LAURA)
        page.get_by_label("Contrasenya").fill("Usuari-2026")
        page.get_by_role("button", name="Inicia la sessió").click()
        page.get_by_role("heading", name="Catàleg de recursos").wait_for()
        page.locator(".targeta-recurs").first.wait_for()
        sense_scroll("cataleg")
        page.screenshot(path=str(CAPTURES / "19-mobil-cataleg.png"))

        page.goto(f"{base_url}/#/recurs/17")
        page.get_by_role("heading", name="Trepant percutor Bosch", level=1).wait_for()
        sense_scroll("detall")

        page.goto(f"{base_url}/#/prestecs")
        page.get_by_role("heading", name="Els meus préstecs").wait_for()
        page.locator("#panell-prestecs").wait_for()
        sense_scroll("prestecs")
        page.screenshot(path=str(CAPTURES / "20-mobil-prestecs.png"))

        # La navbar es plega i s'obre amb el boto d'hamburguesa
        page.get_by_role("button", name=re.compile("menú|navegació|Menu", re.I)).first.click()
        expect(page.get_by_role("link", name="Els meus recursos")).to_be_visible()
        page.screenshot(path=str(CAPTURES / "21-mobil-menu.png"))
    finally:
        context.close()


# ---------------------------------------------------------------- desafiament anti-bots del hosting

HTML_DESAFIAMENT = "<html><body><script>/* desafiament anti-bots */</script></body></html>"


def test_resposta_html_en_lloc_de_json_recarrega_la_pagina_una_vegada(page, base_url):
    """InfinityFree serveix un desafiament HTML (200) quan caduca la seva cookie: s'ha de recarregar i seguir."""
    carregues = []
    page.on("load", lambda: carregues.append(1))
    estat = {"n": 0}

    def gestor(route):
        if estat["n"] == 0:
            estat["n"] += 1
            route.fulfill(status=200, content_type="text/html", body=HTML_DESAFIAMENT)
        else:
            route.continue_()

    page.route("**/api/auth/csrf", gestor)
    page.goto(f"{base_url}/#/login")

    expect(page.get_by_role("heading", name="Inicia la sessió")).to_be_visible()
    assert len(carregues) == 2, f"s'esperava 1 recàrrega (2 càrregues) i hi ha {len(carregues)}"
    assert page.evaluate("sessionStorage.getItem('ecotrade:recarrega-desafiament')") is None


def test_si_el_desafiament_persisteix_no_hi_ha_bucle_i_es_mostra_un_error_amable(page, base_url):
    carregues = []
    page.on("load", lambda: carregues.append(1))
    page.route("**/api/**", lambda route: route.fulfill(status=200, content_type="text/html", body=HTML_DESAFIAMENT))
    page.goto(f"{base_url}/#/login")

    expect(alerta(page, "danger", "Torna-ho a provar").first).to_be_visible()
    page.wait_for_timeout(1500)
    assert len(carregues) == 2, f"ha de recarregar una sola vegada i hi ha {len(carregues)} càrregues"
