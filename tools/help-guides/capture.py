#!/usr/bin/env python3
"""
Help guide capture. Re-shoots the screen guides from a running copy of Intake.

Each guide is a recipe in tools/help-guides/recipes/<slug>.json: the screens
(page, clicks to reach the right state, what to hide) and the steps (title,
text, and the element each step points at). The script screenshots every
screen at 2x, works out each step's box from the element on the page, and
writes:

  public/help-guides/<slug>/<n>.webp       the screenshots
  resources/help-guides/<slug>.json        the guide (screens + steps)

Then `php artisan help:sync-guides` writes the guides into the help articles.
After a restyle, re-run this and the boxes follow the elements: nothing is
redrawn by hand.

  python3 tools/help-guides/capture.py                 every recipe
  python3 tools/help-guides/capture.py dashboard ...   just these

Environment (defaults are a local copy with the demo shop):
  GUIDE_BASE   http://grndctrl.intake.test:8000
  GUIDE_EMAIL  owner@demo.intake.works
  GUIDE_PASS   demo-password-123
  GUIDE_DEBUG  folder for marked-up review copies (optional)

Needs: pip install playwright pillow && playwright install chromium
"""
import asyncio, hashlib, io, json, os, sys
from pathlib import Path

from PIL import Image, ImageDraw
from playwright.async_api import async_playwright

ROOT    = Path(__file__).resolve().parents[2]
RECIPES = ROOT / 'tools/help-guides/recipes'
IMGDIR  = ROOT / 'public/help-guides'
OUTDIR  = ROOT / 'resources/help-guides'
BASE    = os.environ.get('GUIDE_BASE', 'http://grndctrl.intake.test:8000').rstrip('/')
EMAIL   = os.environ.get('GUIDE_EMAIL', 'owner@demo.intake.works')
PASS    = os.environ.get('GUIDE_PASS', 'demo-password-123')
DEBUG   = os.environ.get('GUIDE_DEBUG')
W, H    = 1440, 900

# never in a guide: the demo banner, nags that come and go, the dev toolbar
HIDE_ALWAYS = ['.demo-bar', '.phpdebugbar', '#ia-clock-nag', '.ia-launch-banner', '[data-launch-banner]']

SETTLE_CSS = """
*, *::before, *::after { transition: none !important; animation: none !important; caret-color: transparent !important; }
"""


class RecipeError(Exception):
    pass


async def act(page, a):
    if 'goto' in a:
        await page.goto(BASE + a['goto'], wait_until='networkidle')
    elif 'click' in a:
        await page.locator(a['click']).locator('visible=true').first.click()
    elif 'dblclick' in a:
        await page.locator(a['dblclick']).locator('visible=true').first.dblclick()
    elif 'hover' in a:
        await page.locator(a['hover']).locator('visible=true').first.hover()
    elif 'fill' in a:
        await page.locator(a['fill'][0]).locator('visible=true').first.fill(a['fill'][1])
    elif 'type' in a:
        loc = page.locator(a['type'][0]).locator('visible=true').first
        await loc.click()
        await loc.press_sequentially(a['type'][1], delay=30)
    elif 'select' in a:
        await page.locator(a['select'][0]).first.select_option(a['select'][1])
    elif 'press' in a:
        await page.keyboard.press(a['press'])
    elif 'waitFor' in a:
        await page.locator(a['waitFor']).locator('visible=true').first.wait_for(timeout=15000)
    elif 'wait' in a:
        await page.wait_for_timeout(int(a['wait']))
    elif 'js' in a:
        await page.evaluate(a['js'])
    elif 'scroll' in a:
        s = a['scroll']
        if isinstance(s, (int, float)):
            await page.evaluate('y => window.scrollTo(0, y)', s)
        else:
            await page.evaluate("""([sel, off]) => { const e = [...document.querySelectorAll(sel)].find(x => x.offsetParent !== null);
                if (!e) throw new Error('scroll target not found: ' + sel);
                window.scrollTo(0, e.getBoundingClientRect().top + window.scrollY - off); }""", [s, a.get('offset', 90)])
    else:
        raise RecipeError(f'unknown action {a}')


async def box(page, st):
    """The step's box in viewport pixels: the element(s), padded, kept on screen."""
    if 'rect' in st:   # a fixed box, in viewport pixels: [x, y, w, h]
        x, y, w, h = st['rect']
        return x, y, w, h
    sels = st['el'] if isinstance(st['el'], list) else [st['el']]
    rects = []
    for sel in sels:
        loc = page.locator(sel).locator('visible=true')
        n = await loc.count()
        if n == 0:
            raise RecipeError(f'step "{st["t"]}": nothing visible matches {sel}')
        for i in (range(n) if st.get('all') else [st.get('nth', 0)]):
            b = await loc.nth(i).bounding_box()
            if b:
                rects.append(b)
    if not rects:
        raise RecipeError(f'step "{st["t"]}": no box for {sels}')
    x0 = min(r['x'] for r in rects); y0 = min(r['y'] for r in rects)
    x1 = max(r['x'] + r['width'] for r in rects); y1 = max(r['y'] + r['height'] for r in rects)
    p = st.get('pad', 6)
    x0, y0, x1, y1 = max(0, x0 - p), max(0, y0 - p), min(W, x1 + p), min(H, y1 + p)
    if x1 - x0 < 4 or y1 - y0 < 4:
        raise RecipeError(f'step "{st["t"]}": its element is off screen ({sels})')
    return x0, y0, x1 - x0, y1 - y0


async def capture(browser, slug):
    recipe = json.loads((RECIPES / f'{slug}.json').read_text())
    ctx = await browser.new_context(viewport={'width': W, 'height': H}, device_scale_factor=2,
                                    color_scheme='dark', reduced_motion='reduce', locale='en-US', timezone_id='America/Los_Angeles')
    page = await ctx.new_page()
    await page.goto(BASE + '/admin/login', wait_until='networkidle')
    if '/login' in page.url:
        await page.fill('input[type=email]', EMAIL)
        await page.fill('input[type=password]', PASS)
        await page.click('button[type=submit]')
        await page.wait_for_load_state('networkidle')

    (IMGDIR / slug).mkdir(parents=True, exist_ok=True)
    for old in (IMGDIR / slug).glob('*.webp'):
        old.unlink()
    screens, steps = [], []
    for k, sc in enumerate(recipe['screens']):
        if sc.get('path'):
            await page.goto(BASE + sc['path'], wait_until='networkidle')
        for a in sc.get('before', []):
            await act(page, a)
        await page.add_style_tag(content=SETTLE_CSS)
        hide = HIDE_ALWAYS + sc.get('hide', []) + recipe.get('hide', [])
        await page.evaluate("""sels => sels.forEach(s => document.querySelectorAll(s).forEach(e => e.style.setProperty('display', 'none', 'important')))""", hide)
        await page.wait_for_timeout(sc.get('settle', 500))

        png = await page.screenshot(type='png')
        img = Image.open(io.BytesIO(png)).convert('RGB')
        buf = io.BytesIO(); img.save(buf, 'WEBP', quality=86, method=6)
        data = buf.getvalue()
        name = f'{k + 1}.webp'
        (IMGDIR / slug / name).write_bytes(data)
        screens.append({'u': f'/help-guides/{slug}/{name}?v={hashlib.sha1(data).hexdigest()[:8]}',
                        'w': img.width, 'h': img.height, 'l': sc.get('label', '')})

        mine = [st for st in recipe['steps'] if st.get('s', 0) == k]
        boxes = []
        for st in mine:
            x, y, w, h = await box(page, st)
            boxes.append((st, (x, y, w, h)))
            steps.append({'t': st['t'], 'd': st['d'], 's': k,
                          'r': [round(x / W, 4), round(y / H, 4), round(w / W, 4), round(h / H, 4)]})
        if DEBUG:
            d = img.copy(); dr = ImageDraw.Draw(d)
            for st, (x, y, w, h) in boxes:
                n = recipe['steps'].index(st) + 1
                dr.rectangle([x * 2, y * 2, (x + w) * 2, (y + h) * 2], outline=(255, 70, 70), width=5)
                dr.rectangle([x * 2, y * 2, x * 2 + 44, y * 2 + 36], fill=(255, 70, 70))
                dr.text((x * 2 + 10, y * 2 + 6), str(n), fill=(255, 255, 255))
            Path(DEBUG).mkdir(parents=True, exist_ok=True)
            d.resize((W, H)).save(Path(DEBUG) / f'{slug}-{k + 1}.png')

    # steps in recipe order (the guide reads top to bottom)
    order = {id(st): i for i, st in enumerate(recipe['steps'])}
    steps_sorted = []
    for st in recipe['steps']:
        steps_sorted.append(next(s for s in steps if s['t'] == st['t'] and s['s'] == st.get('s', 0)))
    guide = {k: recipe[k] for k in ('article_id', 'help_key', 'title', 'category', 'addons', 'min_tier', 'intro') if k in recipe}
    guide.update({'screens': screens, 'steps': steps_sorted})
    OUTDIR.mkdir(parents=True, exist_ok=True)
    (OUTDIR / f'{slug}.json').write_text(json.dumps(guide, indent=1, ensure_ascii=False) + '\n')
    await ctx.close()
    return len(screens), len(steps_sorted)


async def main(slugs):
    slugs = slugs or sorted(p.stem for p in RECIPES.glob('*.json'))
    failed = []
    async with async_playwright() as p:
        browser = await p.chromium.launch()
        for slug in slugs:
            try:
                n, m = await capture(browser, slug)
                print(f'ok    {slug}: {n} screens, {m} steps')
            except Exception as e:
                failed.append(slug)
                print(f'FAIL  {slug}: {e}')
        await browser.close()
    if failed:
        sys.exit(1)

if __name__ == '__main__':
    asyncio.run(main(sys.argv[1:]))
