#!/usr/bin/env python3
"""Verify the local listing response contract and separation of HTML/JSON cache entries."""
import json
import sys
from urllib.parse import parse_qs, urlencode, urlsplit
from urllib.request import ProxyHandler, build_opener

sys.dont_write_bytecode = True
import smoke


def run():
    requests = 0
    for origin in (smoke.PRIMARY, 'http://local.magento2:8185'):
        smoke.ORIGIN = origin
        client = build_opener(ProxyHandler({}), smoke.LocalRedirect())
        for path, base in (('/kramkit-trail.html', {}), ('/catalogsearch/result/', {'q': 'KramKit Trail'})):
            for selected, total in [({}, 12), ({'kk_tone': '4'}, 2), ({'kk_tone': '4,5'}, 4),
                                    ({'kk_tone': '4,5', 'kk_fit': '14'}, 2),
                                    ({'kk_sale': '1'}, 3), ({'kk_stock': 'out'}, 0)]:
                args = {**base, **selected}
                for as_json in (True, False, True):
                    url = smoke.local_url(path + '?' + urlencode({**args, **({'kk_format': 'json'} if as_json else {})}))
                    with client.open(url, timeout=45) as response:
                        requests += 1
                        smoke.local_url(response.url)
                        body = response.read().decode('utf-8')
                        if as_json:
                            smoke.check(response.headers.get_content_type() == 'application/json', url)
                            smoke.check('no-store' in response.headers.get('Cache-Control', ''), url)
                            payload = json.loads(body)
                            smoke.check(payload['version'] == 1 and payload['total'] == total, url)
                            canonical = urlsplit(payload['url'])
                            smoke.check(canonical.path == path and parse_qs(canonical.query) == {
                                k: [v] for k, v in args.items()}, url)
                            smoke.check({s['code'] for s in payload['active']} == set(selected), url)
                            for facet in payload['facets']:
                                for item in facet['items']:
                                    if item['url']:
                                        smoke.local_url(item['url'])
                                        smoke.check('kk_format' not in item['url'], url)
                            if not selected:
                                tone = next(f for f in payload['facets'] if f['code'] == 'kk_tone')
                                smoke.check(sum(row['count'] for row in tone['items']) == 12, url)
                            body = payload['document']
                        else:
                            smoke.check(response.headers.get_content_type() == 'text/html', url)
                        smoke.check(f'data-total="{total}"' in body, url)
            print(f'PASS {origin}{path}')
    print(f'PASS {requests} HTML and JSON responses')


if __name__ == '__main__':
    run()
