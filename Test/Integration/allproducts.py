#!/usr/bin/env python3
"""Check the All Products route against the indexed local smoke fixture.

Usage: python3 allproducts.py /path/to/fixtures.json [--luma] [--route all-products]
Pass --disabled for an unused disabled route, or --collision-title TITLE to
confirm that an existing CMS page or URL rewrite still owns the configured path.
"""

import argparse
import http.cookiejar
import json
import re
import sys
from urllib.error import HTTPError
from urllib.parse import parse_qs, urlsplit
from urllib.request import HTTPCookieProcessor, ProxyHandler, build_opener

sys.dont_write_bytecode = True
import smoke


TITLE = 'All Products'


def text(node):
    return ' '.join(node.text().split())


class Acceptance:
    def __init__(self, path):
        self.path = path
        self.opener = build_opener(
            ProxyHandler({}), smoke.LocalRedirect(), HTTPCookieProcessor(http.cookiejar.CookieJar())
        )

    def get(self, url):
        with self.opener.open(smoke.local_url(url), timeout=45) as response:
            smoke.check(response.status == 200, f'Expected success for {url}')
            return smoke.local_url(response.url), smoke.Document(response.read().decode('utf-8'))

    def verify_listing(self, url, document):
        smoke.check(urlsplit(url).path == self.path, f'Unexpected route: {url}')
        all_nodes = list(document.root.descendants())
        headings = {text(node) for node in all_nodes if node.tag == 'h1'}
        smoke.check(TITLE in headings, f'All Products page heading missing: {headings}')
        title = next((text(node) for node in all_nodes if node.tag == 'title'), '')
        smoke.check(TITLE in title, f'All Products HTML title missing: {title!r}')
        crumbs = next((node for node in all_nodes if node.has_class('breadcrumbs')), None)
        smoke.check(crumbs is not None, 'Native breadcrumbs missing')
        smoke.check(
            [text(node).lstrip('/ ').strip() for node in crumbs.descendants() if node.tag == 'li']
            == ['Home', TITLE],
            'Expected Home and All Products breadcrumbs',
        )
        home = next((node for node in crumbs.descendants() if node.tag == 'a' and text(node) == 'Home'), None)
        smoke.check(home and urlsplit(smoke.local_url(home.attrs['href'])).path == '/', 'Incorrect home breadcrumb')
        return all_nodes

    def check_enabled(self, manifest):
        url, document = self.get(self.path)
        nodes = self.verify_listing(url, document)
        tone = next((node for node in nodes if node.attrs.get('data-kk-code') == 'kk_tone'), None)
        smoke.check(tone is not None, 'Native category layer did not render Trail Tone')
        amber = manifest['attributes']['kk_tone']['Amber']
        link = next((node for node in tone.descendants() if node.attrs.get('data-kk-value') == amber), None)
        smoke.check(link is not None and 'href' in link.attrs, 'Amber option link missing')
        filter_url = smoke.local_url(link.attrs['href'])
        smoke.check(
            urlsplit(filter_url).path == self.path and parse_qs(urlsplit(filter_url).query).get('kk_tone') == [amber],
            f'Facet link lost the public route: {filter_url}',
        )
        url, document = self.get(filter_url)
        nodes = self.verify_listing(url, document)
        products = {text(node) for node in nodes if node.has_class('product-item-link')}
        expected = {product['name'] for product in manifest['products'] if product['tone'] == 'Amber'}
        wrong = {product['name'] for product in manifest['products'] if product['tone'] != 'Amber'}
        smoke.check(expected <= products and not wrong & products, f'Unexpected Trail products after Amber: {products}')

        state = next((node for node in nodes if node.has_class('filter-current')), None)
        smoke.check(state is not None, 'Selected facet missing from native state')
        remove = next((node for node in state.descendants() if node.tag == 'a' and node.attrs.get('href')), None)
        smoke.check(remove is not None, 'Native removal link missing')
        url, document = self.get(remove.attrs['href'])
        smoke.check('kk_tone' not in parse_qs(urlsplit(url).query), 'Removal link retained the Amber condition')
        self.verify_listing(url, document)
        print(f'PASS: {smoke.ORIGIN}{self.path} lists and filters the current storefront catalog')

    def check_disabled(self):
        try:
            self.get(self.path)
        except HTTPError as error:
            smoke.check(error.code == 404, f'Expected 404 for disabled route, got {error.code}')
            print(f'PASS: {smoke.ORIGIN}{self.path} is unclaimed when disabled')
            return
        raise AssertionError('The disabled All Products route returned a page')

    def check_collision(self, expected_title):
        _, document = self.get(self.path)
        headings = {text(node) for node in document.root.descendants() if node.tag == 'h1'}
        smoke.check(expected_title in headings and TITLE not in headings, f'Native collision owner missing: {headings}')
        print(f'PASS: {smoke.ORIGIN}{self.path} remains owned by {expected_title}')


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('manifest', help='JSON emitted by the guarded CLI smoke seed.php')
    parser.add_argument('--route', default='all-products', help='Configured clean route key')
    parser.add_argument('--luma', action='store_true', help='Check the Luma website on port 8185')
    modes = parser.add_mutually_exclusive_group()
    modes.add_argument('--disabled', action='store_true', help='Expect the unused route to return 404')
    modes.add_argument('--collision-title', help='Verify the heading served by a matching native route')
    args = parser.parse_args()
    smoke.check(re.fullmatch(r'[a-z0-9]+(?:-[a-z0-9]+)*', args.route), 'Expected a single lowercase route key')
    smoke.ORIGIN = 'http://local.magento2:8185' if args.luma else smoke.PRIMARY
    acceptance = Acceptance('/' + args.route)
    if args.disabled:
        acceptance.check_disabled()
    elif args.collision_title:
        acceptance.check_collision(args.collision_title)
    else:
        with open(args.manifest, encoding='utf-8') as source:
            acceptance.check_enabled(json.load(source))


if __name__ == '__main__':
    try:
        main()
    except (AssertionError, OSError, ValueError, KeyError) as error:
        print('FAIL: ' + str(error), file=sys.stderr)
        sys.exit(1)
