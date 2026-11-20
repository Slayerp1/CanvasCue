<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Email preferences</title>
</head>
<body style="font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; background-color: #fbfaf9; color: #4b4642; margin: 0; padding: 40px 16px; font-size: 14px; line-height: 1.6;">
    <main style="max-width: 480px; margin: 0 auto; background: #ffffff; border: 1px solid #ece8e4; border-radius: 12px; padding: 24px;">
        @if ($done)
            <h1 style="margin: 0 0 8px; font-size: 18px; color: #111;">You're unsubscribed</h1>
            <p style="margin: 0;">You won't get more reminder emails about <strong>{{ $canvasTitle }}</strong>. Your review link still works if you want to leave feedback later.</p>
        @else
            <h1 style="margin: 0 0 8px; font-size: 18px; color: #111;">Stop emails about this canvas?</h1>
            <p style="margin: 0 0 20px;">You'll stop getting reminder emails about <strong>{{ $canvasTitle }}</strong>.</p>
            <form method="POST" action="{{ $action }}">
                <button type="submit" style="background-color: #0F766E; color: #ffffff; border: 0; padding: 10px 18px; border-radius: 6px; font-weight: 500; font-size: 14px; cursor: pointer;">Unsubscribe</button>
            </form>
        @endif
    </main>
</body>
</html>
