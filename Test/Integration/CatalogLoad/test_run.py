"""Offline tests for the catalog load runner."""
import contextlib
from copy import deepcopy
from email.message import Message
from io import BytesIO, StringIO
import json
import socket
from threading import Barrier
import unittest
from unittest.mock import patch
from urllib.error import HTTPError
from urllib.request import HTTPCookieProcessor, ProxyHandler, Request
from urllib.response import addinfourl

import run


MANIFEST = {
    'version': 1,
    'cases': [{
        'id': 'tone_amber',
        'query': {'kk_tone': 4},
        'total': 1,
        'products': [{'name': 'Trail & Ridge', 'sku': 'trail-00001', 'price': '19.99'}],
        'facets': {'kk_tone': {'4': 1, '5': {'count': 0, 'label': 'Blue'}}},
        'active': {'kk_tone': ['4']},
    }],
}


def html(website):
    root = run.origin(website)
    sku_attribute = 'data-sku' if website == 'hyva' else 'data-product-sku'
    store = 1 if website == 'hyva' else 2
    return f"""
        <link rel="stylesheet" href="{root}/static{run.THEME_PATH[website][0]}en_US/styles.css">
        <div data-kk-navigation data-total="1" data-kk-context="{store}|catalog_category_view|42"></div>
        <section class="kk-facet" data-kk-code="kk_tone">
            <ul>
                <li data-kk-option data-kk-selected="1" data-kk-label="Amber">
                    <a class="kk-facet__link" data-kk-link data-kk-value="4" href="{root}{run.PATH}">
                        <span class="kk-facet__count">1</span>
                    </a>
                </li>
                <li data-kk-option data-kk-selected="0" data-kk-label="Blue">
                    <span class="kk-facet__count">0</span>
                </li>
            </ul>
        </section>
        <div class="products wrapper">
            <div class="product-item">
                <a class="product-item-link" href="{root}/trail-ridge.html">Trail &amp; Ridge</a>
                <span data-price-type="oldPrice" data-price-amount="25.00"></span>
                <span data-price-type="finalPrice" data-price-amount="19.9900"></span>
                <div {sku_attribute}="trail-00001"></div>
            </div>
        </div>
    """


def payload(website):
    link = run.origin(website) + run.PATH
    return {
        'version': 1,
        'total': 1,
        'url': run.PATH + '?kk_tone=4',
        'active': [{'code': 'kk_tone', 'value': 4, 'remove': link}],
        'facets': [{'code': 'kk_tone', 'items': [
            {'value': '4', 'count': 1, 'url': link},
            {'value': '5', 'count': 0, 'url': ''},
        ]}],
        'document': html(website),
    }


class ResponseTest(unittest.TestCase):
    def setUp(self):
        self.case, = run.load_cases(MANIFEST)

    def test_both_formats_check_both_websites(self):
        for website in run.PORTS:
            with self.subTest(website=website):
                self.assertEqual(run.verify_html(html(website), website, self.case),
                                 run.verify_json(json.dumps(payload(website)), website, self.case))

    def test_identity_and_final_price_are_checked_on_same_card(self):
        document = html('hyva').replace('19.9900', '25.00').replace(
            '<div class="products wrapper">', '<div data-price-type="finalPrice" data-price-amount="19.99"></div>'
                                            '<div class="products wrapper">')
        with self.assertRaisesRegex(run.CheckError, 'incorrect final price'):
            run.verify_html(document, 'hyva', self.case)
        document = html('hyva').replace('trail-00001', 'trail-00002')
        with self.assertRaisesRegex(run.CheckError, 'expected product identity'):
            run.verify_html(document, 'hyva', self.case)

    def test_wrong_website_links_fail_despite_matching_context_and_total(self):
        document = html('hyva').replace('8194/kramkit-trail.html', '8195/kramkit-trail.html')
        with self.assertRaisesRegex(run.CheckError, 'listing link crosses website'):
            run.verify_html(document, 'hyva', self.case)
        data = payload('hyva')
        data['active'][0]['remove'] = run.origin('luma') + run.PATH
        with self.assertRaisesRegex(run.CheckError, 'listing link crosses website'):
            run.verify_json(json.dumps(data), 'hyva', self.case)

    def test_format_collisions_and_count_errors(self):
        data = payload('hyva')
        data['facets'][0]['items'][0]['url'] += '?kk_tone=4&amp;kk_format=json'
        with self.assertRaisesRegex(run.CheckError, 'link leaks JSON format'):
            run.verify_json(json.dumps(data), 'hyva', self.case)
        data = payload('hyva')
        data['facets'][0]['items'][1]['count'] = 1
        with self.assertRaisesRegex(run.CheckError, 'facet count'):
            run.verify_json(json.dumps(data), 'hyva', self.case)
        with self.assertRaisesRegex(run.CheckError, 'facet count'):
            run.verify_html(html('hyva').replace('class="kk-facet__count">0', 'class="kk-facet__count">1'),
                            'hyva', self.case)

    def test_query_and_state_are_independent_checks(self):
        data = payload('hyva')
        data['url'] = run.PATH + '?kk_tone=5'
        with self.assertRaisesRegex(run.CheckError, 'listing URL or query'):
            run.verify_json(json.dumps(data), 'hyva', self.case)
        data = payload('hyva')
        data['active'][0]['value'] = '5'
        with self.assertRaisesRegex(run.CheckError, 'active selections'):
            run.verify_json(json.dumps(data), 'hyva', self.case)

    def test_zero_result_has_no_product_cards(self):
        case, = run.load_cases({'version': 1, 'cases': [{'id': 'zero', 'query': {}, 'total': 0}]})
        document = html('hyva').split('<div class="products wrapper">')[0].replace('data-total="1"', 'data-total="0"')
        self.assertEqual(run.verify_html(document, 'hyva', case), '1|catalog_category_view|42')

    def test_invalid_manifest_is_rejected_before_connection(self):
        manifest = deepcopy(MANIFEST)
        manifest['cases'][0]['query']['kk_format'] = 'json'
        with self.assertRaisesRegex(run.CheckError, 'invalid query'):
            run.load_cases(manifest)


class TransportTest(unittest.TestCase):
    @patch.object(run.socket, 'getaddrinfo')
    def test_only_loopback_records_are_accepted(self, resolve):
        resolve.return_value = [(socket.AF_INET, socket.SOCK_STREAM, 6, '', ('127.0.0.1', 0))]
        self.assertEqual(run.resolve_loopback(), '127.0.0.1')
        resolve.return_value.append((socket.AF_INET, socket.SOCK_STREAM, 6, '', ('192.0.2.1', 0)))
        with self.assertRaisesRegex(run.CheckError, 'exclusively to loopback'):
            run.resolve_loopback()

    def test_connection_is_pinned_and_preserves_http_host(self):
        handler = run.LoopbackHTTP('127.0.0.1', 'luma')
        client = run.build_opener(ProxyHandler({}), run.NoRedirect(), handler)
        url = run.origin('luma') + run.PATH

        def capture(factory, request):
            connection = factory(request.host, timeout=request.timeout)
            self.assertEqual(connection.host, '127.0.0.1')
            self.assertEqual(connection.port, 8195)
            self.assertEqual(connection.timeout, run.TIMEOUT)
            self.assertEqual(request.get_header('Host'), 'local.magento2:8195')
            response = addinfourl(BytesIO(), Message(), request.full_url, 200)
            response.msg = 'OK'
            return response

        with patch.object(handler, 'do_open', side_effect=capture) as connection:
            with client.open(Request(url), timeout=run.TIMEOUT) as response:
                self.assertEqual(response.status, 200)
            with self.assertRaisesRegex(run.CheckError, 'outside the fixture endpoint'):
                client.open(Request(run.origin('hyva') + run.PATH), timeout=run.TIMEOUT)
            self.assertEqual(connection.call_count, 1)

    def test_guests_have_independent_cookie_jars(self):
        clients = [run.open_guest('127.0.0.1', website) for website in ('hyva', 'hyva', 'luma')]
        jars = [next(handler.cookiejar for handler in client.handlers if isinstance(handler, HTTPCookieProcessor))
                for client in clients]
        self.assertEqual(len({id(jar) for jar in jars}), len(clients))

    def test_redirect_is_refused_even_on_the_same_website(self):
        handler = run.LoopbackHTTP('127.0.0.1', 'hyva')
        client = run.build_opener(ProxyHandler({}), run.NoRedirect(), handler)
        url = run.origin('hyva') + run.PATH
        headers = Message()
        headers['Location'] = url + '?p=2'
        response = addinfourl(BytesIO(), headers, url, 302)
        response.msg = 'Found'
        with patch.object(handler, 'do_open', return_value=response) as connection:
            with self.assertRaises(HTTPError) as raised:
                client.open(Request(url), timeout=run.TIMEOUT)
            self.assertEqual(raised.exception.code, 302)
            raised.exception.close()
            self.assertEqual(connection.call_count, 1)


class ScheduleTest(unittest.TestCase):
    def setUp(self):
        self.cases = run.load_cases(MANIFEST)

    def fake_request(self, client, website, case, format_name):
        context = '1|catalog_category_view|42' if website == 'hyva' else '2|catalog_category_view|42'
        return run.Sample(website, case.id, format_name, 42, context)

    def test_single_guest_alternates_website_with_complete_coverage(self):
        with patch.object(run, 'request_case', side_effect=self.fake_request):
            samples = run.run_guest(0, 1, '127.0.0.1', self.cases, None, None, 0, Barrier(1))
        self.assertEqual([(sample.website, sample.format_name) for sample in samples],
                         [('hyva', 'HTML'), ('luma', 'HTML'), ('hyva', 'JSON'), ('luma', 'JSON')])
        report = StringIO()
        with contextlib.redirect_stdout(report):
            self.assertTrue(run.summarize(samples, self.cases))
        self.assertIn('p95=42.0ms', report.getvalue())
        self.assertIn('Website context isolation: PASS', report.getvalue())

    def test_pacing_staggers_start_and_stops_before_deadline(self):
        now = [0]
        times = []

        def fake_sleep(delay):
            now[0] += delay

        def observe_request(*args):
            times.append(now[0])
            return self.fake_request(*args)

        with (patch.object(run, 'perf_counter', side_effect=lambda: now[0]),
              patch.object(run, 'sleep', side_effect=fake_sleep),
              patch.object(run, 'request_case', side_effect=observe_request)):
            samples = run.run_guest(3, 4, '127.0.0.1', self.cases, None, 60, 20, Barrier(1))
        self.assertEqual(now[0], 60)
        self.assertEqual(times, [15, 35, 55])
        self.assertEqual({sample.website for sample in samples}, {'luma'})

    def test_incomplete_or_cross_store_context_fails_report(self):
        with contextlib.redirect_stdout(StringIO()):
            sample = self.fake_request(None, 'hyva', self.cases[0], 'HTML')
            self.assertFalse(run.summarize([sample], self.cases))
            samples = [run.Sample(website, self.cases[0].id, format_name, 42, sample.context)
                       for website in run.PORTS for format_name in run.FORMATS]
            self.assertFalse(run.summarize(samples, self.cases))


if __name__ == '__main__':
    unittest.main()
