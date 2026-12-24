<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\FriendlyUrl;

use Magento\Framework\App\Action\Forward;
use Magento\Framework\App\Action\Redirect;
use Magento\Framework\App\ActionFactory;
use Magento\Framework\App\ActionInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\Response\Http as Response;
use Magento\Framework\App\RouterInterface;
use Magento\Framework\UrlInterface;

class Router implements RouterInterface
{
    public const ORIGINAL = 'kk_original_friendly_path';

    public function __construct(
        private readonly Settings $settings,
        private readonly BaseRoute $routes,
        private readonly Filters $filters,
        private readonly Transport $transport,
        private readonly ActionFactory $actions,
        private readonly UrlInterface $url,
        private readonly LegacyPaths $legacy,
        private readonly Response $response
    ) {
    }

    public function match(RequestInterface $request): ?ActionInterface
    {
        if (
            !$request instanceof Http || !in_array($request->getMethod(), ['GET', 'HEAD'], true)
            || $request->getModuleName() || $request->getAlias(UrlInterface::REWRITE_REQUEST_PATH_ALIAS) !== null
            || $request->getAlias(self::ORIGINAL) !== null
        ) {
            return null;
        }
        $path = $request->getPathInfo();
        $mapping = $this->legacy->targetPath($path);
        $target = $mapping ?? $path;
        $codec = $this->settings->codec(path: $target);
        $parsed = $codec?->parse($target);
        // Never shadow an existing KramKit route, or send an old link to a non-canonical redirect chain.
        if ($mapping !== null && $codec?->parse($path) !== null) {
            return null;
        }
        if ($parsed === null || !$this->routes->exists($parsed['base'])) {
            return null;
        }

        $query = $request->getQuery()->toArray();
        foreach ($parsed['filters'] as $code => $values) {
            if (
                !$this->filters->valid($code, $values)
                || (isset($query[$code]) && Syntax::ids($query[$code]) !== Syntax::ids($values))
            ) {
                return null;
            }
        }
        $normal = $this->transport->route($codec, $parsed['base'], $parsed['filters'] + $query);
        if ($mapping !== null && rawurldecode($normal['path']) !== rawurldecode($mapping)) {
            return null;
        }
        if ('/' . $normal['path'] !== $path || $normal['query'] !== $query) {
            $url = $this->url->getUrl('', ['_direct' => $normal['path'], '_query' => $normal['query']]);
            $this->response->setRedirect($url, 301);
            $request->setDispatched(true);
            return $this->actions->create(Redirect::class);
        }

        foreach ($parsed['filters'] as $code => $values) {
            $request->setParam($code, $values);
            // Magento's native listing links inherit query values. The public request URI stays intact.
            $request->getQuery()->set($code, $values);
        }
        $request->setAlias(self::ORIGINAL, $path);
        $request->setPathInfo('/' . $parsed['base']);
        return $this->actions->create(Forward::class);
    }
}
