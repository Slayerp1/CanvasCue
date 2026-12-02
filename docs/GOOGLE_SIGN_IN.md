# Google sign-in

CanvasCue's own OAuth 2.0 authorization-code flow with PKCE (S256), built on Laravel's HTTP client. **No extra package.** The feature is off until credentials are configured, and the button appears only after that.

## Setup
1. Create an OAuth client in Google Cloud:
   - Go to Google Cloud Console → APIs & Services → Credentials → Create credentials → OAuth client ID → **Web application**.
   - Add the authorized redirect URI `https://<your APP_URL>/auth/google/callback`. For local development, use `http://localhost:8000/auth/google/callback`.
   - Configure the consent screen with the scopes `openid`, `email` and `profile`.
2. Set these in `platform/.env`:

```env
GOOGLE_CLIENT_ID=xxxx.apps.googleusercontent.com
GOOGLE_CLIENT_SECRET=xxxx
# Optional:
GOOGLE_REDIRECT_URI=            # default: APP_URL/auth/google/callback
GOOGLE_ALLOWED_DOMAINS=acme.com # only these email domains (comma-separated); empty = any
GOOGLE_ALLOW_REGISTRATION=true  # false = Google only signs in existing accounts
```

3. If config is cached, run `php artisan config:clear`.

## Behaviour
- **Login and register:** "Continue with Google" (or "Sign up with Google").
- **Request checks:**
  - `state` is single-use and expires after 10 minutes.
  - The PKCE verifier is kept in the session.
  - The profile is read from Google's OpenID Connect userinfo endpoint over TLS.
  - Only fixed Google endpoints are contacted.
- **Accounts:**
  - Matched first by Google account id (`users.google_sub`, never sent to the browser), then by verified email.
  - A Google account whose email is not verified is refused.
- **Linking an existing account:**
  - If the account's email was verified, it keeps its password.
  - If it was **not** verified, its password is reset and its other sessions end. This blocks "pre-hijack": someone registering a victim's email in advance.
  - If the email is already linked to a different Google account, sign-in is refused.
- **New users:**
  - Get a verified email, a random password (they can set one with "Forgot password") and a personal workspace.
  - A pending workspace invitation is accepted, as with normal sign-up.
- **Settings → Profile → Sign in with Google:** turning it off blocks Google sign-in for that account.
- **Errors** (cancelled, expired, domain not allowed, and so on) show on the login page.
- **Rate limit:** 20 requests per minute per IP on both routes.
