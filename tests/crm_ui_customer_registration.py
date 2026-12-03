"""Check the actual CRM-rendered inputs at desktop and mobile widths."""
from pathlib import Path
import re
import subprocess
import sys
import tempfile

root = Path(__file__).resolve().parents[1]
source = Path(sys.argv[1]).read_text()
form = next(form for form in re.findall(r'<form\b[^>]*>.*?</form>', source, re.S | re.I)
            if 'data-customer-registry=' in form)
form = re.sub(r'<script\b.*?</script>', '', form, flags=re.S | re.I)
css = (root / 'assets/plugins/bootstrap/css/bootstrap.min.css').as_uri()
script = (root / 'assets/js/customer-registration.js').as_uri()
checks = """
const box = document.querySelector('[data-customer-registry]');
const form = box.closest('form');
const field = name => form.elements.namedItem(name);
function check(condition, message) { if (!condition) throw new Error(message); }
function selectType(type) { field('person_type').value = type; field('person_type').dispatchEvent(new Event('change')); }
try {
    form.querySelectorAll('.tab-pane').forEach(el => el.classList.add('active'));
    for (const [kind, key] of [['cep','zip'], ['cnpj','vat']]) {
        const btn = form.querySelector('[data-registry-kind='+kind+']');
        const a = field(key).getBoundingClientRect(), b = btn.getBoundingClientRect();
        check(a.width > 35 && b.width > 35 && Math.abs(a.right-b.left) < 4 && Math.abs(a.top-b.top) < 5, key);
    }
    field('rg').value = '123456';
    selectType('pj');
    check(field('rg').disabled && !field('trade_name').disabled && box.textContent.includes('Razão social'), 'PJ');
    selectType('pf');
    check(field('trade_name').disabled && !field('rg').disabled && field('rg').value === '123456', 'PF');
    check(!box.querySelector('[data-registry-kind=cnpj]').getBoundingClientRect().width, 'CNPJ para PF');
    selectType('');
    field('vat').value = '04.252.011/0001-10';
    field('vat').dispatchEvent(new Event('input'));
    check(field('rg').disabled && box.querySelector('[data-field-caption]').textContent === 'CNPJ', 'Inferência');
    window.jQuery = {ajax: () => ({done(fn) {fn({fields:{company:'Nome consultado',trade_name:'Fantasia'}});return this;},fail(){}})};
    field('company').value = 'Nome anterior';
    box.querySelector('[data-registry-kind=cnpj]').click();
    const preview = box.querySelector('[data-registry-preview]');
    check(!preview.querySelector('input[type=checkbox]').checked, 'Sobrescrita de nome');
    preview.querySelectorAll('button')[1].click();
    check(field('company').value === 'Nome anterior' && !preview.children.length, 'Descartar');
    box.querySelector('[data-registry-kind=cnpj]').click();
    preview.querySelector('button').click();
    check(field('company').value === 'Nome anterior' && field('trade_name').value === 'Fantasia', 'Aplicar');
    document.querySelector('output').textContent = 'cadastro-ok';
} catch (error) { document.querySelector('output').textContent = error.message; }
"""
with tempfile.TemporaryDirectory() as tmp:
    fixture = Path(tmp) / 'cliente.html'
    fixture.write_text(f'<!doctype html><meta charset=utf-8><link rel=stylesheet href="{css}">'
                       f'<div class="container">{form}</div><output></output><script src="{script}"></script>'
                       f'<script>window.onload=()=>{{{checks}}}</script>')
    for width in (1440, 390):
        result = subprocess.run(['google-chrome', '--headless', '--no-sandbox', '--disable-gpu',
            '--allow-file-access-from-files', f'--user-data-dir={tmp}/chrome', f'--window-size={width},900',
            '--dump-dom', fixture.as_uri()], capture_output=True, text=True, check=True, timeout=40)
        output = re.search(r'<output>(.*?)</output>', result.stdout)
        assert output and output[1] == 'cadastro-ok', (width, output[1] if output else 'sem resultado')
        print(f'Cadastro, botões adjacentes e revisão verificados em {width}px.')
