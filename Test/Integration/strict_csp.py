"""Read-only checks on the two local fixture websites with strict script CSP enabled."""
import argparse
import base64
import hashlib
from html.parser import HTMLParser
from http.cookiejar import CookieJar
from urllib.request import HTTPCookieProcessor, ProxyHandler, build_opener

import smoke


class Scripts(HTMLParser):
    def __init__(self):
        super().__init__()
        self.active = False
        self.scripts = []
        self.adapter = False
        self.robots = None

    def handle_starttag(self, tag, attrs):
        props = dict(attrs)
        if tag == 'meta' and props.get('name') == 'kramkit-luma-csp':
            self.adapter = props.get('content') == '1'
        if tag == 'meta' and props.get('name') == 'robots':
            self.robots = props.get('content')
        if tag == 'script' and 'src' not in props and props.get('type', '').lower() in (
                '', 'text/javascript', 'application/javascript', 'module'):
            self.active = True
            self.scripts.append([props.get('nonce'), ''])

    def handle_data(self, text):
        if self.active:
            self.scripts[-1][1] += text

    def handle_endtag(self, tag):
        if tag == 'script':
            self.active = False


def verify(client, port, path, uncached=False):
    target = smoke.local_url(path)
    with client.open(target, timeout=40) as response:
        smoke.check(response.status == 200 and response.url == target, target)
        header = response.headers.get('Content-Security-Policy', '')
        status = response.headers.get('X-Magento-Cache-Debug', 'unknown')
        if uncached:
            directives = response.headers.get('Cache-Control', '').lower().split(',')
            smoke.check('no-store' in {item.strip() for item in directives} and status == 'MISS',
                        ('Expected an uncached search response', target, status))
        doc = Scripts()
        doc.feed(response.read().decode('utf-8').replace('\r\n', '\n').replace('\r', '\n'))
    policy = {s.split()[0]: set(s.split()[1:]) for s in header.split(';') if s.strip()}
    scripts = policy.get('script-src', policy.get('default-src', set()))
    elements = policy.get('script-src-elem', scripts)
    smoke.check(scripts and not {"'unsafe-eval'", "'unsafe-inline'"} & (scripts | elements), (target, status))
    smoke.check(doc.adapter == (port in (8185, 8195)), ('Unexpected Luma adapter state', target))
    if port in (8184, 8194):
        smoke.check(any('hyva.getUenc =' in script and 'hyva.createBooleanObject =' in script
                        for _, script in doc.scripts), ('Missing Hyvä helpers', target, status))
    if path == '/brands?kk_brand_popup=1':
        smoke.check(doc.robots == 'NOINDEX,FOLLOW', (target, doc.robots))
    for nonce, text in doc.scripts:
        if not text.strip() or (nonce and "'nonce-" + nonce + "'" in elements):
            continue
        digests = {
            "'" + alg + '-' + base64.b64encode(hashlib.new(alg, text.encode()).digest()).decode() + "'"
            for alg in ('sha256', 'sha384', 'sha512')
        }
        smoke.check(bool(digests & elements), ('Missing inline script hash', target, status))
    return status, len(doc.scripts)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--brands', action='store_true', help='Include the kk_tone brand fixture')
    parser.add_argument('--catalog-load', action='store_true', help='Use the isolated fixture on ports 8194 and 8195')
    parser.add_argument('--uncached-search', action='store_true',
                        help='Require no-store and MISS for dynamic catalog search pages')
    options = parser.parse_args()
    routes = ['/kramkit-trail.html', '/kramkit-trail.html?kk_tone=4',
              '/kramkit-trail.html?product_list_order=name', '/catalogsearch/result/?q=KramKit+Trail',
              '/kkvariantmatrix.html', '/all-products']
    if options.brands:
        routes.extend(['/brands', '/brands?kk_brand_popup=1', '/brands/amber-4'])
    sites = (8194, 8195) if options.catalog_load else (8184, 8185)
    for site in sites:
        smoke.ORIGIN = f'http://local.magento2:{site}'
        opener = build_opener(ProxyHandler({}), HTTPCookieProcessor(CookieJar()), smoke.LocalRedirect())
        for route in routes:
            dynamic = options.uncached_search and route.startswith('/catalogsearch/result/')
            results = [verify(opener, site, route, dynamic) for _ in range(3)]
            smoke.check(results[-1][0] == ('MISS' if dynamic else 'HIT'), (site, route, results))
            print('PASS', site, route, results)
