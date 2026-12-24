#!/usr/bin/env python3
"""Summarize locally supplied, paired daily aggregate observations."""
import csv
import datetime
import math
import statistics
import sys

COLUMNS = ['date', 'store', 'group', 'sessions', 'filter_uses', 'empty_results', 'add_to_cart_sessions']
METRICS = COLUMNS[4:]


def analyze(path):
    rows = {}
    with open(path, newline='', encoding='utf-8-sig') as source:
        reader = csv.DictReader(source, strict=True)
        if reader.fieldnames != COLUMNS:
            raise ValueError('CSV columns must match the documented order exactly')
        for row in reader:
            if None in row or any(v is None for v in row.values()):
                raise ValueError('Malformed row')
            date = datetime.date.fromisoformat(row['date'])
            if date.isoformat() != row['date'] or not row['store'].strip() or len(row['store']) > 100 or not row['store'].isprintable():
                raise ValueError('Invalid date or store')
            if row['group'] not in ('control', 'scenario'):
                raise ValueError('Invalid group')
            nums = []
            for key in COLUMNS[3:]:
                value = row[key]
                if not value.isascii() or not value.isdigit() or len(value) > 9:
                    raise ValueError('Counts must be nonnegative integers of at most 9 digits')
                nums.append(int(value))
            if nums[0] == 0 or any(n > nums[0] for n in nums[1:]):
                raise ValueError('Sessions must be positive and each metric must be at most sessions')
            if nums[2] > nums[1]:
                raise ValueError('Empty filter results cannot exceed sessions using filters')
            key = (date, row['store'])
            group = rows.setdefault(key, {})
            if row['group'] in group:
                raise ValueError('Duplicate date, store and group')
            group[row['group']] = nums
    if not rows or any(set(pair) != {'control', 'scenario'} for pair in rows.values()):
        raise ValueError('Every date and store must have both groups')
    totals = {g: [0] * 4 for g in ('control', 'scenario')}
    for pair in rows.values():
        for group, nums in pair.items():
            totals[group] = [a + b for a, b in zip(totals[group], nums)]
    print(f'Paired store-days: {len(rows)}')
    c, s = totals['control'], totals['scenario']
    print(f'Exposed sessions (control / scenario): {c[0]} / {s[0]}')
    for i, metric in enumerate(METRICS, 1):
        p, q = c[i] / c[0], s[i] / s[0]
        differences = [
            pair['scenario'][i] / pair['scenario'][0] - pair['control'][i] / pair['control'][0]
            for pair in rows.values()
        ]
        paired = statistics.mean(differences)
        print(f'{metric}: {(q - p) * 100:+.2f} percentage points '
              f'({p:.2%} to {q:.2%}), equal-weight store-day difference {paired * 100:+.2f} pp')
        if len(differences) >= 7:
            spread = statistics.stdev(differences) / math.sqrt(len(differences))
            print(f'  Standard error of the paired mean assuming independent days: {spread * 100:.2f} pp')
        if (q - p) * paired < 0:
            print('  Warning: The direction reverses when store-days receive equal weight. Inspect allocation.')
    print('Warning: Repeated visitors, seasonality and allocation changes can distort these estimates.')
    print('Check tracking consistency, exposure definitions and store mix. Differences do not establish causation.')
    if min(totals[g][0] for g in totals) < 1000 or len(rows) < 7:
        print('Warning: Small sample or fewer than seven paired store-days; estimates may be unstable.')


def main():
    if len(sys.argv) != 2:
        print('Usage: python3 field_study.py aggregates.csv', file=sys.stderr)
        return 2
    try:
        analyze(sys.argv[1])
    except (OSError, ValueError, csv.Error) as exc:
        print(f'Invalid input: {exc}', file=sys.stderr)
        return 1
    return 0


if __name__ == '__main__':
    sys.exit(main())
