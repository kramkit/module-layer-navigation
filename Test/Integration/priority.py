"""Check explicit listing priority with SEO Suite NOINDEX suppression on the local fixture."""
from urllib.request import ProxyHandler, build_opener

import smoke


def verify(port):
    origin = f'http://local.magento2:{port}'
    smoke.ORIGIN = origin
    client = build_opener(ProxyHandler({}), smoke.LocalRedirect())
    root = '/kramkit-trail.html'

    def page(suffix, robots, canonical):
        url = smoke.local_url(root + suffix)
        with client.open(url, timeout=30) as response:
            smoke.check(response.status == 200 and response.url == url, url)
            nodes = list(smoke.Document(response.read().decode()).root.descendants())
        directives = [n.attrs['content'] for n in nodes if n.attrs.get('name') == 'robots']
        links = [n.attrs['href'] for n in nodes if n.attrs.get('rel') == 'canonical']
        titles = [n.text().strip() for n in nodes if n.tag == 'title']
        smoke.check(directives == [robots], (url, directives))
        smoke.check(links == ([] if canonical is None else [origin + root + canonical]), (url, links))
        smoke.check(bool(titles), url)
        descriptions = [n.attrs['content'] for n in nodes if n.attrs.get('name') == 'description']
        return titles[0], descriptions

    amber = '/f/tone~amber.html'
    title, _ = page(amber, 'INDEX,FOLLOW', amber)
    smoke.check('Amber Trail Accessories' in title, (port, title))
    page('/f/fit~o14/tone~amber.html', 'NOINDEX,FOLLOW', None)
    title, descriptions = page('?product_list_limit=6&p=2', 'INDEX,FOLLOW', '?p=2')
    theme = 'Hyvä' if port == 8184 else 'Luma'
    smoke.check(title == f'Shop KramKit Trail (Page 2) — {theme}', (port, title))
    smoke.check(descriptions == [f'Browse KramKit Trail — {theme} · Page 2'], (port, descriptions))
    print(f'PASS {port}: listing priority, suppressed canonical and page suffix')


if __name__ == '__main__':
    for website in (8184, 8185):
        verify(website)
