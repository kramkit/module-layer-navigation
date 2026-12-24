#!/usr/bin/env python3
"""Verify compact HTML listing responses on the local CatalogLoad fixture."""
import gzip
from http.client import HTTPException
import json
from pathlib import Path
import sys
from urllib.error import HTTPError
from urllib.parse import urlencode, urljoin
from urllib.request import Request

sys.dont_write_bytecode = True
import run


STORE_IDS = {'hyva': 1, 'luma': 2}


def fetch(client, website, case, compact=False):
    query = case.query.copy()
    headers = {'Accept': 'text/html', 'Accept-Encoding': 'identity'}
    if compact:
        query['kk_format'] = 'listing'
        headers['X-Requested-With'] = 'XMLHttpRequest'
    url = run.origin(website) + run.PATH
    if query:
        url += '?' + urlencode(query)
    with client.open(Request(url, headers=headers), timeout=run.TIMEOUT) as response:
        run.check(response.status == 200 and response.url == url, 'unexpected status or response URL')
        run.check(response.headers.get_content_type() == 'text/html', 'expected an HTML response')
        run.check(response.headers.get('Content-Encoding', 'identity').lower() == 'identity',
                  'expected an uncompressed response')
        listing = response.headers.get('X-KramKit-Listing')
        if compact:
            policies = response.headers.get('Cache-Control', '').lower().split(',')
            run.check('no-store' in {policy.strip() for policy in policies}, 'compact response missing no-store')
            run.check(listing == 'compact', 'compact response missing its listing header')
        else:
            run.check(listing is None, 'ordinary page returned a listing response header')
        body = response.read(run.MAX_BODY + 1)
        run.check(len(body) <= run.MAX_BODY, 'response size limit exceeded')
        return body


def listing_data(nodes, website):
    markers = [
        tuple(node.attrs.get(key) for key in ('data-kk-context', 'data-total', 'data-kk-selection'))
        for node in nodes if 'data-kk-navigation' in node.attrs
    ]
    options = []
    links = []
    for node in nodes:
        if 'data-kk-option' in node.attrs:
            facet = run.ancestor(node, lambda parent: parent.has_class('kk-facet'))
            run.check(facet is not None, 'facet option missing its facet')
            elements = list(node.descendants())
            options.append((
                facet.attrs.get('data-kk-code'), node.attrs.get('data-kk-label'),
                node.attrs.get('data-kk-selected'),
                [item.attrs['data-kk-value'] for item in elements if 'data-kk-value' in item.attrs],
                [item.text().strip() for item in elements if item.has_class('kk-facet__count')],
            ))
        href = node.attrs.get('href')
        if node.tag == 'a' and href and (
            'data-kk-link' in node.attrs or node.has_class('kk-facet__link')
            or node.has_class('product-item-link')
            or run.ancestor(node, lambda parent: any(parent.has_class(name) for name in (
                'filter-current', 'filter-actions', 'toolbar-products',
            )))
        ):
            run.check_link(website, href)
            links.append(urljoin(run.origin(website) + run.PATH, href))
    return {
        'context, total and selection': markers,
        'facet options and counts': options,
        'ordered products, SKUs and final prices': run.html_products(nodes, website),
        'listing links': links,
    }


def inspect(body, website, case, compact=False):
    document = body.decode('utf-8')
    if not compact:
        context = run.verify_html(document, website, case)
        run.check(context == f'{STORE_IDS[website]}|catalog_category_view|3', 'wrong store or category context')
    nodes = list(run.Document(document).root.descendants())
    if compact:
        theme_paths = [path for paths in run.THEME_PATH.values() for path in paths]
        assets = [
            node.attrs.get('src' if node.tag == 'script' else 'href') or ''
            for node in nodes if node.tag in ('script', 'link')
        ]
        run.check(not any(path in asset for path in theme_paths for asset in assets),
                  'compact response contains theme assets')
    return listing_data(nodes, website)


def verify_case(client, website, case):
    full = fetch(client, website, case)
    expected = inspect(full, website, case)
    compact = fetch(client, website, case, compact=True)
    full_again = fetch(client, website, case)
    for label, body in (('compact', compact), ('repeated ordinary', full_again)):
        observed = inspect(body, website, case, compact=label == 'compact')
        for field in expected:
            run.check(observed[field] == expected[field], f'{label} response differs in {field}')
    run.check(len(compact) < min(len(full), len(full_again)), 'compact response must be smaller')
    for label, body in (('full', full), ('compact', compact), ('full again', full_again)):
        compressed = len(gzip.compress(body, compresslevel=6, mtime=0))
        print(f'{website} {case.id} {label}: {len(body)} bytes, {compressed} bytes at gzip level 6')


def main():
    cases = run.load_cases(json.loads(Path(__file__).with_name('manifest.json').read_text()))
    address = run.resolve_loopback()
    failures = 0
    for website in run.PORTS:
        client = run.open_guest(address, website)
        for case in cases:
            if website not in case.websites:
                continue
            try:
                verify_case(client, website, case)
            except HTTPError as error:
                error.close()
                failures += 1
                print(f'FAIL {website} {case.id}: HTTP {error.code}', file=sys.stderr)
            except (run.CheckError, ValueError, OSError, HTTPException) as error:
                failures += 1
                print(f'FAIL {website} {case.id}: {error}', file=sys.stderr)
    return int(bool(failures))


if __name__ == '__main__':
    sys.exit(main())
