<?php

declare(strict_types=1);

namespace Netivot\Sdk;

use Closure;
use InvalidArgumentException;
use Throwable;

final class TaskWorker
{
    private bool $stopped = false;

    /**
     * @param Closure(array<string, mixed>): array<string, mixed> $handler
     * @param (Closure(Throwable): void)|null $onError
     */
    public function __construct(
        private readonly NetivotClient $client,
        private readonly string $queueName,
        private readonly string $workerId,
        private readonly Closure $handler,
        private readonly ?string $tenantId = null,
        private readonly int $leaseMs = 30000,
        private readonly int $pollIntervalMs = 250,
        private readonly int $maxPollIntervalMs = 2000,
        private readonly ?Closure $onError = null,
    ) {
        if (trim($queueName) === '') {
            throw new InvalidArgumentException('queueName must not be blank');
        }
        if (trim($workerId) === '') {
            throw new InvalidArgumentException('workerId must not be blank');
        }
    }

    public function stop(): void
    {
        $this->stopped = true;
    }

    /**
     * Polls and executes a single task if available. Returns true if a task was claimed.
     */
    public function runOnce(): bool
    {
        $polled = $this->client->pollTask($this->queueName, $this->workerId, $this->leaseMs, $this->tenantId);
        if (!($polled['found'] ?? false)) {
            return false;
        }

        $taskId = (string) ($polled['task_id'] ?? '');
        $taskToken = (string) ($polled['task_token'] ?? '');
        $traceparent = isset($polled['traceparent']) ? (string) $polled['traceparent'] : null;

        try {
            $result = ($this->handler)($polled);
        } catch (Throwable $err) {
            try {
                $this->client->failTask($taskId, $taskToken, $err->getMessage(), $this->tenantId, $traceparent);
            } catch (Throwable $failErr) {
                if ($this->onError !== null) {
                    ($this->onError)($failErr);
                }
            }
            return true;
        }

        // Isolated from handler try/catch: network error in completeTask must never call failTask.
        try {
            $this->client->completeTask($taskId, $taskToken, $result, $this->tenantId, $traceparent);
        } catch (Throwable $completeErr) {
            if ($this->onError !== null) {
                ($this->onError)($completeErr);
            }
        }
        return true;
    }

    public function start(): void
    {
        $this->stopped = false;
        $currentBackoffMs = max(10, $this->pollIntervalMs);
        $maxBackoffMs = max($currentBackoffMs, $this->maxPollIntervalMs);

        while (!$this->stopped) {
            try {
                $processed = $this->runOnce();
                if ($processed) {
                    $currentBackoffMs = max(10, $this->pollIntervalMs);
                    continue;
                }
            } catch (Throwable $err) {
                if ($this->onError !== null) {
                    ($this->onError)($err);
                }
            }

            $jitterMs = random_int(0, $currentBackoffMs);
            if ($jitterMs > 0) {
                usleep($jitterMs * 1000);
            }
            $currentBackoffMs = min($maxBackoffMs, $currentBackoffMs * 2);
        }
    }
}
