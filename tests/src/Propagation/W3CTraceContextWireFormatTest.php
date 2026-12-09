<?php

declare(strict_types=1);

namespace WaffleTests\Commons\TelemetryOtel\Propagation;

use OpenTelemetry\API\Trace\Propagation\TraceContextPropagator;
use OpenTelemetry\API\Trace\Span as OtelSpanFacade;
use OpenTelemetry\API\Trace\SpanContext;
use OpenTelemetry\API\Trace\TraceState;
use OpenTelemetry\Context\Context;
use OpenTelemetry\Context\Propagation\ArrayAccessGetterSetter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Waffle\Commons\Contracts\Telemetry\SpanContextInterface;
use Waffle\Commons\TelemetryOtel\Propagation\TraceContextHeaders;
use Waffle\Commons\TelemetryOtel\Propagation\W3CTraceContextPropagator;
use Waffle\Commons\TelemetryOtel\Trace\OtelSpanContext;
use WaffleTests\Commons\TelemetryOtel\AbstractTestCase;

use function sprintf;

/**
 * Pins the exact `traceparent` / `tracestate` bytes the propagator writes for fixed
 * trace and span ids, and checks that inject and `toTraceparent()` agree with the
 * OpenTelemetry propagator that `extract()` already uses.
 */
#[CoversClass(W3CTraceContextPropagator::class)]
#[CoversClass(OtelSpanContext::class)]
#[CoversClass(TraceContextHeaders::class)]
final class W3CTraceContextWireFormatTest extends AbstractTestCase
{
    private const string TRACE_ID = '4bf92f3577b34da6a3ce929d0e0e4736';
    private const string SPAN_ID = '00f067aa0ba902b7';
    private const string STATE = 'congo=t61rcWkgMzE,rojo=00f067aa0ba902b7';

    /**
     * @return iterable<string, array{int, string, string}>
     */
    public static function wireCases(): iterable
    {
        yield 'not sampled, no state' => [
            0x00,
            '',
            '00-4bf92f3577b34da6a3ce929d0e0e4736-00f067aa0ba902b7-00',
        ];
        yield 'sampled, no state' => [
            0x01,
            '',
            '00-4bf92f3577b34da6a3ce929d0e0e4736-00f067aa0ba902b7-01',
        ];
        yield 'random flag, with state' => [
            0x02,
            self::STATE,
            '00-4bf92f3577b34da6a3ce929d0e0e4736-00f067aa0ba902b7-02',
        ];
        yield 'sampled and random, with state' => [
            0x03,
            self::STATE,
            '00-4bf92f3577b34da6a3ce929d0e0e4736-00f067aa0ba902b7-03',
        ];
    }

    #[DataProvider('wireCases')]
    public function testInjectWritesTheExactWireBytesForAnOtelContext(int $flags, string $state, string $expected): void
    {
        $context = new OtelSpanContext(SpanContext::create(
            self::TRACE_ID,
            self::SPAN_ID,
            $flags,
            $state === '' ? null : new TraceState($state),
        ));

        $carrier = [];
        new W3CTraceContextPropagator()->inject($context, $carrier);

        static::assertSame($this->expectedCarrier($expected, $state), $carrier);
        static::assertSame($expected, $context->toTraceparent());
    }

    #[DataProvider('wireCases')]
    public function testInjectWritesTheExactWireBytesForAForeignContext(
        int $flags,
        string $state,
        string $expected,
    ): void {
        $carrier = [];
        new W3CTraceContextPropagator()->inject($this->foreignContext($flags, $state), $carrier);

        static::assertSame($this->expectedCarrier($expected, $state), $carrier);
    }

    #[DataProvider('wireCases')]
    public function testInjectMatchesTheOtelPropagator(int $flags, string $state, string $expected): void
    {
        $otel = SpanContext::create(
            self::TRACE_ID,
            self::SPAN_ID,
            $flags,
            $state === '' ? null : new TraceState($state),
        );
        $reference = [];
        TraceContextPropagator::getInstance()->inject(
            $reference,
            ArrayAccessGetterSetter::getInstance(),
            Context::getRoot()->withContextValue(OtelSpanFacade::wrap($otel)),
        );

        $carrier = [];
        new W3CTraceContextPropagator()->inject(new OtelSpanContext($otel), $carrier);

        static::assertSame($this->expectedCarrier($expected, $state), $reference);
        static::assertSame($reference, $carrier);
    }

    public function testReservedFlagBitsAreMaskedLikeTheOtelPropagator(): void
    {
        // A reserved flag bit (0x04) set on the context: the outbound header carries only the
        // defined flags, as OTel's inject (and its extract) do.
        $expected = ['traceparent' => '00-4bf92f3577b34da6a3ce929d0e0e4736-00f067aa0ba902b7-01'];
        $otel = new OtelSpanContext(SpanContext::create(self::TRACE_ID, self::SPAN_ID, 0x05));

        $carrier = [];
        new W3CTraceContextPropagator()->inject($otel, $carrier);
        static::assertSame($expected, $carrier);
        static::assertSame($expected['traceparent'], $otel->toTraceparent());

        $carrier = [];
        new W3CTraceContextPropagator()->inject($this->foreignContext(0x05, ''), $carrier);
        static::assertSame($expected, $carrier);
    }

    public function testAnInvalidForeignContextWritesNothing(): void
    {
        $carrier = [];
        new W3CTraceContextPropagator()->inject($this->foreignContext(0x01, '', false), $carrier);

        static::assertSame([], $carrier);
    }

    public function testAForeignContextWithMalformedIdsWritesNothing(): void
    {
        // The foreign context claims to be valid, but OTel's id validation rejects the trace id:
        // no malformed traceparent reaches the wire.
        $foreign = new readonly class implements SpanContextInterface {
            #[\Override]
            public function traceId(): string
            {
                return 'not-a-trace-id';
            }

            #[\Override]
            public function spanId(): string
            {
                return '00f067aa0ba902b7';
            }

            #[\Override]
            public function traceFlags(): int
            {
                return 0x01;
            }

            #[\Override]
            public function traceState(): string
            {
                return 'congo=t61rcWkgMzE';
            }

            #[\Override]
            public function isValid(): bool
            {
                return true;
            }

            #[\Override]
            public function toTraceparent(): string
            {
                return '00-not-a-trace-id-00f067aa0ba902b7-01';
            }
        };

        $carrier = [];
        new W3CTraceContextPropagator()->inject($foreign, $carrier);

        static::assertSame([], $carrier);
    }

    /**
     * @return array<string, string>
     */
    private function expectedCarrier(string $traceparent, string $state): array
    {
        return (
            $state === '' ? ['traceparent' => $traceparent] : ['traceparent' => $traceparent, 'tracestate' => $state]
        );
    }

    private function foreignContext(int $flags, string $state, bool $valid = true): SpanContextInterface
    {
        return new readonly class(self::TRACE_ID, self::SPAN_ID, $flags, $state, $valid) implements
            SpanContextInterface {
            public function __construct(
                private string $trace,
                private string $span,
                private int $flags,
                private string $state,
                private bool $valid,
            ) {}

            #[\Override]
            public function traceId(): string
            {
                return $this->trace;
            }

            #[\Override]
            public function spanId(): string
            {
                return $this->span;
            }

            #[\Override]
            public function traceFlags(): int
            {
                return $this->flags;
            }

            #[\Override]
            public function traceState(): string
            {
                return $this->state;
            }

            #[\Override]
            public function isValid(): bool
            {
                return $this->valid;
            }

            #[\Override]
            public function toTraceparent(): string
            {
                return sprintf('00-%s-%s-%02x', $this->trace, $this->span, $this->flags);
            }
        };
    }
}
