<?php

declare(strict_types=1);

namespace Superslice\Resources;

use Superslice\Client;

/**
 * Catalogue lookups. A release looks like `bambu-studio@02.09.01.70+02.09.00.74`;
 * it is URL-encoded for you.
 *
 * @phpstan-import-type EngineList from \Superslice\Types
 */
final class Engines
{
    public function __construct(private readonly Client $client)
    {
    }

    /**
     * @param 'all'|null $status 'all' also returns retired releases
     * @return EngineList
     */
    public function list(?string $status = null): array
    {
        return $this->client->request('GET', '/v1/engines', $status === null ? [] : ['status' => $status]);
    }

    /** @return array{data: list<array{name: string, vendor: string, printer_model: string|null, plate_types: list<string>|null, default_process: string|null, default_filament: string|null, unsupported: string|null}>} */
    public function printers(string $release): array
    {
        return $this->client->request('GET', $this->path($release, 'printers'));
    }

    /** @return array{data: list<array{name: string, vendor: string}>} */
    public function processes(string $release, string $printer): array
    {
        return $this->client->request('GET', $this->path($release, 'processes'), ['printer' => $printer]);
    }

    /** @return array{data: list<array{name: string, vendor: string, plate_types: list<string>|null, density: int|float|null}>} */
    public function filaments(string $release, string $printer): array
    {
        return $this->client->request('GET', $this->path($release, 'filaments'), ['printer' => $printer]);
    }

    /** @return array{data: list<string>} */
    public function plateTypes(string $release, string $printer): array
    {
        return $this->client->request('GET', $this->path($release, 'plate-types'), ['printer' => $printer]);
    }

    private function path(string $release, string $leaf): string
    {
        return '/v1/engines/' . rawurlencode($release) . '/' . $leaf;
    }
}
