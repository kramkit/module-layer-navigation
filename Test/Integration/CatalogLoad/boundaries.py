"""Check deep pagination or grouped counts against a prepared local CatalogLoad fixture."""
import argparse
import json
import sys
from urllib.parse import parse_qs, urlencode, urlsplit
from urllib.request import Request

sys.dont_write_bytecode = True
import run


def pages(site, client, million=False):
    total = 1_000_000 if million else 100_000
    buckets = {'0-100': '900006', '100-200': '99994'} if million else {'0-100': '90006', '100-200': '9994'}
    for number in [1, 1667, (total + 5) // 6]:
        query = {'product_list_limit': '6', 'product_list_order': 'name', 'product_list_dir': 'asc', 'p': str(number)}
        case = run.Case('boundary', (site,), query, total, [], {}, {})
        for fmt in run.FORMATS:
            raw = run.fetch(client, site, case, fmt).decode()
            html = raw if fmt == 'HTML' else json.loads(raw)['document']
            nodes = list(run.Document(html).root.descendants())
            totals = [node.attrs['data-total'] for node in nodes if 'data-kk-navigation' in node.attrs]
            run.check(totals == [str(total)], 'Wrong category total')
            if number > 1:
                start = (number - 1) * 6 - 12
                expected = [f'Trail Series {x:06d}' for x in range(start, min(start + 6, total - 12))]
                run.check([row['name'] for row in run.html_products(nodes, site)] == expected, 'Unexpected product order')
            prices = {}
            for node in nodes:
                if node.tag != 'a' or 'data-kk-link' not in node.attrs:
                    continue
                href = node.attrs.get('href') or ''
                price = parse_qs(urlsplit(href).query).get('price')
                if price:
                    run.check_link(site, href)
                    counts = [child.text().strip() for child in node.descendants() if child.has_class('count')]
                    run.check(len(counts) == 1, 'Expected one product count per price bucket')
                    prices[price[0]] = counts[0]
            print(site, number, fmt, prices, flush=True)
            run.check(prices == buckets, 'Wrong price buckets')


def groups(site, client):
    for category, total, combined in [(3, 100000, 20002), (4, 2, 2)]:
        for selected in (False, True):
            query = {'kk_categories': str(category)}
            if selected:
                query['kk_tone'] = '4,5'
            request = Request(run.origin(site) + run.PATH + '?' + urlencode(query))
            with client.open(request, timeout=run.TIMEOUT) as response:
                body = response.read(run.MAX_BODY + 1)
                run.check(len(body) <= run.MAX_BODY and response.status == 200, 'Unexpected response')
            nodes = list(run.Document(body.decode()).root.descendants())
            totals = [node.attrs['data-total'] for node in nodes if 'data-kk-navigation' in node.attrs]
            links = [node for node in nodes if node.attrs.get('data-kk-group-link') == '4,5']
            counts = [child.text().strip() for node in links for child in node.descendants()
                      if child.has_class('kk-facet__count')]
            run.check(totals == [str(combined if selected else total)], 'Wrong scoped total')
            run.check(counts == [str(combined)], 'Group count includes products from another category')
            print(site, category, selected, totals, counts, flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    modes = parser.add_mutually_exclusive_group()
    modes.add_argument('--million', action='store_true', help='Check the expanded million-product fixture')
    modes.add_argument('--groups', action='store_true', help='Use the multi-category fixture with one group')
    options = parser.parse_args()
    if options.groups:
        run.PATH = '/all-products'
    for website in run.PORTS:
        guest = run.open_guest(run.resolve_loopback(), website)
        if options.groups:
            groups(website, guest)
        else:
            pages(website, guest, options.million)
