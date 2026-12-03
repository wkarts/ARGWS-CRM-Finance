"""Use the provisioned CRM session, then log in to the real MySQL server via phpMyAdmin."""
import http.cookiejar
from html.parser import HTMLParser
import os
from pathlib import Path
import sys
from urllib.error import HTTPError
from urllib.parse import urlencode, urljoin, urlsplit
from urllib.request import build_opener, HTTPCookieProcessor, Request, urlopen


class LoginForm(HTMLParser):
    def __init__(self):
        super().__init__()
        self.forms = []
        self.current = None

    def handle_starttag(self, tag, attrs):
        attrs = dict(attrs)
        if tag == "form":
            self.current = (attrs.get("action", ""), {})
            self.forms.append(self.current)
        if tag == "input" and self.current and attrs.get("name"):
            self.current[1][attrs["name"]] = attrs.get("value", "")

    def handle_endtag(self, tag):
        if tag == "form":
            self.current = None


base = sys.argv[1] + "/phpmyadmin/"
for path in ("", "index.php"):
    try:
        urlopen(base + path, timeout=10)
        raise RuntimeError("Acesso sem sessão CRM autorizado")
    except HTTPError as exc:
        assert exc.code == 403, exc.code

jar = http.cookiejar.MozillaCookieJar(sys.argv[2])
jar.load(ignore_discard=True, ignore_expires=True)
client = build_opener(HTTPCookieProcessor(jar))
with client.open(base, timeout=20) as response:
    page = response.read().decode()
assert "phpMyAdmin" in page, "Página do phpMyAdmin ausente"
parser = LoginForm()
parser.feed(page)
login = next((form for form in parser.forms if "pma_username" in form[1]), None)
assert login, "Formulário de autenticação MySQL ausente"
action, fields = login
url = urljoin(base, action)
assert urlsplit(url).netloc == urlsplit(base).netloc and urlsplit(url).path.startswith("/phpmyadmin/")
fields.update(pma_username=os.environ["TEST_MYSQL_USER"], pma_password=os.environ["TEST_MYSQL_PASSWORD"])
with client.open(Request(url, data=urlencode(fields).encode()), timeout=20) as response:
    signed_in = response.read().decode()
assert 'name="pma_password"' not in signed_in, "Autenticação recusada no MySQL"
with client.open(base + 'index.php?route=/server/databases', timeout=20) as response:
    databases = response.read().decode()
assert os.environ["TEST_MYSQL_DATABASE"] in databases, "Base do CRM ausente na lista de bancos"
print("phpMyAdmin: entrada protegida, login SQL e listagem da base do CRM confirmados.")
