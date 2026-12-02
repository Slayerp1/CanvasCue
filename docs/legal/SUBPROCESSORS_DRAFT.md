# CanvasCue Subprocessors (DRAFT)

> **DRAFT. NOT LEGAL ADVICE. NOT PUBLISHED.**
>
> A list of the third-party services CanvasCue's code uses or will use (2026-12-02). Providers marked **[to choose]** depend on decisions not yet made (production hosting, email delivery, backup storage).
>
> A lawyer should confirm each provider's data processing agreement and transfer mechanism before this is published.

| Purpose | Provider | Data involved | When it applies | Location |
| --- | --- | --- | --- | --- |
| Hosting (app, database, files, background workers) | **[to choose]**: a VPS or cloud server per ADR-006 | All service data | Always | **[region]** |
| Off-site backup storage | **[to choose]**: encrypted object storage in another region (`CANVASCUE_BACKUPS_DISK`) | Database and file backups, kept 30 days | When backups are enabled | **[region]** |
| Email delivery | **[to choose]**: the SMTP provider in `MAIL_MAILER` / `MAIL_HOST` | Recipient email address and name; notification, reminder and digest content | When emails are sent | **[region]** |
| Error tracking | Sentry (Functional Software, Inc.) | Error details, request path, internal user id. No request bodies, cookies, query strings, emails, names or IPs (stripped by `App\Support\SentryScrubber`) | Only when `SENTRY_LARAVEL_DSN` is set | **[US or EU data region: choose when creating the Sentry project]** |
| Sign in with Google | Google LLC | Name, email address, Google account identifier (OpenID Connect) | Only for users who choose Google sign-in | Global |
| Web fonts | Bunny Fonts (BunnyWay d.o.o.) | Visitor IP address and user agent when fonts load | Every page view | EU. **[Consider self-hosting the fonts to remove this entry.]** |

## Not subprocessors (for clarity)

- **Websites under review:** CanvasCue's servers fetch the public pages that customers choose to review. Those sites receive requests from CanvasCue's servers, but they don't process customer data on CanvasCue's behalf.
- **Customer webhooks:** endpoints a workspace configures receive events because the customer chose to send them there.
- **AI agents connected by customers** (Claude, ChatGPT and others, via personal access tokens) act for the customer.

Keep this list in step with `docs/THIRD_PARTY_SOFTWARE.md`, `.env.example` and the production runbook whenever a service is added or changed.
