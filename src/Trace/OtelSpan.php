<?php

declare(strict_types=1);

namespace Waffle\Commons\TelemetryOtel\Trace;

use IgorPhp\IgorBundle\Attribute\WorkerSafe;
use OpenTelemetry\API\Trace\SpanInterface as OtelSpanInterface;
use OpenTelemetry\API\Trace\StatusCode;
use OpenTelemetry\Context\ScopeInterface;
use Throwable;
use Waffle\Commons\Contracts\Telemetry\Enum\SpanStatus;
use Waffle\Commons\Contracts\Telemetry\SpanContextInterface;
use Waffle\Commons\Contracts\Telemetry\SpanInterface;

/**
 * Adapts an OpenTelemetry span (plus its active scope) to the Waffle
 * {@see SpanInterface}. {@see self::end()} detaches the scope, then ends the span; further calls do nothing
 * (D-158), since OTel reports a second detach of the same scope.
 */
final class OtelSpan implements SpanInterface
{
    #[WorkerSafe(
        reason: 'per-span wrapper built by OtelTracer::startSpan for one operation; it records that its own span has ended',
    )]
    private bool $ended = false;

    public function __construct(
        private readonly OtelSpanInterface $span,
        private readonly ScopeInterface $scope,
    ) {}

    #[\Override]
    #[WorkerSafe(
        reason: 'per-span wrapper built by OtelTracer::startSpan for one operation; writing to its own SDK span is its purpose',
    )]
    public function setAttribute(string $key, string|int|float|bool $value): void
    {
        if ($key !== '') {
            $this->span->setAttribute($key, $value);
        }
    }

    #[\Override]
    public function recordException(Throwable $exception): void
    {
        $this->span->recordException($exception);
    }

    #[\Override]
    #[WorkerSafe(
        reason: 'per-span wrapper built by OtelTracer::startSpan for one operation; writing to its own SDK span is its purpose',
    )]
    public function setStatus(SpanStatus $status): void
    {
        $this->span->setStatus(match ($status) {
            SpanStatus::Ok => StatusCode::STATUS_OK,
            SpanStatus::Error => StatusCode::STATUS_ERROR,
            SpanStatus::Unset => StatusCode::STATUS_UNSET,
        });
    }

    #[\Override]
    public function context(): SpanContextInterface
    {
        return new OtelSpanContext($this->span->getContext());
    }

    #[\Override]
    public function end(): void
    {
        if ($this->ended) {
            return;
        }

        $this->ended = true;
        $this->scope->detach();
        $this->span->end();
    }
}
