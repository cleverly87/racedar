# Builds the finalap logo SVGs: mark (tile), wordmark (outlined text), lockups.
from fontTools.ttLib import TTFont
from fontTools.pens.svgPathPen import SVGPathPen
from fontTools.pens.transformPen import TransformPen
from fontTools.pens.boundsPen import BoundsPen

NAVY, ORANGE, WHITE = '#14213D', '#C2410C', '#FFFFFF'
FONT = '/usr/share/fonts/opentype/inter/InterDisplay-ExtraBold.otf'
f = TTFont(FONT); gs = f.getGlyphSet(); cmap = f.getBestCmap(); upm = f['head'].unitsPerEm

def word(text, size, colours, tracking=-0.03):
    """Return (list of (path_d, colour), width, cap_height) for text at px size, baseline y=0."""
    scale = size / upm; x = 0; out = []
    for i, ch in enumerate(text):
        g = cmap[ord(ch)]; pen = SVGPathPen(gs)
        tp = TransformPen(pen, (scale, 0, 0, -scale, x, 0))
        gs[g].draw(tp)
        out.append((pen.getCommands(), colours[i]))
        x += gs[g].width * scale + tracking * size
    x -= tracking * size
    return out, x

def mark(fg_lane=WHITE, tile=NAVY, accent=ORANGE, finish=WHITE):
    """64x64 tile: a track bend into the home straight, inside lane in orange, finish line across."""
    cx, cy = 30, 32
    lanes = []
    for r, col, w, op in ((22, fg_lane, 3.2, 0.5), (16, fg_lane, 3.2, 0.78), (10, accent, 4.6, 1)):
        # from the top straight end (x=52) back to the bend, round the left, then along the bottom straight to x=52
        d = f"M52 {cy-r} H{cx} A{r} {r} 0 0 0 {cx} {cy+r} H52"
        lanes.append(f'<path d="{d}" fill="none" stroke="{col}" stroke-opacity="{op}" stroke-width="{w}" stroke-linecap="round"/>')
    # finish line on the home straight: a chequered strip across the bottom lanes
    fx, y0, y1 = 43, cy+6, cy+26
    sq = 3.5
    checks = []
    for row in range(round((y1-y0)/sq)):
        for col in range(2):
            fill = finish if (row+col) % 2 == 0 else tile
            checks.append(f'<rect x="{fx+col*sq}" y="{y0+row*sq}" width="{sq}" height="{sq}" fill="{fill}"/>')
    return f'<rect width="64" height="64" rx="14" fill="{tile}"/>' + ''.join(lanes) + ''.join(checks)

def svg(w, h, body, title='finalap'):
    return f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 {w:.1f} {h:.1f}" width="{w:.0f}" height="{h:.0f}" role="img" aria-label="{title}"><title>{title}</title>{body}</svg>'

def wordmark_body(size, x0, base, dark=False):
    main = WHITE if dark else NAVY
    # the shared "l" is orange: it reads as the end of "final" and the start of "lap"
    cols = [main, main, main, main, ORANGE, main, main]
    parts, width = word('finalap', size, cols)
    body = ''.join(f'<path transform="translate({x0} {base})" d="{d}" fill="{c}"/>' for d, c in parts)
    return body, width

files = {}
files['finalap-mark.svg'] = svg(64, 64, mark())
files['finalap-mark-orange.svg'] = svg(64, 64, mark(tile=ORANGE, accent=NAVY))
# wordmark alone
b, w = wordmark_body(48, 0, 38)
files['finalap-wordmark.svg'] = svg(w, 48, b)
b, w = wordmark_body(48, 0, 38, dark=True)
files['finalap-wordmark-white.svg'] = svg(w, 48, b)
# horizontal lockup: tile + wordmark
for name, dark, bg in (('finalap-logo.svg', False, None), ('finalap-logo-white.svg', True, None)):
    b, w = wordmark_body(44, 78, 46, dark=dark)
    body = f'<g transform="translate(0 0)">{mark()}</g>' + b
    files[name] = svg(78 + w, 64, body)
# social avatar (square, padded) for Instagram / YouTube
files['finalap-avatar.svg'] = svg(512, 512, f'<rect width="512" height="512" fill="{NAVY}"/><g transform="translate(56 56) scale(6.25)">{mark()}</g>')
for n, s in files.items():
    open(n, 'w').write(s)
print('\n'.join(files))
