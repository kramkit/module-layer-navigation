#!/usr/bin/env python3
"""Exercise local website isolation with four independent guest cookie jars.

Run against the same baseline as listing.py, without the combined.json overrides.
The requests are bound to the local fixture hosts. No redirects are followed.
"""
import json
import random
import sys
from math import ceil
from statistics import median
from time import perf_counter
from concurrent.futures import ThreadPoolExecutor
from http.cookiejar import CookieJar
from threading import Barrier
from urllib.parse import parse_qs, urlencode, urlsplit
from urllib.request import HTTPCookieProcessor, HTTPRedirectHandler, ProxyHandler, build_opener

sys.dont_write_bytecode = True
import smoke


ORIGINS = (smoke.PRIMARY, 'http://local.magento2:8185')
LISTINGS = (('/kramkit-trail.html', {}), ('/catalogsearch/result/', {'q': 'KramKit Trail'}))
CASES = (
    ({}, 12),
    ({'kk_tone': '4'}, 2),
    ({'kk_fit': '14', 'kk_tone': '4'}, 1),
    ({'kk_stock': 'out'}, 0),
    ({'kk_tone': '4,5'}, 4),
    ({'kk_use': '16,17'}, 7),
)


class NoRedirect(HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        raise AssertionError((code, req.full_url, newurl))


def check_guest(guest, ready):
    origin = ORIGINS[guest % 2]
    client = build_opener(ProxyHandler({}), NoRedirect(), HTTPCookieProcessor(CookieJar()))
    queue = [(route, base, query, total, as_json) for route, base in LISTINGS
             for query, total in CASES for as_json in (False, True)]
    random.Random(guest).shuffle(queue)
    timings = {False: [], True: []}
    ready.wait(timeout=20)
    for route, base, query, total, as_json in queue:
        args = {**base, **query}
        url = origin + route + '?' + urlencode({**args, **({'kk_format': 'json'} if as_json else {})})
        started = perf_counter()
        with client.open(url, timeout=45) as response:
            smoke.check(response.status == 200, url)
            body = response.read().decode('utf-8')
            timings[as_json].append((perf_counter() - started) * 1000)
            if as_json:
                smoke.check('no-store' in response.headers.get('Cache-Control', ''), url)
                data = json.loads(body)
                smoke.check(data['total'] == total, url)
                smoke.check({f['code'] for f in data['active']} == set(query), url)
                link = urlsplit(data['url'])
                smoke.check(not link.scheme and not link.netloc and link.path == route, url)
                smoke.check(parse_qs(link.query) == {k: [v] for k, v in args.items()}, url)
                for facet in data['facets']:
                    for item in facet['items']:
                        if item['url']:
                            smoke.check(item['url'].startswith(origin + '/'), url)
            else:
                nodes = list(smoke.Document(body).root.descendants())
                markers = [n for n in nodes if 'data-kk-navigation' in n.attrs]
                smoke.check(len(markers) == 1 and markers[0].attrs['data-total'] == str(total), url)
                for node in nodes:
                    if 'data-kk-value' in node.attrs and node.attrs.get('href'):
                        smoke.check(node.attrs['href'].startswith(origin + '/'), url)
    return guest, origin, timings


if __name__ == '__main__':
    start = Barrier(4)
    with ThreadPoolExecutor(max_workers=4) as pool:
        jobs = [pool.submit(check_guest, guest, start) for guest in range(4)]
        combined = {}
        for job in jobs:
            guest, origin, timings = job.result()
            print('PASS', guest, origin, sum(map(len, timings.values())))
            for as_json, values in timings.items():
                combined.setdefault((origin, 'JSON' if as_json else 'HTML'), []).extend(values)
        for (origin, format_name), values in sorted(combined.items()):
            p95 = sorted(values)[ceil(0.95 * len(values)) - 1]
            print(f'{origin} {format_name} n={len(values)} median={median(values):.1f}ms p95={p95:.1f}ms')
