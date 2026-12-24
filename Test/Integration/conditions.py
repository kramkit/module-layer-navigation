#!/usr/bin/env python3
"""Check optional catalog conditions in both local themes. Enable the four conditions, price ranges with multiple intervals, and AJAX markers first."""
import http.cookiejar
import re
import sys
from urllib.parse import urlencode
from urllib.request import HTTPCookieProcessor, ProxyHandler, build_opener

sys.dont_write_bytecode = True
import smoke


# Independent oracle by ordinal in the guarded seed matrix.
CASES = [
    ({'kk_stock': 'in'}, 12),
    ({'kk_stock': 'out'}, 0),
    ({'kk_new': '1'}, 3),
    ({'kk_sale': '1'}, 3),
    ({'kk_new': '1', 'kk_sale': '1'}, 1),
    ({'kk_sale': '1', 'kk_rating': '4'}, 1),
    ({'kk_rating': '5'}, 1),
    ({'kk_rating': '4'}, 4),
    ({'kk_rating': '3'}, 6),
    ({'kk_rating': '2'}, 9),
    ({'kk_rating': '1'}, 11),
    ({'kk_rating': '0'}, 12),
    ({'kk_rating': '6'}, 12),
    ({'kk_new[]': '1'}, 12),
    ({'kk_stock': 'invalid'}, 12),
    ({'price': '15-35'}, 2),
    ({'price': '35-50'}, 1),
    ({'price': '15-35|65-80'}, 3),
    ({'price': '15-35|15-50'}, 3),
    ({'price': '15-35|65-80', 'kk_tone': '4'}, 2),
    ({'price': '15-35|bad'}, 12),
]


def run():
    total = 0
    for origin in (smoke.PRIMARY, 'http://local.magento2:8185'):
        smoke.ORIGIN = origin
        opener = build_opener(ProxyHandler({}), smoke.LocalRedirect(), HTTPCookieProcessor(http.cookiejar.CookieJar()))
        for path, query in (('/kramkit-trail.html', {}), ('/catalogsearch/result/', {'q': 'KramKit Trail'})):
            for conditions, expected in CASES:
                url = smoke.local_url(path + '?' + urlencode({**query, **conditions}))
                with opener.open(url, timeout=30) as response:
                    smoke.local_url(response.url)
                    html = response.read().decode('utf-8')
                count = re.search(r'data-total="(\d+)"', html)
                smoke.check(count and int(count[1]) == expected,
                            f'{url} expected {expected}, got {count[1] if count else "no context"}')
                if conditions == {'kk_sale': '1', 'kk_new': '1'}:
                    smoke.check('KramKit Trail Amber Narrow' in html, 'Unexpected combined result')
                    smoke.check('filter-actions' in html, 'Missing native clear action')
                total += 1
            print(f'PASS {origin}{path}')
    print(f'PASS {total} local condition checks')


if __name__ == '__main__':
    run()
