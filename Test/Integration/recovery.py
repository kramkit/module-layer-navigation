"""Verify widening options against actual Magento results on both local websites."""
import argparse
import json
import sys
from urllib.parse import urlencode

sys.dont_write_bytecode = True
import smoke


def check_recovery(suite, path, search=None):
    query = {'kk_tone': suite.options['kk_tone']['Coral'], 'kk_fit': suite.options['kk_fit']['Wide'],
             'product_list_order': 'name', 'product_list_dir': 'asc', 'p': 2}
    if search:
        query['q'] = search
    page = suite.get(path + '?' + urlencode(query))
    selected = {'tone': {'Coral'}, 'fit': {'Wide'}}
    suite.verify(page, selected)
    smoke.check(page.total == 0, 'Expected empty intersection')
    nodes = list(page.document.root.descendants())
    smoke.check(any(n.attrs.get('data-widen-label') for n in nodes), 'Filter shortcuts are off')
    available = {n.attrs['data-kk-code'] for n in nodes if n.attrs.get('data-kk-widen')}
    smoke.check(available == {'kk_tone', 'kk_fit'}, 'Only the two active OR filters may offer alternatives')
    for code in sorted(available):
        choices = [item for item in page.facets[code].values() if not item['selected'] and item['count']]
        best = max(choices, key=lambda item: item['count'])
        result = suite.follow_url(page, best['url'])
        expected = {key: values.copy() for key, values in selected.items()}
        expected[code.removeprefix('kk_')].add(best['label'])
        suite.verify(result, expected)
        smoke.check(0 < result.total == best['count'], 'Recovery count differs from the actual listing')
        print('PASS', smoke.ORIGIN, path, code, best['label'], result.total)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('manifest', help='Local seed.php fixture manifest')
    with open(parser.parse_args().manifest, encoding='utf-8') as file:
        fixtures = json.load(file)
    for origin in [smoke.PRIMARY, 'http://local.magento2:8185']:
        smoke.ORIGIN = origin
        acceptance = smoke.Acceptance(fixtures)
        check_recovery(acceptance, fixtures['category']['url'])
        check_recovery(acceptance, fixtures['search']['url'], fixtures['search']['query'])
