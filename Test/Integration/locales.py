"""Check module dictionaries against Magento's i18n:collect-phrases output and JS literals."""
import argparse
import csv
import json
from pathlib import Path
import re

ROOT = Path(__file__).resolve().parents[2]
LANGUAGES = ('nl_NL', 'de_DE', 'fr_FR', 'es_ES', 'it_IT', 'pt_PT')


def read(path):
    with path.open(encoding='utf-8', newline='') as contents:
        rows = list(csv.reader(contents, strict=True))
    if any(len(row) != 2 or not all(text.strip() for text in row) for row in rows):
        raise ValueError(f'Empty or invalid translation in {path.name}')
    if len(rows) != len(dict(rows)):
        raise ValueError(f'Duplicate translation key in {path.name}')
    return dict(rows)


def placeholders(text):
    return sorted(re.findall(r'%[0-9]+|\{[a-zA-Z][\w.]*\}', text))


def javascript_keys():
    keys = set()
    for script in (ROOT / 'view').rglob('*.js'):
        for match in re.finditer(r"""\$t\(\s*(['"])((?:\\.|(?!\1).)*?)\1""", script.read_text(encoding='utf-8')):
            keys.add(re.sub(r"""\\(['"])""", r'\1', match[2]))
    return keys


def verify_deployed(directory, locale, keys, values):
    path = directory / locale / 'js-translation.json'
    payload = json.loads(path.read_text(encoding='utf-8'))
    # An empty Magento dictionary can be serialized as an empty array.
    if payload == []:
        payload = {}
    if not isinstance(payload, dict):
        raise ValueError(f'{locale} invalid translation data in {path}')
    mismatches = [key for key in keys if payload.get(key, key) != values.get(key, key)]
    if mismatches:
        raise ValueError(f'{locale} deployed JavaScript differs for {sorted(mismatches)}')
    print(f'PASS {locale} {len(keys)} deployed JavaScript phrases')


def verify(phrases, deployed=None):
    js = javascript_keys()
    keys = set(read(phrases)) | js
    if deployed:
        verify_deployed(deployed, 'en_US', js, {})
    for locale in LANGUAGES:
        values = read(ROOT / 'i18n' / (locale + '.csv'))
        if values.keys() != keys:
            raise ValueError(f'{locale} different keys: {keys ^ values.keys()}')
        for source, target in values.items():
            if placeholders(source) != placeholders(target):
                raise ValueError(f'{locale} placeholders: {source}')
        print(f'PASS {locale} {len(keys)} source phrases')
        if deployed:
            verify_deployed(deployed, locale, js, values)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('phrases', type=Path, help='English CSV from bin/magento i18n:collect-phrases')
    parser.add_argument('--deployed', type=Path, help='Magento static admin theme directory with locale folders')
    args = parser.parse_args()
    verify(args.phrases, args.deployed)
