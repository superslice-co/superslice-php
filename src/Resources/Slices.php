<?php

declare(strict_types=1);

namespace Superslice\Resources;

use Superslice\Client;
use Superslice\TimeoutError;

/**
 * @phpstan-import-type Slice from \Superslice\Types
 * @phpstan-import-type SliceCreateParams from \Superslice\Types
 */
final class Slices
{
    public function __construct(private readonly Client $client)
    {
    }

    /**
     * Queue a slice. With a `file` key (path, open stream, or
     * ['contents' => ..., 'filename' => ...]) the request is multipart; without
     * one, `model` is `['id' => ...]` or `['source_url' => ..., 'filename' => ...]`.
     * Every other key is a slice setting.
     *
     * A POST /v1/slices is retried only when an idempotency key is given.
     *
     * @param SliceCreateParams $params
     * @param array{idempotency_key?: string} $options
     * @return Slice
     */
    public function create(array $params, array $options = []): array
    {
        $headers = [];
        $key = $options['idempotency_key'] ?? null;
        if ($key !== null) {
            $headers['Idempotency-Key'] = $key;
        }
        $file = $params['file'] ?? null;
        unset($params['file']);
        $json = json_encode($params, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        if ($file !== null) {
            $f = Client::readFile($file);
            [$body, $headers['Content-Type']] = Client::multipart([
                ['name' => 'file', 'contents' => $f['contents'], 'filename' => $f['filename'], 'type' => 'application/octet-stream'],
                ['name' => 'request', 'contents' => $json, 'type' => 'application/json'],
            ]);
        } else {
            $body = $json;
            $headers['Content-Type'] = 'application/json';
        }
        return $this->client->request('POST', '/v1/slices', [], $body, $headers, $key !== null);
    }

    /** @return Slice */
    public function get(string $id): array
    {
        return $this->client->request('GET', '/v1/slices/' . rawurlencode($id));
    }

    /**
     * One page, newest first.
     *
     * @param array{limit?: int, cursor?: string} $params
     * @return array{data: list<Slice>, next_cursor: string|null}
     */
    public function list(array $params = []): array
    {
        return $this->client->request('GET', '/v1/slices', [
            'limit' => $params['limit'] ?? null,
            'cursor' => $params['cursor'] ?? null,
        ]);
    }

    /**
     * Every slice, newest first, fetching pages as you iterate.
     *
     * @param array{limit?: int} $params
     * @return \Generator<int, Slice>
     */
    public function listAll(array $params = []): \Generator
    {
        $cursor = null;
        do {
            $page = $this->list(['limit' => $params['limit'] ?? null, 'cursor' => $cursor]);
            foreach ($page['data'] as $slice) {
                yield $slice;
            }
            $cursor = $page['next_cursor'] ?? null;
        } while ($cursor !== null);
    }

    /**
     * Poll until the slice is `succeeded` or `failed` and return it. A failed
     * slice is returned, not thrown: read its `error`.
     *
     * @param array{interval?: int|float, timeout?: int|float} $options seconds; default 2 and 600
     * @return Slice
     * @throws TimeoutError
     */
    public function wait(string $id, array $options = []): array
    {
        $interval = (float) ($options['interval'] ?? 2);
        $timeout = (float) ($options['timeout'] ?? 600);
        $deadline = microtime(true) + $timeout;
        while (true) {
            $slice = $this->get($id);
            if ($slice['status'] === 'succeeded' || $slice['status'] === 'failed') {
                return $slice;
            }
            if (microtime(true) + $interval > $deadline) {
                throw new TimeoutError("Slice $id did not finish within {$timeout}s (status: {$slice['status']}).");
            }
            $this->client->sleep($interval);
        }
    }
}
