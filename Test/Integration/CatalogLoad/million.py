"""Grow and verify a disposable 100,000-product Trail fixture at 1,000,000 products.

Use the same socket-only nav100 instance, Magento copy and storefront configuration
as CatalogLoad/README.md. Stop fixture writers while growing. Reindex and clean the
disposable Magento cache between seed and validate. Use a fresh copy after a failed
seed. A MySQL space estimate excludes OpenSearch, Magento files and backups.
"""
import argparse
from bisect import insort
from dataclasses import dataclass, field
import json
from pathlib import Path
import shutil
import subprocess
import sys
from time import perf_counter
from urllib.error import HTTPError, URLError

sys.dont_write_bytecode = True
import compact
import run
import seed


BASELINE = 100_000
TARGET = 1_000_000
ORIGINAL = 12
FIRST_ID = 1000
BATCH_SIZE = 2500
READ_BATCH_SIZE = 10_000
PAGE_SIZE = 6
GIB = 1024 ** 3
STORE_IDS = {'hyva': 1, 'luma': 2}
SCENARIOS = {
    'category': {},
    'amber': {'kk_tone': (4,)},
    'wide': {'kk_fit': (15,)},
    'selection': {'kk_tone': (4, 5), 'kk_fit': (15,)},
    'empty': {'kk_tone': (6,), 'kk_fit': (15,)},
    'recovered': {'kk_tone': (4, 6), 'kk_fit': (15,)},
}


def connect(socket):
    if not socket.is_absolute() or not socket.is_socket():
        raise ValueError('Provide the absolute path of a disposable local MySQL socket.')
    command = ['mysql', '--no-defaults', '--no-login-paths', '--protocol=SOCKET',
               f'--socket={socket}', '-uroot', '--batch', '--skip-column-names',
               '--default-character-set=utf8mb4', 'nav100']

    def execute(query):
        return subprocess.check_output(command, input=query, text=True, encoding='utf-8').strip()

    if execute('SELECT DATABASE(),@@socket,@@port') != f'nav100\t{socket}\t0':
        raise ValueError('Expected a dedicated socket-only nav100 instance.')
    gates = [
        ("SELECT GROUP_CONCAT(CONCAT(website_id,'=',code) ORDER BY website_id) FROM store_website "
         "WHERE website_id>0", '1=base,2=luma'),
        ("SELECT GROUP_CONCAT(CONCAT(store_id,'=',code,'@',website_id) ORDER BY store_id) FROM store "
         "WHERE store_id>0", '1=default@1,2=luma@2'),
        ("SELECT GROUP_CONCAT(attribute_code ORDER BY attribute_id) FROM eav_attribute "
         "WHERE attribute_id IN (73,77,97,99,121,136,137,138,139)",
         'name,price,status,visibility,url_key,tax_class_id,kk_tone,kk_fit,kk_use'),
        ("SELECT GROUP_CONCAT(value ORDER BY option_id) FROM eav_attribute_option_value "
         "WHERE option_id BETWEEN 4 AND 18 AND store_id=0",
         'Amber,Blue,Coral,Denim,Emerald,Fuchsia,Gold,Ivory,Jade,Khaki,Narrow,Wide,Running,Hiking,Camping'),
    ]
    for query, expected in gates:
        if execute(query) != expected:
            raise ValueError('Unexpected Trail fixture website, store, attribute or option identifiers.')
    return execute


def check_catalog(execute, total):
    synthetic = total - ORIGINAL
    last_id = FIRST_ID + synthetic - 1
    queries = [
        ('SELECT COUNT(*) FROM catalog_product_entity WHERE entity_id<1000 '
         "AND sku NOT LIKE 'kk-fixture-trail-%' AND sku NOT LIKE 'kkvariantmatrix-%'", 0),
        ('SELECT COUNT(*) FROM catalog_product_entity WHERE entity_id>=1000', synthetic),
        ('SELECT COUNT(*) FROM catalog_category_product WHERE category_id=3', total),
        ('SELECT COUNT(*) FROM catalog_category_product c JOIN catalog_product_entity p '
         'ON p.entity_id=c.product_id WHERE c.category_id=3 AND p.entity_id<1000 '
         "AND p.sku LIKE 'kk-fixture-trail-%' AND p.attribute_set_id=4 AND p.type_id='simple'", ORIGINAL),
        ('SELECT COUNT(*) FROM catalog_product_entity p JOIN catalog_category_product c '
         'ON c.product_id=p.entity_id WHERE c.category_id=3 AND c.position=p.entity_id '
         f'AND p.entity_id BETWEEN {FIRST_ID} AND {last_id} '
         "AND BINARY p.sku=BINARY CONCAT('trail-lab-',LPAD(p.entity_id-1000,6,'0')) "
         "AND p.attribute_set_id=4 AND p.type_id='simple'", synthetic),
    ]
    for query, expected in queries:
        if execute(query) != str(expected):
            raise ValueError(f'Expected the complete {total:,}-product Trail fixture with its original IDs and SKUs.')


def required_space(database_bytes):
    # Project catalog growth from the measured baseline and reserve a second copy of
    # the projected database for index builds and temporary space.
    growth = database_bytes * (TARGET - BASELINE) // BASELINE
    projected = database_bytes + growth
    return max(2 * GIB, growth + projected)


def grow(execute, plan=False):
    check_catalog(execute, BASELINE)
    datadir = Path(execute('SELECT @@datadir'))
    if not datadir.is_absolute() or not datadir.is_dir():
        raise ValueError('The disposable MySQL data directory must be accessible locally.')
    size = int(execute('SELECT COALESCE(SUM(data_length+index_length),0) '
                       'FROM information_schema.tables WHERE table_schema=DATABASE()'))
    if size <= 0:
        raise ValueError('The MySQL baseline size estimate is unavailable.')
    free = shutil.disk_usage(datadir).free
    needed = required_space(size)
    print(f'MySQL baseline {size / GIB:.2f} GiB, free {free / GIB:.2f} GiB, '
          f'estimated headroom {needed / GIB:.2f} GiB. OpenSearch space is separate.', flush=True)
    if free < needed:
        raise ValueError('Insufficient free space on the disposable MySQL filesystem.')
    if plan:
        return
    for start in range(BASELINE - ORIGINAL, TARGET - ORIGINAL, BATCH_SIZE):
        if shutil.disk_usage(datadir).free < 2 * GIB:
            raise ValueError('Growth stopped at the local free-space reserve. Recreate the disposable copy.')
        end = min(start + BATCH_SIZE, TARGET - ORIGINAL)
        execute(seed.batch(start, end))
        if (end + ORIGINAL) % 100_000 == 0:
            print(f'Inserted through {end + ORIGINAL:,} Trail products.', flush=True)
    check_catalog(execute, TARGET)
    print('Verified 1,000,000 physical Trail products. Rebuild Magento indexes and clean the cache.', flush=True)


def catalog_batch(start, end, special_price_id, name_width):
    """Read both storefront scopes from base tables, with one bounded scan per EAV table."""
    tables = {
        'options': ('int', {97: 'enabled', 99: 'visibility', 137: 'tone', 138: 'fit'}),
        'names': ('varchar', {73: 'title'}),
        'prices': ('decimal', {77: 'regular', special_price_id: 'promo'}),
    }
    scans = []
    for alias, (kind, attributes) in tables.items():
        fields = [
            f'MAX(CASE WHEN attribute_id={attribute} AND store_id={store} THEN value END) AS {field}_{store}'
            for attribute, field in attributes.items()
            for store in (0, *STORE_IDS.values())
        ]
        scans.append(f'{alias} AS (SELECT entity_id, ' + ', '.join(fields)
                     + f' FROM catalog_product_entity_{kind} WHERE entity_id BETWEEN {start} AND {end}'
                     + ' AND attribute_id IN (' + ','.join(map(str, attributes))
                     + ') AND store_id IN (0,1,2) GROUP BY entity_id)')

    columns = ['p.entity_id', 'HEX(p.sku)']
    joins = [
        f'LEFT JOIN {alias} ON {alias}.entity_id=p.entity_id' for alias in tables
    ]
    for store in STORE_IDS.values():
        def effective(table, field):
            return f'COALESCE({table}.{field}_{store},{table}.{field}_0)'

        title = effective('names', 'title')
        regular = effective('prices', 'regular')
        promo = effective('prices', 'promo')
        weight = f'{title} AS CHAR({name_width})' if name_width else title
        columns.extend([
            f'IF(w{store}.product_id IS NOT NULL AND {effective("options", "enabled")}=1 '
            f'AND {effective("options", "visibility")} IN (2,4),1,0)',
            f'COALESCE({effective("options", "tone")},0)',
            f'COALESCE({effective("options", "fit")},0)',
            f'HEX(CONVERT({title} USING utf8mb4))',
            f'HEX(WEIGHT_STRING({weight}))',
            f'LEAST({regular},COALESCE({promo},{regular}))',
        ])
        joins.append(f'LEFT JOIN catalog_product_website w{store} '
                     f'ON w{store}.product_id=p.entity_id AND w{store}.website_id={store}')
    return ('WITH ' + ', '.join(scans) + ' SELECT ' + ', '.join(columns)
            + ' FROM catalog_category_product c '
            'JOIN catalog_product_entity p ON p.entity_id=c.product_id '
            + ' '.join(joins)
            + f' WHERE c.category_id=3 AND c.product_id BETWEEN {start} AND {end}')


@dataclass
class Listing:
    total: int = 0
    cards: list = field(default_factory=list)

    def add(self, sort_key, title, sku, cost):
        self.total += 1
        if len(self.cards) == PAGE_SIZE and sort_key >= self.cards[-1][0]:
            return
        insort(self.cards, (sort_key, title, sku, cost))
        if len(self.cards) > PAGE_SIZE:
            self.cards.pop()

    def case(self, website, scenario, filters):
        active = {code: list(map(str, values)) for code, values in filters.items()}
        query = {'product_list_limit': str(PAGE_SIZE), 'product_list_order': 'name', 'product_list_dir': 'asc'}
        query.update({code: ','.join(values) for code, values in active.items()})
        products = []
        for _, name, sku, cost in self.cards:
            run.check(name not in ('NULL', '') and run.price(cost) is not None, 'incomplete SQL card')
            products.append({'name': bytes.fromhex(name).decode(), 'sku': bytes.fromhex(sku).decode(), 'price': cost})
        run.check(len(products) == min(self.total, PAGE_SIZE), 'incomplete SQL page')
        return run.Case(scenario, (website,), query, self.total, products, {}, active)


def expectations(execute):
    special_id = int(execute("SELECT a.attribute_id FROM eav_attribute a "
                             "JOIN eav_entity_type t ON t.entity_type_id=a.entity_type_id "
                             "WHERE t.entity_type_code='catalog_product' AND a.attribute_code='special_price'"))
    run.check(special_id > 0 and special_id != 77, 'invalid special-price attribute')
    padding = execute("SELECT col.pad_attribute FROM information_schema.columns c "
                      "JOIN information_schema.collations col ON col.collation_name=c.collation_name "
                      "WHERE c.table_schema=DATABASE() AND c.table_name='catalog_product_entity_varchar' "
                      "AND c.column_name='value'")
    run.check(padding in ('PAD SPACE', 'NO PAD'), 'unknown product name collation')
    # Use a common width for PAD SPACE collations so the hex keys keep MySQL's
    # ordering without sending the full column width for every fixture name.
    name_width = 0
    if padding == 'PAD SPACE':
        name_width = int(execute('SELECT COALESCE(MAX(CHAR_LENGTH(value)),0) FROM catalog_product_entity_varchar '
                                 'WHERE attribute_id=73 AND store_id IN (0,1,2)'))
        run.check(0 < name_width <= 255, 'invalid product name width')
    listings = {website: {name: Listing() for name in SCENARIOS} for website in STORE_IDS}
    last_id = FIRST_ID + TARGET - ORIGINAL - 1
    for start in range(0, last_id + 1, READ_BATCH_SIZE):
        end = min(start + READ_BATCH_SIZE - 1, last_id)
        rows = execute(catalog_batch(start, end, special_id, name_width))
        for row in rows.splitlines():
            entity, sku, *scopes = row.split('\t')
            run.check(len(scopes) == 6 * len(STORE_IDS), 'incomplete SQL product')
            for index, website in enumerate(STORE_IDS):
                visible, tone, fit, title, weight, cost = scopes[6 * index:6 * index + 6]
                if visible == '0':
                    continue
                run.check(visible == '1', 'invalid SQL product visibility')
                options = {'kk_tone': int(tone), 'kk_fit': int(fit)}
                sort_key = ('' if weight == 'NULL' else weight, int(entity))
                for scenario, filters in SCENARIOS.items():
                    if all(options[code] in values for code, values in filters.items()):
                        listings[website][scenario].add(sort_key, title, sku, cost)
    return {
        website: [listing.case(website, scenario, SCENARIOS[scenario])
                  for scenario, listing in scenarios.items()]
        for website, scenarios in listings.items()
    }


def verify_response(body, website, case, format_name):
    if format_name == 'JSON':
        context = run.verify_json(body, website, case)
        body = json.loads(body)['document']
    else:
        context = run.verify_html(body, website, case)
    cards = run.html_products(list(run.Document(body).root.descendants()), website)
    run.check([card['name'] for card in cards] == [product['name'] for product in case.products],
              'wrong first-page card order or size')
    run.check(context == f'{STORE_IDS[website]}|catalog_category_view|3', 'wrong storefront or category context')
    return context


def validate(execute, check_compact=False):
    check_catalog(execute, TARGET)
    address = run.resolve_loopback()
    expected = expectations(execute)
    cases, samples = [], []
    for website in STORE_IDS:
        client = run.open_guest(address, website)
        for case in expected[website]:
            scenario = case.id
            cases.append(case)
            if scenario == 'category':
                run.check(case.total == TARGET, 'SQL listing does not contain 1,000,000 visible products')
            elif scenario == 'empty':
                run.check(case.total == 0, 'SQL listing does not have the expected empty selection')
            else:
                run.check(0 < case.total < TARGET, 'SQL listing does not have a nonempty filtered selection')
            print(f'{website} {scenario}: SQL total={case.total:,}, first-page cards={len(case.products)}',
                  flush=True)
            for format_name in run.FORMATS:
                started = perf_counter()
                elapsed = None
                context = error = ''
                try:
                    raw = run.fetch(client, website, case, format_name)
                    elapsed = (perf_counter() - started) * 1000
                    context = verify_response(raw.decode('utf-8'), website, case, format_name)
                except HTTPError as exc:
                    exc.close()
                    error = f'HTTP {exc.code}'
                except (URLError, OSError, run.HTTPException):
                    error = 'HTTP connection failed or timed out'
                except run.CheckError as exc:
                    error = str(exc)
                except (KeyError, ValueError, TypeError, RecursionError):
                    error = 'malformed response'
                if elapsed is None:
                    elapsed = (perf_counter() - started) * 1000
                samples.append(run.Sample(website, scenario, format_name, elapsed, context, error))
    if not run.summarize(samples, cases):
        return False
    if check_compact:
        for website in STORE_IDS:
            client = run.open_guest(address, website)
            for case in expected[website]:
                compact.verify_case(client, website, case)
    return True


def main(argv=None):
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('action', choices=('seed', 'validate'))
    parser.add_argument('--disposable-socket', required=True, type=Path)
    parser.add_argument('--plan', action='store_true', help='Check the seed fixture and MySQL space without writing.')
    parser.add_argument('--compact', action='store_true', help='Compare full, compact and repeated listings on PHP 8.4+.')
    arguments = parser.parse_args(argv)
    if arguments.compact and arguments.action != 'validate':
        parser.error('--compact requires the validate action')
    if arguments.plan and arguments.action != 'seed':
        parser.error('--plan requires the seed action')
    try:
        execute = connect(arguments.disposable_socket)
        if arguments.action == 'seed':
            grow(execute, arguments.plan)
            return 0
        return 0 if validate(execute, arguments.compact) else 1
    except subprocess.CalledProcessError:
        print('The disposable MySQL query failed.', file=sys.stderr)
    except HTTPError as error:
        error.close()
        print(f'Listing failed with HTTP {error.code}.', file=sys.stderr)
    except (OSError, ValueError, run.CheckError, run.HTTPException) as error:
        print(error, file=sys.stderr)
    return 1


if __name__ == '__main__':
    sys.exit(main())
