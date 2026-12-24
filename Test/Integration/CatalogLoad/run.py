#!/usr/bin/env python3
"""Verify the indexed local catalog under 1, 4 and 16 concurrent guest sessions.

The version 1 JSON manifest contains a cases array. Each case has an id, a
query object, and an expected total. An optional website limits a case to
hyva or luma. Both HTML and JSON responses must pass every applicable case.
Products can specify name, sku or both, and an optional final price. Facets
map codes to option values and counts. Use {"count": 0, "label": "Option"}
if a disabled HTML option only exposes its label. Active maps filter codes to
selected values. Omit optional assertions when the fixture does not set them.
"""
import argparse
from collections import Counter, defaultdict
from concurrent.futures import ThreadPoolExecutor
from dataclasses import dataclass
from decimal import Decimal
from http.client import HTTPConnection, HTTPException
from http.cookiejar import CookieJar
from html import unescape
from ipaddress import ip_address
from itertools import cycle
import json
from math import ceil, isfinite
from pathlib import Path
import re
import socket
from statistics import median
import sys
from threading import Barrier, BrokenBarrierError
from time import perf_counter, sleep
from urllib.error import HTTPError, URLError
from urllib.parse import parse_qs, urlencode, urljoin, urlsplit
from urllib.request import HTTPHandler, HTTPCookieProcessor, HTTPRedirectHandler, ProxyHandler, Request, build_opener

sys.dont_write_bytecode = True
sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
from smoke import Document


HOST = 'local.magento2'
PATH = '/kramkit-trail.html'
TIMEOUT = 45
MAX_BODY = 16 * 1024 * 1024
PORTS = {'hyva': 8194, 'luma': 8195}
THEME_PATH = {
    'hyva': ('/frontend/Hyva/default/', '/frontend/Hyva/default-csp/'),
    'luma': ('/frontend/Magento/luma/',),
}
FORMATS = ('HTML', 'JSON')
GUEST_COUNTS = (1, 4, 16)


class CheckError(Exception):
    """Redacted validation error suitable for the load report."""


def check(condition, message):
    if not condition:
        raise CheckError(message)


def nonnegative_integer(value):
    return type(value) is int and value >= 0


def string_or_int(value):
    return type(value) in (str, int)


def price(value):
    if re.fullmatch(r'[0-9]+(?:\.[0-9]+)?', str(value)):
        return Decimal(str(value))
    return None


@dataclass(frozen=True)
class Case:
    id: str
    websites: tuple
    query: dict
    total: int
    products: list
    facets: dict
    active: object


def expect_object(value, allowed, message):
    check(isinstance(value, dict) and value.keys() <= allowed, message)


def load_cases(manifest):
    expect_object(manifest, {'version', 'cases'}, 'invalid manifest keys')
    check(type(manifest.get('version')) is int and manifest['version'] == 1, 'invalid manifest version')
    rows = manifest.get('cases')
    check(isinstance(rows, list) and rows, 'expected a nonempty case list')
    cases = []
    seen = set()
    for row in rows:
        expect_object(row, {'id', 'website', 'query', 'total', 'products', 'facets', 'active'}, 'invalid case keys')
        name = row.get('id')
        check(isinstance(name, str) and re.fullmatch(r'[a-zA-Z0-9_-]{1,64}', name) and name not in seen,
              'expected unique case identifiers')
        seen.add(name)
        website = row.get('website')
        check(website is None or (isinstance(website, str) and website in PORTS), f'{name}: invalid website')
        query = row.get('query')
        check(isinstance(query, dict) and all(
            re.fullmatch(r'[A-Za-z][A-Za-z0-9_]{0,63}', key) and key != 'kk_format' and string_or_int(value)
            for key, value in query.items()), f'{name}: invalid query')
        total = row.get('total')
        check(nonnegative_integer(total), f'{name}: invalid expected total')
        products = row.get('products', [])
        check(isinstance(products, list) and len(products) <= total, f'{name}: invalid expected products')
        for product in products:
            expect_object(product, {'name', 'sku', 'price'}, f'{name}: invalid expected product keys')
            identity = {key: value for key, value in product.items() if key != 'price'}
            check(identity and all(isinstance(value, str) and value.strip() for value in identity.values()),
                  f'{name}: expected product name or SKU')
            check('price' not in product or price(product['price']) is not None, f'{name}: invalid expected price')
        facets = row.get('facets', {})
        check(isinstance(facets, dict), f'{name}: invalid expected facets')
        for options in facets.values():
            check(isinstance(options, dict) and options, f'{name}: invalid expected facet options')
            for option in options.values():
                if isinstance(option, dict):
                    expect_object(option, {'count', 'label'}, f'{name}: invalid expected facet option keys')
                    check(isinstance(option.get('label'), str) and option['label'].strip(),
                          f'{name}: invalid expected facet label')
                    option = option.get('count')
                check(nonnegative_integer(option), f'{name}: invalid expected facet count')
        active = row.get('active')
        check(active is None or (isinstance(active, dict) and all(
            isinstance(values, list) and values and all(string_or_int(value) for value in values)
            for values in active.values())), f'{name}: invalid expected active selections')
        cases.append(Case(name, (website,) if website else tuple(PORTS),
                          {key: str(value) for key, value in query.items()}, total, products, facets, active))
    check(all(any(website in case.websites for case in cases) for website in PORTS),
          'expected at least one case for each website')
    return cases


def origin(website):
    return f'http://{HOST}:{PORTS[website]}'


def resolve_loopback():
    addresses = {address[0] for _, _, _, _, address in socket.getaddrinfo(HOST, None, type=socket.SOCK_STREAM)}
    check(addresses and all(ip_address(address).is_loopback for address in addresses),
          'fixture hostname must resolve exclusively to loopback addresses')
    return '127.0.0.1' if '127.0.0.1' in addresses else sorted(addresses)[0]


class LoopbackHTTP(HTTPHandler):
    def __init__(self, address, website):
        super().__init__()
        check(ip_address(address).is_loopback, 'connection address must be loopback')
        self.address = address
        self.website = website

    def http_open(self, request):
        parts = urlsplit(request.full_url)
        check(parts.scheme == 'http' and parts.netloc == f'{HOST}:{PORTS[self.website]}' and parts.path == PATH,
              'blocked request outside the fixture endpoint')

        def connection(host, **kwargs):
            return HTTPConnection(self.address, PORTS[self.website], **kwargs)

        return self.do_open(connection, request)


class NoRedirect(HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, message, headers, newurl):
        return None


def open_guest(address, website):
    return build_opener(ProxyHandler({}), NoRedirect(), LoopbackHTTP(address, website),
                        HTTPCookieProcessor(CookieJar()))


def fetch(client, website, case, format_name):
    query = case.query.copy()
    content_type = 'text/html'
    if format_name == 'JSON':
        query['kk_format'] = 'json'
        content_type = 'application/json'
    url = origin(website) + PATH
    if query:
        url += '?' + urlencode(query)
    request = Request(url, headers={'User-Agent': 'KramKit-local-catalog-load/1.0',
                                    'Accept': content_type, 'Accept-Encoding': 'identity'})
    with client.open(request, timeout=TIMEOUT) as response:
        check(response.status == 200 and response.url == url, 'unexpected response status or address')
        check(response.headers.get_content_type() == content_type, 'wrong media type')
        if format_name == 'JSON':
            cache_policy = response.headers.get('Cache-Control', '').lower()
            check('no-store' in {policy.strip() for policy in cache_policy.split(',')},
                  'JSON response missing no-store')
        body = response.read(MAX_BODY + 1)
        check(len(body) <= MAX_BODY, 'response size limit exceeded')
        return body


def check_link(website, href):
    check(isinstance(href, str) and href and '\\' not in href and not any(ord(char) < 32 for char in href),
          'invalid listing link')
    parts = urlsplit(urljoin(origin(website) + PATH, unescape(href)))
    check((parts.scheme, parts.netloc) == ('http', f'{HOST}:{PORTS[website]}'), 'listing link crosses website')
    check('kk_format' not in parse_qs(parts.query, keep_blank_values=True), 'listing link leaks JSON format')


def ancestor(node, predicate):
    while node is not None:
        if predicate(node):
            return node
        node = node.parent
    return None


def html_products(nodes, website):
    products = []
    for node in nodes:
        if node.tag != 'a' or not node.has_class('product-item-link'):
            continue
        card = ancestor(node, lambda parent: parent.has_class('product-item'))
        if card is None or ancestor(card, lambda parent: parent.has_class('products') and parent.has_class('wrapper')) is None:
            continue
        check_link(website, node.attrs.get('href'))
        elements = [card, *card.descendants()]
        products.append({
            'name': ' '.join(node.text().split()),
            'skus': {element.attrs[key] for element in elements for key in ('data-sku', 'data-product-sku')
                     if element.attrs.get(key)},
            'prices': {price(element.attrs.get('data-price-amount')) for element in elements
                       if element.attrs.get('data-price-type') == 'finalPrice'} - {None},
        })
    return products


def check_products(products, case):
    check(bool(products) == (case.total > 0), 'visible products disagree with result total')
    check(len(products) <= case.total, 'too many visible products')
    remaining = list(products)
    for expected in case.products:
        matches = [index for index, product in enumerate(remaining)
                   if ('name' not in expected or ' '.join(expected['name'].split()) == product['name'])
                   and ('sku' not in expected or expected['sku'] in product['skus'])]
        check(len(matches) == 1, 'expected product identity missing or ambiguous')
        product = remaining.pop(matches[0])
        if 'price' in expected:
            check(price(expected['price']) in product['prices'], 'incorrect final price for expected product')


def check_facet_counts(expected, options_by_code):
    for code, options in expected.items():
        actual = options_by_code.get(code, {})
        for value, option in options.items():
            count = option['count'] if isinstance(option, dict) else option
            found = actual.get(value)
            if found is None and isinstance(option, dict):
                found = actual.get(('label', option['label']))
            check(found == count, 'incorrect or missing facet count')


def verify_html(document, website, case):
    nodes = list(Document(document).root.descendants())
    asset_paths = [
        node.attrs.get('src' if node.tag == 'script' else 'href') or ''
        for node in nodes if node.tag in ('script', 'link')
    ]
    check(any(marker in path for marker in THEME_PATH[website] for path in asset_paths),
          'missing expected website theme')
    markers = [node for node in nodes if 'data-kk-navigation' in node.attrs]
    check(len(markers) == 1, 'expected a single navigation marker')
    marker = markers[0].attrs
    check(marker.get('data-total') == str(case.total), 'wrong HTML listing total')
    context = marker.get('data-kk-context', '')
    check(re.fullmatch(r'[1-9][0-9]*\|catalog_category_view\|[1-9][0-9]*', context), 'invalid category context')

    counts = defaultdict(dict)
    selected = defaultdict(set)
    for node in nodes:
        if node.has_class('kk-facet__link') and node.tag == 'a' and node.attrs.get('href'):
            check_link(website, node.attrs['href'])
        if 'data-kk-option' not in node.attrs:
            continue
        facet = ancestor(node, lambda parent: parent.has_class('kk-facet'))
        check(facet is not None and facet.attrs.get('data-kk-code'), 'facet option missing its facet')
        code = facet.attrs['data-kk-code']
        elements = list(node.descendants())
        values = [element.attrs['data-kk-value'] for element in elements if 'data-kk-value' in element.attrs]
        if values and node.attrs.get('data-kk-selected') == '1':
            selected[code].update(values)
        visible_counts = [element.text().strip() for element in elements if element.has_class('kk-facet__count')]
        if visible_counts:
            check(len(visible_counts) == 1 and re.fullmatch(r'[0-9]+', visible_counts[0]), 'invalid HTML facet count')
            count = int(visible_counts[0])
            keys = values or [('label', node.attrs.get('data-kk-label'))]
            for key in keys:
                check(counts[code].setdefault(key, count) == count, 'conflicting HTML facet counts')

    check_facet_counts(case.facets, counts)
    if case.active is not None:
        for code in {*counts, *selected}:
            check(selected[code] == {str(value) for value in case.active.get(code, [])},
                  'wrong HTML facet selection')
    check_products(html_products(nodes, website), case)
    return context


def verify_json(body, website, case):
    payload = json.loads(body)
    check(isinstance(payload, dict) and type(payload.get('version')) is int and payload['version'] == 1
          and nonnegative_integer(payload.get('total')) and payload['total'] == case.total,
          'wrong JSON version or listing total')
    url = urlsplit(payload['url'])
    check(not url.scheme and not url.netloc and not url.fragment and url.path == PATH
          and parse_qs(url.query, keep_blank_values=True) == {key: [value] for key, value in case.query.items()},
          'wrong JSON listing URL or query')
    check(isinstance(payload['active'], list) and isinstance(payload['facets'], list)
          and isinstance(payload['document'], str), 'invalid JSON listing fields')
    selected = defaultdict(set)
    for row in payload['active']:
        check(isinstance(row, dict) and isinstance(row.get('code'), str), 'invalid JSON active item')
        check_link(website, row['remove'])
        values = row['value'] if isinstance(row['value'], list) else [row['value']]
        check(all(value is None or string_or_int(value) for value in values), 'invalid JSON active values')
        if row['code'] == 'price' and isinstance(row['value'], list):
            values = ['-'.join('' if value is None else str(value) for value in values)]
        selected[row['code']].update(str(value) for value in values)
    if case.active is not None:
        check(dict(selected) == {code: {str(value) for value in values} for code, values in case.active.items()},
              'wrong JSON active selections')
    counts = {}
    for facet in payload['facets']:
        check(isinstance(facet, dict) and isinstance(facet.get('code'), str)
              and isinstance(facet.get('items'), list), 'invalid JSON facet')
        code = facet['code']
        check(code not in counts, 'duplicate JSON facet')
        counts[code] = {}
        for item in facet['items']:
            check(isinstance(item, dict) and string_or_int(item.get('value'))
                  and nonnegative_integer(item.get('count')), 'invalid JSON facet item')
            value = str(item['value'])
            check(value not in counts[code], 'duplicate JSON facet item')
            counts[code][value] = item['count']
            if item['url'] != '':
                check_link(website, item['url'])
    check_facet_counts(case.facets, counts)
    return verify_html(payload['document'], website, case)


@dataclass(frozen=True)
class Sample:
    website: str
    case_id: str
    format_name: str
    milliseconds: float
    context: str = ''
    error: str = ''


def request_case(client, website, case, format_name):
    started = perf_counter()
    elapsed = None
    try:
        body = fetch(client, website, case, format_name)
        elapsed = (perf_counter() - started) * 1000
        decoded = body.decode('utf-8')
        verify = verify_json if format_name == 'JSON' else verify_html
        context = verify(decoded, website, case)
        return Sample(website, case.id, format_name, elapsed, context)
    except HTTPError as error:
        error.close()
        reason = f'HTTP {error.code}'
    except URLError as error:
        reason = 'request timeout' if isinstance(error.reason, TimeoutError) else 'HTTP connection failed'
    except TimeoutError:
        reason = 'request timeout'
    except (OSError, HTTPException):
        reason = 'HTTP connection failed'
    except CheckError as error:
        reason = str(error)
    except (KeyError, ValueError, TypeError, RecursionError):
        reason = 'malformed response'
    return Sample(website, case.id, format_name, elapsed or (perf_counter() - started) * 1000, error=reason)


def run_guest(index, guests, address, cases, requests, seconds, interval, ready):
    websites = tuple(PORTS) if guests == 1 else (tuple(PORTS)[index % len(PORTS)],)
    clients = {website: open_guest(address, website) for website in websites}
    queues = {}
    for website in websites:
        queue = [(case, format_name) for case in cases if website in case.websites for format_name in FORMATS]
        rotation = (index // len(PORTS)) % len(queue)
        queues[website] = cycle(queue[rotation:] + queue[:rotation])
    if requests is None and seconds is None:
        requests = len(websites) * max(sum(website in case.websites for case in cases) * len(FORMATS)
                                       for website in websites)
    ready.wait(timeout=TIMEOUT)
    started = perf_counter()
    deadline = started + seconds if seconds is not None else float('inf')
    next_start = started + interval * index / guests
    samples = []
    for website in cycle(websites):
        if (requests is not None and len(samples) >= requests) or next_start >= deadline:
            break
        delay = next_start - perf_counter()
        if delay > 0:
            sleep(delay)
        request_start = perf_counter()
        if request_start >= deadline:
            break
        case, format_name = next(queues[website])
        samples.append(request_case(clients[website], website, case, format_name))
        next_start = request_start + interval
    if seconds is not None and requests is None:
        remaining = deadline - perf_counter()
        if remaining > 0:
            sleep(remaining)
    return samples


def summarize(samples, cases):
    groups = defaultdict(list)
    contexts = defaultdict(set)
    completed = set()
    errors = Counter()
    for sample in samples:
        groups[sample.website, sample.format_name].append(sample)
        if sample.error:
            errors[sample.website, sample.format_name, sample.case_id, sample.error] += 1
        else:
            contexts[sample.website].add(sample.context)
            completed.add((sample.website, sample.case_id, sample.format_name))
    expected = {(website, case.id, format_name) for case in cases for website in case.websites for format_name in FORMATS}
    missing = expected - completed
    for website in PORTS:
        for format_name in FORMATS:
            group = groups[website, format_name]
            values = sorted(sample.milliseconds for sample in group if not sample.error)
            latency = f' median={median(values):.1f}ms p95={values[ceil(0.95 * len(values)) - 1]:.1f}ms' if values else ''
            print(f'{website} {format_name}: requests={len(group)} success={len(values)} '
                  f'errors={len(group) - len(values)}{latency}')
    for (website, format_name, case_id, error), count in sorted(errors.items()):
        print(f'FAIL {website} {format_name} {case_id}: {error} (n={count})')
    for website, case_id, format_name in sorted(missing):
        print(f'MISSING {website} {format_name} {case_id}')
    stores = {context.split('|', 1)[0] for website_contexts in contexts.values() for context in website_contexts}
    isolated = len(stores) == len(PORTS) and all(len(contexts[website]) == 1 for website in PORTS)
    print(f'Coverage: {len(completed)}/{len(expected)} website/case/format combinations. '
          f'Website context isolation: {"PASS" if isolated else "FAIL"}.', flush=True)
    return not errors and not missing and isolated


def bounded_argument(to_number, minimum, maximum):
    def parse(value):
        try:
            number = to_number(value)
        except ValueError:
            number = float('nan')
        if not isfinite(number) or not minimum <= number <= maximum:
            raise argparse.ArgumentTypeError(f'expected a number from {minimum} to {maximum}')
        return number
    return parse


def main(argv=None):
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('manifest', type=Path, help='JSON case manifest')
    parser.add_argument('--guests', choices=GUEST_COUNTS, type=int, action='append',
                        help='concurrency tier, repeatable (default: all three)')
    parser.add_argument('--requests', type=bounded_argument(int, 1, 100000),
                        help='maximum requests per guest (default: one complete case cycle if --seconds is omitted)')
    parser.add_argument('--seconds', type=bounded_argument(float, 0.1, 7200),
                        help='maximum request issuance time per concurrency tier')
    parser.add_argument('--interval', type=bounded_argument(float, 0, 3600), default=0,
                        help='minimum seconds between request starts per guest, with staggered first requests')
    args = parser.parse_args(argv)
    try:
        cases = load_cases(json.loads(args.manifest.read_text(encoding='utf-8')))
        address = resolve_loopback()
        success = True
        for guests in dict.fromkeys(args.guests or GUEST_COUNTS):
            print(f'Starting tier with {guests} concurrent guest(s).', flush=True)
            started = perf_counter()
            ready = Barrier(guests)
            with ThreadPoolExecutor(max_workers=guests) as pool:
                jobs = [pool.submit(run_guest, index, guests, address, cases, args.requests,
                                    args.seconds, args.interval, ready) for index in range(guests)]
                results = [job.result() for job in jobs]
            print(f'Completed {guests}-guest tier in {perf_counter() - started:.1f}s.')
            participating = sum(bool(result) for result in results)
            print(f'Guests that issued requests: {participating}/{guests}.')
            success = summarize([sample for result in results for sample in result], cases) and participating == guests and success
        return 0 if success else 1
    except CheckError as error:
        print(f'FAIL: {error}', file=sys.stderr)
    except BrokenBarrierError:
        print('FAIL: guests could not start together.', file=sys.stderr)
    except (OSError, TypeError, ValueError):
        print('FAIL: could not read the case manifest or resolve the local fixture.', file=sys.stderr)
    return 1


if __name__ == '__main__':
    sys.exit(main())
