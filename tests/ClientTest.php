<?php

declare(strict_types=1);

namespace Superslice\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Superslice\AuthenticationError;
use Superslice\Client;
use Superslice\ConflictError;
use Superslice\ConnectionError;
use Superslice\InvalidRequestError;
use Superslice\NotFoundError;
use Superslice\PermissionError;
use Superslice\PlanLimitError;
use Superslice\RateLimitError;
use Superslice\RetiredError;
use Superslice\ServerError;
use Superslice\SignatureError;
use Superslice\SupersliceError;
use Superslice\TimeoutError;

final class ClientTest extends TestCase
{
    private static MockServer $mock;
    /** @var list<float> */
    private array $slept = [];

    public static function setUpBeforeClass(): void
    {
        self::$mock = new MockServer();
    }

    protected function setUp(): void
    {
        self::$mock->reset();
        $this->slept = [];
    }

    private function client(array $extra = []): Client
    {
        return new Client($extra + [
            'api_key' => 'sk_test_123',
            'base_url' => self::$mock->url,
            'sleep' => function (float $s): void {
                $this->slept[] = $s;
            },
        ]);
    }

    private function slice(string $status = 'queued'): array
    {
        return ['id' => 'job_1', 'status' => $status, 'result' => null, 'future_field' => 1];
    }

    public function testMissingKeyFailsAtConstruction(): void
    {
        putenv('SUPERSLICE_API_KEY');
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('SUPERSLICE_API_KEY');
        new Client();
    }

    public function testKeyFromEnvironment(): void
    {
        putenv('SUPERSLICE_API_KEY=sk_env');
        try {
            self::$mock->queue(200, ['data' => []]);
            (new Client(['base_url' => self::$mock->url]))->engines->list();
            $this->assertSame('Bearer sk_env', self::$mock->requests()[0]['headers']['authorization']);
        } finally {
            putenv('SUPERSLICE_API_KEY');
        }
    }

    public function testSendsAuthAndUserAgent(): void
    {
        self::$mock->queue(200, ['data' => []]);
        $this->client()->engines->list();
        $r = self::$mock->requests()[0];
        $this->assertSame('GET', $r['method']);
        $this->assertSame('/v1/engines', $r['uri']);
        $this->assertSame('Bearer sk_test_123', $r['headers']['authorization']);
        $this->assertSame('superslice-php/' . \Superslice\Client::VERSION, $r['headers']['user-agent']);
    }

    public function testReleaseWithAtAndPlusIsEncoded(): void
    {
        self::$mock->queue(200, ['data' => []]);
        self::$mock->queue(200, ['data' => []]);
        $c = $this->client();
        $c->engines->printers('bambu-studio@02.09.01.70+02.09.00.74');
        $c->engines->processes('bambu-studio@02.09.01.70+02.09.00.74', 'Bambu Lab A1 0.4 nozzle');
        $r = self::$mock->requests();
        $this->assertSame('/v1/engines/bambu-studio%4002.09.01.70%2B02.09.00.74/printers', $r[0]['uri']);
        $this->assertSame('/v1/engines/bambu-studio%4002.09.01.70%2B02.09.00.74/processes?printer=Bambu%20Lab%20A1%200.4%20nozzle', $r[1]['uri']);
    }

    public function testMultipartCreate(): void
    {
        self::$mock->queue(202, $this->slice());
        $slice = $this->client()->slices->create([
            'file' => __DIR__ . '/cube.stl',
            'slicer' => 'bambu-studio',
            'printer' => 'P',
            'process' => 'Q',
            'filament' => ['preset_id' => 'pst_1'],
            'metadata' => ['order_id' => '1042'],
        ], ['idempotency_key' => 'abc']);
        $this->assertSame(1, $slice['future_field']);
        $r = self::$mock->requests()[0];
        $this->assertSame('POST', $r['method']);
        $this->assertSame('abc', $r['headers']['idempotency-key']);
        $this->assertMatchesRegularExpression('#^multipart/form-data; boundary=#', $r['headers']['content-type']);
        $this->assertStringContainsString('name="file"; filename="cube.stl"', $r['body']);
        $this->assertStringContainsString(file_get_contents(__DIR__ . '/cube.stl'), $r['body']);
        $this->assertMatchesRegularExpression('#name="request"\r\nContent-Type: application/json\r\n\r\n(\{.*\})\r\n#', $r['body']);
        preg_match('#name="request"\r\nContent-Type: application/json\r\n\r\n(\{.*\})\r\n#', $r['body'], $m);
        $this->assertSame(
            ['slicer' => 'bambu-studio', 'printer' => 'P', 'process' => 'Q', 'filament' => ['preset_id' => 'pst_1'], 'metadata' => ['order_id' => '1042']],
            json_decode($m[1], true),
        );
        $this->assertStringNotContainsString('name="file"; filename="cube.stl"' . "\r\n" . 'Content-Type: application/json', $r['body']);
    }

    public function testBytesAndStreamUpload(): void
    {
        self::$mock->queue(202, $this->slice());
        self::$mock->queue(202, $this->slice());
        $c = $this->client();
        $base = ['slicer' => 'prusa-slicer', 'printer' => 'P', 'process' => 'Q', 'filament' => 'F'];
        $c->slices->create($base + ['file' => ['contents' => 'solid x', 'filename' => 'x.stl']]);
        $h = fopen(__DIR__ . '/cube.stl', 'rb');
        $c->slices->create($base + ['file' => $h]);
        $r = self::$mock->requests();
        $this->assertStringContainsString('filename="x.stl"', $r[0]['body']);
        $this->assertStringContainsString('solid x', $r[0]['body']);
        $this->assertStringContainsString('filename="cube.stl"', $r[1]['body']);
    }

    public function testJsonCreateWithSourceUrl(): void
    {
        self::$mock->queue(202, $this->slice('awaiting_model'));
        $this->client()->slices->create([
            'model' => ['source_url' => 'https://example.com/a?b=c', 'filename' => 'a.stl'],
            'slicer' => 'bambu-studio', 'printer' => 'P', 'process' => 'Q', 'filament' => 'F',
        ]);
        $r = self::$mock->requests()[0];
        $this->assertSame('application/json', $r['headers']['content-type']);
        $this->assertArrayNotHasKey('idempotency-key', $r['headers']);
        $this->assertSame('https://example.com/a?b=c', json_decode($r['body'], true)['model']['source_url']);
        $this->assertStringContainsString('https://example.com/a?b=c', $r['body']);
    }

    public function testPresetUploadSendsFileAndSlicer(): void
    {
        self::$mock->queue(201, ['id' => 'pst_1']);
        $this->client()->presets->create(['contents' => '{}', 'filename' => 'p.json'], 'bambu-studio');
        $b = self::$mock->requests()[0]['body'];
        $this->assertStringContainsString('name="file"; filename="p.json"', $b);
        $this->assertStringContainsString("name=\"slicer\"\r\n\r\nbambu-studio\r\n", $b);
    }

    public function testOtherResourcesUseTheRightVerbAndPath(): void
    {
        for ($i = 0; $i < 10; $i++) {
            self::$mock->queue($i === 2 || $i === 5 || $i === 7 ? 204 : 200, $i === 2 || $i === 5 || $i === 7 ? null : ['data' => null]);
        }
        $c = $this->client();
        $c->models->get('mdl_1');
        $c->presets->update('pst_1', ['name' => 'New']);
        $this->assertNull($c->models->delete('mdl_1'));
        $c->pricing->get();
        $c->pricing->set(['enabled' => true, 'currency' => 'USD', 'minimum' => '1', 'lines' => []]);
        $c->pricing->delete();
        $c->slicers->update('prusa-slicer', ['mode' => 'pick', 'versions' => [['app_version' => '2.9.0', 'presets' => 'latest']]]);
        $c->presets->delete('pst_1');
        $c->slicers->list();
        $c->engines->list('all');
        $got = array_map(fn ($r) => $r['method'] . ' ' . $r['uri'], self::$mock->requests());
        $this->assertSame([
            'GET /v1/models/mdl_1', 'PATCH /v1/presets/pst_1', 'DELETE /v1/models/mdl_1', 'GET /v1/pricing',
            'PUT /v1/pricing', 'DELETE /v1/pricing', 'PUT /v1/slicers/prusa-slicer', 'DELETE /v1/presets/pst_1', 'GET /v1/slicers',
            'GET /v1/engines?status=all',
        ], $got);
        $this->assertSame(['name' => 'New'], json_decode(self::$mock->requests()[1]['body'], true));
    }

    public static function errorMap(): array
    {
        return [
            [400, InvalidRequestError::class], [413, InvalidRequestError::class], [401, AuthenticationError::class],
            [402, PlanLimitError::class], [403, PermissionError::class], [404, NotFoundError::class],
            [409, ConflictError::class], [410, RetiredError::class],
        ];
    }

    #[DataProvider('errorMap')]
    public function testProblemJsonMapsToErrorClass(int $status, string $class): void
    {
        self::$mock->queue($status, ['type' => 'https://docs.superslice.co/errors/x', 'title' => 'bad thing', 'status' => $status, 'code' => 'x_code', 'errors' => [['path' => 'printer', 'message' => 'required']]]);
        try {
            $this->client()->slices->get('job_1');
            $this->fail('no exception');
        } catch (SupersliceError $e) {
            $this->assertInstanceOf($class, $e);
            $this->assertSame($status, $e->status);
            $this->assertSame('x_code', $e->errorCode);
            $this->assertSame('bad thing', $e->title);
            $this->assertSame('printer', $e->errors[0]['path']);
            $this->assertSame('x_code', $e->body['code']);
        }
    }

    public function testServerErrorIsRetriedThenThrown(): void
    {
        for ($i = 0; $i < 3; $i++) {
            self::$mock->queue(503, ['type' => 't', 'title' => 'down', 'status' => 503, 'code' => 'internal_error']);
        }
        $this->expectException(ServerError::class);
        try {
            $this->client()->slices->get('job_1');
        } finally {
            $this->assertCount(3, self::$mock->requests());
            $this->assertSame([0.5, 1.0], $this->slept);
        }
    }

    public function testRateLimitHonoursRetryAfter(): void
    {
        self::$mock->queue(429, ['type' => 't', 'title' => 'slow down', 'status' => 429, 'code' => 'rate_limited'], ['Retry-After' => '7']);
        self::$mock->queue(200, $this->slice('succeeded'));
        $s = $this->client()->slices->get('job_1');
        $this->assertSame('succeeded', $s['status']);
        $this->assertSame([7.0], $this->slept);
    }

    public function testRateLimitErrorCarriesRetryAfter(): void
    {
        for ($i = 0; $i < 3; $i++) {
            self::$mock->queue(429, ['type' => 't', 'title' => 'slow', 'status' => 429, 'code' => 'rate_limited'], ['Retry-After' => '3']);
        }
        try {
            $this->client()->slices->get('job_1');
            $this->fail('no exception');
        } catch (RateLimitError $e) {
            $this->assertSame(3, $e->retryAfter);
        }
    }

    public function testRateLimitWithoutHeaderWaitsOneSecond(): void
    {
        self::$mock->queue(429, ['type' => 't', 'title' => 's', 'status' => 429, 'code' => 'rate_limited']);
        self::$mock->queue(200, ['data' => []]);
        $this->client()->engines->list();
        $this->assertSame([1.0], $this->slept);
    }

    public function testPostSlicesNotRetriedWithoutIdempotencyKey(): void
    {
        self::$mock->queue(503, ['type' => 't', 'title' => 'down', 'status' => 503, 'code' => 'internal_error']);
        self::$mock->queue(202, $this->slice());
        $params = ['model' => ['id' => 'mdl_1'], 'slicer' => 'bambu-studio', 'printer' => 'P', 'process' => 'Q', 'filament' => 'F'];
        try {
            $this->client()->slices->create($params);
            $this->fail('no exception');
        } catch (ServerError) {
        }
        $this->assertCount(1, self::$mock->requests());
    }

    public function testPostSlicesRetriedWithIdempotencyKey(): void
    {
        self::$mock->queue(503, ['type' => 't', 'title' => 'down', 'status' => 503, 'code' => 'internal_error']);
        self::$mock->queue(202, $this->slice());
        $params = ['model' => ['id' => 'mdl_1'], 'slicer' => 'bambu-studio', 'printer' => 'P', 'process' => 'Q', 'filament' => 'F'];
        $s = $this->client()->slices->create($params, ['idempotency_key' => 'k1']);
        $this->assertSame('job_1', $s['id']);
        $reqs = self::$mock->requests();
        $this->assertCount(2, $reqs);
        $this->assertSame('k1', $reqs[1]['headers']['idempotency-key']);
    }

    public function testConnectionErrorRetriedThenThrown(): void
    {
        $sock = stream_socket_server('tcp://127.0.0.1:0');
        $port = (int) explode(':', stream_socket_get_name($sock, false))[1];
        fclose($sock);
        $c = $this->client(['base_url' => "http://127.0.0.1:$port"]);
        try {
            $c->engines->list();
            $this->fail('no exception');
        } catch (ConnectionError $e) {
            $this->assertNotInstanceOf(TimeoutError::class, $e);
        }
        $this->assertSame([0.5, 1.0], $this->slept);
    }

    public function testTimeout(): void
    {
        // A listening socket that never answers.
        $srv = stream_socket_server('tcp://127.0.0.1:0');
        $port = (int) explode(':', stream_socket_get_name($srv, false))[1];
        $c = $this->client(['base_url' => "http://127.0.0.1:$port", 'timeout' => 0.2, 'max_retries' => 0]);
        $this->expectException(TimeoutError::class);
        $c->engines->list();
    }

    public function testListAllFollowsCursor(): void
    {
        self::$mock->queue(200, ['data' => [['id' => 'a'], ['id' => 'b']], 'next_cursor' => 'c1']);
        self::$mock->queue(200, ['data' => [['id' => 'c']], 'next_cursor' => null]);
        $ids = [];
        foreach ($this->client()->slices->listAll(['limit' => 2]) as $s) {
            $ids[] = $s['id'];
        }
        $this->assertSame(['a', 'b', 'c'], $ids);
        $r = self::$mock->requests();
        $this->assertSame('/v1/slices?limit=2', $r[0]['uri']);
        $this->assertSame('/v1/slices?limit=2&cursor=c1', $r[1]['uri']);
    }

    public function testListReturnsPage(): void
    {
        self::$mock->queue(200, ['data' => [], 'next_cursor' => null]);
        $p = $this->client()->slices->list();
        $this->assertSame(['data' => [], 'next_cursor' => null], $p);
        $this->assertSame('/v1/slices', self::$mock->requests()[0]['uri']);
    }

    public function testWaitPollsUntilDone(): void
    {
        self::$mock->queue(200, $this->slice('queued'));
        self::$mock->queue(200, $this->slice('processing'));
        self::$mock->queue(200, $this->slice('succeeded'));
        $s = $this->client()->slices->wait('job_1', ['interval' => 0.01]);
        $this->assertSame('succeeded', $s['status']);
        $this->assertCount(3, self::$mock->requests());
        $this->assertSame([0.01, 0.01], $this->slept);
    }

    public function testWaitReturnsFailedSlice(): void
    {
        $f = $this->slice('failed');
        $f['error'] = ['code' => 'model_unreadable', 'message' => 'bad'];
        self::$mock->queue(200, $f);
        $s = $this->client()->slices->wait('job_1');
        $this->assertSame('model_unreadable', $s['error']['code']);
    }

    public function testWaitTimesOut(): void
    {
        for ($i = 0; $i < 5; $i++) {
            self::$mock->queue(200, $this->slice('queued'));
        }
        $this->expectException(TimeoutError::class);
        $this->client()->slices->wait('job_1', ['interval' => 0.05, 'timeout' => 0.01]);
    }

    // webhooks

    private function sign(string $secret, int $t, string $body): string
    {
        return hash_hmac('sha256', "$t.$body", $secret);
    }

    public function testWebhookValid(): void
    {
        $body = '{"event":"slice.completed","event_id":"evt_1","data":{"id":"job_1"}}';
        $t = time();
        $e = $this->client()->webhooks->verify('whsec_x', "t=$t,v1=" . $this->sign('whsec_x', $t, $body), $body);
        $this->assertSame('evt_1', $e['event_id']);
    }

    public static function badSignatures(): array
    {
        return ['tampered' => ['tamper'], 'wrong secret' => ['secret'], 'old' => ['old'], 'missing' => ['missing'], 'garbage' => ['garbage']];
    }

    #[DataProvider('badSignatures')]
    public function testWebhookRejects(string $case): void
    {
        $body = '{"event":"slice.completed","event_id":"evt_1","data":{}}';
        $t = $case === 'old' ? time() - 1000 : time();
        $header = match ($case) {
            'tamper', 'old' => "t=$t,v1=" . $this->sign('whsec_x', $t, $body),
            'secret' => "t=$t,v1=" . $this->sign('whsec_other', $t, $body),
            'missing' => '',
            'garbage' => 't=abc,v1=',
        };
        $this->expectException(SignatureError::class);
        $this->client()->webhooks->verify('whsec_x', $header, $case === 'tamper' ? $body . ' ' : $body);
    }

    public function testWebhookAcceptsAnyOfTwoV1AndCustomTolerance(): void
    {
        $body = '{"event":"slice.failed","event_id":"evt_2","data":{}}';
        $t = time() - 1000;
        $header = "t=$t,v1=" . str_repeat('0', 64) . ',v1=' . $this->sign('whsec_x', $t, $body);
        $e = $this->client()->webhooks->verify('whsec_x', $header, $body, ['toleranceSeconds' => 2000]);
        $this->assertSame('evt_2', $e['event_id']);
    }

    public function testBaseErrorIsCatchableAsSupersliceError(): void
    {
        $this->assertInstanceOf(SupersliceError::class, new RateLimitError('x'));
        $this->assertInstanceOf(ConnectionError::class, new TimeoutError('x'));
    }
}
