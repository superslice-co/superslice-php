<?php

declare(strict_types=1);

namespace Superslice\Resources;

use Superslice\Client;

/**
 * @phpstan-import-type PricingRules from \Superslice\Types
 * @phpstan-import-type PutPricingRequest from \Superslice\Types
 */
final class Pricing
{
    public function __construct(private readonly Client $client)
    {
    }

    /** @return array{data: PricingRules|null} */
    public function get(): array
    {
        return $this->client->request('GET', '/v1/pricing');
    }

    /**
     * Replace the pricing rules.
     *
     * @param PutPricingRequest $rules
     * @return array{data: PricingRules|null}
     */
    public function set(array $rules): array
    {
        return $this->client->request('PUT', '/v1/pricing', [], json_encode($rules, JSON_THROW_ON_ERROR), ['Content-Type' => 'application/json']);
    }

    public function delete(): void
    {
        $this->client->request('DELETE', '/v1/pricing');
    }
}
