#!/usr/bin/env python3
"""Read-only local Varnish checks. Start with fresh caches as described in docs/PARITY.md."""
from http.client import HTTPConnection
from http.cookies import SimpleCookie
import json
import sys

sys.dont_write_bytecode = True
import smoke


def request(port, path, cookie='', *, through_cache=True):
    listener = port + 2 if through_cache else port
    connection = HTTPConnection('127.0.0.1', listener, timeout=45)
    try:
        connection.request('GET', path, headers={'Host': f'local.magento2:{port}', 'Cookie': cookie})
        with connection.getresponse() as response:
            smoke.check(response.status == 200, (listener, path, response.status))
            return response.headers, response.read().decode('utf-8')
    finally:
        connection.close()


def verify(port):
    # A first response setting X-Magento-Vary may not be cached by Magento's VCL.
    headers, _ = request(port, '/', through_cache=False)
    cookies = SimpleCookie()
    for value in headers.get_all('Set-Cookie', []):
        cookies.load(value)
    vary = cookies['X-Magento-Vary'].OutputString(attrs=[]) if 'X-Magento-Vary' in cookies else ''
    root = '/kramkit-trail.html'

    def listing(params, total, expected):
        header, body = request(port, root + params, vary)
        status = header.get('X-Magento-Cache-Debug')
        smoke.check(status == expected, (port, params, expected, status))
        if expected == 'UNCACHEABLE':
            smoke.check('no-store' in header.get('Cache-Control', ''), params)
            smoke.check(json.loads(body)['total'] == total, params)
        else:
            markers = [n for n in smoke.Document(body).root.descendants() if 'data-kk-navigation' in n.attrs]
            smoke.check(len(markers) == 1 and markers[0].attrs['data-total'] == str(total), (port, params))

    for query, count in [('', 12), ('?kk_tone=4&kk_fit=14', 1), ('?kk_tone=4', 2),
                         ('?kk_tone=4,5', 4), ('?kk_stock=out', 0)]:
        listing(query, count, 'MISS')
        listing(query, count, 'HIT')
    listing('?kk_fit=14&kk_tone=4', 1, 'HIT')
    for _ in range(2):
        listing('?kk_tone=4&kk_format=json', 2, 'UNCACHEABLE')
    listing('?kk_tone=4', 2, 'HIT')
    print(f'PASS {port}: 14 cache checks')


if __name__ == '__main__':
    for website in (8184, 8185):
        verify(website)
