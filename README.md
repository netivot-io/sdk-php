# Netivot PHP SDK (`netivot/sdk`)

Official PHP 8.2+ client SDK for the [Netivot Saga Execution Coordinator](https://github.com/netivot-io/netivot).

## Features

- Strict PHP 8.2+ typed models (`ExecutionSnapshot`, `ExecutionDetails`, `ExecutionStatus`, `Tenant`, `WorkflowSummary`)
- Built-in `CurlTransport` + swappable `HttpTransportInterface` for testing/custom HTTP clients
- Automatic `Idempotency-Key` & `X-Correlation-Id` UUIDv4 generation (reused across retries)
- Configurable retry/backoff (`maxAttempts`, `baseDelayMs`, `maxDelayMs`)
- Multi-tenant (`X-Tenant-Id`), Bearer JWT, and W3C `traceparent` propagation

## Installation

Add the VCS repository in `composer.json` or install via Composer:

```bash
composer require netivot/sdk
```

## Quick Start

```php
<?php

declare(strict_types=1);

require __DIR__ . '/vendor/autoload.php';

use Netivot\Sdk\NetivotClient;

$client = new NetivotClient(
    baseUrl: 'http://localhost:8080',
    tenantId: 'default',
    bearerToken: getenv('NETIVOT_JWT') ?: null,
    timeoutSeconds: 15.0,
    maxAttempts: 3,
);

// 1. Start a saga execution
$started = $client->startExecution('pix-cashout', [
    'amount' => 250.0,
    'pix_key' => 'user@example.com',
], correlationId: 'corr-demo-001');

echo "Started: {$started->executionId} ({$started->status->value})\n";

// 2. Resume async step
$completed = $client->resumeExecution(
    correlationId: $started->correlationId,
    event: 'SPI_CONFIRMED',
    data: ['end_to_end_id' => 'E2E-001'],
);

echo "Completed: {$completed->status->value} at {$completed->currentState}\n";
```

## Running Tests

```bash
composer install
vendor/bin/phpunit
```
