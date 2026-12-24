<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Test\Unit;

use Dom\HTMLDocument;
use KramKit\LayerNavigation\Model\Listing\CompactDocument;
use PHPUnit\Framework\TestCase;

final class CompactDocumentTest extends TestCase
{
    public function testLumaKeepsListingContentAndSwitcherDestinations(): void
    {
        $html = <<<'HTML'
            <!doctype html>
            <html lang="fr-CA" dir="ltr">
            <head>
                <title>Écharpes &amp; accessoires</title>
                <meta name="Description" content="Écharpes en coton">
                <meta name="keywords" content="scarves, cotton">
                <meta name="robots" content="INDEX,FOLLOW">
                <link rel="canonical" href="/scarves.html">
                <link rel="prev" href="/scarves.html">
                <link rel="next" href="/scarves.html?p=3">
                <link rel="stylesheet" href="/global.css">
                <script src="/global.js"></script>
            </head>
            <body class="catalog-category-view" data-mage-init='{"global":{}}'>
                <header class="page-header">
                    <div class="switcher-language" id="language-switcher">
                        <button>Choose language</button>
                        <ul>
                            <li><a href="#"
                                   data-post='{"action":"/stores/store/redirect","data":{"uenc":"ab"}}'>English</a></li>
                            <li><a href="/es/scarves.html?color=rojo&amp;p=2">Español</a></li>
                        </ul>
                        <script>globalLanguageSwitcher();</script>
                    </div>
                    <div class="switcher-language"><a href="/nl/scarves.html">Nederlands</a></div>
                    <div id="store-switcher"><a href="/outlet/scarves.html">Outlet</a></div>
                    <div class="switcher-currency"><a href="/currency/cad">CAD</a></div>
                    <div class="mini-cart">Empty cart</div>
                </header>
                <div class="breadcrumbs"><a href="/">Home</a> / Scarves</div>
                <main id="maincontent">
                    <div class="page-title-wrapper"><h1 class="page-title">Écharpes</h1></div>
                    <section class="category-view">
                        <div data-kk-page-content="description">Cotton scarves</div>
                    </section>
                    <section class="kk-brand-header">Collection</section>
                    <div class="columns">
                        <div class="column main">
                            <div data-kk-page-content="top">Top content</div>
                            <div data-kk-page-content="image"><img src="/scarves.jpg" alt="Scarves"></div>
                            <div data-kk-page-content="top-block">Featured scarves</div>
                            <div data-kk-top-filters><a data-kk-link href="?color=blue">Blue</a></div>
                            <div class="toolbar toolbar-products"
                                 data-mage-init='{"productListToolbarForm":{"url":"/scarves.html"}}'>
                                <p class="toolbar-amount">Items 1 to 12 of <span class="toolbar-number">36</span></p>
                            </div>
                            <div class="products wrapper">
                                <article class="product-item">
                                    <span data-role="priceBox" data-price-box="product-id-1">$12</span>
                                </article>
                                <script type="text/x-magento-init">
                                    {"[data-role=priceBox][data-price-box=product-id-1]":{"priceBox":{}}}
                                </script>
                            </div>
                            <div class="toolbar toolbar-products"><a href="?p=3">Next page</a></div>
                            <div data-kk-page-content="bottom">Bottom content</div>
                            <div data-kk-scroll data-page-limit="5"> </div>
                            <script>globalMain();</script>
                        </div>
                        <div class="sidebar sidebar-main">
                            <div id="layered-filter-block" class="filter" data-mage-init='{"collapsible":{}}'>
                                <div class="filter-content"><a href="?color=red">Red</a></div>
                            </div>
                            <div data-kk-category-tree><a href="/scarves.html">Scarves</a></div>
                            <div class="sidebar-promo">Unrelated promotion</div>
                        </div>
                    </div>
                </main>
                <div hidden data-kk-navigation data-kk-context="fr-ca" data-total="36"></div>
                <div hidden data-kk-category-counts='{"1":36}'></div>
                <div hidden data-kk-analytics data-kk-applied='{"color":["blue"]}'></div>
                <footer><p>Unrelated footer</p><script>globalFooter();</script></footer>
            </body>
            </html>
            HTML;

        [$full, $compact] = $this->compact($html);
        self::assertSame('fr-CA', $compact->documentElement->getAttribute('lang'));
        self::assertSame('Écharpes & accessoires', $compact->querySelector('title')->textContent);
        $this->assertEqualFragments($full, $compact, [
            'meta[name="description" i]', 'meta[name="keywords"]', 'meta[name="robots"]',
            'link[rel="canonical"]', 'link[rel="prev"]', 'link[rel="next"]',
            'main h1.page-title', '.breadcrumbs', '.category-view', '.kk-brand-header',
            '[data-kk-page-content]', '[data-kk-top-filters]', '[data-kk-scroll]',
            '.column.main > .toolbar-products', '.column.main > .products.wrapper',
            '.sidebar-main #layered-filter-block', '[data-kk-category-tree]',
            '[data-kk-navigation]', '[data-kk-category-counts]', '[data-kk-analytics]',
        ]);
        foreach (['.switcher-language', '#language-switcher', '#store-switcher', '.switcher-currency'] as $selector) {
            $links = static function (HTMLDocument $document) use ($selector): array {
                $destinations = [];
                foreach ($document->querySelectorAll($selector . ' a') as $link) {
                    $destinations[] = [$link->getAttribute('href'), $link->getAttribute('data-post')];
                }

                return $destinations;
            };
            self::assertSame($links($full), $links($compact), $selector);
        }
        self::assertSame(1, $compact->querySelectorAll('script')->length);
        self::assertNull($compact->querySelector('link[rel="stylesheet"], footer, .mini-cart, .sidebar-promo'));
        self::assertFalse($compact->querySelector('body')->hasAttribute('data-mage-init'));
    }

    public function testHyvaCspKeepsAlpineAttributesSvgAndWhitespace(): void
    {
        $html = <<<'HTML'
            <!DOCTYPE html>
            <html lang="ja-JP">
            <head><title>冬のカタログ</title><script src="/alpine-csp.js"></script></head>
            <body>
                <main>
                    <h1 class="page-title">冬のカタログ</h1>
                    <div class="column main">
                        <section id="product-list" aria-label="商品一覧" tabindex="-1">
                            <div class="toolbar-products" x-data="initToolbar"
                                 data-options='{"productListToolbarForm":{"url":"/winter.html?a=1&amp;b=2"}}'>
                                <select data-role="sorter" @change="changeOrder"><option>商品名</option></select>
                            </div>
                            <article x-data="initPriceBox" @update-prices-12.window="updatePrice" x-defer="intersect">
                                <a href="/winter/scarf.html"><img src="/scarf.jpg" alt="マフラー"></a>
                                <svg viewBox="0 0 16 16"><use xlink:href="#star"></use></svg>
                                <span :id="htmlPriceId">2,000円</span>
                                <script nonce="sample-nonce">function initPriceBox() {
                                    return {text: '商品 &amp; <strong>価格</strong>'};
                                }</script>
                            </article>
                        </section>
                        <div data-kk-page-content="bottom"><pre>

            Café  価格
            </pre></div>
                    </div>
                    <aside class="sidebar-main">
                        <div x-data="initLayeredNavigation" x-bind="eventListeners">
                            <h2 id="filters-heading"><button @click="toggleBlockOpen" :aria-expanded="blockOpen"
                                                            aria-controls="filters-content">絞り込み</button></h2>
                            <div id="filters-content" :data-open="blockOpen">
                                <details class="filter-option"><summary>色</summary><a href="?color=7">赤</a></details>
                            </div>
                        </div>
                        <script nonce="sample-nonce">function initLayeredNavigation() { return {}; }</script>
                    </aside>
                </main>
                <div data-kk-navigation data-kk-context="ja-jp" data-total="1"></div>
                <script nonce="sample-nonce">window.initGlobal = function () { return {}; };</script>
            </body>
            </html>
            HTML;

        [$full, $compact] = $this->compact($html);
        $this->assertEqualFragments($full, $compact, [
            'main h1.page-title', '.column.main > #product-list', '[data-kk-page-content="bottom"]',
            '.sidebar-main [x-data="initLayeredNavigation"]',
        ]);
        self::assertSame('ja-JP', $compact->documentElement->getAttribute('lang'));
        self::assertStringStartsWith("\nCafé", $compact->querySelector('pre')->textContent);
        self::assertSame(1, $compact->querySelectorAll('script')->length);
    }

    public function testHyvaKeepsToolbarOptionsDeclaredAlongsideResults(): void
    {
        $html = <<<'HTML'
            <!doctype html>
            <html lang="en">
            <head><title>Search results</title><script src="/global.js"></script></head>
            <body>
                <div class="column main">
                    <script>function initToolbar_top() {
                        return {options: {"productListToolbarForm":{"url":"/search?q=scarves"}}.productListToolbarForm};
                    }</script>
                    <div class="toolbar-products" x-data="initToolbar_top()"></div>
                    <div class="search results"><div class="message notice">No matching products.</div></div>
                    <script>function initToolbar_unrelated() { return {}; }</script>
                </div>
                <div data-kk-navigation data-total="0"></div>
            </body>
            </html>
            HTML;

        [$full, $compact] = $this->compact($html);
        $this->assertEqualFragments($full, $compact, [
            '.column.main > .toolbar-products', '.column.main > .search.results',
        ]);
        self::assertSame(1, $compact->querySelectorAll('script')->length);
        self::assertStringContainsString('function initToolbar_top()', $compact->querySelector('script')->textContent);
    }

    public function testUnrecognizedDocumentUsesFullResponse(): void
    {
        $extractor = new CompactDocument();
        self::assertNull($extractor->extract(''));
        self::assertNull($extractor->extract(
            '<html lang="en"><body><div class="column main">Sign in</div></body></html>'
        ));
        self::assertNull($extractor->extract(
            '<div data-kk-navigation><div class="column main">Custom layout</div></div>'
        ));
        if (!class_exists(HTMLDocument::class)) {
            self::assertNull($extractor->extract(
                '<html lang="en"><body><div data-kk-navigation></div>'
                . '<div class="column main"><div class="message empty">No products</div></div></body></html>'
            ));
        }
    }

    private function compact(string $html): array
    {
        if (!class_exists(HTMLDocument::class)) {
            self::markTestSkipped('The HTML5 DOM parser is unavailable.');
        }

        $compact = (new CompactDocument())->extract($html);
        self::assertNotNull($compact);
        self::assertLessThan(strlen($html), strlen($compact));

        return [
            HTMLDocument::createFromString($html, LIBXML_NOERROR, 'UTF-8'),
            HTMLDocument::createFromString($compact, LIBXML_NOERROR, 'UTF-8'),
        ];
    }

    private function assertEqualFragments(HTMLDocument $full, HTMLDocument $compact, array $selectors): void
    {
        foreach ($selectors as $selector) {
            $original = $full->querySelectorAll($selector);
            $retained = $compact->querySelectorAll($selector);
            self::assertGreaterThan(0, $original->length, $selector);
            self::assertSame($original->length, $retained->length, $selector);
            foreach ($original as $index => $node) {
                self::assertTrue($node->isEqualNode($retained->item($index)), $selector);
            }
        }
    }
}
