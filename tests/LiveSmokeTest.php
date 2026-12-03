<?php

declare(strict_types=1);

namespace Superslice\Tests;

use PHPUnit\Framework\TestCase;
use Superslice\Client;
use Superslice\NotFoundError;

/** Runs only when SUPERSLICE_API_KEY and SUPERSLICE_BASE_URL are set. */
final class LiveSmokeTest extends TestCase
{
    private Client $client;

    protected function setUp(): void
    {
        $key = getenv('SUPERSLICE_API_KEY');
        $url = getenv('SUPERSLICE_BASE_URL');
        if (!$key || !$url) {
            $this->markTestSkipped('SUPERSLICE_API_KEY and SUPERSLICE_BASE_URL are not set');
        }
        $this->client = new Client(['api_key' => $key, 'base_url' => $url]);
    }

    public function testSmoke(): void
    {
        $engines = $this->client->engines->list()['data'];
        $this->assertNotEmpty($engines);
        $bambu = array_values(array_filter($engines, fn ($e) => $e['slicer'] === 'bambu-studio' && $e['status'] === 'active'));
        $this->assertNotEmpty($bambu, 'no active bambu-studio release');
        $release = $bambu[0]['id'];

        $printers = $this->client->engines->printers($release)['data'];
        $this->assertNotEmpty($printers);
        $printer = $printers[0];

        $page = $this->client->slices->list(['limit' => 5]);
        $this->assertArrayHasKey('data', $page);

        try {
            $this->client->slices->get('job_does_not_exist');
            $this->fail('expected NotFoundError');
        } catch (NotFoundError $e) {
            $this->assertSame(404, $e->status);
        }

        $params = [
            'file' => __DIR__ . '/cube.stl',
            'slicer' => 'bambu-studio',
            'printer' => $printer['name'],
            'process' => $printer['default_process'],
            'filament' => $printer['default_filament'],
        ];
        if (!empty($printer['plate_types'])) {
            $params['plate_type'] = $printer['plate_types'][0];
        }
        $slice = $this->client->slices->create($params, ['idempotency_key' => 'php-smoke-' . bin2hex(random_bytes(6))]);
        $this->assertContains($slice['status'], ['queued', 'processing', 'succeeded']);
        $again = $this->client->slices->get($slice['id']);
        $this->assertSame($slice['id'], $again['id']);
    }
}
