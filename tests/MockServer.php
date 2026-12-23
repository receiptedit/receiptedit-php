<?php

declare(strict_types=1);

namespace ReceiptEdit\Tests;

/**
 * Runs `php -S` with tests/router.php on a free local port.
 */
final class MockServer
{
    public readonly string $url;
    private readonly string $dir;
    /** @var resource */
    private $process;

    public function __construct()
    {
        $this->dir = sys_get_temp_dir() . '/receiptedit-php-mock-' . bin2hex(random_bytes(6));
        mkdir($this->dir, 0700, true);

        $probe = stream_socket_server('tcp://127.0.0.1:0');
        if ($probe === false) {
            throw new \RuntimeException('No free port');
        }
        $name = (string) stream_socket_get_name($probe, false);
        fclose($probe);
        $port = (int) substr($name, strrpos($name, ':') + 1);
        $this->url = 'http://127.0.0.1:' . $port;

        $env = getenv();
        $env['RECEIPTEDIT_MOCK_DIR'] = $this->dir;
        unset($env['PHP_CLI_SERVER_WORKERS']);
        $process = proc_open(
            [PHP_BINARY, '-S', '127.0.0.1:' . $port, __DIR__ . '/router.php'],
            [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
            $pipes,
            null,
            $env,
        );
        if (!is_resource($process)) {
            throw new \RuntimeException('Could not start php -S');
        }
        $this->process = $process;

        for ($i = 0; $i < 100; $i++) {
            $socket = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.1);
            if ($socket !== false) {
                fclose($socket);
                return;
            }
            usleep(50000);
        }
        throw new \RuntimeException('php -S did not start');
    }

    /**
     * Sets the answers for the next requests and clears the record.
     *
     * @param list<array<string, mixed>> $steps Each: status, and json or raw (bytes), and optional headers.
     */
    public function reset(array $steps): void
    {
        foreach ($steps as $i => $step) {
            if (array_key_exists('raw', $step)) {
                $steps[$i]['raw'] = base64_encode($step['raw']);
            }
        }
        file_put_contents($this->dir . '/script.json', json_encode($steps));
        file_put_contents($this->dir . '/seen.json', '[]');
    }

    /**
     * @return list<array{method: string, path: string, headers: array<string, string>, body: string}>
     */
    public function seen(): array
    {
        $seen = json_decode((string) file_get_contents($this->dir . '/seen.json'), true);
        foreach ($seen as $i => $request) {
            $seen[$i]['body'] = base64_decode($request['body']);
        }
        return $seen;
    }

    public function stop(): void
    {
        proc_terminate($this->process);
        proc_close($this->process);
        foreach (['script.json', 'seen.json'] as $file) {
            @unlink($this->dir . '/' . $file);
        }
        @rmdir($this->dir);
    }
}
