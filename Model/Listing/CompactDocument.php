<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Listing;

use Dom\Element;
use Dom\HTMLDocument;
use Dom\Text;
use DOMException;
use SplObjectStorage;
use ValueError;

final class CompactDocument
{
    private const HEAD = 'title, meta:is([name="description" i], [name="keywords" i], [name="robots" i]),'
        . ' link:is([rel="canonical"], [rel="prev"], [rel="next"])';
    private const LISTING = '#product-list, .toolbar-products, .products.wrapper, .message.empty,'
        . ' .message.notice, .search.results';
    private const FRAGMENTS = 'main h1.page-title, .breadcrumbs, .category-view, .kk-brand-header,'
        . ' :is([data-kk-page-content="top"], [data-kk-page-content="bottom"],'
        . ' [data-kk-page-content="description"], [data-kk-page-content="image"],'
        . ' [data-kk-page-content="top-block"]),'
        . ' .sidebar-main :is(#layered-filter-block, [x-data="initLayeredNavigation"]),'
        . ' [data-kk-navigation], [data-kk-top-filters], [data-kk-category-tree], [data-kk-category-counts],'
        . ' [data-kk-analytics], [data-kk-scroll]';
    private const SWITCHER_LINKS = '.switcher-currency a, .switcher-store a, .switcher-language a,'
        . ' #store-switcher a, #currency-switcher a, #language-switcher a';

    public function extract(string $html): ?string
    {
        if ($html === '' || !class_exists(HTMLDocument::class)) {
            return null;
        }

        try {
            $document = HTMLDocument::createFromString($html, LIBXML_NOERROR, 'UTF-8');
            $head = $document->querySelector('head');
            $body = $document->querySelector('body');
            $main = $body?->querySelector('.column.main');
            if (!$head || !$main || !$body->querySelector('[data-kk-navigation]')) {
                return null;
            }

            $fragments = new SplObjectStorage();
            foreach ($main->childNodes as $child) {
                if ($child instanceof Element && $child->matches(self::LISTING)) {
                    $fragments[$child] = true;
                }
            }
            if (count($fragments) === 0) {
                return null;
            }

            foreach ($head->querySelectorAll(self::HEAD) as $node) {
                $fragments[$node] = true;
            }
            foreach ($body->querySelectorAll(self::FRAGMENTS) as $node) {
                $fragments[$node] = true;
            }
            foreach (['.toolbar-products', '.toolbar-amount', '.products.wrapper'] as $selector) {
                $node = $main->querySelector($selector);
                if ($node) {
                    $fragments[$node] = true;
                }
            }
            $toolbar = $this->toolbarScript($main);
            if ($toolbar) {
                $fragments[$toolbar] = true;
            }

            // Keep the original ancestors so descendant selectors and listing child order still match.
            $paths = new SplObjectStorage();
            $paths[$head] = true;
            $paths[$body] = true;
            foreach ($fragments as $node) {
                $this->keepPath($node, $paths);
            }
            $switcherLinks = new SplObjectStorage();
            foreach ($body->querySelectorAll(self::SWITCHER_LINKS) as $link) {
                $switcherLinks[$link] = true;
                $this->keepPath($link, $paths);
            }
            $root = $document->documentElement;
            $this->prune($root, $paths, $fragments, $switcherLinks);

            // HTML parsing consumes the first line feed in these elements, including on the client.
            foreach ($document->querySelectorAll('pre, textarea, listing') as $node) {
                $first = $node->firstChild;
                if (
                    $node->namespaceURI === 'http://www.w3.org/1999/xhtml'
                    && $first instanceof Text && str_starts_with($first->data, "\n")
                ) {
                    $first->insertData(0, "\n");
                }
            }

            $compact = ($document->doctype ? $document->saveHtml($document->doctype) : '')
                . $document->saveHtml($root);

            return strlen($compact) < strlen($html) ? $compact : null;
        } catch (DOMException | ValueError) {
            return null;
        }
    }

    private function toolbarScript(Element $main): ?Element
    {
        $name = $main->querySelector('.toolbar-products')?->getAttribute('x-data');
        if (!$name || !preg_match('/\A(initToolbar_[a-zA-Z0-9_]+)(?:\(\))?\z/', $name, $match)) {
            return null;
        }

        // A non-CSP Hyvä toolbar can declare its options in a sibling script.
        $definition = '/function\s+(initToolbar_[a-zA-Z0-9_]+)\s*\(\s*\)[\s\S]*?'
            . 'options:\s*\{"productListToolbarForm":\{[^\n]*?\}\}\.productListToolbarForm/';
        foreach ($main->querySelectorAll('script:not([src])') as $script) {
            if (preg_match($definition, $script->textContent, $declaration) && $declaration[1] === $match[1]) {
                return $script;
            }
        }

        return null;
    }

    private function keepPath(Element $node, SplObjectStorage $paths): void
    {
        while ($node && !isset($paths[$node])) {
            $paths[$node] = true;
            $node = $node->parentElement;
        }
    }

    private function prune(
        Element $node,
        SplObjectStorage $paths,
        SplObjectStorage $fragments,
        SplObjectStorage $switcherLinks
    ): void {
        if (isset($fragments[$node])) {
            return;
        }

        $attributes = ['class', 'id'];
        if ($node->localName === 'html') {
            $attributes[] = 'lang';
        }
        if (isset($switcherLinks[$node])) {
            $attributes[] = 'href';
            $attributes[] = 'data-post';
        }
        foreach (array_diff($node->getAttributeNames(), $attributes) as $attribute) {
            $node->removeAttribute($attribute);
        }

        $child = $node->firstChild;
        while ($child) {
            $next = $child->nextSibling;
            if ($child instanceof Element && isset($paths[$child])) {
                $this->prune($child, $paths, $fragments, $switcherLinks);
            } else {
                $node->removeChild($child);
            }
            $child = $next;
        }
    }
}
