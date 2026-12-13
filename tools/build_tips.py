#!/usr/bin/env python3
"""Build a real, indexable page for every Pro Tips article.

Reads articles.json and writes:
  tips/<id>/index.html  one page per article (own title, description, canonical,
                        social preview and Article structured data)
  tips/index.html       a list of every article
  sitemap.xml           the homepage, tips/ and every article

Run from the repository root:  python3 tools/build_tips.py
The deploy workflow runs it before uploading, so new articles get pages automatically.
"""
import datetime, html, json, os, re, shutil, sys

SITE = "https://dropline.us"
ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
ID_OK = re.compile(r"^[a-z0-9-]+$")
LINK_OK = re.compile(r"^#(top|domains|transfer|hosting|wordpress|shop|deals|help|builder|learn|learn-[a-z0-9-]+)$")
IMG_OK = re.compile(r"""^https://images\.unsplash\.com/[^"'<>\s]+$""")
CREDIT_OK = re.compile(r"^https://unsplash\.com/@[A-Za-z0-9_-]+")
CTA_LABEL = {"#top": "Search a domain", "#transfer": "Transfer a domain", "#hosting": "See web hosting",
             "#wordpress": "See WordPress hosting", "#shop": "Shop email and SSL", "#domains": "Domains",
             "#builder": "Build a free website", "#learn": "More Pro Tips"}
CAT_BG = {"Domains": "#e0ecff", "Hosting": "#dcfaf8", "Email": "#fff1d6", "SSL & security": "#ece6ff",
          "Getting started": "#e0ecff", "WordPress": "#ece6ff"}

esc = lambda s: html.escape(str(s or ""), quote=True)


def href(h):
    """Map an in-site anchor from articles.json to a real URL from a /tips/ page."""
    m = re.match(r"^#learn-([a-z0-9-]+)$", h)
    if m:
        return f"/tips/{m.group(1)}/"
    if h == "#learn":
        return "/tips/"
    return "/" + h


def rich(t):
    out = esc(t)
    def sub(m):
        label, h = m.group(1), m.group(2)
        return f'<a href="{href(h)}">{label}</a>' if LINK_OK.match(h) else label
    return re.sub(r"\[([^\]\n]{1,80})\]\((#[a-z0-9-]{1,60})\)", sub, out)


def block(b):
    t = b.get("type")
    if t == "h":
        return f"<h2>{esc(b.get('text'))}</h2>"
    if t == "tip":
        return f'<p class="tip"><b>Tip:</b> {rich(b.get("text"))}</p>'
    if t in ("ul", "ol"):
        return f"<{t}>" + "".join(f"<li>{rich(i)}</li>" for i in b.get("items") or []) + f"</{t}>"
    if t == "cta":
        links = [l for l in b.get("links") or [] if l and LINK_OK.match(l.get("to") or "")]
        btns = "".join(f'<a class="btn {"blue" if i == 0 else "line"}" href="{href(l["to"])}">'
                       f'{esc(l.get("label") or CTA_LABEL.get(l["to"], "Shop now"))}</a>' for i, l in enumerate(links))
        txt = f"<p>{rich(b.get('text'))}</p>" if b.get("text") else ""
        return f'<aside class="cta"><h3>{esc(b.get("title") or "Ready to get started?")}</h3>{txt}<div class="btns">{btns}</div></aside>'
    return f"<p>{rich(b.get('text'))}</p>"


def nice_date(d):
    try:
        return datetime.date.fromisoformat(d).strftime("%B %-d, %Y")
    except Exception:
        return ""


CSS = """
:root{color-scheme:light dark;--ink:light-dark(#111,#eef2f8);--muted:light-dark(#4b5563,#aab4c3);--bg:light-dark(#fff,#0b1220);
--card:light-dark(#f6f8fc,#131c2e);--line:light-dark(#e5e7eb,#243049);--blue:#2563eb}
*{box-sizing:border-box}body{margin:0;font:400 17px/1.7 Inter,system-ui,-apple-system,Segoe UI,sans-serif;color:var(--ink);background:var(--bg)}
a{color:var(--blue)}
.top{background:#0b0b0b;color:#fff}.top .in{max-width:1180px;margin:0 auto;padding:12px 20px;display:flex;align-items:center;gap:22px;flex-wrap:wrap}
.brand{display:flex;align-items:center;gap:10px;color:#fff;text-decoration:none;font:900 22px Montserrat,Inter,sans-serif;letter-spacing:.5px}
.brand svg{flex:none}.top nav{display:flex;gap:18px;flex-wrap:wrap;margin-left:auto}
.top nav a{color:#e5e7eb;text-decoration:none;font-weight:600;font-size:15px}.top nav a:hover{color:#fff}
main{max-width:760px;margin:0 auto;padding:34px 20px 60px}
.crumbs{font-size:14px;color:var(--muted)}.crumbs a{color:var(--muted)}
.cat{display:inline-block;font:700 13px Inter,sans-serif;background:var(--card);border:1px solid var(--line);border-radius:999px;padding:3px 12px;margin-top:14px}
h1{font:800 clamp(30px,5vw,44px)/1.15 Montserrat,Inter,sans-serif;margin:12px 0 8px;letter-spacing:-.5px}
.meta{color:var(--muted);font-size:15px;margin:0 0 22px}
figure{margin:0 0 26px}figure img{width:100%;height:auto;aspect-ratio:16/9;object-fit:cover;border-radius:16px;display:block;background:var(--card)}
figcaption{font-size:13px;color:var(--muted);margin-top:6px}figcaption a{color:var(--muted)}
h2{font:800 24px/1.3 Montserrat,Inter,sans-serif;margin:34px 0 8px}
li{margin:6px 0}.tip{background:light-dark(#eef5ff,#14223d);border-left:4px solid var(--blue);padding:14px 18px;border-radius:10px}
.cta{background:var(--card);border:1px solid var(--line);border-radius:16px;padding:20px 22px;margin:30px 0}
.cta h3{margin:0 0 4px;font:800 20px Montserrat,Inter,sans-serif}.cta p{margin:0 0 14px}
.btns{display:flex;gap:10px;flex-wrap:wrap}.btn{display:inline-flex;align-items:center;padding:10px 18px;border-radius:999px;font-weight:700;text-decoration:none;font-size:15px}
.btn.blue{background:var(--blue);color:#fff}.btn.line{border:2px solid var(--ink);color:var(--ink)}
.more{border-top:1px solid var(--line);margin-top:40px;padding-top:10px}.more a{display:block;padding:8px 0;font-weight:600}
.list{list-style:none;padding:0;display:grid;gap:14px}.list li{margin:0}
.list a{display:block;text-decoration:none;color:var(--ink);background:var(--card);border:1px solid var(--line);border-radius:14px;padding:16px 18px}
.list a:hover{border-color:var(--blue)}.list b{display:block;font:800 19px/1.35 Montserrat,Inter,sans-serif;margin:6px 0 4px}.list span{color:var(--muted);font-size:15px}
.list small{font-weight:700;font-size:12px;text-transform:uppercase;letter-spacing:.5px;color:var(--blue)}
footer{border-top:1px solid var(--line);padding:24px 20px;text-align:center;color:var(--muted);font-size:14px}footer a{color:var(--muted);margin:0 8px}
"""

def page(title, desc, canonical, body, head_extra="", og_type="website", image=""):
    img_meta = (f'<meta property="og:image" content="{esc(image)}">\n<meta name="twitter:card" content="summary_large_image">'
                if image else '<meta name="twitter:card" content="summary">')
    return f"""<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>{esc(title)}</title>
<meta name="description" content="{esc(desc)}">
<link rel="canonical" href="{canonical}">
<meta property="og:site_name" content="Dropline">
<meta property="og:type" content="{og_type}">
<meta property="og:title" content="{esc(title)}">
<meta property="og:description" content="{esc(desc)}">
<meta property="og:url" content="{canonical}">
{img_meta}
<link rel="icon" href="/favicon.ico"><link rel="icon" type="image/svg+xml" href="/dropline-icon.svg"><link rel="apple-touch-icon" href="/apple-touch-icon.png">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@700;800;900&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<style>{CSS}</style>
{head_extra}
</head>
<body>
<header class="top"><div class="in"><a class="brand" href="/" aria-label="Dropline home"><svg width="30" height="30" viewBox="20 20 60 60" aria-hidden="true"><defs><linearGradient id="lg1" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#22d3ee"/><stop offset="1" stop-color="#2563eb"/></linearGradient></defs><rect x="22" y="22" width="34" height="34" rx="9" fill="url(#lg1)"/><rect x="44" y="44" width="34" height="34" rx="9" fill="#fff"/><rect x="44" y="44" width="12" height="12" fill="#2563eb"/></svg>DROPLINE</a>
<nav><a href="/#domains">Domains</a><a href="/#hosting">Hosting</a><a href="/#wordpress">WordPress</a><a href="/#builder">Website Builder</a><a href="/tips/">Pro Tips</a><a href="https://sso.dropline.us/">Sign in</a></nav></div></header>
<main>
{body}
</main>
<footer>© {datetime.date.today().year} Dropline · <a href="/">Home</a><a href="/tips/">Pro Tips</a><a href="/#top">Search a domain</a><a href="/#builder">Free website builder</a><a href="https://sso.dropline.us/">My account</a></footer>
</body>
</html>
"""


def ld(obj):
    return '<script type="application/ld+json">' + json.dumps(obj, ensure_ascii=False).replace("</", "<\\/") + "</script>"


def main():
    with open(os.path.join(ROOT, "articles.json"), encoding="utf-8") as f:
        raw = json.load(f)
    arts = [a for a in raw if isinstance(a, dict) and ID_OK.match(str(a.get("id", ""))) and a.get("title")]
    seen, uniq = set(), []
    for a in arts:
        if a["id"] not in seen:
            seen.add(a["id"]); uniq.append(a)
    arts = sorted(uniq, key=lambda a: str(a.get("date") or ""), reverse=True)

    out = os.path.join(ROOT, "tips")
    if os.path.isdir(out):
        shutil.rmtree(out)
    os.makedirs(out)

    for a in arts:
        url = f"{SITE}/tips/{a['id']}/"
        img = a.get("img") if IMG_OK.match(a.get("img") or "") else ""
        fig = ""
        if img:
            cr = a.get("credit") or {}
            name = esc(cr.get("name"))
            who = (f'<a href="{esc(cr["url"])}" rel="noopener">{name}</a>' if CREDIT_OK.match(cr.get("url") or "") else name)
            cap = (f'<figcaption>Photo by {who} on <a href="https://unsplash.com/?utm_source=dropline&amp;utm_medium=referral" rel="noopener">Unsplash</a></figcaption>'
                   if name else "")
            fig = f'<figure><img src="{esc(img)}" alt="{esc(a.get("img_alt"))}" width="1200" height="675">{cap}</figure>'
        same = [x for x in arts if x["id"] != a["id"] and x.get("cat") == a.get("cat")]
        other = [x for x in arts if x["id"] != a["id"] and x.get("cat") != a.get("cat")]
        more = (same + other)[:4]
        body = (f'<div class="crumbs"><a href="/">Home</a> › <a href="/tips/">Pro Tips</a></div>'
                f'<span class="cat">{esc(a.get("cat"))}</span><h1>{esc(a["title"])}</h1>'
                f'<p class="meta">{esc(nice_date(a.get("date")))} · {esc(a.get("mins") or 2)} min read</p>{fig}'
                + "".join(block(b) for b in a.get("body") or [] if isinstance(b, dict))
                + '<div class="more"><h2>More Pro Tips</h2>'
                + "".join(f'<a href="/tips/{x["id"]}/">{esc(x["title"])}</a>' for x in more)
                + '<a href="/tips/">See all Pro Tips →</a></div>')
        schema = {"@context": "https://schema.org", "@graph": [
            {"@type": "Article", "headline": a["title"][:110], "description": a.get("excerpt", ""),
             "datePublished": a.get("date"), "dateModified": a.get("date"), "mainEntityOfPage": url,
             "articleSection": a.get("cat"), **({"image": [img]} if img else {}),
             "author": {"@type": "Organization", "name": "Dropline", "url": SITE + "/"},
             "publisher": {"@type": "Organization", "name": "Dropline", "url": SITE + "/",
                           "logo": {"@type": "ImageObject", "url": SITE + "/apple-touch-icon.png"}}},
            {"@type": "BreadcrumbList", "itemListElement": [
                {"@type": "ListItem", "position": 1, "name": "Home", "item": SITE + "/"},
                {"@type": "ListItem", "position": 2, "name": "Pro Tips", "item": SITE + "/tips/"},
                {"@type": "ListItem", "position": 3, "name": a["title"], "item": url}]}]}
        d = os.path.join(out, a["id"])
        os.makedirs(d)
        with open(os.path.join(d, "index.html"), "w", encoding="utf-8") as f:
            f.write(page(f'{a["title"]} | Dropline Pro Tips', a.get("excerpt") or a["title"], url, body,
                         ld(schema), "article", img))

    items = "".join(f'<li><a href="/tips/{a["id"]}/"><small>{esc(a.get("cat"))}</small><b>{esc(a["title"])}</b>'
                    f'<span>{esc(a.get("excerpt"))}</span></a></li>' for a in arts)
    body = ('<div class="crumbs"><a href="/">Home</a> › Pro Tips</div><h1>Pro Tips</h1>'
            '<p class="meta">Plain-English guides to domains, hosting, email, security and getting your website online.</p>'
            f'<ul class="list">{items}</ul>')
    with open(os.path.join(out, "index.html"), "w", encoding="utf-8") as f:
        f.write(page("Pro Tips: guides for getting online | Dropline",
                     "Free, plain-English guides to domain names, web hosting, WordPress, professional email, SSL and building your first website.",
                     SITE + "/tips/", body))

    today = datetime.date.today().isoformat()
    newest = max([str(a.get("date") or "") for a in arts] + [today[:0]]) or today
    urls = [(SITE + "/", today, "daily", "1.0"), (SITE + "/tips/", newest, "daily", "0.8")]
    urls += [(f"{SITE}/tips/{a['id']}/", a.get("date") or today, "monthly", "0.7") for a in arts]
    sm = ['<?xml version="1.0" encoding="UTF-8"?>', '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">']
    for loc, mod, freq, pri in urls:
        sm.append(f"  <url>\n    <loc>{loc}</loc>\n    <lastmod>{mod}</lastmod>\n    <changefreq>{freq}</changefreq>\n    <priority>{pri}</priority>\n  </url>")
    sm.append("</urlset>\n")
    with open(os.path.join(ROOT, "sitemap.xml"), "w", encoding="utf-8") as f:
        f.write("\n".join(sm))
    print(f"Built {len(arts)} article pages, tips/index.html and sitemap.xml ({len(urls)} URLs)")


if __name__ == "__main__":
    sys.exit(main())
