"""Exercise automatic SQL access and immediate revocation through real CRM profiles."""
import http.cookiejar
from html.parser import HTMLParser
import os
import re
import secrets
import sys
from urllib.error import HTTPError
from urllib.parse import urlencode
from urllib.request import build_opener, HTTPCookieProcessor, Request


class Inputs(HTMLParser):
    def __init__(self):
        super().__init__()
        self.values = {}

    def handle_starttag(self, tag, attrs):
        attrs = dict(attrs)
        if tag == 'input' and 'name' in attrs:
            self.values[attrs['name']] = attrs.get('value', '')


root = sys.argv[1]
database = os.environ['TEST_MYSQL_DATABASE']
pma = '/phpmyadmin/index.php?' + urlencode({'route': '/database/structure', 'server': 1, 'db': database})
jar = http.cookiejar.MozillaCookieJar(sys.argv[2])
jar.load(ignore_discard=True, ignore_expires=True)
owner = build_opener(HTTPCookieProcessor(jar))
delegate = build_opener(HTTPCookieProcessor())


def read(client, path, data=None):
    with client.open(Request(root + path, data=urlencode(data).encode() if data else None), timeout=30) as response:
        return response.geturl(), response.read().decode()


def form(client, path, fields):
    _, html = read(client, path)
    inputs = Inputs()
    inputs.feed(html)
    return read(client, path, {**fields, 'csrf_token_name': inputs.values['csrf_token_name']})


def denied(client):
    for path in (pma, '/phpmyadmin/', '/phpmyadmin/js/messages.php'):
        try:
            read(client, path)
        except HTTPError as exc:
            assert exc.code == 403, exc.code
        else:
            raise AssertionError('Entrada sem permissão: ' + path)


def allowed(client):
    _, page = read(client, pma)
    assert 'tblclients' in page and 'name="pma_password"' not in page, 'Estrutura da base principal não abriu'


denied(delegate)
allowed(owner)
profile = dict(firstname='Admin', lastname='Delegado', email='delegado-ci@example.invalid',
               email_signature='', password=secrets.token_hex(16), administrator='on', database_grant_form='1')
location, _ = form(owner, '/admin/staff/member', profile)
target = re.search(r'/admin/staff/member/([0-9]+)/?$', location)
assert target and int(target[1]) > 1, 'O perfil do administrador de teste não foi criado'
path = '/admin/staff/member/' + target[1]
form(delegate, '/admin/authentication', {'email': profile['email'], 'password': profile['password']})
assert '/admin/authentication' not in read(delegate, '/admin')[0]
assert 'menu-item-phpmyadmin' not in read(delegate, '/admin')[1]
assert 'name="database_grant_form"' not in read(delegate, path)[1]
denied(delegate)
profile['password'] = ''
form(owner, path, {**profile, 'database_access': '1'})
assert 'menu-item-phpmyadmin' in read(delegate, '/admin')[1]
allowed(delegate)
form(owner, path, profile)
denied(delegate)
print('phpMyAdmin: base principal, sessão, perfil autorizado e revogação na sessão aberta verificados.')
