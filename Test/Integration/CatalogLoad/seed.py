"""Populate a disposable copy of the two-store integration fixture with 100,000 visible products.

Requires a private socket-only MySQL instance, a database called nav100, the exact Trail
fixture identifiers below and a blank password for the local bootstrap account. Never
point a test at a merchant database. The fixture does not run imports or Magento events.
Discard the entire test instance after the run.
"""
import argparse
from pathlib import Path
import subprocess


def populate(socket):
    def execute(query):
        return subprocess.check_output(
            ['mysql', '--no-defaults', '--protocol=SOCKET', '--socket=' + str(socket), '-uroot', '-N', 'nav100'],
            input=query, text=True,
        ).strip()

    if not socket.is_socket() or not socket.is_absolute():
        raise ValueError('Provide the absolute path of a disposable local MySQL socket.')
    actual = execute('SELECT DATABASE(),@@socket,@@port')
    if actual != f'nav100\t{socket}\t0':
        raise ValueError('Expected a dedicated socket-only nav100 instance.')
    gates = [
        ("SELECT COUNT(*) FROM catalog_category_product WHERE category_id=3", '12'),
        ("SELECT COUNT(*) FROM catalog_product_entity WHERE sku LIKE 'kk-fixture-trail-%' AND attribute_set_id=4", '12'),
        ("SELECT COUNT(*) FROM catalog_product_entity WHERE sku NOT LIKE 'kk-fixture-trail-%' "
         "AND sku NOT LIKE 'kkvariantmatrix-%'", '0'),
        ("SELECT COUNT(*) FROM catalog_product_entity WHERE entity_id>=1000", '0'),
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
            raise ValueError('Unexpected fixture. Verify website, category, product and EAV identifiers before seeding.')
    for start in range(0, 99988, 2500):
        execute(batch(start, min(start + 2500, 99988)))
    if execute('SELECT COUNT(*) FROM catalog_category_product WHERE category_id=3') != '100000':
        raise RuntimeError('Unexpected category size. Discard the fixture.')
    print('Seeded 100,000 category products. Rebuild the Magento indexes before running the checks.')


def batch(start, end):
    # The catalog has no wide Coral products. This gives recovery checks a stable empty pair.
    expressions = {
        'int': {97: '1', 99: '4', 136: '0', 137: '4+MOD(n,10)', 138: 'IF(MOD(n,10)=2,14,14+MOD(n DIV 10,2))'},
        'varchar': {
            73: "CONCAT('Trail Series ',LPAD(n,6,'0'))", 121: 'sku',
            139: "IF(MOD(n,4)=0,'16,17',CAST(16+MOD(n,3) AS CHAR))",
        },
        'decimal': {77: '10+MOD(n,100)'},
    }
    values = ','.join(f"({i},{i + 1000},'trail-lab-{i:06d}')" for i in range(start, end))
    sql = [
        'CREATE TEMPORARY TABLE batch(n INT PRIMARY KEY,id INT,sku VARCHAR(40))',
        'INSERT INTO batch VALUES ' + values,
        'START TRANSACTION',
        "INSERT INTO catalog_product_entity(entity_id,attribute_set_id,type_id,sku) SELECT id,4,'simple',sku FROM batch",
    ]
    for kind, attrs in expressions.items():
        for key, value in attrs.items():
            sql.append(f'INSERT INTO catalog_product_entity_{kind}(attribute_id,store_id,entity_id,value) '
                       f'SELECT {key},0,id,{value} FROM batch')
    sql.extend([
        'INSERT INTO catalog_product_website(product_id,website_id) SELECT id,1 FROM batch',
        'INSERT INTO catalog_product_website(product_id,website_id) SELECT id,2 FROM batch',
        'INSERT INTO catalog_category_product(category_id,product_id,position) SELECT 3,id,id FROM batch',
        'INSERT INTO cataloginventory_stock_item(product_id,stock_id,is_in_stock,qty) SELECT id,1,1,25 FROM batch',
        "INSERT INTO inventory_source_item(sku,source_code,quantity,status) SELECT sku,'default',25,1 FROM batch",
        'COMMIT',
    ])
    return ';\n'.join(sql) + ';'


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--disposable-socket', required=True, type=Path)
    populate(parser.parse_args().disposable_socket)
