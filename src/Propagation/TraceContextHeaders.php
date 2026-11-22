<?php

declare(strict_types=1);

namespace Waffle\Commons\TelemetryOtel\Propagation;

use OpenTelemetry\API\Trace\Propagation\TraceContextPropagator;
use OpenTelemetry\API\Trace\SpanContextInterface as OtelSpanContextInterface;
use OpenTelemetry\API\Trace\TraceFlags;

use function sprintf;

/**
 * The one W3C Trace Context serialiser of this adapter, used by both
 * {@see W3CTraceContextPropagator::inject()} and `OtelSpanContext::toTraceparent()`.
 * It emits exactly what OTel's TraceContextPropagator::inject() emits (the parser
 * {@see W3CTraceContextPropagator::extract()} delegates to): version `00`, only the
 * defined flag bits, and `tracestate` from OTel's TraceState, omitted when empty.
 * OTel's inject takes an untyped by-reference carrier, so the format is reproduced
 * here and pinned against that propagator byte for byte by the test suite.
 *
 * @internal
 */
final readonly class TraceContextHeaders
{
    private const int SUPPORTED_FLAGS = TraceFlags::SAMPLED | TraceFlags::RANDOM;

    /** The `traceparent` value; an invalid context keeps its all-zero ids. */
    public static function traceparent(OtelSpanContextInterface $context): string
    {
        return sprintf(
            '00-%s-%s-%02x',
            $context->getTraceId(),
            $context->getSpanId(),
            $context->getTraceFlags() & self::SUPPORTED_FLAGS,
        );
    }

    /**
     * @return array<string, string> `traceparent` and, when non-empty, `tracestate`; empty for an invalid context
     */
    public static function of(OtelSpanContextInterface $context): array
    {
        if (!$context->isValid()) {
            return [];
        }

        $headers = [TraceContextPropagator::TRACEPARENT => self::traceparent($context)];
        $state = (string) $context->getTraceState();
        if ($state !== '') {
            $headers[TraceContextPropagator::TRACESTATE] = $state;
        }

        return $headers;
    }
}
