"""Offline checks for the million-product fixture and verifier."""
from contextlib import redirect_stdout
from dataclasses import replace
from io import StringIO
import json
from pathlib import Path
import unittest
from unittest.mock import Mock, patch

import million
import run
import test_run


class MillionFixtureTest(unittest.TestCase):
    socket = Path('/tmp/nav100/mysql.sock')

    @patch.object(million.subprocess, 'check_output')
    def test_rejects_nonlocal_or_unrelated_mysql(self, mysql):
        with patch.object(Path, 'is_socket', return_value=False), self.assertRaises(ValueError):
            million.connect(self.socket)
        mysql.assert_not_called()
        for identity in (
            f'other\t{self.socket}\t0',
            f'nav100\t{self.socket}\t3306',
            'nav100\t/tmp/other/mysql.sock\t0',
        ):
            with self.subTest(identity=identity):
                mysql.reset_mock()
                mysql.return_value = identity
                with patch.object(Path, 'is_socket', return_value=True), self.assertRaises(ValueError):
                    million.connect(self.socket)
                mysql.assert_called_once()
                self.assertIn('--protocol=SOCKET', mysql.call_args.args[0])
                self.assertIn('--no-login-paths', mysql.call_args.args[0])
                self.assertEqual(mysql.call_args.kwargs['input'], 'SELECT DATABASE(),@@socket,@@port')

    def test_rejects_altered_catalog_membership(self):
        execute = Mock(side_effect=['0', '99988', '100000', '12', '99987'])
        with self.assertRaisesRegex(ValueError, 'complete 100,000-product Trail fixture'):
            million.check_catalog(execute, million.BASELINE)
        self.assertIn('BETWEEN 1000 AND 100987', execute.call_args.args[0])
        self.assertIn("CONCAT('trail-lab-',LPAD", execute.call_args.args[0])

    @patch.object(million, 'check_catalog')
    @patch.object(million.seed, 'batch', side_effect=lambda start, end: f'WRITE {start} {end}')
    @patch.object(million.shutil, 'disk_usage')
    def test_growth_has_exact_boundaries_and_validates_the_result(self, disk_usage, batch, check_catalog):
        execute = Mock(side_effect=lambda query: '/tmp' if query == 'SELECT @@datadir' else str(million.GIB))
        disk_usage.return_value.free = million.required_space(million.GIB)
        with redirect_stdout(StringIO()):
            million.grow(execute)
        batches = [call.args for call in batch.call_args_list]
        self.assertEqual(len(batches), 360)
        self.assertEqual(batches[0], (99988, 102488))
        self.assertEqual(batches[-1], (997488, 999988))
        self.assertTrue(all(left[1] == right[0] for left, right in zip(batches, batches[1:])))
        self.assertEqual([call.args for call in check_catalog.call_args_list],
                         [(execute, million.BASELINE), (execute, million.TARGET)])

    @patch.object(million, 'check_catalog')
    @patch.object(million.seed, 'batch')
    @patch.object(million.shutil, 'disk_usage')
    def test_plan_and_low_space_prevent_writes(self, disk_usage, batch, _):
        execute = Mock(side_effect=['/tmp', str(million.GIB)] * 2)
        self.assertEqual(million.required_space(million.GIB), 19 * million.GIB)
        self.assertEqual(million.required_space(1), 2 * million.GIB)
        disk_usage.return_value.free = 19 * million.GIB
        with redirect_stdout(StringIO()):
            million.grow(execute, plan=True)
            disk_usage.return_value.free -= 1
            with self.assertRaisesRegex(ValueError, 'Insufficient free space'):
                million.grow(execute)
        batch.assert_not_called()


class MillionVerificationTest(unittest.TestCase):
    def test_batched_sql_reads_both_website_scopes_from_source_tables(self):
        query = million.catalog_batch(100, 199, 78, 35)
        self.assertIn('w1.website_id=1', query)
        self.assertIn('w2.website_id=2', query)
        self.assertIn('attribute_id=137 AND store_id=2', query)
        self.assertIn('COALESCE(options.tone_2,options.tone_0)', query)
        self.assertIn('attribute_id=78 AND store_id=0', query)
        self.assertIn('LEAST(COALESCE(prices.regular_2,prices.regular_0)', query)
        self.assertIn('WEIGHT_STRING(COALESCE(names.title_2,names.title_0) AS CHAR(35))', query)
        self.assertEqual(query.count('entity_id BETWEEN 100 AND 199'), 3)
        self.assertIn('c.product_id BETWEEN 100 AND 199', query)
        self.assertNotIn('catalog_product_index_price', query)
        self.assertNotIn(' AS CHAR(', million.catalog_batch(100, 199, 78, 0))

    def test_expected_counts_and_top_cards_cover_rows_across_batches(self):
        def row(entity, name, key, hyva, luma):
            title = name.encode().hex()
            sku = f'sku-{entity}'.encode().hex()
            return '\t'.join(map(str, (entity, sku, *hyva, title, key, '12.00',
                                       *luma, title, key, '15.00')))

        early = '\n'.join(row(i, f'Trail {i}', f'{i:02X}', (1, 4, 15), (1, 4, 14)) for i in range(10, 19))
        later = '\n'.join([
            row(30, 'First', '01', (1, 4, 15), (1, 5, 15)),
            row(31, 'Second', '01', (1, 4, 15), (0, 5, 15)),
            row(32, 'Coral', '02', (1, 6, 14), (1, 6, 14)),
        ])
        execute = Mock(side_effect=['78', 'PAD SPACE', '20', early, later])
        with patch.object(million, 'FIRST_ID', 12), patch.object(million, 'TARGET', 33), \
                patch.object(million, 'READ_BATCH_SIZE', 20):
            cases = million.expectations(execute)
        self.assertEqual(execute.call_count, 5)
        first_sql, second_sql = [call.args[0] for call in execute.call_args_list[-2:]]
        self.assertIn('c.product_id BETWEEN 0 AND 19', first_sql)
        self.assertIn('c.product_id BETWEEN 20 AND 32', second_sql)
        hyva, luma = ({case.id: case for case in cases[website]} for website in ('hyva', 'luma'))
        self.assertEqual([case.total for case in hyva.values()], [12, 11, 11, 11, 0, 11])
        self.assertEqual([case.total for case in luma.values()], [11, 9, 1, 1, 0, 0])
        self.assertEqual(hyva['empty'].products, [])
        self.assertEqual(hyva['empty'].active, {'kk_tone': ['6'], 'kk_fit': ['15']})
        self.assertEqual(luma['selection'].query['kk_tone'], '4,5')
        self.assertEqual(luma['selection'].query['product_list_limit'], '6')
        self.assertEqual(hyva['selection'].products[:2], [
            {'name': 'First', 'sku': 'sku-30', 'price': '12.00'},
            {'name': 'Second', 'sku': 'sku-31', 'price': '12.00'},
        ])
        self.assertEqual(len(hyva['selection'].products), million.PAGE_SIZE)
        self.assertEqual(luma['selection'].products, [{'name': 'First', 'sku': 'sku-30', 'price': '15.00'}])

    def test_checks_response_on_both_themes_with_strict_category_context(self):
        case, = run.load_cases(test_run.MANIFEST)
        for website, store in million.STORE_IDS.items():
            with self.subTest(website=website):
                data = test_run.payload(website)
                data['document'] = data['document'].replace('catalog_category_view|42', 'catalog_category_view|3')
                context = f'{store}|catalog_category_view|3'
                self.assertEqual(million.verify_response(data['document'], website, case, 'HTML'), context)
                self.assertEqual(million.verify_response(json.dumps(data), website, case, 'JSON'), context)
                with self.assertRaisesRegex(run.CheckError, 'wrong storefront or category context'):
                    million.verify_response(test_run.html(website), website, case, 'HTML')

    def test_wrong_order_fails_even_with_matching_card_identities_and_prices(self):
        case, = run.load_cases(test_run.MANIFEST)
        document = test_run.html('hyva')
        card_start = document.index('<div class="product-item">')
        card_end = document.rindex('</div>')
        second = document[card_start:card_end].replace('Trail &amp; Ridge', 'Another trail').replace(
            'trail-00001', 'trail-00002')
        document = document[:card_end] + second + document[card_end:]
        document = document.replace('catalog_category_view|42', 'catalog_category_view|3').replace(
            'data-total="1"', 'data-total="2"')
        second_product = {'name': 'Another trail', 'sku': 'trail-00002', 'price': '19.99'}
        ordered = replace(case, total=2, products=[*case.products, second_product])
        self.assertEqual(million.verify_response(document, 'hyva', ordered, 'HTML'),
                         '1|catalog_category_view|3')
        wrong_order = replace(ordered, products=list(reversed(ordered.products)))
        with self.assertRaisesRegex(run.CheckError, 'wrong first-page card order'):
            million.verify_response(document, 'hyva', wrong_order, 'HTML')
