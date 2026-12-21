"""
Fixtures E2E: arrenquen l'aplicacio real (php -S + dev-router.php) sobre la BBDD de proves
(ecotrade_test, variables d'entorn ECOTRADE_DB_*) i la deixen com el seed abans de cada test.
"""
import os
import socket
import subprocess
import time
import urllib.request
from datetime import date, datetime, timedelta
from pathlib import Path
from zoneinfo import ZoneInfo

import pytest

ARREL = Path(__file__).resolve().parents[2]
CAPTURES = ARREL / "docs" / "captures"
ENTORN_DB = {
    "ECOTRADE_DB_HOST": "127.0.0.1",
    "ECOTRADE_DB_PORT": "3306",
    "ECOTRADE_DB_NAME": "ecotrade_test",
    "ECOTRADE_DB_USER": "ecotrade_test",
    "ECOTRADE_DB_PASS": "ecotrade_test_pw",
}


def _entorn() -> dict:
    entorn = os.environ.copy()
    for clau, valor in ENTORN_DB.items():
        entorn.setdefault(clau, valor)
    return entorn


def _port_lliure() -> int:
    with socket.socket() as s:
        s.bind(("127.0.0.1", 0))
        return s.getsockname()[1]


def avui_madrid() -> date:
    """El "avui" de l'aplicacio (Europe/Madrid), no el del sistema on corre el test."""
    return datetime.now(ZoneInfo("Europe/Madrid")).date()


def dia(offset: int) -> str:
    return (avui_madrid() + timedelta(days=offset)).isoformat()


@pytest.fixture(scope="session")
def servidor():
    entorn = _entorn()
    port = _port_lliure()
    proc = subprocess.Popen(
        ["php", "-S", f"127.0.0.1:{port}", "dev-router.php"],
        cwd=ARREL, env=entorn, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL,
    )
    url = f"http://127.0.0.1:{port}"
    try:
        limit = time.time() + 30
        while time.time() < limit:
            try:
                with urllib.request.urlopen(f"{url}/api/health", timeout=2) as r:
                    if r.status == 200:
                        break
            except Exception:
                time.sleep(0.3)
        else:
            raise RuntimeError("El servidor PHP no ha arrencat (comprova la BBDD de proves).")
        yield url
    finally:
        proc.terminate()  # nomes el proces que hem arrencat nosaltres
        try:
            proc.wait(timeout=10)
        except subprocess.TimeoutExpired:
            proc.kill()


@pytest.fixture(autouse=True)
def bd_neta(servidor):
    """Abans de cada test: ecotrade_test torna a ser exactament el seed."""
    r = subprocess.run(
        ["php", "tests/e2e/preparar_bd.php"], cwd=ARREL, env=_entorn(),
        capture_output=True, text=True, timeout=120,
    )
    assert r.returncode == 0, f"No s'ha pogut preparar la BBDD: {r.stdout}{r.stderr}"


@pytest.fixture(scope="session")
def base_url(servidor):
    return servidor


@pytest.fixture(scope="session")
def browser_context_args(browser_context_args):
    return {
        **browser_context_args,
        "viewport": {"width": 1280, "height": 800},
        "locale": "ca-ES",
        "timezone_id": "Europe/Madrid",
    }


@pytest.fixture
def captura(page):
    """captura(nom): desa docs/captures/<nom>.png amb la pagina tal com esta."""
    CAPTURES.mkdir(parents=True, exist_ok=True)

    def fer(nom: str, pagina_completa: bool = False):
        page.screenshot(path=str(CAPTURES / f"{nom}.png"), full_page=pagina_completa)

    return fer


@pytest.fixture
def entrar(page, base_url):
    """entrar(email): inicia sessio amb la contrasenya del seed i espera l'alerta de benvinguda."""

    def fer(email: str, contrasenya: str = "Usuari-2026"):
        page.goto(f"{base_url}/#/login")
        page.get_by_label("Correu electrònic").fill(email)
        page.get_by_label("Contrasenya").fill(contrasenya)
        page.get_by_role("button", name="Inicia la sessió").click()
        page.locator("#alertes .alert-success").first.wait_for()

    return fer


@pytest.fixture
def sortir(page):
    def fer():
        page.get_by_role("button", name="Surt", exact=False).click()
        page.get_by_role("heading", name="Inicia la sessió").wait_for()

    return fer
