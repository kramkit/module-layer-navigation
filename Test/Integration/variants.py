#!/usr/bin/env python3
"""Check indexed configurable variants on local Hyvä and Luma storefronts.

Usage: python3 variants.py /path/to/variants.json [--luma]
Generate the manifest with variants.php, reindex Magento, and clear local FPC first.
Enable multi-selection and product counts for kk_tone and kk_fit on both storefronts.
"""

import argparse
import http.cookiejar
import json
import sys
from typing import NamedTuple
from urllib.parse import urlencode
from urllib.request import HTTPCookieProcessor, ProxyHandler, build_opener

sys.dont_write_bytecode = True
import smoke


ORIGINS = {'base': 'http://local.magento2:8184', 'luma': 'http://local.magento2:8185'}
FIELDS = (
    ('kk_tone', 'tone', 'Trail Tone', ('Amber', 'Blue', 'Coral', 'Fuchsia')),
    ('kk_fit', 'fit', 'Trail Fit', ('Narrow', 'Wide')),
)


class Case(NamedTuple):
    label: str
    tones: tuple[str, ...]
    fits: tuple[str, ...]
    parents: tuple[str, ...]
    tone_counts: tuple[int, ...]
    fit_counts: tuple[int, ...]


# Parent SKUs (without the kkvariantmatrix- prefix) and counts are an independent
# oracle. Each bucket counts distinct parents with a salable child that also
# satisfies all selections from the other attribute.
CASES = (
    Case('unfiltered', (), (), ('diagonal', 'bridge'), (1, 2, 1, 0), (2, 1)),
    Case('Amber only', ('Amber',), (), ('diagonal',), (1, 2, 1, 0), (1, 0)),
    Case('Wide only', (), ('Wide',), ('diagonal',), (0, 1, 0, 0), (2, 1)),
    Case('real Blue/Wide pair', ('Blue',), ('Wide',), ('diagonal',), (0, 1, 0, 0), (1, 1)),
    Case('real Coral/Narrow pair', ('Coral',), ('Narrow',), ('bridge',), (1, 1, 1, 0), (1, 0)),
    Case('missing or unsalable Amber/Wide pair', ('Amber',), ('Wide',), (), (0, 1, 0, 0), (1, 0)),
    Case('unsalable Coral/Wide pair', ('Coral',), ('Wide',), (), (0, 1, 0, 0), (1, 0)),
    Case('unsalable Fuchsia only', ('Fuchsia',), (), (), (1, 2, 1, 0), (0, 0)),
    Case('two matched children of one parent', ('Blue', 'Coral'), ('Narrow',), ('bridge',), (1, 1, 1, 0), (1, 1)),
    Case('two matching parents', ('Amber', 'Blue'), ('Narrow',), ('diagonal', 'bridge'), (1, 1, 1, 0), (2, 1)),
)


class Acceptance(smoke.Acceptance):
    def __init__(self, manifest):
        smoke.check(manifest['version'] == 1 and manifest['origins'] == ORIGINS, 'Unexpected fixture origin/version')
        self.manifest = manifest
        self.products = manifest['products']
        self.products_by_sku = {product['sku']: product['name'] for product in self.products}
        smoke.check(len(self.products) == 2 and set(self.products_by_sku) == {
            'kkvariantmatrix-diagonal', 'kkvariantmatrix-bridge',
        }, 'Expected the two isolated configurable fixture parent SKUs')
        self.options = manifest['attributes']
        self.opener = build_opener(
            ProxyHandler({}), smoke.LocalRedirect(), HTTPCookieProcessor(http.cookiejar.CookieJar())
        )
        self.requests = 0

    def verify(self, page, case):
        wanted = {self.products_by_sku['kkvariantmatrix-' + parent] for parent in case.parents}
        smoke.check(
            page.total == len(wanted) and page.names == wanted,
            f'expected {sorted(wanted)} ({len(wanted)}), got {sorted(page.names)} ({page.total})',
        )
        if not wanted:
            smoke.check(page.empty_message, 'Missing core empty-results message')

        selected = {'tone': set(case.tones), 'fit': set(case.fits)}
        self.assert_selection_query(page, selected)
        expected_state = {
            (title, selection)
            for _, field, title, _ in FIELDS
            for selection in selected[field]
        }
        actual_state = {key for key in page.state if key[0] in {title for _, _, title, _ in FIELDS}}
        smoke.check(actual_state == expected_state, f'native state {actual_state} != {expected_state}')
        for (code, field, _, option_order), expected_counts in zip(FIELDS, (case.tone_counts, case.fit_counts)):
            counts = dict(zip(option_order, expected_counts))
            selected_labels = selected[field]
            options = page.facets.get(code, {})
            actual_selected = {item['label'] for item in options.values() if item['selected']}
            smoke.check(actual_selected == selected_labels, f'{code}: selected {actual_selected} != {selected_labels}')
            for label, option_id in self.options[code].items():
                expected = counts.get(label, 0)
                item = options.get(option_id)
                if label in selected_labels or expected > 0:
                    smoke.check(item is not None, f'{code}/{label}: missing option, expected count {expected}')
                if item is not None:
                    smoke.check(item['label'] == label, f'{code}: incorrect label for option ID {option_id}')
                    smoke.check(item['count'] == expected, f'{code}/{label}: count {item["count"]} != {expected}')
                    smoke.check(
                        expected > 0 or label in selected_labels, f'{code}/{label}: zero-count option can be selected'
                    )

            # Zero options may be hidden or shown disabled, depending on the storefront settings.
            for facet in page.document.root.descendants():
                if not facet.has_class('kk-facet') or facet.attrs.get('data-kk-code') != code:
                    continue
                for item in facet.descendants():
                    if 'data-kk-option' not in item.attrs:
                        continue
                    label = item.attrs.get('data-kk-label')
                    parts = list(item.descendants())
                    if any(part.attrs.get('aria-disabled') == 'true' for part in parts):
                        values = [part.text().strip() for part in parts if part.has_class('kk-facet__count')]
                        smoke.check(counts.get(label, 0) == 0 and label not in selected_labels and values == ['0'],
                                    f'{code}/{label}: incorrect disabled option count/state {values}')

    def run_path(self, path, query):
        errors = []
        for case in CASES:
            values = [(code, ','.join(self.options[code][label] for label in labels))
                      for (code, _, _, _), labels in zip(FIELDS, (case.tones, case.fits)) if labels]
            permutations = [values]
            if len(values) > 1:
                reversed_params = [(key, ','.join(reversed(value.split(',')))) for key, value in reversed(values)]
                permutations.append(reversed_params)
            for params in permutations:
                url = path + '?' + urlencode([*query, *params])
                try:
                    self.verify(self.get(url), case)
                except (AssertionError, OSError, ValueError, KeyError) as error:
                    errors.append(f'{case.label}, {smoke.ORIGIN}{url}: {error}')

        if not errors:
            print(f'PASS: {smoke.ORIGIN}{path} variant intersections, salability and counts', flush=True)
        return errors

    def run(self):
        search = self.manifest['search']
        errors = self.run_path(self.manifest['category']['url'], [])
        errors += self.run_path(search['url'], [('q', search['query'])])
        if errors:
            raise AssertionError('\n'.join(errors))
        print(f'PASS: {self.requests} local configurable HTTP checks')


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('manifest', help='JSON emitted by the guarded CLI variants.php')
    parser.add_argument('--luma', action='store_true', help='Check the Luma website on port 8185')
    args = parser.parse_args()
    smoke.ORIGIN = ORIGINS['luma' if args.luma else 'base']
    with open(args.manifest, encoding='utf-8') as source:
        Acceptance(json.load(source)).run()


if __name__ == '__main__':
    try:
        main()
    except (AssertionError, OSError, ValueError, KeyError) as error:
        print('FAIL: ' + str(error), file=sys.stderr)
        sys.exit(1)
