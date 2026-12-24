"""Read-only combined acceptance cases on the two local fixture storefronts.

Requires the scenario in docs/PARITY.md, including the sample legacy mapping.
"""
import sys
from urllib.parse import urlsplit, parse_qs
from urllib.request import ProxyHandler, build_opener

sys.dont_write_bytecode = True
import smoke


def check_theme(port):
    smoke.ORIGIN = f'http://local.magento2:{port}'
    client = build_opener(ProxyHandler({}), smoke.LocalRedirect())
    root = '/kramkit-trail.html'
    amber = root + '/f/tone~amber.html'
    calls = 0

    def get(route):
        nonlocal calls
        with client.open(smoke.local_url(route), timeout=30) as response:
            calls += 1
            assert response.status == 200 and response.url == smoke.local_url(route)
            return list(smoke.Document(response.read().decode()).root.descendants())

    def one(nodes, key):
        match = [n for n in nodes if key in n.attrs]
        assert len(match) == 1, (port, key, len(match))
        return match[0]

    def state(route, total, robots):
        nodes = get(route)
        marker = one(nodes, 'data-kk-navigation')
        assert marker.attrs['data-total'] == str(total), (port, route, 'total')
        assert marker.attrs['data-kk-friendly'] == 'f'
        assert [n.attrs['content'] for n in nodes if n.attrs.get('name') == 'robots'] == [robots]
        assert [n.attrs['href'] for n in nodes if n.attrs.get('rel') == 'canonical'] == [smoke.local_url(route)]
        return nodes

    initial = state(root, 12, 'INDEX,FOLLOW')
    assert all(any(key in n.attrs for n in initial) for key in [
        'data-kk-top-filters', 'data-kk-category-tree', 'data-kk-group-link', 'data-kk-analytics'
    ])
    selected = state(amber, 2, 'INDEX,FOLLOW')
    assert any(n.tag == 'h1' and n.text().strip() == 'Amber Trail' for n in selected)
    assert any(n.tag == 'title' and 'Amber Trail Accessories' in n.text() for n in selected)
    assert {n.attrs.get('data-kk-page-content') for n in selected} >= {'top', 'bottom'}
    for selector in ('data-kk-category-selected', 'data-kk-range'):
        links = [n.attrs.get('href') or n.attrs.get('data-kk-url') for n in selected if selector in n.attrs]
        assert links and all(urlsplit(link).path == amber for link in links), (selector, links)
    for value, restricted in [('14', True), ('5', False)]:
        links = [n for n in selected if n.attrs.get('data-kk-value') == value]
        assert len(links) == 2 and all(('nofollow' in n.attrs.get('rel', '')) == restricted for n in links)
    state(root + '/f/tone~amber+o5.html', 4, 'INDEX,FOLLOW')
    state(root + '/f/fit~o14/tone~amber.html', 1, 'NOINDEX,FOLLOW')
    state(root + '/f/tone~g-pair.html', 2, 'INDEX,FOLLOW')
    state(root + '/f/fit~o14/tone~g-pair.html', 1, 'NOINDEX,FOLLOW')
    # In ALL mode the members of a complete group are alternatives. A
    # partial group must still behave like individual attribute values.
    outdoor = {'Amber Narrow', 'Amber Wide', 'Blue Narrow', 'Coral Narrow',
               'Emerald Narrow', 'Gold Narrow', 'Jade Narrow'}
    for combination, expected in [('16,17', outdoor), ('16,17,18', {'Blue Narrow'}),
                                  ('16,18', {'Blue Narrow'}), ('17,18', set())]:
        nodes = get(root + '?product_list_limit=12&kk_use=' + combination)
        marker = one(nodes, 'data-kk-navigation')
        assert marker.attrs['data-total'] == str(len(expected)), (port, combination)
        products = {n.text().strip() for n in nodes
                    if n.tag == 'a' and n.has_class('product-item-link') and n.text().strip()}
        assert products == {'KramKit Trail ' + label for label in expected}, (port, combination, products)
    pages = []
    for page, rel in [(1, 'next'), (2, 'prev')]:
        nodes = get(root + '?product_list_limit=6&p=' + str(page))
        products = {n.text().strip() for n in nodes if n.tag == 'a' and n.has_class('product-item-link') and n.text().strip()}
        assert len(products) == 6, (port, page, products)
        pages.append(products)
        href = next(n.attrs['href'] for n in nodes if n.attrs.get('rel') == rel)
        assert parse_qs(urlsplit(href).query)['product_list_limit'] == ['6']
    assert len(pages[0] | pages[1]) == 12
    with client.open(smoke.local_url('/old-trail/amber.html'), timeout=30) as response:
        assert response.url == smoke.local_url(amber)
    print(f'PASS {port} combined navigation, SEO, grouped values, pagination and legacy redirects ({calls + 1} cases)')


if __name__ == '__main__':
    for website in (8184, 8185):
        check_theme(website)
