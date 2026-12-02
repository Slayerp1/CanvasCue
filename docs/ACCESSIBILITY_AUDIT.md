# CanvasCue Accessibility Baseline

Date: 2026-08-09

## Scope

- Standard: automated WCAG 2.2 Level AA baseline using axe-core.
- Pages: login, dashboard, activity, notifications, profile settings, and the authenticated review surface.
- Keyboard journeys: command-palette open/focus/close and Browse/Comment mode activation.
- The cross-origin target-site iframe is excluded because CanvasCue does not own the embedded site's markup. CanvasCue's review chrome and controls remain included.
- This is an automated and keyboard baseline, not a complete screen-reader, zoom/reflow, mobile, or human accessibility certification.

## Result

The keyboard journey and automated WCAG 2.2 AA gate pass. The three original critical findings and all 28 serious contrast occurrences are remediated. Layout, spacing, controls, and functionality are unchanged; affected muted text, avatar backgrounds, and the green review action use darker AA-compliant colors.

| Page | Critical | Serious | Finding |
| --- | ---: | ---: | --- |
| Login | 0 | 0 | No critical or serious axe finding. |
| Dashboard | 0 | 0 | Passes the automated critical/serious gate. |
| Activity | 0 | 0 | Passes the automated critical/serious gate. |
| Notifications | 0 | 0 | Passes the automated critical/serious gate. |
| Profile settings | 0 | 0 | Passes the automated critical/serious gate. |
| Review surface | 0 | 0 | Passes the automated critical/serious gate. |

Counts are rendered occurrences in the deterministic test fixture; repeated shared-shell elements appear on multiple pages.

## Priority findings

1. Resolved — WCAG 4.1.2 Name, Role, Value: the two profile notification-frequency controls now have distinct accessible names.
2. Resolved — WCAG 4.1.2 Name, Role, Value: the existing visible profile-picture label is now programmatically associated with the visually hidden avatar file input.
3. Resolved — WCAG 1.4.3 Contrast (Minimum): shared muted text now uses `#6f6964`, generated avatar backgrounds use the darker 700 palette, and the green review action uses `#087f5b`.

## Keyboard evidence

- `Control+K` opens the command palette and moves focus into its search field.
- `Escape` closes the command palette.
- The review mode control receives programmatic keyboard focus.
- `Enter` switches Browse to Comment mode.
- `Space` switches Comment back to Browse mode.

## Reflow, resize, focus, and motion evidence

- Dashboard, activity, notifications, profile settings, and review reflow at a 320 CSS-pixel viewport without horizontal page scrolling.
- Dashboard and profile settings retain their content and primary controls when base text is resized to 200%.
- The sidebar search control and review Browse/Comment toggle expose visible keyboard focus indicators.
- With `prefers-reduced-motion: reduce`, interface animation and transition durations are reduced to an effectively immediate duration and repeated animation is disabled.
- The 320px review footer uses a compact two-row layout while the desktop footer remains unchanged. A Chromium screenshot check confirmed Browse/Comment, comments, and Finish review remain visible without clipping.
- Axe landmark, heading, accessible-name, role, and state rules provide an automated screen-reader semantics proxy. A real assistive-technology session is still required before claiming conformance.

## Automated command

Run from `platform/`:

```bash
npm run test:e2e:a11y
```

The command passes with no critical or serious axe violations on the audited pages. Each page's complete axe result is attached to its Playwright test result for diagnosis.

## Required follow-up

Complete a real assistive-technology session with VoiceOver/Safari or NVDA/Firefox before claiming WCAG conformance. Automated axe and browser semantics checks cannot detect every screen-reader barrier.
