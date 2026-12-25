<?php

namespace Tests\Support;

use PHPUnit\Framework\Assert;

/**
 * PHP scripts of tests/Support running side by side, to do things at the same moment. Nothing here waits longer than LIMIT seconds after
 * the start: then every worker is killed and the test fails with what they wrote.
 */
final class Workers
{
    private const LIMIT = 60;

    /** @var list<resource> */
    private array $processes = [];

    /** @var list<array<int, resource>> */
    private array $pipes = [];

    /** @var list<array{1: string, 2: string}> what each has written: output, errors */
    private array $text = [];

    private float $deadline;

    /** @param list<list<string>> $arguments one list per worker. The environment is inherited: a list of variables would lose the empty ones (DB_PASSWORD). */
    public function __construct(string $script, array $arguments)
    {
        $this->deadline = microtime(true) + self::LIMIT;
        foreach ($arguments as $i => $args) {
            $this->processes[$i] = proc_open([PHP_BINARY, base_path("tests/Support/{$script}"), ...$args], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $this->pipes[$i], base_path());
            stream_set_blocking($this->pipes[$i][1], false);
            stream_set_blocking($this->pipes[$i][2], false);
            $this->text[$i] = [1 => '', 2 => ''];
        }
    }

    public function __destruct()
    {
        $this->kill();
    }

    public function send(int $worker, string $line): void
    {
        fwrite($this->pipes[$worker][0], $line."\n");
    }

    /** Wait until every worker has written "ready" as its first line. */
    public function ready(): void
    {
        $this->wait(fn (int $i) => str_starts_with($this->text[$i][1], "ready\n"));
        foreach ($this->text as $i => $text) {
            str_starts_with($text[1], "ready\n") || $this->fail("Worker {$i} did not get ready.");
        }
    }

    /** Fails when a worker has ended already. */
    public function assertRunning(): void
    {
        foreach ($this->processes as $i => $process) {
            proc_get_status($process)['running'] || $this->fail("Worker {$i} did not wait for the lock.");
        }
    }

    /** @return list<string> what each wrote after "ready"; a worker that ended with an error fails the test */
    public function finish(): array
    {
        $this->wait(fn () => false);
        foreach ($this->processes as $i => $process) {
            while (($status = proc_get_status($process))['running']) {
                microtime(true) < $this->deadline || $this->fail("Worker {$i} does not end.");
                usleep(5_000);
            }
            $status['exitcode'] === 0 || $this->fail("Worker {$i} ended with {$status['exitcode']}.");
        }

        return array_map(fn (array $text) => trim((string) preg_replace('/^ready\n/', '', $text[1])), $this->text);
    }

    /** Reads what the workers write until $done says so for each of them, or it has closed its output. */
    private function wait(callable $done): void
    {
        while (true) {
            $open = [];
            foreach ($this->pipes as $i => $pipes) {
                foreach ([1, 2] as $n) {
                    $this->text[$i][$n] .= stream_get_contents($pipes[$n]);
                    if (! $done($i) && ! feof($pipes[$n])) {
                        $open[] = $pipes[$n];
                    }
                }
            }
            if ($open === []) {
                return;
            }
            microtime(true) < $this->deadline || $this->fail('The workers are not finished after '.self::LIMIT.' seconds.');
            $none = null;
            stream_select($open, $none, $none, 0, 200_000);
        }
    }

    private function fail(string $why): never
    {
        $this->kill();
        foreach ($this->text as $i => $text) {
            $why .= "\n--- worker {$i}\n".mb_substr($text[1].$text[2], 0, 3000);
        }
        Assert::fail($why);
    }

    private function kill(): void
    {
        foreach ($this->processes as $process) {
            if (proc_get_status($process)['running']) {
                proc_terminate($process, 9);
            }
        }
    }
}
