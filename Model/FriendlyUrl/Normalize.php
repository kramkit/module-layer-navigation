<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\FriendlyUrl;

use Magento\Framework\App\ActionFlag;
use Magento\Framework\App\ActionInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\Response\Http as Response;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\UrlInterface;

final class Normalize implements ObserverInterface
{
    public function __construct(
        private readonly Settings $settings,
        private readonly Transport $transport,
        private readonly BaseRoute $routes,
        private readonly Http $request,
        private readonly Response $response,
        private readonly ActionFlag $flags
    ) {
    }

    public function execute(Observer $observer): void
    {
        if (
            !in_array($this->request->getMethod(), ['GET', 'HEAD'], true)
            || $this->request->getAlias(Router::ORIGINAL) !== null
        ) {
            return;
        }
        $codec = $this->settings->codec();
        $base = $this->request->getAlias(UrlInterface::REWRITE_REQUEST_PATH_ALIAS);
        if ($codec === null || !is_string($base) || !$codec->accepts($base)) {
            return;
        }
        $url = $this->transport->url($codec, $base, $this->request->getQuery()->toArray(), true);
        if ($url !== null && $this->routes->exists($base)) {
            $this->response->setRedirect($url, 301);
            $this->flags->set('', ActionInterface::FLAG_NO_DISPATCH, true);
        }
    }
}
