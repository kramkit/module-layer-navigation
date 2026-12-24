import contextlib
import io
import os
import tempfile
import unittest
from field_study import analyze

HEADER = 'date,store,group,sessions,filter_uses,empty_results,add_to_cart_sessions\n'
ROWS = '2026-01-01,main,control,100,30,8,12\n2026-01-01,main,scenario,100,35,6,14\n'

class FieldStudyTest(unittest.TestCase):
    def run_csv(self, data):
        with tempfile.NamedTemporaryFile(mode='w', delete=False) as f:
            f.write(data)
            path = f.name
        try:
            with contextlib.redirect_stdout(io.StringIO()) as output:
                analyze(path)
            return output.getvalue()
        finally:
            os.unlink(path)

    def test_difference_and_warning(self):
        output = self.run_csv(HEADER + ROWS)
        self.assertIn('filter_uses: +5.00 percentage points', output)
        self.assertIn('Small sample', output)

    def test_allocation_reversal_and_daily_variation(self):
        rows = ''.join(
            f'2026-01-0{day},main,control,100,30,8,12\n'
            f'2026-01-0{day},main,scenario,10,2,1,1\n'
            for day in range(1, 7)
        )
        rows += '2026-01-07,main,control,10,8,1,1\n2026-01-07,main,scenario,600,420,1,1\n'
        output = self.run_csv(HEADER + rows)
        self.assertIn('direction reverses', output)
        self.assertIn('Standard error', output)
        self.assertIn('equal-weight store-day difference -10.00 pp', output)

    def test_invalid_inputs(self):
        for data in (HEADER + ROWS.splitlines()[0] + '\n', HEADER.replace('store,', 'store,extra,') + ROWS,
                     HEADER + ROWS.replace('100,35', '100,135'), HEADER + ROWS + ROWS,
                     HEADER + ROWS.replace('30,8', '3,8')):
            with self.subTest(data=data), self.assertRaises(ValueError):
                self.run_csv(data)

if __name__ == '__main__':
    unittest.main()
