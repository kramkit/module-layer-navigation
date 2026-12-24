<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Observer\Content;

use KramKit\LayerNavigation\Model\AllProducts\Router as AllProductsRouter;
use KramKit\LayerNavigation\Model\Brand\Catalog as BrandCatalog;
use KramKit\LayerNavigation\Model\Brand\Context as BrandContext;
use KramKit\LayerNavigation\Model\Config;
use KramKit\LayerNavigation\Model\Content\Composition;
use KramKit\LayerNavigation\Model\Content\ListingHead;
use KramKit\LayerNavigation\Model\Content\ListingLinks;
use KramKit\LayerNavigation\Model\Content\ListingState;
use KramKit\LayerNavigation\Model\Content\Settings;
use KramKit\LayerNavigation\Model\FriendlyUrl\Router as FriendlyRouter;
use KramKit\LayerNavigation\Model\FriendlyUrl\Transport as FriendlyTransport;
use Magento\Catalog\Block\Category\View as CategoryView;
use Magento\Catalog\Block\Product\ProductList\Toolbar;
use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Layer;
use Magento\Catalog\Model\Product;
use Magento\Cms\Api\GetBlockByIdentifierInterface;
use Magento\Cms\Block\BlockByIdentifier;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Filesystem;
use Magento\Framework\Registry;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Layout;
use Magento\Framework\View\Page\Config as PageConfig;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Theme\Block\Html\Pager;
use Magento\Theme\Block\Html\Title;

final class Page implements ObserverInterface
{
    public function __construct(
        private readonly Config $config,
        private readonly Settings $settings,
        private readonly Layer\Resolver $layers,
        private readonly PageConfig $page,
        private readonly Http $request,
        private readonly UrlInterface $url,
        private readonly StoreManagerInterface $stores,
        private readonly Pager $pager,
        private readonly Registry $registry,
        private readonly FriendlyTransport $friendly,
        private readonly ListingState $state,
        private readonly BrandContext $brandContext,
        private readonly BrandCatalog $brands,
        private readonly GetBlockByIdentifierInterface $cmsBlocks,
        private readonly Filesystem $filesystem,
        private readonly ListingHead $listingHead
    ) {
    }

    public function execute(Observer $observer): void
    {
        $event = $observer->getEvent();
        $layout = $event->getLayout();
        $route = $event->getFullActionName();
        if (
            !in_array($route, ['catalog_category_view', 'catalogsearch_result_index', 'catalog_product_view'], true)
            || !$layout instanceof Layout || !$layout->isContainer('content')
            || !$this->config->isEnabled() || !$this->settings->enabled()
        ) {
            return;
        }
        $optionRules = $this->settings->get('options');
        if ($route === 'catalog_product_view') {
            $this->product($layout, $optionRules);
            return;
        }

        $layer = $this->layers->get();
        $category = $layer->getCurrentCategory();
        $isCategory = $route === 'catalog_category_view';
        $applied = $this->state->applied($layer);
        $brandAttribute = $this->brandContext->brand() !== null ? $this->brandContext->attribute() : null;
        $options = Composition::options($optionRules, $applied, $brandAttribute);
        $landingRules = $isCategory ? $this->settings->get('landings') : [];
        $landing = Composition::landing(
            $landingRules,
            (int) $category->getId(),
            $applied,
            (int) $this->stores->getStore()->getId()
        );
        if (Composition::mixedDisplay($landing) && $this->hasCmsContent($landing['top_block'])) {
            $this->mixedDisplay($layout, $category);
        }
        $seo = $this->settings->get('seo');
        $this->listingHead->begin($seo);
        if ($options !== [] || $landing !== []) {
            $this->copy($layout, $options, $landing, $this->settings->get('composition'), $seo['separator'] ?? ' · ');
        }
        if ($seo !== [] || $landing !== []) {
            $base = $isCategory ? (string) $category->getUrl() : $this->url->getUrl('catalogsearch/result');
            $this->seo($layout, $layer, $applied, $landing, $seo, $base, !$isCategory);
        }
    }

    private function mixedDisplay(Layout $layout, Category $category): void
    {
        $products = $layout->getBlock('category.products');
        if ($products instanceof CategoryView) {
            $display = clone $category;
            $display->setDisplayMode(Category::DM_MIXED);
            $products->setData('current_category', $display);
        }
        $layout->unsetElement('category.cms');
    }

    private function copy(Layout $layout, array $options, array $landing, array $policy, string $separator): void
    {
        $body = Composition::sources($options, $policy['source_attributes'] ?? null);
        $heading = $layout->getBlock('page.main.title');
        if ($heading instanceof Title) {
            $base = (string) $heading->getPageTitle();
            $title = Composition::text(
                'title',
                $base,
                $body,
                $landing,
                $policy['title_joiner'] ?? $separator,
                $policy['title_placement'] ?? 'inherit'
            );
            $heading->setPageTitle($title !== '' ? $title : $base);
            $placement = $policy['title_placement'] ?? 'inherit';
            if ($title !== '' && array_filter(Composition::parts('title', $body, $landing, $placement))) {
                $this->listingHead->rememberText('h1', $title);
            }
        }
        $metadata = $policy['metadata'] ?? [];
        $this->metadata(
            Composition::sources($options, $metadata['source_attributes'] ?? null),
            $landing,
            $metadata,
            $separator
        );
        $description = Composition::description($body, $landing, $policy);
        $this->description($layout, $description);
        $this->contentSections($layout, $description, $policy);
    }

    private function metadata(array $options, array $landing, array $policy, string $separator): void
    {
        $title = $this->page->getTitle();
        $base = (string) $title->getShortHeading();
        $composed = Composition::text(
            'meta_title',
            $base,
            $options,
            $landing,
            $policy['title_joiner'] ?? $separator,
            $policy['title_placement'] ?? 'inherit'
        );
        $placement = $policy['title_placement'] ?? 'inherit';
        if ($composed !== '' && array_filter(Composition::parts('meta_title', $options, $landing, $placement))) {
            $title->set($composed);
            $this->listingHead->rememberText('title', $composed);
        }
        foreach (['description' => $separator, 'keywords' => ', '] as $field => $fallback) {
            $parts = Composition::parts(
                'meta_' . $field,
                $options,
                $landing,
                $policy[$field . '_placement'] ?? 'inherit'
            );
            if (array_filter($parts) === []) {
                continue;
            }
            $native = $field === 'description' ? $this->page->getDescription() : $this->page->getKeywords();
            $base = html_entity_decode((string) $native, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $text = Composition::withBase($parts, $base, $policy[$field . '_joiner'] ?? $fallback);
            $this->page->setMetadata($field, $text);
            $this->listingHead->rememberText($field, $text);
        }
    }

    private function description(Layout $layout, array $plan): void
    {
        if ($plan['parts'] === null) {
            return;
        }
        $native = 'category.description';
        $parts = $plan['parts'];
        $brand = $this->brandContext->brand();
        if ($brand !== null) {
            $base = $plan['hide_base'] ? '' : $brand['description'];
            $brand['description'] = Composition::withBase($parts, $base, $plan['joiner']);
            $this->brandContext->set($brand, $this->brandContext->attribute());
            return;
        }
        if ($plan['hide_base'] || !$layout->getParentName($native)) {
            $text = Composition::join([...$parts['before'], ...$parts['replace'], ...$parts['after']], $plan['joiner']);
            if ($text !== '') {
                $this->contentBlock($layout, 'description', ['text' => $text], $native, false);
            }
            if ($plan['hide_base']) {
                $layout->unsetElement($native);
            }
            return;
        }
        foreach (['before', 'after'] as $position) {
            $text = Composition::join($parts[$position], $plan['joiner']);
            if ($text !== '') {
                $this->contentBlock(
                    $layout,
                    'description-' . $position,
                    ['text' => $text],
                    $native,
                    $position === 'after'
                );
            }
        }
    }

    private function contentSections(Layout $layout, array $plan, array $policy): void
    {
        $options = $plan['options'];
        $landing = $plan['landing'];
        $imagePolicy = $policy['image_policy'] ?? 'inherit';
        $cmsPolicy = $policy['top_block_policy'] ?? 'inherit';
        $image = Composition::asset('image', $options, $landing, $imagePolicy);
        $topBlock = Composition::asset('top_block', $options, $landing, $cmsPolicy);
        $brand = $this->brandContext->brand();
        if ($imagePolicy === 'replace' && $image !== []) {
            if ($this->filesystem->getDirectoryRead(DirectoryList::MEDIA)->isFile($image['image'])) {
                if ($brand !== null) {
                    $brand['image'] = $this->media($image['image']);
                    $brand['alt'] = $image['image_alt'] ?? '';
                } else {
                    $this->contentBlock($layout, 'image', [
                        'image' => $this->media($image['image']),
                        'image_alt' => $image['image_alt'] ?? '',
                    ], 'category.image', false);
                    $layout->unsetElement('category.image');
                }
            }
            $image = [];
        }
        if ($cmsPolicy === 'replace' && $topBlock !== []) {
            if ($this->hasCmsContent($topBlock['top_block'])) {
                if ($brand !== null) {
                    $brand['cms_block'] = $topBlock['top_block'];
                } else {
                    $this->contentBlock(
                        $layout,
                        'top-block',
                        ['cms' => $topBlock['top_block']],
                        'category.cms',
                        false
                    );
                    $layout->unsetElement('category.cms');
                }
            }
            $topBlock = [];
        }
        if ($brand !== null) {
            $this->brandContext->set($brand, $this->brandContext->attribute());
        }
        foreach (['top', 'bottom'] as $position) {
            $blockRule = $position === 'top' ? $topBlock : Composition::asset('bottom_block', $options, $landing);
            $positionImage = $position === 'top' ? $image : [];
            $text = Composition::text($position, '', $options, $landing, "\n\n");
            if ($text === '' && $blockRule === [] && $positionImage === []) {
                continue;
            }
            if (
                $position === 'top' && $plan['parts'] === null && $cmsPolicy === 'inherit'
                && ($landing['placement'] ?? '') === 'replace'
                && ($text !== '' || $blockRule !== [])
            ) {
                $layout->unsetElement('category.description');
            }
            $this->contentBlock($layout, $position, [
                'text' => $text,
                'image' => $positionImage === [] ? '' : $this->media($positionImage['image']),
                'image_alt' => $positionImage['image_alt'] ?? '',
                'cms' => $blockRule[$position . '_block'] ?? '',
            ]);
        }
    }

    private function hasCmsContent(string $identifier): bool
    {
        try {
            $block = $this->cmsBlocks->execute($identifier, (int) $this->stores->getStore()->getId());
            return $block->isActive() && trim((string) $block->getContent()) !== '';
        } catch (NoSuchEntityException) {
            return false;
        }
    }

    private function contentBlock(
        Layout $layout,
        string $slot,
        array $data,
        ?string $anchor = null,
        bool $after = true
    ): void {
        $name = 'kramkit.content.' . $slot;
        $nativeParent = $anchor === null ? false : $layout->getParentName($anchor);
        $parent = $nativeParent ?: 'content';
        $block = $layout->addBlock(Template::class, $name, $parent);
        $block->setTemplate('KramKit_LayerNavigation::content/listing.phtml');
        $block->addData($data + ['position' => $slot, 'text' => '', 'image' => '', 'image_alt' => '']);
        if ($nativeParent) {
            $layout->reorderChild($parent, $name, $anchor, $after);
        } elseif ($slot === 'top' || $anchor !== null) {
            $layout->reorderChild('content', $name, 0, false);
        }
        if (!empty($data['cms'])) {
            $layout->addBlock(BlockByIdentifier::class, $name . '.cms', $name, 'cms')
                ->setData('identifier', $data['cms']);
        }
    }

    private function seo(
        Layout $layout,
        Layer $layer,
        array $applied,
        array $landing,
        array $seo,
        string $pure,
        bool $search
    ): void {
        $pageKey = $this->pager->getPageVarName();
        $requested = $this->request->getParam($pageKey);
        $page = is_scalar($requested) && ctype_digit((string) $requested) ? max(1, (int) $requested) : 1;
        $this->paginationMetadata($seo, $page);
        $robots = Composition::robots($seo, $landing, $applied, $page);
        $this->listingHead->rememberRobots($robots);
        if ($this->listingHead->text('title') !== null) {
            $this->listingHead->rememberTitle($this->page->getTitle());
        }
        if ($robots !== null) {
            $this->page->setRobots($robots);
        }

        $query = $search ? $this->request->getParam('q') : null;
        $context = is_string($query) && $query !== '' ? ['q' => $query] : [];
        $current = $this->url->getUrl('*/*/*', ['_current' => true, '_use_rewrite' => true, '_query' => false]);
        $scope = $this->listingContext($search);
        $mode = ListingLinks::canonicalMode($seo, $landing, $scope);
        $urlState = $applied;
        if ($scope === ListingLinks::BRAND) {
            unset($urlState[$this->brandContext->attribute()]);
        }
        $filters = ListingLinks::filters($urlState);
        $explicit = isset($landing['canonical_path']) ? ListingLinks::relative($landing['canonical_path']) : null;
        $canonical = $explicit !== null
            ? $this->url->getUrl('', ['_direct' => $explicit['path'], '_query' => $explicit['query']])
            : ListingLinks::canonical(
                $mode,
                $current,
                $pure,
                $filters,
                $context,
                $pageKey,
                $page,
                $mode === 'first_value' ? ListingLinks::filters($urlState, true) : [],
                $mode === 'brand' ? $this->brandUrl($applied) : null
            );
        if ($canonical !== null && $explicit === null) {
            if (in_array($mode, ['current', 'first', 'first_value'], true)) {
                $canonical = $this->friendly->convert($canonical);
            } elseif ($mode === 'path' && is_string($path = $this->request->getAlias(FriendlyRouter::ORIGINAL))) {
                $canonical = $this->url->getUrl('', ['_direct' => ltrim($path, '/'), '_query' => false]);
            }
        }
        $allowCanonical = ListingLinks::allowsCanonical($seo, (string) $this->page->getRobots());
        if (!$allowCanonical || $canonical !== null) {
            self::removeCanonical($this->page);
        }
        if ($canonical !== null) {
            if ($allowCanonical) {
                $this->link('canonical', $canonical);
            } else {
                // A later page rule may change robots to INDEX and emit its own canonical.
                $this->listingHead->remember('canonical', $canonical);
            }
        }

        if (!($seo['pagination_links'] ?? false)) {
            return;
        }
        $toolbar = $layout->getBlock('product_list_toolbar');
        if (!$toolbar instanceof Toolbar || (int) $toolbar->getLimit() < 1) {
            return;
        }
        $limit = (int) $toolbar->getLimit();
        // getSize() resolves the fulltext request. Apply the toolbar first, just as core Navigation does.
        $collection = $layer->getProductCollection();
        $toolbar->setCollection($collection);
        $last = (int) ceil($collection->getSize() / $limit);
        foreach (['product_list_limit', 'product_list_mode', 'product_list_order', 'product_list_dir'] as $parameter) {
            $value = $this->request->getParam($parameter);
            if (is_string($value) && preg_match('/^[a-zA-Z0-9_-]{1,64}$/D', $value)) {
                $context[$parameter] = $value;
            }
        }
        if ($page > 1 && $page <= $last) {
            $this->link(
                'prev',
                $this->friendly->convert(
                    ListingLinks::target($current, $filters + $context + ($page > 2 ? [$pageKey => $page - 1] : []))
                )
            );
        }
        if ($page < $last) {
            $this->link(
                'next',
                $this->friendly->convert(ListingLinks::target($current, $filters + $context + [$pageKey => $page + 1]))
            );
        }
    }

    private function paginationMetadata(array $seo, int $page): void
    {
        if ($page <= 1) {
            return;
        }
        $label = (string) __('Page %1', $page);
        $this->listingHead->rememberPagination($page, $label);
        if (
            !empty($seo['title_page_number'])
            && (!$this->listingHead->prefersRules() || $this->listingHead->text('title') !== null)
        ) {
            $title = $this->page->getTitle();
            $value = (string) $title->getShortHeading();
            $text = Composition::pageSuffix($value, $page, $label);
            if ($text !== $value) {
                $title->set($text);
            }
        }
        if (!empty($seo['description_page_number']) && !$this->listingHead->prefersRules()) {
            $value = html_entity_decode((string) $this->page->getDescription(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $text = Composition::pageSuffix($value, $page, $label);
            if ($text !== $value) {
                $this->page->setDescription($text);
            }
        }
    }

    private function listingContext(bool $search): string
    {
        if ($search) {
            return 'search';
        }
        if ($this->brandContext->brand() !== null) {
            return ListingLinks::BRAND;
        }
        return $this->request->getAlias(AllProductsRouter::ROUTE_ALIAS) !== null
            ? ListingLinks::ALL_PRODUCTS
            : ListingLinks::CATEGORY;
    }

    private function brandUrl(array $applied): ?string
    {
        $brand = $this->brandContext->brand();
        if ($brand !== null) {
            return $brand['url'];
        }
        $attribute = $this->brands->attribute();
        $values = $attribute ? ($applied[$attribute->getAttributeCode()] ?? []) : [];
        if (count($values) !== 1 || !ctype_digit($values[0])) {
            return null;
        }
        return $this->brands->brand((int) $values[0])['url'] ?? null;
    }

    public static function removeCanonical(PageConfig $page): void
    {
        $assets = $page->getAssetCollection();
        foreach ($assets->getAll() as $name => $asset) {
            if ($asset->getContentType() === 'canonical') {
                $assets->remove($name);
            }
        }
    }

    private function link(string $relation, string $url): void
    {
        if ($relation !== 'canonical') {
            $url = $this->friendly->convert($url);
        }
        $this->listingHead->remember($relation, $url);
        $this->page->addRemotePageAsset(
            $url,
            $relation,
            ['attributes' => ['rel' => $relation]],
            'kramkit_' . $relation
        );
    }

    private function product(Layout $layout, array $rules): void
    {
        $product = $this->registry->registry('current_product');
        if (
            !$product instanceof Product
            || !in_array($product->getTypeId(), ['simple', 'configurable', 'virtual'], true)
        ) {
            return;
        }
        $icons = [];
        $brandAttribute = $this->brands->attribute()?->getAttributeCode();
        foreach ($rules as $rule) {
            if (!($rule['pdp'] ?? false) || empty($rule['image'])) {
                continue;
            }
            $code = $rule['attribute'];
            $attribute = $product->getResource()->getAttribute($code);
            if (
                $code === $brandAttribute
                || !$attribute || !in_array($attribute->getFrontendInput(), ['select', 'multiselect'], true)
            ) {
                continue;
            }
            $value = $product->getData($code);
            if (!is_scalar($value) || !in_array((string) $rule['option'], explode(',', (string) $value), true)) {
                continue;
            }
            $label = $attribute->getSource()->getOptionText($rule['option']);
            $label = is_string($label) ? $label : $code;
            $icons[] = [
                'image' => $this->media($rule['image']),
                'alt' => $rule['image_alt'] ?? $label,
                'help' => $rule['title'] ?? $label,
            ];
        }
        if ($icons !== []) {
            $this->block($layout, 'product', 'product')->setData('icons', $icons);
        }
    }

    private function block(Layout $layout, string $slot, string $template): Template
    {
        $name = 'kramkit.content.' . $slot;
        $block = $layout->addBlock(Template::class, $name, 'content');
        $block->setTemplate('KramKit_LayerNavigation::content/' . $template . '.phtml');
        if ($slot === 'top') {
            $layout->reorderChild('content', $name, 0, false);
        }
        return $block;
    }

    private function media(string $path): string
    {
        return $this->stores->getStore()->getBaseUrl(UrlInterface::URL_TYPE_MEDIA) . $path;
    }
}
