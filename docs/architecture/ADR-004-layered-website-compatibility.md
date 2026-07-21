# ADR-004: Layered Website Compatibility

**Status:** Accepted  
**Date:** 2026-07-18

## Context

Some customer websites allow iframe embedding, some block it through CSP or `X-Frame-Options`, and authenticated/private sites cannot be safely accessed by a server-side proxy without careful design.

## Decision

Use compatibility layers in this order:

1. Direct iframe when target headers permit it.
2. Controlled rewriting proxy only after SSRF threat-model approval and tests.
3. Browser extension fallback for authenticated, private, intranet, or incompatible sites.

## Consequences

- The product must show clear unsupported-site diagnostics.
- Proxy mode is not production-ready until network isolation and security fixtures pass.
- Extension work waits until auth, canvas APIs, and anchor contracts are stable.

