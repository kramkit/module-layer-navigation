#!/usr/bin/env python3
"""Check local price, numeric and boolean filtering in Hyvä and Luma.

Seed and reindex the guarded catalog. Enable price controls and configure
{"kk_length":{"min":10.5,"max":21.5,"step":0.5,"unit":"cm"}} in the Range settings.
Run python3 ranges.py /path/to/fixtures.json.
"""

import argparse
import json
import sys
from urllib.parse import parse_qs, urlencode, urlsplit

sys.dont_write_bytecode = True
import smoke


ALL = tuple(range(12))
CASES = (
    ({}, ALL),
    ({'price': '35-50'}, (2,)),
    ({'price': '50-35'}, (2,)),
    ({'price': '35-35'}, (2,)),
    ({'price': '-30'}, (0,)),
    ({'price': '120-'}, (10, 11)),
    ({'price': '-0'}, ()),
    ({'price[]': '20-40'}, ALL),
    ({'kk_length': '11.5-13.5'}, (1, 2, 3)),
    ({'kk_length': '13.5-11.5'}, (1, 2, 3)),
    ({'kk_length': '10.5-10.5'}, (0,)),
    ({'kk_length': '19.5-'}, (9, 10, 11)),
    ({'kk_length': '-11.5'}, (0, 1)),
    ({'kk_length': '25.5-26.5'}, ()),
    ({'kk_length[]': '10.5-11.5'}, ALL),
    ({'kk_waterproof': '0'}, (1, 3, 5, 7, 9, 11)),
    ({'kk_waterproof': '1'}, (0, 2, 4, 6, 8, 10)),
    ({'kk_length': '12.5-15.5', 'kk_waterproof': '0', 'price': '35-70'}, (3, 5)),
)


def verify_products(page, products, ordinals):
    wanted = {products[index]['name'] for index in ordinals}
    smoke.check(page.total == len(wanted), f'expected {len(wanted)} products, got {page.total}')
    if len(wanted) <= 6:
        smoke.check(page.names == wanted, f'expected {sorted(wanted)}, got {sorted(page.names)}')
    else:
        smoke.check(bool(page.names) and page.names <= wanted, 'Unexpected first page of the fixture catalog')


def verify_controls(page):
    panels = {node.attrs.get('data-kk-code'): node for node in page.document.root.descendants()
              if 'data-kk-range' in node.attrs}
    current = urlsplit(page.url)
    for code in ('price', 'kk_length'):
        smoke.check(code in panels, f'Missing range controls for {code}')
        panel = panels[code]
        fields = {node.attrs.get('data-kk-bound') for node in panel.descendants()
                  if node.tag == 'input' and node.attrs.get('inputmode') == 'decimal'}
        smoke.check(fields == {'from', 'to'}, f'Missing manual bounds for {code}')
        sliders = [node for node in panel.descendants() if node.tag == 'input' and node.attrs.get('type') == 'range']
        smoke.check({node.attrs.get('data-kk-slider') for node in sliders} == {'from', 'to'},
                    f'Missing keyboard sliders for {code}')
        for slider in sliders:
            smoke.check(float(slider.attrs['min']) < float(slider.attrs['max']) and float(slider.attrs['step']) > 0,
                        f'Invalid slider bounds for {code}')
        url = urlsplit(smoke.local_url(panel.attrs['data-kk-url']))
        query = parse_qs(url.query)
        # Magento's route builder may include the default action on the search controller.
        paths = {current.path}
        if current.path == '/catalogsearch/result/':
            paths.add('/catalogsearch/result/index/')
        smoke.check(url.path in paths and 'p' not in query and code not in query,
                    f'Invalid range URL for {code}: {url.geturl()}')
        smoke.check(query.get('q') == parse_qs(current.query).get('q'), f'Search context lost for {code}')

    decimal = panels['kk_length']
    smoke.check('cm' in decimal.text(), 'Decimal range unit missing')
    options = page.facets.get('kk_waterproof', {})
    smoke.check({value: option['count'] for value, option in options.items()} == {'0': 6, '1': 6},
                f'Expected six products per boolean option, got {options}')


def run_path(acceptance, path, query):
    query = dict(query, product_list_limit=6)
    failures = []
    for selected, expected in CASES:
        url = smoke.local_url(path + '?' + urlencode({**query, **selected}))
        try:
            page = acceptance.get(url)
            verify_products(page, acceptance.products, expected)
            if not selected:
                verify_controls(page)
                no = page.facets['kk_waterproof']['0']['url']
                verify_products(acceptance.get(no), acceptance.products, (1, 3, 5, 7, 9, 11))
            if 'kk_waterproof' in selected:
                label = 'Yes' if selected['kk_waterproof'] == '1' else 'No'
                smoke.check(('Trail Waterproof', label) in page.state, f'Missing active {label} boolean condition')
        except (AssertionError, OSError, ValueError, KeyError) as error:
            failures.append(f'{url}: {error}')

    if not failures:
        print(f'PASS: {smoke.ORIGIN}{path} price, decimal, and boolean cases', flush=True)
    return failures


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('manifest', help='JSON emitted by the guarded CLI seed.php')
    args = parser.parse_args()
    with open(args.manifest, encoding='utf-8') as source:
        manifest = json.load(source)
    products = manifest['products']
    smoke.check(all(product.get('length') == index + 10.5
                    and product.get('waterproof') is (index % 2 == 0)
                    for index, product in enumerate(products)), 'Run the updated fixture seed before testing ranges')
    category = manifest['category']['url']
    search = manifest['search']
    failures = []
    requests = 0
    for origin in (smoke.PRIMARY, 'http://local.magento2:8185'):
        smoke.ORIGIN = origin
        acceptance = smoke.Acceptance(manifest)
        failures.extend(run_path(acceptance, category, {}))
        failures.extend(run_path(acceptance, search['url'], {'q': search['query']}))
        requests += acceptance.requests
    if failures:
        raise AssertionError('\n'.join(failures))
    print(f'PASS: {requests} local HTML requests')


if __name__ == '__main__':
    try:
        main()
    except (AssertionError, OSError, ValueError, KeyError) as error:
        print('FAIL: ' + str(error), file=sys.stderr)
        sys.exit(1)
