<?php

declare(strict_types=1);

namespace Superslice\Tests;

/** Runs `php -S` with mock-router.php and lets a test queue replies and read back requests. */
final class MockServer
{
    private mixed $proc;
    public readonly string $dir;
    public readonly string $url;

    public function __construct()
    {
        $this->dir = sys_get_temp_dir() . '/superslice-mock-' . bin2hex(random_bytes(6));
        mkdir($this->dir);
        $this->reset();
        $sock = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
        $port = (int) explode(':', stream_socket_get_name($sock, false))[1];
        fclose($sock);
        $cmd = [PHP_BINARY, '-d', 'enable_post_data_reading=0', '-S', "127.0.0.1:$port", __DIR__ . '/mock-router.php'];
        $this->proc = proc_open($cmd, [['pipe', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']], $pipes, null, ['MOCK_DIR' => $this->dir, 'PATH' => getenv('PATH')]);
        $this->url = "http://127.0.0.1:$port";
        for ($i = 0; $i < 100; $i++) {
            if (@fsockopen('127.0.0.1', $port)) {
                return;
            }
            usleep(50_000);
        }
        throw new \RuntimeException('mock server did not start');
    }

    public function reset(): void
    {
        file_put_contents($this->dir . '/queue.json', '[]');
        file_put_contents($this->dir . '/log.jsonl', '');
    }

    /** @param array<string, string> $headers */
    public function queue(int $status, mixed $body = null, array $headers = []): void
    {
        $q = json_decode(file_get_contents($this->dir . '/queue.json'), true);
        $isProblem = $status >= 400 && is_array($body);
        $q[] = [$status, $headers + ['Content-Type' => $isProblem ? 'application/problem+json' : 'application/json'], is_string($body) || $body === null ? (string) $body : json_encode($body)];
        file_put_contents($this->dir . '/queue.json', json_encode($q));
    }

    /** @return list<array{method: string, uri: string, headers: array<string, string>, body: string}> */
    public function requests(): array
    {
        $out = [];
        foreach (array_filter(explode("\n", file_get_contents($this->dir . '/log.jsonl'))) as $line) {
            $r = json_decode($line, true);
            $r['body'] = base64_decode($r['body']);
            $out[] = $r;
        }
        return $out;
    }

    public function __destruct()
    {
        if (is_resource($this->proc)) {
            proc_terminate($this->proc);
            proc_close($this->proc);
        }
        array_map('unlink', glob($this->dir . '/*') ?: []);
        @rmdir($this->dir);
    }
}
