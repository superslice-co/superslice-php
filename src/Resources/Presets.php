<?php

declare(strict_types=1);

namespace Superslice\Resources;

use Superslice\Client;

/** @phpstan-import-type Preset from \Superslice\Types */
final class Presets
{
    public function __construct(private readonly Client $client)
    {
    }

    /**
     * Upload a partner preset file (.json, .zip, .bbscfg, .bbsflmt, .elegoo_printer, .elegoo_filament, .orca_printer, .orca_filament, or .ini).
     * `$slicer` is needed for everything except .ini.
     *
     * @param string|resource|array{contents: string, filename?: string} $file
     * @return Preset
     */
    public function create(mixed $file, ?string $slicer = null): array
    {
        $f = Client::readFile($file);
        $parts = [['name' => 'file', 'contents' => $f['contents'], 'filename' => $f['filename'], 'type' => 'application/octet-stream']];
        if ($slicer !== null) {
            $parts[] = ['name' => 'slicer', 'contents' => $slicer];
        }
        [$body, $type] = Client::multipart($parts);
        // Not retried: a repeated upload would answer preset_exists.
        return $this->client->request('POST', '/v1/presets', [], $body, ['Content-Type' => $type], false);
    }

    /** @return array{data: list<Preset>} */
    public function list(): array
    {
        return $this->client->request('GET', '/v1/presets');
    }

    /** @return Preset */
    public function get(string $id): array
    {
        return $this->client->request('GET', '/v1/presets/' . rawurlencode($id));
    }

    /**
     * @param array{name: string} $params
     * @return Preset
     */
    public function update(string $id, array $params): array
    {
        return $this->client->request('PATCH', '/v1/presets/' . rawurlencode($id), [], json_encode($params, JSON_THROW_ON_ERROR), ['Content-Type' => 'application/json']);
    }

    public function delete(string $id): void
    {
        $this->client->request('DELETE', '/v1/presets/' . rawurlencode($id));
    }
}
