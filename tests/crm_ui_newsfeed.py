"""Verify the scrollable newsfeed fits between the sticky header and viewport bottom."""
from pathlib import Path
from tempfile import TemporaryDirectory
import subprocess

ROOT = Path(__file__).resolve().parents[1]
styles = [ROOT / "assets/css/style.min.css", ROOT / "modules/multiempresa/assets/tenant.css"]
links = "".join(f'<link rel="stylesheet" href="{path.as_uri()}">' for path in styles)
with TemporaryDirectory() as directory:
    fixture = Path(directory) / "mural.html"
    for scope, width, height in [("pme-managed-header", 1920, 1080), ("pme-tenant", 390, 780)]:
        fixture.write_text(f"""<!doctype html><meta charset="utf-8">
            {links}<body style="margin:0" class="{scope} noscroll">
            <div id="header"></div><div id="newsfeed">
            <a class="close_newsfeed" style="position:absolute;right:20px;top:20px">Fechar</a>
            <section><span id="author">Autor</span><div style="height:200vh"></div></section>
            </div><output></output><script>
            window.onload = function () {{
                const rect = id => document.getElementById(id).getBoundingClientRect();
                const header = rect('header'), mural = rect('newsfeed'), autor = rect('author');
                const feed = document.getElementById('newsfeed');
                const button = document.querySelector('.close_newsfeed').getBoundingClientRect();
                feed.scrollTop = feed.scrollHeight;
                const ok = header.bottom === mural.top && mural.bottom === innerHeight &&
                    autor.top >= header.bottom && button.top >= header.bottom && feed.scrollTop > 0;
                document.querySelector('output').textContent = ok ? 'layout-ok' : 'layout-error';
            }}</script>""")
        result = subprocess.run(["google-chrome", "--headless", "--no-sandbox", "--disable-gpu",
            "--allow-file-access-from-files", f"--user-data-dir={directory}/chrome", f"--window-size={width},{height}",
            "--dump-dom", fixture.as_uri()], check=True, capture_output=True, text=True, timeout=30)
        assert "<output>layout-ok</output>" in result.stdout, (scope, width, height)
        print(f"Mural visível e rolável: {scope} em {width} × {height}.")
