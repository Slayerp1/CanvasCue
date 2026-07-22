# Profile and Account Settings Design

## Understanding

- Add a light, Pastel-inspired Profile settings page at `/settings/profile`.
- Use CanvasCue-owned Radix UI wrappers, a 14px base font, white surfaces, dark text, and blue primary actions.
- Profile settings provide initials-only avatars, editable name, read-only email, Google sign-in toggle state, and save feedback.
- Add a functional `/settings/account` page for password change and account deletion.
- Move account deletion out of Profile settings.
- Defer avatar image upload/storage to a later enhancement.

## Assumptions and non-goals

- The Google toggle will use an existing supported preference contract if one exists; no OAuth integration is added here.
- Email remains read-only in the UI, while the backend remains defensive for direct requests.
- Existing Laravel/Inertia authentication, validation, password, and deletion flows are reused.
- No image upload, email-change workflow, new public API, or arbitrary preference system is included.
- Responsive layout, keyboard access, focus states, loading, validation, success, and failure states are required.

## Design

### Profile settings

Use the existing authenticated application shell and settings navigation. Render reference-style horizontal rows that stack on narrow screens:

1. Avatar row with deterministic initials and color.
2. Full-name input and helper text.
3. Read-only email input and helper text.
4. Accessible Google sign-in switch.
5. Bottom save action with processing and success feedback.

### Account settings

Add a settings navigation entry and route for `/settings/account`. Reuse the existing password form and account deletion flow. Separate the password and danger-zone sections with Radix separators and require current-password confirmation before deletion.

### Avatar behavior

Derive initials from the first and last meaningful name parts, falling back to the first two characters or a safe placeholder. Generate the color from a stable hash of the user identifier/name so it remains consistent between loads.

## Verification

- Feature tests for profile/account access, name update, validation, password change, and protected deletion.
- React tests for initials, deterministic color, form states, and switch accessibility.
- Playwright coverage for user-menu navigation, profile editing, account settings, responsive rendering, and deletion confirmation.
- Run Pint, PHP tests, formatter, TypeScript, build, and relevant Playwright tests.

## Decision log

1. Initials-only avatar first; upload/storage deferred.
2. Name editable; email read-only in the UI.
3. Google switch uses an existing preference contract only; no OAuth implementation.
4. Delete account moves to Account settings.
5. Account settings includes password change and deletion.
6. Extend the existing Inertia settings architecture rather than creating a parallel module.
7. Use original CanvasCue styling and Radix primitives.
