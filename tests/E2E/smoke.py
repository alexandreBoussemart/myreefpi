"""Test bout en bout de l'appli Symfony : login, pages, formulaires (avec CSRF), AJAX, sécurité."""
import http.cookiejar
import json
import re
import sys
import urllib.parse
import urllib.request
from html.parser import HTMLParser

BASE = sys.argv[1] if len(sys.argv) > 1 else "http://localhost:8080"
USER, PWD = (sys.argv[2], sys.argv[3]) if len(sys.argv) > 3 else ("admin", "admin")
PAGES = ["/", "/configuration", "/analyse", "/cablage", "/logs", "/monitoring", "/relais", "/capteurs", "/filtre-rouleau", "/pompes-doseuses", "/nourrissage", "/crons"]
ERR = re.compile(r"(Fatal error|Warning:|Deprecated:|Notice:|Uncaught|Exception|Twig\\Error|An exception has been thrown)[^\n<]{0,200}")


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *a, **k):
        return None


jar = http.cookiejar.CookieJar()
opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar), NoRedirect)
fails = 0


def fetch(path, data=None, headers=None):
    url = path if path.startswith("http") else BASE + path
    req = urllib.request.Request(url, data=urllib.parse.urlencode(data).encode() if data is not None else None, headers=headers or {})
    try:
        r = opener.open(req, timeout=180)
        return r.status, r.read().decode("utf-8", "replace"), r.headers
    except urllib.error.HTTPError as e:
        return e.code, e.read().decode("utf-8", "replace"), e.headers


def check(label, ok, detail=""):
    global fails
    fails += not ok
    print(f"[{'ok' if ok else 'ÉCHEC'}] {label} {detail}")


def errors(body):
    return sorted(set(m.group(0)[:160] for m in ERR.finditer(body)))


# --- non connecté : redirection vers /login
st, _, h = fetch("/configuration")
check("accès anonyme redirigé vers login", st == 302 and "/login" in (h.get("Location") or ""), f"{st} {h.get('Location')}")

# --- login
st, body, _ = fetch("/login")
token = re.search(r'name="_csrf_token" value="([^"]+)"', body).group(1)
st, _, h = fetch("/login", {"_username": "e2e-intrus", "_password": "mauvais", "_csrf_token": token})
st2, body2, _ = fetch("/login")
# refus, ou limitation des tentatives (5 échecs en 15 min, atteinte si make e2e est relancé souvent)
check("mauvais mot de passe refusé", "Identifiants invalides" in body2 or "Trop de tentatives" in body2)
token = re.search(r'name="_csrf_token" value="([^"]+)"', body2).group(1)
st, _, h = fetch("/login", {"_username": USER, "_password": PWD, "_csrf_token": token})
check("login", st == 302 and "/login" not in (h.get("Location") or ""), f"{st} {h.get('Location')}")

# --- pages
app_token = None
for page in PAGES:
    st, body, _ = fetch(page)
    errs = errors(body) if page != "/logs" else []  # /logs affiche le journal, qui peut contenir des messages d'erreur
    check(f"GET {page}", st == 200 and not errs, f"{st} {errs[:2]}")
    m = re.search(r'name="_token" value="([^"]+)"', body)
    app_token = app_token or (m and m.group(1))


class Forms(HTMLParser):
    def __init__(self):
        super().__init__()
        self.forms, self.cur = [], None

    def handle_starttag(self, tag, attrs):
        a = dict(attrs)
        if tag == "form":
            self.cur = {"action": a.get("action", ""), "method": a.get("method", "get").lower(), "id": a.get("id"), "fields": []}
        elif self.cur is not None and tag == "input" and a.get("name"):
            t = a.get("type", "text")
            if t == "checkbox":
                if "checked" in a:
                    self.cur["fields"].append((a["name"], "on"))
            else:
                v = a.get("value", "")
                if not v:
                    v = {"date": "2026-11-02", "number": "12"}.get(t, "1" if a["name"].startswith("value") else "test")
                self.cur["fields"].append((a["name"], v))

    def handle_endtag(self, tag):
        if tag == "form" and self.cur is not None:
            self.forms.append(self.cur)
            self.cur = None


# --- formulaires (sauf suppressions, testées à part)
for page in PAGES:
    st, body, _ = fetch(page)
    p = Forms()
    p.feed(body)
    for f in p.forms:
        if f["method"] != "post" or f["action"].startswith("javascript") or "supprimer" in f["action"] or "/logs/vider/" in f["action"] or f["id"] in ("actions-rapides", "form-mail", "form-push") or f["action"].endswith("/configuration/statuts") or "/pompes-doseuses/" in f["action"] or "/nourrissage/" in f["action"] or "/home-assistant/" in f["action"]:
            continue
        st, rbody, h = fetch(urllib.parse.urljoin(BASE + page, f["action"]), dict(f["fields"]))
        check(f"POST {f['action']} (depuis {page})", st in (200, 302) and not errors(rbody), f"{st} {errors(rbody)[:2]}")

# les formulaires Pause / Changement d'eau ont mis écumeur, osmolateur, brassage, remontée et filtre à rouleau en pause : on la lève (prises rallumées)
for t in ("ecumeur", "osmolateur", "brassage", "remontee", "filtre_rouleau"):
    st, rbody, _ = fetch(f"/reprise/{t}", {"_token": app_token})
    check(f"reprise {t}", st in (200, 302), str(st))

# réserves : bidon rempli puis suivi arrêté (état d'origine), valeurs invalides refusées (messages lus sur la page suivante)
def post_then(path, data, page):
    st, _, _ = fetch(path, dict(data, _token=app_token))
    return st, fetch(page)[1]

st, body = post_then("/pompes-doseuses/1/bidon", {"action": "fill", "container": "2000"}, "/pompes-doseuses")
check("bidon rempli", st == 302 and "2 000 / 2 000 ml" in body, str(st))
st, body = post_then("/pompes-doseuses/1/bidon", {"action": "fill", "container": "abc"}, "/pompes-doseuses")
check("capacité de bidon invalide refusée", "Capacité du bidon" in body, str(st))
st, body = post_then("/pompes-doseuses/1/bidon", {"action": "stop"}, "/pompes-doseuses")
check("suivi du bidon arrêté", st == 302 and "suivi du bidon arrêté" in body, str(st))
st, body = post_then("/filtre-rouleau/rouleau", {"action": "save", "length_m": "0", "advance_cm": "5"}, "/filtre-rouleau")
check("longueur du rouleau invalide refusée", "longueur de 1 à 500 m" in body, str(st))

# --- AJAX
hdr = {"X-CSRF-TOKEN": app_token}
# interrupteurs renvoyés tels qu'affichés (une liste figée désactiverait ceux ajoutés depuis)
st, body, _ = fetch("/configuration")
p = Forms()
p.feed(body)
statuses = [field for f in p.forms if f["action"].endswith("/configuration/statuts") for field in f["fields"]]
st, body, _ = fetch("/configuration/statuts", statuses, hdr)
check("AJAX statuts", st == 200 and body == "ok", f"{st} {body[:80]}")
# actions rapides renvoyées telles qu'affichées (sinon l'osmolateur, absent de la liste, était désactivé)
st, body, _ = fetch("/")
p = Forms()
p.feed(body)
quick = [field for f in p.forms if f["id"] == "actions-rapides" for field in f["fields"]]
st, body, _ = fetch("/actions-rapides", quick, hdr)
check("AJAX actions rapides", st == 200, f"{st}")
st, body, _ = fetch("/configuration/temperature/eau", {}, hdr)
check("AJAX température eau", st == 200 and "°C" in body, body[:60])
st, body, _ = fetch("/crons/run", {"file": "app:cron:timer"}, hdr)
check("AJAX run cron", st == 200 and "Erreur" not in body, body[:120])
# mail de test (Mailpit) : le formulaire des notifications n'est pas enregistré, pour ne pas modifier la config locale
MAIL = {"mail_host": "mailpit", "mail_port": "1025", "mail_encryption": "none", "mail_from_email": "e2e@myreefpi.test", "mail_to_email": "local@myreefpi.test"}
st, body, _ = fetch("/configuration/mail/test", MAIL, hdr)
check("AJAX mail de test", st == 200 and '"ok":true' in body, body[:160])
st, body, _ = fetch("/configuration/mail/test", dict(MAIL, mail_to_email="pas-une-adresse"), hdr)
check("mail de test : destinataire invalide refusé", st == 400, f"{st} {body[:100]}")
# notification iPhone : sujet invalide refusé sans appel au serveur ntfy
st, body, _ = fetch("/configuration/iphone/test", {"push_server": "https://ntfy.sh", "push_topic": "court", "push_min_level": "importante", "test_level": "critique"}, hdr)
check("notification iPhone : sujet invalide refusé", st == 400 and "Sujet invalide" in body, f"{st} {body[:120]}")

st, body, _ = fetch("/urgence")
check("LED d'urgence : état JSON", st == 200 and '"level"' in body and '"tasks"' in body and '"disabled"' in body, body[:120])
st, body, _ = fetch("/relais")
check("Relais : module 8 relais du boîtier (K1 à K8)", st == 200 and body.count('class="board-relay"') == 8 and "K8" in body, f"{st}")
st, body, _ = fetch("/relais/nourrisseur_coraux/test", {}, hdr)
check("Relais : test 1 s d'un relais du module", st == 200 and '"on":false' in body and "Test du relais 15" in body, f"{st} {body[:160]}")
st, body, _ = fetch("/relais/brassage_1/test", {}, hdr)
check("Relais : test refusé hors du module 8 relais", st == 404, f"{st}")
st, body, _ = fetch("/capteurs/etat")
check("Capteurs : état en direct (JSON)", st == 200 and body.count('"raw"') == 10 and '"fuite"' in body, f"{st} {body[:160]}")
st, body, _ = fetch("/relais/ecumeur/essai/on", {}, dict(hdr, **{"X-Requested-With": "XMLHttpRequest"}))
check("Relais : test direct de l'écumeur", st == 200 and '"on":true' in body and "auto suspendu" in body, f"{st} {body[:160]}")
st, body, _ = fetch("/relais/essai/fin", {}, hdr)
check("Relais : fin du test direct (retour à la page)", st == 302, f"{st}")
st, body, _ = fetch("/monitoring/alimentation")
check("Monitoring : alimentation en direct (JSON)", st == 200 and '"now"' in body and '"boot"' in body, body[:120])

# Home Assistant : état en lecture seule protégé par le jeton
st, body, _ = fetch("/configuration")
ha = re.search(r'id="ha-token" class="form-control ha-token" readonly value="([0-9a-f]+)"', body)
st, body, _ = fetch("/api/etat", headers={"Authorization": "Bearer mauvais"})
check("API Home Assistant : jeton invalide refusé", st == 401, f"{st}")
st, body, _ = fetch("/api/etat?token=" + (ha.group(1) if ha else ""))
check("API Home Assistant : jeton dans l'URL refusé (il finirait dans les logs)", st == 401, f"{st}")
st, body, _ = fetch("/api/etat", headers={"Authorization": "Bearer " + (ha.group(1) if ha else "")})
check("API Home Assistant : état et phrase", st == 200 and '"speech"' in body, body[:160])

# web app (iPhone) : manifeste lisible et icône servie
st, body, _ = fetch("/manifest.webmanifest")
manifest = json.loads(body) if st == 200 else {}
check("web app : manifeste", manifest.get("display") == "standalone" and "start_url" in manifest, body[:100])
icon = next((i["src"] for i in manifest.get("icons", []) if i.get("sizes") == "192x192"), "")
st, _, _ = fetch(urllib.parse.urljoin(BASE + "/", icon)) if icon else (0, "", {})
check("web app : icône", st == 200, f"{st} {icon}")

# --- sécurité
st, body, _ = fetch("/crons/run", {"file": "cache:clear"}, hdr)
check("run d'une commande hors liste refusé", st == 400, f"{st}")
st, body, _ = fetch("/analyse", {"value_ca": "420"})
check("POST sans jeton CSRF refusé", st == 403, f"{st}")
st, body, _ = fetch("/changement-eau", {"_token": app_token, "value": "<script>alert(1)</script>"})
check("valeur non numérique refusée", st == 302)
# « Vider les logs » : seulement les refus (l'appel réel effacerait l'historique de la base testée)
check("vider les logs : sans jeton CSRF refusé", fetch("/logs/vider/journal", {})[0] == 403)
check("vider les logs : lecture seule en GET", fetch("/logs/vider/journal")[0] != 200)
for gone in ("/budget", "/entretien", "/schema", "/page-inexistante"):
    st, body, h = fetch(gone)
    check(f"page {gone} introuvable : redirigée vers l'accueil", st == 302 and urllib.parse.urlparse(h.get("Location") or "").path.rstrip("/") == urllib.parse.urlparse(BASE).path.rstrip("/"), f"{st} {h.get('Location')}")
print("TOTAL ÉCHECS:", fails)
sys.exit(1 if fails else 0)
