#!/usr/bin/env python3
"""Check brand GraphQL against the native directory on both local storefronts.

Enable Brands with kk_tone and More from Brand before running against the
indexed smoke fixture. To verify store isolation with a disabled Luma scope,
disable Brands only there and pass --luma-disabled.
"""

import argparse
import base64
import http.cookiejar
import json
import re
import sys
from urllib.parse import urlsplit
from urllib.request import HTTPCookieProcessor, ProxyHandler, Request, build_opener

sys.dont_write_bytecode = True
import smoke


SETTINGS = '''
query {
  kramkitBrandSettings { store_code enabled attribute_code directory_url show_related more_limit }
  kramkitBrands(pageSize: 2) {
    total_count available_letters page_info { current_page page_size total_pages }
    items { id label count letter url }
  }
  kramkitBrandSlider(limit: 2) { id label count url show_slider }
  kramkitBrandSliderDisplay(limit: 2, display: {columns: 3, image_width: 96, loop: true}) {
    items { id }
    display { columns image_width loop }
  }
}
'''
PAGE = '''
query ($page: Int!, $search: String, $letter: String) {
  kramkitBrands(currentPage: $page, pageSize: 2, search: $search, letter: $letter) {
    items { id label count letter url }
    total_count available_letters page_info { current_page page_size total_pages }
  }
}
'''
RELATED = '''
query ($skus: [String!]!) {
  products(filter: {sku: {in: $skus}}) {
    items { uid sku kramkit_more_from_brand(limit: 12) { uid sku name url } }
  }
}
'''


class Acceptance:
    def __init__(self, store):
        self.store = store
        self.opener = build_opener(
            ProxyHandler({}), smoke.LocalRedirect(), HTTPCookieProcessor(http.cookiejar.CookieJar())
        )

    def graphql(self, query, variables=None, expect_error=False):
        request = Request(
            smoke.local_url('/graphql'),
            data=json.dumps({'query': query, 'variables': variables or {}}).encode('utf-8'),
            headers={'Content-Type': 'application/json', 'Accept': 'application/json', 'Store': self.store},
        )
        with self.opener.open(request, timeout=45) as response:
            smoke.local_url(response.url)
            result = json.load(response)
        if expect_error:
            errors = result.get('errors', [])
            smoke.check(errors and all(item.get('extensions', {}).get('category') == 'graphql-input' for item in errors),
                        f'Expected a GraphQL input error, got {result}')
            return None
        smoke.check(not result.get('errors'), f'Unexpected GraphQL response: {result}')
        return result['data']

    def directory(self, url):
        with self.opener.open(smoke.local_url(url), timeout=45) as response:
            smoke.local_url(response.url)
            document = smoke.Document(response.read().decode('utf-8'))
        rows = []
        for node in document.root.descendants():
            if 'data-kk-brand-item' not in node.attrs:
                continue
            link = next(child for child in node.descendants() if child.tag == 'a')
            count = re.search(r'\((\d+)\)\s*$', link.text().strip())
            smoke.check(count is not None, f'Missing brand count in native directory: {link.text()}')
            rows.append((node.attrs['data-kk-label'], int(count[1]), smoke.local_url(link.attrs['href'])))
        smoke.check(rows, 'Native brand directory contains no items')
        return rows

    def check(self, products, disabled):
        data = self.graphql(SETTINGS)
        settings = data['kramkitBrandSettings']
        smoke.check(settings['store_code'] == self.store, f'Store isolation failed: {settings}')
        first = data['kramkitBrands']
        skus = [product['sku'] for product in products if product['tone'] == 'Amber']
        if disabled:
            smoke.check(not settings['enabled'] and settings['directory_url'] is None and first['total_count'] == 0
                        and first['items'] == [] and data['kramkitBrandSlider'] == [], f'Disabled scope leaked brands: {data}')
            related = self.graphql(RELATED, {'skus': skus})['products']['items']
            smoke.check(len(related) == len(skus) and all(not item['kramkit_more_from_brand'] for item in related),
                        'A disabled scope returned related products or lacked fixture parents')
            return

        smoke.check(settings['enabled'] and settings['attribute_code'] == 'kk_tone' and settings['show_related'],
                    f'Unexpected fixture brand settings: {settings}')
        directory = self.directory(settings['directory_url'])
        items = first['items'].copy()
        for page in range(2, first['page_info']['total_pages'] + 1):
            next_page = self.graphql(PAGE, {'page': page})['kramkitBrands']
            smoke.check(next_page['page_info']['current_page'] == page, 'GraphQL returned the wrong page')
            items.extend(next_page['items'])
        actual = [(row['label'], row['count'], smoke.local_url(row['url'])) for row in items]
        smoke.check(actual == directory and first['total_count'] == len(directory),
                    'GraphQL directory does not match native HTML order, counts, or URLs')
        slider = data['kramkitBrandSlider']
        slider_display = data['kramkitBrandSliderDisplay']
        smoke.check(all(row['show_slider'] for row in slider)
                    and [row['id'] for row in slider] == [row['id'] for row in slider_display['items']],
                    'Slider results differ between the two slider fields')
        smoke.check(slider_display['display'] == {'columns': 3, 'image_width': 96, 'loop': True},
                    'Slider display parameters were not returned')

        amber = self.graphql(PAGE, {'page': 1, 'search': 'amber', 'letter': 'a'})['kramkitBrands']
        smoke.check(amber['total_count'] == 1 and amber['available_letters'] == ['A']
                    and [row['label'] for row in amber['items']] == ['Amber'], 'Search or initial failed')
        empty = self.graphql(PAGE, {'page': 1, 'search': 'zz-absent-brand'})['kramkitBrands']
        smoke.check(empty['total_count'] == 0 and empty['items'] == [], 'Empty brand search returned rows')

        related = self.graphql(RELATED, {'skus': skus})['products']['items']
        smoke.check({item['sku'] for item in related} == set(skus), 'Native GraphQL did not return both fixture parents')
        for item in related:
            rows = item['kramkit_more_from_brand']
            related_skus = {row['sku'] for row in rows}
            smoke.check(item['sku'] not in related_skus and len(rows) == len(related_skus) <= settings['more_limit'],
                        f'Related result contains its parent, duplicates or too many products: {item}')
            siblings = set(skus) - {item['sku']}
            smoke.check(bool(siblings & related_skus), f'Same brand sibling missing: {item}')
            for row in rows:
                smoke.check(bool(urlsplit(smoke.local_url(row['url'])).path), 'Missing related product URL')
        parent = related[0]
        product_id = int(base64.b64decode(parent['uid']).decode('ascii'))
        block = self.graphql(
            'query ($id: Int!) { kramkitBrandRelated(productId: $id) { title items { sku } } }',
            {'id': product_id},
        )['kramkitBrandRelated']
        smoke.check(block and block['title'] and block['items']
                    and parent['sku'] not in {item['sku'] for item in block['items']},
                    'Related block did not return a title and other brand products')
        self.graphql('query { kramkitBrands(pageSize: 51) { total_count } }', expect_error=True)
        self.graphql('query { kramkitBrandSlider(limit: 25) { id } }', expect_error=True)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('manifest', help='JSON emitted by the guarded CLI seed.php')
    parser.add_argument('--luma-disabled', action='store_true', help='Expect Brands disabled only on Luma')
    args = parser.parse_args()
    with open(args.manifest, encoding='utf-8') as source:
        manifest = json.load(source)
    smoke.check(manifest['version'] == 1 and manifest['origin'] == smoke.PRIMARY, 'Unexpected fixture manifest')
    for origin, store in ((smoke.PRIMARY, 'default'), ('http://local.magento2:8185', 'luma')):
        smoke.ORIGIN = origin
        Acceptance(store).check(manifest['products'], store == 'luma' and args.luma_disabled)
        print(f'PASS: {origin} brand GraphQL scope, directory, slider and related products', flush=True)


if __name__ == '__main__':
    try:
        main()
    except (AssertionError, OSError, ValueError, KeyError) as error:
        print('FAIL: ' + str(error), file=sys.stderr)
        sys.exit(1)
