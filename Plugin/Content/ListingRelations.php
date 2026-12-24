<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Plugin\Content;

use KramKit\LayerNavigation\Model\Content\ListingHead;
use KramKit\LayerNavigation\Model\Content\ListingLinks;
use KramKit\LayerNavigation\Observer\Content\Page;
use Magento\Framework\View\Page\Config;
use Magento\Framework\View\Page\Title;
use Magento\Framework\View\Result\Page as PageResult;

final class ListingRelations
{
    public function __construct(private readonly ListingHead $listing)
    {
    }

    /** Keep canonical suppression and language decisions on the same robots directive as the HTML. */
    public function beforeSetRobots(Config $subject, mixed $robots): ?array
    {
        $preferred = $this->listing->robots();
        return $preferred === null ? null : [$preferred];
    }

    public function afterGet(Title $subject, string $result): string
    {
        return $this->listing->renderedTitle($subject) ?? $result;
    }

    public function beforeRenderResult(PageResult $subject): void
    {
        $links = $this->listing->links();
        $robots = $this->listing->robots();
        if ($this->listing->text('h1') !== null) {
            $heading = $subject->getLayout()->getBlock('page.main.title');
            if ($heading) {
                $heading->setPageTitle($this->listing->text('h1'));
            }
        }
        if ($this->listing->text('title') !== null) {
            $config = $subject->getConfig();
            $config->getTitle()->set($this->listing->text('title'));
            $config->setMetaTitle($config->getTitle()->get());
        } elseif ($this->listing->needsSuffix('title')) {
            $config = $subject->getConfig();
            $this->listing->decorateTitle($config->getTitle());
            $config->setMetaTitle($config->getTitle()->get());
        }
        foreach (['description', 'keywords'] as $field) {
            $value = $this->listing->text($field);
            if ($field === 'description' && $this->listing->needsSuffix($field)) {
                $value ??= html_entity_decode(
                    (string) $subject->getConfig()->getDescription(),
                    ENT_QUOTES | ENT_HTML5,
                    'UTF-8'
                );
                $value = $this->listing->suffix($value);
            }
            if ($value !== null && $value !== '') {
                $subject->getConfig()->setMetadata($field, $value);
            }
        }
        if (!$links && $robots === null && !$this->listing->suppressOnNoindex()) {
            return;
        }
        $head = $subject->getConfig();
        if ($robots !== null) {
            $head->setRobots($robots);
        }
        if (
            $this->listing->suppressOnNoindex()
            && !ListingLinks::allowsCanonical(['canonical_on_noindex' => false], $robots ?? (string) $head->getRobots())
        ) {
            Page::removeCanonical($head);
            unset($links['canonical']);
        }

        // SEO Suite may rebuild the head after layout generation. Keep explicitly selected
        // listing targets, respecting a missing tag (e.g. an SEO exclusion) and inherited links.
        $assets = $head->getAssetCollection();
        foreach ($links as $rel => $url) {
            $replacement = 'kramkit_seo_' . $rel . '_';
            if (!$assets->has($replacement)) {
                continue;
            }
            $assets->remove($replacement);
            $name = 'kramkit_' . $rel;
            if (!$assets->has($name)) {
                $head->addRemotePageAsset($url, $rel, ['attributes' => ['rel' => $rel]], $name);
            }
        }
    }
}
