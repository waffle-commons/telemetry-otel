<?php

declare(strict_types=1);

namespace Waffle\Commons\TelemetryOtel\Propagation;

use OpenTelemetry\API\Trace\Propagation\TraceContextPropagator;
use OpenTelemetry\API\Trace\Span as OtelSpanFacade;
use OpenTelemetry\API\Trace\SpanContext;
use OpenTelemetry\API\Trace\TraceState;
use OpenTelemetry\Context\Propagation\ArrayAccessGetterSetter;
use Waffle\Commons\Contracts\Telemetry\SpanContextInterface;
use Waffle\Commons\Contracts\Telemetry\TextMapPropagatorInterface;
use Waffle\Commons\TelemetryOtel\Trace\OtelSpanContext;

/**
 * W3C Trace Context propagator. `extract()` goes through OTel's audited
 * TraceContextPropagator, which parses and validates. `inject()` rebuilds an OTel
 * span context from the Waffle one (OTel validates the ids, flags and `tracestate`)
 * and writes it through {@see TraceContextHeaders}, the one serialiser, whose output
 * is pinned byte for byte to OTel's propagator by the wire-format test.
 */
final readonly class W3CTraceContextPropagator implements TextMapPropagatorInterface
{
    /**
     * @param array<string, string> $carrier
     * @param-out array<string, string> $carrier
     */
    #[\Override]
    public function inject(SpanContextInterface $context, array &$carrier): void
    {
        if (!$context->isValid()) {
            return;
        }

        $state = $context->traceState();
        $otelContext = SpanContext::create(
            $context->traceId(),
            $context->spanId(),
            $context->traceFlags(),
            $state === '' ? null : new TraceState($state),
        );

        foreach (TraceContextHeaders::of($otelContext) as $field => $value) {
            $carrier[$field] = $value;
        }
    }

    /**
     * @param array<string, string> $carrier
     */
    #[\Override]
    public function extract(array $carrier): ?SpanContextInterface
    {
        $otelContext = TraceContextPropagator::getInstance()->extract($carrier, ArrayAccessGetterSetter::getInstance());
        $spanContext = OtelSpanFacade::fromContext($otelContext)->getContext();

        return $spanContext->isValid() ? new OtelSpanContext($spanContext) : null;
    }
}
