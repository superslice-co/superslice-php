<?php

declare(strict_types=1);

namespace Superslice\Resources;

use Superslice\Client;

/** @phpstan-import-type Model from \Superslice\Types */
final class Models
{
    public function __construct(private readonly Client $client)
    {
    }

    /** @return Model */
    public function get(string $id): array
    {
        return $this->client->request('GET', '/v1/models/' . rawurlencode($id));
    }

    public function delete(string $id): void
    {
        $this->client->request('DELETE', '/v1/models/' . rawurlencode($id));
    }
}
