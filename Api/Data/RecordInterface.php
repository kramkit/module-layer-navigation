<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Api\Data;

/** A single named record from a scoped navigation configuration map. @api */
interface RecordInterface
{
    /** @return string */
    public function getKey(): string;

    /**
     * @param string $key
     * @return \KramKit\LayerNavigation\Api\Data\RecordInterface
     */
    public function setKey(string $key): RecordInterface;

    /** @return string JSON object encoded as a string */
    public function getPayload(): string;

    /**
     * @param string $payload
     * @return \KramKit\LayerNavigation\Api\Data\RecordInterface
     */
    public function setPayload(string $payload): RecordInterface;
}
