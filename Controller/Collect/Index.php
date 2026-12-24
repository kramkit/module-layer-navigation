<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Controller\Collect;

use JsonException;
use KramKit\LayerNavigation\Model\Analytics\Collector;
use KramKit\LayerNavigation\Model\Analytics\ListingProof;
use KramKit\LayerNavigation\Model\Analytics\Settings;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\CsrfAwareActionInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\Request\InvalidRequestException;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\StoreManagerInterface;

class Index implements HttpPostActionInterface, CsrfAwareActionInterface
{
    public function __construct(
        private readonly Http $request,
        private readonly JsonFactory $json,
        private readonly Validator $formKey,
        private readonly StoreManagerInterface $stores,
        private readonly Settings $settings,
        private readonly Collector $collector,
        private readonly ListingProof $proof
    ) {
    }

    public function validateForCsrf(RequestInterface $request): ?bool
    {
        if (!$request instanceof Http || !is_string($request->getPostValue('form_key'))) {
            return false;
        }
        $store = $this->stores->getStore();
        $base = parse_url($store->getBaseUrl(UrlInterface::URL_TYPE_WEB, $request->isSecure()));
        if (!isset($base['scheme'], $base['host'])) {
            return false;
        }
        $default = $base['scheme'] === 'https' ? 443 : 80;
        $port = isset($base['port']) && $base['port'] !== $default ? ':' . $base['port'] : '';
        $origin = $base['scheme'] . '://' . $base['host'] . $port;
        $fetchSite = $request->getHeader('Sec-Fetch-Site');
        return $request->getHeader('Origin') === $origin
            && (!$fetchSite || $fetchSite === 'same-origin')
            && $request->getPostValue('form_key') === $request->getParam('form_key')
            && $this->formKey->validate($request);
    }

    public function createCsrfValidationException(RequestInterface $request): ?InvalidRequestException
    {
        return new InvalidRequestException($this->response(403, false));
    }

    public function execute(): Json
    {
        if (!$this->request->isPost() || !$this->validateForCsrf($this->request)) {
            return $this->response(403, false);
        }
        $store = (int) $this->stores->getStore()->getId();
        if (!$this->settings->enabled($store)) {
            return $this->response(200, false);
        }
        $receipt = $this->request->getPostValue('receipt');
        $payload = $this->request->getPostValue('options');
        if (
            !is_string($receipt) || !preg_match('/^[0-9a-f]{32}$/D', $receipt)
            || !is_string($payload) || strlen($payload) > 4096
        ) {
            return $this->response(400, false);
        }
        $full = $this->request->getPostValue('selection');
        $category = $this->request->getPostValue('category') ?? '0';
        $emptyResult = $this->request->getPostValue('empty_result');
        if (
            ($full !== null && (!is_string($full) || strlen($full) > 4096))
            || !is_string($category) || !preg_match('/^[0-9]{1,10}$/D', $category)
            || !in_array($emptyResult, [null, '0', '1'], true)
        ) {
            return $this->response(400, false);
        }
        try {
            $selection = $full === null ? null : json_decode($full, true, 4, JSON_THROW_ON_ERROR);
            $proof = $this->request->getPostValue('order_proof');
            $verified = $emptyResult !== '1' && $this->settings->adaptive($store)
                ? $this->proof->receipt($proof, $store, (int) $category, $selection)
                : null;
            $accepted = $this->collector->collect(
                $verified ?? $receipt,
                json_decode($payload, true, 4, JSON_THROW_ON_ERROR),
                $selection,
                (int) $category,
                $this->request->getPostValue('session_token'),
                $emptyResult === '1',
                $verified !== null
            );
        } catch (JsonException $exception) {
            return $this->response(400, false);
        }
        return $this->response($accepted ? 200 : 400, $accepted);
    }

    private function response(int $status, bool $accepted): Json
    {
        return $this->json->create()->setHttpResponseCode($status)
            ->setHeader('Cache-Control', 'no-store', true)->setData(['accepted' => $accepted]);
    }
}
