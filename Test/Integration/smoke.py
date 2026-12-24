#!/usr/bin/env python3
"""Local HTTP acceptance checks. Usage: python3 smoke.py /path/to/manifest.json.

Requires indexed fixtures, enabled multi-selection for all three fixture attributes,
product counts enabled, and 6 as an allowed per-page limit. Exercises
server-rendered navigation, not JavaScript.
"""
import argparse
import collections
import http.cookiejar
from html.parser import HTMLParser
import json
import re
import sys
from urllib.parse import parse_qs, urlencode, urljoin, urlsplit
from urllib.request import HTTPCookieProcessor, HTTPRedirectHandler, ProxyHandler, Request, build_opener

PRIMARY = 'http://local.magento2:8184'
ORIGIN = PRIMARY
FIELDS = [('kk_tone', 'tone', 'Trail Tone'), ('kk_fit', 'fit', 'Trail Fit'), ('kk_use', 'use', 'Trail Use')]


def matches(product, selected, exclude=None):
    return all(field == exclude or not labels or bool(set(
        product[field] if isinstance(product[field], list) else [product[field]]) & labels)
               for field, labels in selected.items())


def check(condition, message):
    if not condition:
        raise AssertionError(message)


def local_url(url):
    absolute = urljoin(ORIGIN + '/', url)
    parts = urlsplit(absolute)
    check((parts.scheme, parts.netloc) == ('http', urlsplit(ORIGIN).netloc),
          'Blocked non-local request: ' + absolute)
    check(not parts.username and not parts.password, 'Credentials in URL')
    return absolute


class LocalRedirect(HTTPRedirectHandler):
    def redirect_request(self, request, fp, code, message, headers, newurl):
        return super().redirect_request(request, fp, code, message, headers, local_url(newurl))


class Node:
    def __init__(self, tag='', attrs=(), parent=None):
        self.tag, self.attrs, self.parent, self.children = tag, dict(attrs), parent, []

    def has_class(self, name):
        return name in self.attrs.get('class', '').split()

    def text(self):
        return ''.join(child.text() if isinstance(child, Node) else child for child in self.children)

    def descendants(self):
        for child in self.children:
            if isinstance(child, Node):
                yield child
                yield from child.descendants()


class Document(HTMLParser):
    VOID = {'area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'param', 'source', 'track', 'wbr'}

    def __init__(self, html):
        super().__init__(convert_charrefs=True)
        self.root = Node()
        self.stack = [self.root]
        self.feed(html)

    def handle_starttag(self, tag, attrs):
        node = Node(tag, attrs, self.stack[-1])
        self.stack[-1].children.append(node)
        if tag not in self.VOID:
            self.stack.append(node)

    def handle_startendtag(self, tag, attrs):
        self.handle_starttag(tag, attrs)
        if tag not in self.VOID:
            self.handle_endtag(tag)

    def handle_endtag(self, tag):
        for index in range(len(self.stack) - 1, 0, -1):
            if self.stack[index].tag == tag:
                del self.stack[index:]
                break

    def handle_data(self, data):
        self.stack[-1].children.append(data)


class Page:
    def __init__(self, url, html, products):
        self.url = url
        self.document = Document(html)
        self.facets = {}
        self.swatches = {}
        self.names = set()
        self.ordered_names = []
        self.state = {}
        self.clear_url = None
        self.empty_message = None
        totals = []
        expected_paths = {product['name']: product['url'] for product in products}
        for node in self.document.root.descendants():
            if node.has_class('message'):
                text = ' '.join(node.text().split())
                for marker in ["We can't find products matching the selection.", 'Your search returned no results.']:
                    if marker in text:
                        self.empty_message = marker
            if node.has_class('filter-current'):
                for item in node.descendants():
                    if item.tag != 'li':
                        continue
                    labels = [child for child in item.descendants() if child.has_class('filter-label')]
                    values = [child for child in item.descendants() if child.has_class('filter-value')]
                    links = [child for child in item.descendants() if child.tag == 'a' and child.attrs.get('href')]
                    if labels and values and links:
                        key = (' '.join(labels[0].text().split()), ' '.join(values[0].text().split()))
                        check(key not in self.state, 'Duplicate native active-filter item: ' + str(key))
                        self.state[key] = links[0].attrs['href']
            if node.has_class('filter-actions'):
                links = [child for child in node.descendants() if child.tag == 'a' and child.attrs.get('href')]
                if links:
                    self.clear_url = links[0].attrs['href']
            if node.tag == 'a' and node.has_class('product-item-link') and node.attrs.get('href'):
                name = ' '.join(node.text().split())
                check(name in expected_paths, 'Unexpected product in fixture listing: ' + name)
                check(urlsplit(local_url(node.attrs['href'])).path == expected_paths[name],
                      'Unexpected product link for ' + name)
                check(name not in self.names, 'Duplicate product in fixture listing: ' + name)
                self.ordered_names.append(name)
                self.names.add(name)
            if node.has_class('toolbar-amount'):
                values = re.findall(r'\d+', node.text().replace(',', ''))
                if values:
                    totals.append(int(values[-1]))
            if not node.has_class('kk-facet'):
                continue
            code = node.attrs.get('data-kk-code')
            check(code, 'Facet has no data-kk-code')
            self.swatches[code] = {
                item.attrs.get('data-kk-label'): any(part.has_class('kk-facet__swatch') for part in item.descendants())
                for item in node.descendants() if 'data-kk-option' in item.attrs
            }
            options = {}
            for link in node.descendants():
                if link.tag != 'a' or 'data-kk-link' not in link.attrs:
                    continue
                value = link.attrs.get('data-kk-value')
                check(value, code + ': link has no value')
                item = link.parent
                while item and 'data-kk-option' not in item.attrs:
                    item = item.parent
                check(item is not None, code + ': link has no option container')
                counts = [part for part in link.descendants() if part.has_class('kk-facet__count')]
                count = int(counts[0].text().strip()) if counts else None
                options[value] = {'label': item.attrs.get('data-kk-label'), 'url': link.attrs.get('href'),
                                  'selected': item.attrs.get('data-kk-selected') == '1', 'count': count}
            check(options, code + ': empty enhanced facet')
            self.facets[code] = options
        check(totals or self.empty_message,
              'Missing result total and explicit core empty-results message at ' + url)
        check(len(set(totals)) <= 1, 'Toolbar totals disagree')
        self.total = totals[0] if totals else 0
        check(not self.empty_message or self.total == 0, 'Empty-results message conflicts with result total')


class Acceptance:
    def __init__(self, manifest):
        check(manifest['version'] == 1 and manifest['origin'] == PRIMARY, 'Unexpected fixture origin/version')
        self.manifest = manifest
        self.products = manifest['products']
        check(len(self.products) == 12, 'Expected twelve synthetic products')
        self.options = manifest['attributes']
        self.opener = build_opener(ProxyHandler({}), LocalRedirect(), HTTPCookieProcessor(http.cookiejar.CookieJar()))
        self.requests = 0

    def get(self, url):
        url = local_url(url)
        request = Request(url, headers={'User-Agent': 'KramKit-local-acceptance/1.0', 'Accept': 'text/html'})
        with self.opener.open(request, timeout=45) as response:
            check(response.status == 200, 'Unexpected HTTP status')
            final_url = local_url(response.url)
            html = response.read().decode('utf-8')
            theme = 'Magento/luma' if ORIGIN != PRIMARY else 'Hyva/default'
            check('/frontend/' + theme + '/' in html, 'Unexpected theme, expected ' + theme)
        self.requests += 1
        check('KramKit\\LayerNavigation' not in html or 'Exception' not in html,
              'Possible module exception on page')
        return Page(final_url, html, self.products)

    def verify(self, page, selected):
        wanted = [product for product in self.products if matches(product, selected)]
        wanted_names = {product['name'] for product in wanted}
        check(page.total == len(wanted), f'{page.url}: expected total {len(wanted)}, got {page.total}')
        expected_state = {(label, value) for _, field, label in FIELDS
                          for value in selected.get(field, set())}
        fixture_state = {key for key in page.state if key[0] in [row[2] for row in FIELDS]}
        check(fixture_state == expected_state,
              f'{page.url}: native state {fixture_state} != {expected_state}')
        check(page.names <= wanted_names, f'{page.url}: unexpected fixture products {page.names - wanted_names}')
        if len(wanted) <= 4:
            check(page.names == wanted_names, f'{page.url}: missing products {wanted_names - page.names}')
        elif 'p' not in parse_qs(urlsplit(page.url).query):
            check(page.names, 'No visible fixture product links')
        if self.manifest.get('swatches'):
            check(page.swatches.get('kk_tone') and all(page.swatches['kk_tone'].values()),
                  'Missing tone swatches (including disabled options) at ' + page.url)
        for code, field, _ in FIELDS:
            selected_labels = selected.get(field, set())
            candidates = [product for product in self.products if matches(product, selected, exclude=field)]
            counts = collections.Counter(label for product in candidates for label in (
                product[field] if isinstance(product[field], list) else [product[field]]))
            # Core omits an unselected facet when every bucket is empty.
            if not counts and not selected_labels and code not in page.facets:
                continue
            check(code in page.facets, f'{page.url}: missing facet {code}')
            options = page.facets[code]
            expected_ids = {self.options[code][label] for label in selected_labels}
            actual_ids = {value for value, item in options.items() if item['selected']}
            check(actual_ids == expected_ids, f'{code}: selected state {actual_ids} != {expected_ids}')
            # A facet count excludes its own selections and retains the other facet.
            for label, value in self.options[code].items():
                expected_count = counts[label]
                if expected_count > 0 or label in selected_labels:
                    check(value in options, f'{code}: missing option {label}')
                if value in options:
                    item = options[value]
                    check(item['label'] == label, f'{code}: incorrect label for {value}')
                    check(item['count'] == expected_count,
                          f'{code}/{label}: count {item["count"]} != {expected_count}')

    def follow(self, page, code, label):
        value = self.options[code][label]
        check(value in page.facets[code], f'Missing link {code}/{label}')
        return self.follow_url(page, page.facets[code][value]['url'])

    def follow_url(self, page, url):
        url = local_url(url)
        query = parse_qs(urlsplit(url).query)
        check('p' not in query, 'Facet navigation failed to reset pagination: ' + url)
        old_query = parse_qs(urlsplit(page.url).query)
        if 'q' in old_query:
            check(query.get('q') == old_query['q'], 'Search phrase was lost during navigation')
        for key in ['product_list_order', 'product_list_dir', 'product_list_limit']:
            if key in old_query:
                check(query.get(key) == old_query[key], 'Listing state lost: ' + key)
        result = self.get(url)
        final_query = parse_qs(urlsplit(result.url).query)
        check('p' not in final_query, 'Redirect restored pagination: ' + result.url)
        for key in ['q', 'product_list_order', 'product_list_dir', 'product_list_limit',
                    'kk_tone', 'kk_fit', 'kk_use']:
            check(final_query.get(key) == query.get(key), 'Redirect changed navigation query: ' + key)
        return result

    def assert_selection_query(self, page, selected):
        query = parse_qs(urlsplit(page.url).query)
        for code, field, _ in FIELDS:
            labels = selected.get(field, set())
            expected = {self.options[code][label] for label in labels}
            values = query.get(code, [])
            actual = set(values[0].split(',')) if values else set()
            check(len(values) <= 1 and actual == expected,
                  f'Native link has incorrect query for {code}: {values} != {expected}')
        check(not any(key.startswith(('kk_tone[', 'kk_fit[', 'kk_use[')) for key in query),
              'Array parameters leaked into native navigation')

    def native_remove(self, page, field, label, expected):
        key = (next(title for _, name, title in FIELDS if name == field), label)
        check(key in page.state, f'{page.url}: missing native removal link {key}')
        result = self.follow_url(page, page.state[key])
        self.assert_selection_query(result, expected)
        self.verify(result, expected)
        return result

    def native_clear(self, page):
        check(page.clear_url, f'{page.url}: missing native Clear All URL')
        result = self.follow_url(page, page.clear_url)
        self.assert_selection_query(result, {})
        self.verify(result, {})
        return result

    def native_cases(self, base):
        tone = ','.join(self.options['kk_tone'][label] for label in ['Amber', 'Blue'])
        fit = self.options['kk_fit']['Narrow']
        page = self.get(base + '&' + urlencode({'kk_tone': tone, 'kk_fit': fit, 'p': 2}))
        self.native_remove(page, 'tone', 'Amber', {'tone': {'Blue'}, 'fit': {'Narrow'}})
        self.native_remove(page, 'fit', 'Narrow', {'tone': {'Amber', 'Blue'}})
        self.native_clear(page)

    def malformed_cases(self, base):
        amber = self.options['kk_tone']['Amber']
        cases = [
            ('unknown/negative/text/zero IDs', [('kk_tone', '999999999,-1,not-an-id,0')], {}),
            ('array input', [('kk_tone[]', amber), ('kk_tone[]', self.options['kk_tone']['Blue'])], {}),
            ('nested array input', [('kk_tone[value]', amber)], {}),
            ('canonical mixed/duplicate/leading-zero IDs', [('kk_tone', f' 00{amber},{amber},bad,999999999')],
             {'tone': {'Amber'}}),
        ]
        for label, values, expected in cases:
            page = self.get(base + '&' + urlencode(values))
            self.verify(page, expected)
            # Follow a real rendered option to prove malformed input can recover.
            next_page = self.follow(page, 'kk_tone', 'Blue')
            next_expected = {'tone': set(expected.get('tone', set())) | {'Blue'}}
            self.verify(next_page, next_expected)
            self.assert_selection_query(next_page, next_expected)

    def zero_case(self, base):
        # Coral is Narrow-only, so a manually combined Wide selection has no matches.
        url = base + '&' + urlencode({'kk_tone': self.options['kk_tone']['Coral'],
                                    'kk_fit': self.options['kk_fit']['Wide'], 'p': 2})
        page = self.get(url)
        check(page.total == 0 and page.empty_message and not page.names,
              'Zero intersection requires an explicit empty-results page')
        if not page.state or not page.clear_url:
            raise AssertionError(f'{page.url}: core zero-result rendering provides no native navigation; '
                                 f'message={page.empty_message!r}, state={len(page.state)}, '
                                 f'clear_all={bool(page.clear_url)}')
        self.verify(page, {'tone': {'Coral'}, 'fit': {'Wide'}})
        self.native_remove(page, 'fit', 'Wide', {'tone': {'Coral'}})
        self.native_remove(page, 'tone', 'Coral', {'fit': {'Wide'}})
        self.native_clear(page)
        print('PASS: zero intersection and native recovery: ' + urlsplit(page.url).path, flush=True)

    def multiselect_cases(self, page):
        running = self.follow(page, 'kk_use', 'Running')
        self.verify(running, {'use': {'Running'}})
        union = self.follow(running, 'kk_use', 'Hiking')
        self.verify(union, {'use': {'Running', 'Hiking'}})
        self.assert_selection_query(union, {'use': {'Running', 'Hiking'}})
        amber = self.follow(union, 'kk_tone', 'Amber')
        self.verify(amber, {'use': {'Running', 'Hiking'}, 'tone': {'Amber'}})
        both_tones = self.follow(amber, 'kk_tone', 'Blue')
        self.verify(both_tones, {'use': {'Running', 'Hiking'}, 'tone': {'Amber', 'Blue'}})
        wide = self.follow(both_tones, 'kk_fit', 'Wide')
        self.verify(wide, {'use': {'Running', 'Hiking'}, 'tone': {'Amber', 'Blue'}, 'fit': {'Wide'}})
        self.native_remove(wide, 'use', 'Running', {'use': {'Hiking'}, 'tone': {'Amber', 'Blue'}, 'fit': {'Wide'}})
        self.native_clear(wide)

    def run_path(self, path, query):
        query = dict(query, product_list_order='name', product_list_dir='asc', product_list_limit=6)
        base = path + '?' + urlencode(query)
        page = self.get(base)
        self.verify(page, {})
        # Real pagination state must disappear from generated filter URLs.
        paginated = self.get(base + '&p=2')
        self.verify(paginated, {})
        check(len(page.names) == len(paginated.names) == 6,
              'Pagination requires six visible products per page; configure allowed per-page limit 6')
        check(not (page.names & paginated.names), 'Page two repeated page-one products')
        check(page.names | paginated.names == {product['name'] for product in self.products},
              'Two pages failed to cover the complete fixture product set')
        actual_order = page.ordered_names + paginated.ordered_names
        check(actual_order == sorted(actual_order), 'Name ascending sort was not respected across pages')
        amber = self.follow(paginated, 'kk_tone', 'Amber')
        self.verify(amber, {'tone': {'Amber'}})
        union = self.follow(amber, 'kk_tone', 'Blue')
        self.verify(union, {'tone': {'Amber', 'Blue'}})
        query_values = parse_qs(urlsplit(union.url).query).get('kk_tone', [])
        check(len(query_values) == 1 and set(query_values[0].split(',')) == {
            self.options['kk_tone']['Amber'], self.options['kk_tone']['Blue']}, 'Expected comma-separated OR selection')
        intersection = self.follow(union, 'kk_fit', 'Narrow')
        self.verify(intersection, {'tone': {'Amber', 'Blue'}, 'fit': {'Narrow'}})
        both_fits = self.follow(intersection, 'kk_fit', 'Wide')
        self.verify(both_fits, {'tone': {'Amber', 'Blue'}, 'fit': {'Narrow', 'Wide'}})
        intersection = self.follow(both_fits, 'kk_fit', 'Wide')
        self.verify(intersection, {'tone': {'Amber', 'Blue'}, 'fit': {'Narrow'}})
        blue_narrow = self.follow(intersection, 'kk_tone', 'Amber')
        self.verify(blue_narrow, {'tone': {'Blue'}, 'fit': {'Narrow'}})
        narrow = self.follow(blue_narrow, 'kk_tone', 'Blue')
        self.verify(narrow, {'fit': {'Narrow'}})
        cleared = self.follow(narrow, 'kk_fit', 'Narrow')
        self.verify(cleared, {})
        self.multiselect_cases(cleared)
        self.native_cases(base)
        self.malformed_cases(base)
        self.zero_case(base)
        print('PASS: native state removal/Clear All, malformed IDs/arrays: ' + path, flush=True)

    def run(self):
        self.run_path(self.manifest['category']['url'], {})
        self.run_path(self.manifest['search']['url'], {'q': self.manifest['search']['query']})
        print(f'PASS: category and search; select/multiselect OR/AND, counts, swatches, selected state, native removal/Clear All, '
              f'pagination, malformed IDs/arrays, zero intersection/recovery, '
              f'listing/search preservation ({self.requests} local HTML requests).')


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('manifest', help='JSON emitted by the guarded CLI seed.php')
    parser.add_argument('--luma', action='store_true', help='Check the Luma website on port 8185')
    args = parser.parse_args()
    global ORIGIN
    ORIGIN = 'http://local.magento2:8185' if args.luma else PRIMARY
    with open(args.manifest, encoding='utf-8') as source:
        Acceptance(json.load(source)).run()


if __name__ == '__main__':
    try:
        main()
    except (AssertionError, OSError, ValueError, KeyError) as error:
        print('FAIL: ' + str(error), file=sys.stderr)
        sys.exit(1)
