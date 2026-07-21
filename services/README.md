# CanvasCue Services

This directory contains service code that must remain isolated from the Laravel application runtime.

Planned services:

- `renderer/`: Node.js, TypeScript, and Playwright worker for thumbnails, screenshots, and compatibility checks.
- `browser-extension/`: later Manifest V3 extension for authenticated/private/incompatible websites.

The renderer must not receive database credentials or unrestricted internal network access.
