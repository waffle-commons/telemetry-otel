# Changelog — waffle-commons/telemetry-otel

All notable changes to this component are documented in this file.
The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and the project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).
Released in lockstep with the Waffle Commons umbrella tag.

## [Unreleased]

### Security
- S-B1-02 (MEDIUM, queue).
- S-B1-07 (LOW, queue).
- S-B1-08 (LOW, queue).
- S-A03-04 (LOW, telemetry-otel).
- Dependencies: `symfony/http-client` `~8.1.15 || ^8.2.2`, the first releases without the published advisories (CVE-2026-133750, CVE-2026-133757, CVE-2026-133758, CVE-2026-134792, and the ten of December 2026: CVE-2026-149624, -149625, -149626, -149634, -149651, -149652, -151737, -151740, -151741 and -151745), so a project can no longer resolve an affected version. 8.2.0 and 8.2.1 are affected too, which the constraint excludes.
- Second audit, S-A03-01 (MEDIUM, skeleton).

### Fixed
- `OtelSpan::end()` does nothing when called again: it no longer detaches its scope a second time, which OTel's debug scope reports as an error (D-158).
- M-api-async-11: `W3CTraceContextPropagator::inject()` and `OtelSpanContext::toTraceparent()` share one serialiser that matches OTel's `TraceContextPropagator` byte for byte (reserved trace-flag bits are now cleared, as the W3C spec requires), pinned by a test against fixed trace and span ids. Two further wire changes: a foreign span context that claims to be valid but carries malformed ids now writes no header, and an invalid or over-limit foreign `tracestate` is dropped whole (OTel logs a warning).

### Changed
- `OtelTracer` implements `ResettableInterface`: `reset()` detaches the scopes still attached in OTel's process-wide context storage, so a span a request left active never parents the next request's spans (D-157). Register the tracer where the kernel resets services between requests.
- **Breaking:** requires PHP `^8.5.14` (was `^8.5`), the security release of December 2026.
- CI: TruffleHog v3.100.1 (pinned with its `version:` input), igor-php 0.11.0 (pinned for every step of the igor job), Composer 2.11.2 and the Codecov CLI v11.3.2, each a fixed release.
- Development dependencies: PHPUnit 12.5.45, psalm 6.21.4, igor-php `^0.11.0` and mago `^1.61`. `phpunit.xml` drops `cacheResult`, the PHPUnit 12.5 default.
- `composer igor` runs `scripts/igor-pinned.sh`: igor-php 0.11.0, the release pinned there, kept in `vendor/` after its first download.
- `composer mago` runs `scripts/mago-pinned.sh`: Mago 1.61.0, the release pinned there, checked against its SHA-256 before it runs, kept in `vendor/` after its first download.
- `igor.json`: `Psr\` is back among the safe namespaces, which igor's own defaults include.

## [0.1.0-beta7] — 2026-11

### Changed
- Lockstep version bump with the Beta-7 wave. No behavioural changes in this component since `0.1.0-beta6`. Development only: the toolchain moved to mago 1.59, psalm 6.20 and igor-php 0.10.1, and `phpunit.xml` now validates against the installed PHPUnit schema.
- igor-php 0.9.7's new findings on `OtelSpan::setAttribute()`, `OtelSpan::setStatus()` and `OtelTracer::startSpan()` are adjudicated with a method-level `#[WorkerSafe]` stating why nothing survives the request; the `mago guard` perimeter permits `IgorPhp\IgorBundle\Attribute\**` (development metadata). No behavioural change.

## [0.1.0-beta6] — 2026-09

**Theme: documentation.**

### Fixed
- README corrected: no class here implements `ResettableInterface`; the adapters are stateless `final readonly` wrappers over the OTel SDK's own context stack.

### Documentation
- The README now links into the central Diátaxis documentation tree (DOC-02).

## [0.1.0-beta5] — 2026-07-08

**Theme: OpenTelemetry SDK bridge (AXE 5 / RFC-005).**

### Added
- `Trace\OtelTracer`, `Trace\OtelSpan`, `Trace\OtelSpanContext` — adapt the OpenTelemetry PHP SDK to the
  framework `Contracts\Telemetry\TracerInterface` / `SpanInterface` / `SpanContextInterface`; the SDK owns the
  active-context stack so the adapters carry no per-request worker state (OBS-01).
- `Propagation\W3CTraceContextPropagator` — injects / extracts `traceparent` + `tracestate` for distributed
  tracing across services (OBS-01).
- `Factory\OtelTracerFactory` — assembles a tracer from any `SpanExporterInterface` (plus a console JSON
  exporter for local inspection), isolating every `OpenTelemetry\SDK\*` symbol in this adapter.

### Notes
- The **only** Waffle package permitted to require `open-telemetry/*`; `mago guard` allows the SDK here and
  nowhere else.
