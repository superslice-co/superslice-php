<?php

declare(strict_types=1);

namespace Superslice;

use Superslice\Resources\Engines;
use Superslice\Resources\Models;
use Superslice\Resources\Presets;
use Superslice\Resources\Pricing;
use Superslice\Resources\Slicers;
use Superslice\Resources\Slices;
use Superslice\Resources\Webhooks;

/**
 * Client for the Superslice API.
 *
 * ```php
 * $client = new Superslice\Client(['api_key' => 'sk_...']);
 * $slice = $client->slices->create([...]);
 * ```
 *
 * Options: `api_key` (default: the SUPERSLICE_API_KEY environment variable),
 * `base_url` (default https://api.superslice.co), `timeout` in seconds
 * (default 60), `max_retries` (default 2).
 *
 */
final class Client
{
    public const VERSION = '1.1.2';
    public const DEFAULT_BASE_URL = 'https://api.superslice.co';

    public readonly Slices $slices;
    public readonly Models $models;
    public readonly Engines $engines;
    public readonly Presets $presets;
    public readonly Pricing $pricing;
    public readonly Slicers $slicers;
    public readonly Webhooks $webhooks;

    private string $apiKey;
    private string $baseUrl;
    private float $timeout;
    private int $maxRetries;
    /** @var callable(float): void */
    private $sleep;

    /**
     * @param array{api_key?: string, base_url?: string, timeout?: int|float, max_retries?: int, sleep?: callable(float): void} $options
     *        `sleep` replaces the retry/poll delay function (seconds), meant for tests.
     */
    public function __construct(array $options = [])
    {
        $key = $options['api_key'] ?? getenv('SUPERSLICE_API_KEY');
        if (!is_string($key) || $key === '') {
            throw new \InvalidArgumentException(
                'No API key. Pass [\'api_key\' => ...] or set the SUPERSLICE_API_KEY environment variable.'
            );
        }
        $this->apiKey = $key;
        $this->baseUrl = rtrim($options['base_url'] ?? self::DEFAULT_BASE_URL, '/');
        $this->timeout = (float) ($options['timeout'] ?? 60);
        $this->maxRetries = (int) ($options['max_retries'] ?? 2);
        $this->sleep = $options['sleep'] ?? static function (float $s): void {
            usleep((int) round($s * 1_000_000));
        };

        $this->slices = new Slices($this);
        $this->models = new Models($this);
        $this->engines = new Engines($this);
        $this->presets = new Presets($this);
        $this->pricing = new Pricing($this);
        $this->slicers = new Slicers($this);
        $this->webhooks = new Webhooks();
    }

    /** @internal */
    public function sleep(float $seconds): void
    {
        ($this->sleep)($seconds);
    }

    /**
     * Send a request and return the decoded JSON body (null for an empty body).
     *
     * @internal
     * @param array<string, scalar|null> $query
     * @param array<string, string> $headers
     * @param string|null $body Raw body; pair it with a content-type header
     * @param bool $retry Whether the request is safe to repeat
     * @return mixed
     */
    public function request(
        string $method,
        string $path,
        array $query = [],
        ?string $body = null,
        array $headers = [],
        bool $retry = true,
    ): mixed {
        $url = $this->baseUrl . $path;
        $query = array_filter($query, static fn ($v) => $v !== null);
        if ($query) {
            $url .= '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        }
        $headers = ['Authorization' => 'Bearer ' . $this->apiKey, 'User-Agent' => 'superslice-php/' . self::VERSION, 'Accept' => 'application/json'] + $headers;
        $lines = [];
        foreach ($headers as $k => $v) {
            $lines[] = "$k: $v";
        }

        $attempts = $retry ? $this->maxRetries : 0;
        for ($attempt = 0;; $attempt++) {
            try {
                [$status, $respHeaders, $raw] = $this->send($method, $url, $lines, $body);
            } catch (ConnectionError $e) {
                if ($attempt >= $attempts) {
                    throw $e;
                }
                $this->sleep(0.5 * (2 ** $attempt));
                continue;
            }

            if ($status >= 200 && $status < 300) {
                if ($raw === '') {
                    return null;
                }
                try {
                    return json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
                } catch (\JsonException $e) {
                    throw new ServerError('Invalid JSON in a successful response', $status, null, null, null, null, $raw, $e);
                }
            }

            $retryAfter = isset($respHeaders['retry-after']) && is_numeric($respHeaders['retry-after'])
                ? (int) $respHeaders['retry-after'] : null;
            if ($attempt < $attempts && ($status === 429 || $status >= 500)) {
                $this->sleep($status === 429 ? (float) ($retryAfter ?? 1) : 0.5 * (2 ** $attempt));
                continue;
            }
            throw self::errorFor($status, $raw, $retryAfter);
        }
    }

    /**
     * @param list<string> $headerLines
     * @return array{0: int, 1: array<string, string>, 2: string}
     */
    private function send(string $method, string $url, array $headerLines, ?string $body): array
    {
        $ch = curl_init($url);
        $respHeaders = [];
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headerLines,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT_MS => (int) round($this->timeout * 1000),
            CURLOPT_CONNECTTIMEOUT_MS => (int) round(min($this->timeout, 30) * 1000),
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$respHeaders): int {
                if (str_contains($line, ':')) {
                    [$k, $v] = explode(':', $line, 2);
                    $respHeaders[strtolower(trim($k))] = trim($v);
                }
                return strlen($line);
            },
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
        $raw = curl_exec($ch);
        $errno = curl_errno($ch);
        $error = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);

        if ($raw === false) {
            throw $errno === CURLE_OPERATION_TIMEDOUT
                ? new TimeoutError("Request timed out: $error")
                : new ConnectionError("Could not reach the API: $error");
        }
        return [$status, $respHeaders, (string) $raw];
    }

    private static function errorFor(int $status, string $raw, ?int $retryAfter): SupersliceError
    {
        $problem = json_decode($raw, true);
        $isProblem = is_array($problem);
        $title = $isProblem && isset($problem['title']) ? (string) $problem['title'] : "HTTP $status";
        $code = $isProblem && isset($problem['code']) ? (string) $problem['code'] : null;
        $errors = $isProblem && isset($problem['errors']) && is_array($problem['errors']) ? $problem['errors'] : null;
        $class = match (true) {
            $status === 400, $status === 413 => InvalidRequestError::class,
            $status === 401 => AuthenticationError::class,
            $status === 402 => PlanLimitError::class,
            $status === 403 => PermissionError::class,
            $status === 404 => NotFoundError::class,
            $status === 409 => ConflictError::class,
            $status === 410 => RetiredError::class,
            $status === 429 => RateLimitError::class,
            $status >= 500 => ServerError::class,
            default => SupersliceError::class,
        };
        return new $class($title, $status, $code, $title, $errors, $retryAfter, $isProblem ? $problem : $raw);
    }

    /**
     * Build a multipart/form-data body.
     *
     * @internal
     * @param list<array{name: string, contents: string, filename?: string, type?: string}> $parts
     * @return array{0: string, 1: string} body and content-type header value
     */
    public static function multipart(array $parts): array
    {
        // The whole body is built in memory, which is fine because the API caps uploads at 95 MB.
        $boundary = 'superslice' . bin2hex(random_bytes(12));
        $body = '';
        foreach ($parts as $p) {
            $disp = 'form-data; name="' . addcslashes($p['name'], "\"\\\r\n") . '"';
            if (isset($p['filename'])) {
                $disp .= '; filename="' . addcslashes($p['filename'], "\"\\\r\n") . '"';
            }
            $body .= "--$boundary\r\nContent-Disposition: $disp\r\n";
            if (isset($p['type'])) {
                $body .= "Content-Type: {$p['type']}\r\n";
            }
            $body .= "\r\n{$p['contents']}\r\n";
        }
        $body .= "--$boundary--\r\n";
        return [$body, "multipart/form-data; boundary=$boundary"];
    }

    /**
     * Read a file argument: a path, an open stream, or ['contents' => string, 'filename' => string].
     *
     * @internal
     * @param string|resource|array{contents: string, filename?: string} $file
     * @return array{contents: string, filename: string}
     */
    public static function readFile(mixed $file): array
    {
        if (is_array($file)) {
            if (!isset($file['contents']) || !is_string($file['contents'])) {
                throw new \InvalidArgumentException("A file array needs a string 'contents'.");
            }
            return ['contents' => $file['contents'], 'filename' => $file['filename'] ?? 'upload'];
        }
        if (is_resource($file)) {
            $uri = stream_get_meta_data($file)['uri'] ?? '';
            $contents = stream_get_contents($file);
            if ($contents === false) {
                throw new \InvalidArgumentException('Could not read the stream.');
            }
            return ['contents' => $contents, 'filename' => $uri !== '' ? basename($uri) : 'upload'];
        }
        if (is_string($file) && is_file($file)) {
            $contents = file_get_contents($file);
            if ($contents === false) {
                throw new \InvalidArgumentException("Could not read $file.");
            }
            return ['contents' => $contents, 'filename' => basename($file)];
        }
        throw new \InvalidArgumentException('file must be an existing path, an open stream, or [\'contents\' => ..., \'filename\' => ...].');
    }
}
