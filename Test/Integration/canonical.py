#!/usr/bin/env python3
"""Read-only local checks for both canonical_on_noindex modes. See docs/PARITY.md."""
import argparse
import sys
from urllib.parse import parse_qs, urlsplit
from urllib.request import ProxyHandler, build_opener

sys.dont_write_bytecode = True
import smoke


def verify(port, keep):
    origin = f'http://local.magento2:{port}'
    smoke.ORIGIN = origin
    client = build_opener(ProxyHandler({}), smoke.LocalRedirect())
    category = '/kramkit-trail.html'
    for params, expected in [
        ('kk_tone=4', {}),  # Explicit landing canonical pointing back to the category.
        ('kk_tone=5', {'kk_tone': ['5']}),
        ('kk_tone=5&kk_fit=14', {'kk_fit': ['14'], 'kk_tone': ['5']}),
        ('product_list_limit=6&p=2', {'p': ['2']}),
    ]:
        url = smoke.local_url(category + '?' + params)
        with client.open(url, timeout=40) as response:
            smoke.check(response.status == 200 and response.url == url, url)
            nodes = list(smoke.Document(response.read().decode('utf-8')).root.descendants())
        robots = [n.attrs['content'] for n in nodes if n.attrs.get('name') == 'robots']
        page_two = 'p' in expected
        smoke.check(robots == ['INDEX,FOLLOW' if page_two else 'NOINDEX,FOLLOW'], (url, robots))
        tags = [n.attrs['href'] for n in nodes if n.attrs.get('rel') == 'canonical']
        smoke.check(len(tags) == int(keep or page_two), (url, tags))
        for tag in tags:
            parts = urlsplit(tag)
            smoke.check(parts.scheme == 'http' and parts.netloc == f'local.magento2:{port}', tag)
            smoke.check(parts.path == category and parse_qs(parts.query) == expected and not parts.fragment, tag)
        if page_two:
            prev = [n.attrs['href'] for n in nodes if n.attrs.get('rel') == 'prev']
            smoke.check(prev == [origin + category + '?product_list_limit=6'], (url, prev))
            smoke.check(not any(n.attrs.get('rel') == 'next' for n in nodes), url)
    print(f'PASS {port}: 4 listing head checks, canonical_on_noindex={keep}')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('mode', choices=('keep', 'omit'))
    args = parser.parse_args()
    for website in (8184, 8185):
        verify(website, args.mode == 'keep')
