<?php

declare(strict_types=1);

namespace Superslice\Resources;

use Superslice\Client;

/** @phpstan-import-type Slicer from \Superslice\Types */
final class Slicers
{
    public function __construct(private readonly Client $client)
    {
    }

    /** @return array{data: list<Slicer>} */
    public function list(): array
    {
        return $this->client->request('GET', '/v1/slicers');
    }

    /**
     * @param array{mode: 'off'|'latest'|'pick', versions?: list<array{app_version: string, presets?: string}>} $params
     * @return Slicer
     */
    public function update(string $slicer, array $params): array
    {
        return $this->client->request('PUT', '/v1/slicers/' . rawurlencode($slicer), [], json_encode($params, JSON_THROW_ON_ERROR), ['Content-Type' => 'application/json']);
    }
}
