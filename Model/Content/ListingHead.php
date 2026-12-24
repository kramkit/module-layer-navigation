<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Content;

use KramKit\LayerNavigation\Model\RequestResetInterface;
use Magento\Framework\View\Page\Title;

/** Decisions made while generating one listing layout, before result plugins run. */
final class ListingHead implements RequestResetInterface
{
    private ?string $robots = null;
    private array $seo = [];
    private array $links = [];
    private array $text = [];
    private int $page = 1;
    private string $pageLabel = '';
    private ?Title $title = null;
    private ?string $renderedTitle = null;

    public function begin(array $seo): void
    {
        $this->seo = $seo;
        $this->links = [];
        $this->text = [];
        $this->robots = null;
        $this->page = 1;
        $this->pageLabel = '';
        $this->title = null;
        $this->renderedTitle = null;
    }

    public function prefersRules(): bool
    {
        return $this->seo['prefer_listing_rules'] ?? false;
    }

    public function rememberText(string $field, string $value): void
    {
        if ($this->prefersRules()) {
            $this->text[$field] = $value;
        }
    }

    public function text(string $field): ?string
    {
        return $this->text[$field] ?? null;
    }

    public function rememberPagination(int $page, string $label): void
    {
        if ($this->prefersRules()) {
            $this->page = $page;
            $this->pageLabel = $label;
        }
    }

    public function needsSuffix(string $field): bool
    {
        return $this->page > 1 && !empty($this->seo[$field . '_page_number']);
    }

    public function suffix(string $value): string
    {
        return Composition::pageSuffix($value, $this->page, $this->pageLabel);
    }

    /** Apply a suffix after other extensions have resolved their base title. */
    public function decorateTitle(Title $title): void
    {
        if ($this->title === $title) {
            return;
        }
        $base = (string) $title->getShortHeading();
        $value = $this->suffix($base);
        $before = (string) $title->get();
        if ($value !== $base) {
            $title->set($value);
        }
        $after = (string) $title->get();
        // Exact-title plugins can bypass Magento's setter and its configured store suffix.
        $this->renderedTitle = $after === $before && $base !== $value ? $this->suffix($after) : $after;
        $this->title = $title;
    }

    public function rememberTitle(Title $title): void
    {
        $this->text['title'] = (string) $title->getShortHeading();
        $this->renderedTitle = (string) $title->get();
        $this->title = $title;
    }

    public function renderedTitle(Title $title): ?string
    {
        return $this->title === $title ? $this->renderedTitle : null;
    }

    public function rememberRobots(?string $robots): void
    {
        $this->robots = $this->prefersRules() ? $robots : null;
    }

    public function robots(): ?string
    {
        return $this->robots;
    }

    public function remember(string $relation, string $url): void
    {
        $this->links[$relation] = $url;
    }

    public function links(): array
    {
        return $this->links;
    }

    public function suppressOnNoindex(): bool
    {
        return ($this->seo['canonical_on_noindex'] ?? true) === false;
    }

    // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore -- Magento request lifecycle.
    public function _resetState(): void
    {
        $this->begin([]);
    }
}
