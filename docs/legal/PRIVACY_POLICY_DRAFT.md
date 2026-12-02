# CanvasCue Privacy Policy (DRAFT)

> **DRAFT. NOT LEGAL ADVICE. NOT PUBLISHED.**
>
> A first draft written from what CanvasCue's code actually stores and which services it uses (2026-12-02), for a lawyer to review, complete and adapt to the operating company, its location and its customers' jurisdictions (for example GDPR/UK GDPR, CCPA).
>
> Items in **[brackets]** must be filled in or decided. Do not publish this text unchanged.

## 1. Who we are

**[Company name, address, company number]** ("we") operates CanvasCue, a service for reviewing websites, files and designs with pinned comments. Contact: **[privacy contact email]**.

**[If the operator acts as a processor for customer workspaces, say so here. The lawyer should decide controller/processor roles: typically the operator is controller for account data and processor for content customers put into workspaces.]**

## 2. What we collect

**Account holders**
- **Profile:** name, email address and a hashed password. No password is stored if you sign in with Google; we keep your Google account identifier.
- **Settings:** notification preferences and similar settings.
- **Sessions:** the IP address and browser user agent recorded with each session. Sessions expire after **[120 minutes]** of inactivity.

**Workspace content (put in by customers)**
- **Work items:** workspaces, projects, canvases, and the website addresses or files under review.
- **Discussion:** comments, replies, attachments, labels and statuses.
- **Captures:** screenshots of reviewed pages, taken by our servers when a comment is left.
- **Activity history:** who did what in the workspace.

**Guest reviewers (people invited by a link)**
- **Identity:** the name you enter, and your email address if you give it or were invited by email.
- **Your contributions:** comments and approvals.
- **Browser token:** a hashed token stored in a cookie so we recognise your browser on that canvas.

**Product analytics (only if enabled)**
- **Collected:** counts and categories, such as "a comment was created" or "a site could not be framed".
- **Never collected:** comment text, names, email addresses or website addresses.
- **Off by default.** Each workspace can opt out. Events are deleted after **[30 days]**.

**Error reports (only if enabled)**
- **When:** if a server error occurs and error tracking is configured, a report is sent to our error-tracking provider.
- **Contents:** the error, the request path and your internal user id.
- **Excluded:** request bodies, cookies, query strings, email addresses, names and IP addresses are removed before sending.

## 3. How we use it

To provide the service:
- showing canvases and comments to the people allowed to see them;
- sending notifications, reminders and digests you or your workspace asked for;
- keeping the service secure (rate limiting, abuse prevention, error tracking);
- operating backups.

We do not sell personal data or use it for advertising.

**[Lawful bases for each purpose: contract, legitimate interests and consent for optional emails. Lawyer to set.]**

## 4. Websites you review

When you review a website, our servers fetch it to show it in the review, take screenshots and check links. We fetch only public addresses; our systems refuse internal and private network addresses. We do not use your credentials for those sites. For sites that need you to be signed in, the browser extension works in your own browser.

## 5. Who we share it with

- **Other people in your workspace,** according to its access settings.
- **Guests you invite,** who see only what is shared with them. Team-only comments and reviewer email addresses are never shown to guests.
- **Our subprocessors** (`SUBPROCESSORS_DRAFT.md`): hosting, email delivery, error tracking (if enabled), Google (only if you use Google sign-in) and the font provider.
- **Webhooks your workspace configures,** which send comment events to addresses your workspace chooses.
- **Authorities,** where required by law.

## 6. How long we keep it

- **Deleted items:** workspaces, projects and canvases you delete stay restorable for **30 days**, then are permanently erased with their files.
- **Deleted comments:** the text and attachments are erased after **30 days**.
- **Backups:** kept for **30 days**, then deleted.
- **Product analytics events:** **[30 days]**.
- **Sessions:** expire after **[120 minutes]** of inactivity.
- **Your account:** deleted when you delete it from your settings. **[Lawyer: decide what remains, for example activity records attributed to a deleted user.]**

## 7. Security

- Passwords and access tokens are stored only as hashes.
- Connections use HTTPS.
- Access is checked on the server for every request.
- Backups are copied off-site, encrypted.

**[Add certifications or audits if any.]**

## 8. Your rights

**[List the rights that apply (access, correction, deletion, portability, objection, complaint to a supervisory authority) and how to exercise them, for example by emailing the privacy contact. State response times.]**

Account holders can export their workspace's comments (CSV or PDF) and delete their account from settings.

## 9. International transfers

**[Where data is hosted and processed once hosting is chosen; transfer mechanisms such as SCCs if needed.]**

## 10. Cookies

- **Strictly necessary cookies only:** the session cookie, the security (CSRF) cookie, and the guest browser token for guest reviewers.
- **No advertising or third-party tracking cookies.**
- Fonts are loaded from Bunny Fonts, which receives your IP address when your browser requests them. **[Consider self-hosting fonts to remove this transfer.]**

## 11. Changes

We will post changes here and, for significant changes, notify account holders by email. Last updated: **[date]**.
