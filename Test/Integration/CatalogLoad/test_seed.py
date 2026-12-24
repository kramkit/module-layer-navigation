"""Verify the disposable fixture checks without connecting to a database."""
from pathlib import Path
import unittest
from unittest.mock import patch

import seed


class SeedTest(unittest.TestCase):
    socket = Path('/tmp/fixture/mysql.sock')

    @patch.object(seed.subprocess, 'check_output')
    def test_refuse_non_socket_and_relative_path_without_connecting(self, mysql):
        for path, is_socket in [(self.socket, False), (Path('relative.sock'), True)]:
            with patch.object(Path, 'is_socket', return_value=is_socket), self.assertRaises(ValueError):
                seed.populate(path)
        mysql.assert_not_called()

    @patch.object(Path, 'is_socket', return_value=True)
    def test_refuse_unrelated_server_or_store_before_writing(self, _):
        identity = f'nav100\t{self.socket}\t0'
        catalog = [identity, '12', '12', '0', '0']
        for replies in [
            ['other\t/tmp/fixture/mysql.sock\t0'],
            ['nav100\t/tmp/unrelated.sock\t0'],
            [f'nav100\t{self.socket}\t3306'],
            [identity, '100000'],
            [*catalog, '2=base,3=luma'],
            [*catalog, '1=base,2=luma', '1=default@2,2=luma@1'],
        ]:
            with self.subTest(replies=replies), patch.object(seed.subprocess, 'check_output', side_effect=replies) as mysql:
                with self.assertRaises(ValueError):
                    seed.populate(self.socket)
                for call in mysql.call_args_list:
                    self.assertIn('--protocol=SOCKET', call.args[0])
                    self.assertTrue(call.kwargs['input'].startswith('SELECT '))

    def test_batch_has_a_bounded_range_and_two_websites(self):
        sql = seed.batch(99986, 99988)
        self.assertIn("(99987,100987,'trail-lab-099987')", sql)
        self.assertNotIn('trail-lab-099988', sql)
        self.assertEqual(sql.count('INSERT INTO catalog_product_website'), 2)
        self.assertTrue(sql.endswith('COMMIT;'))
