<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Broken links found</title>
</head>
<body style="font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; background-color: #fbfaf9; color: #4b4642; margin: 0; padding: 40px 20px;">
    <div style="max-width: 600px; margin: 0 auto; background-color: #ffffff; border: 1px solid #ece8e4; border-radius: 12px; padding: 24px; font-size: 14px; line-height: 1.6;">
        <p style="margin-top: 0;">Hi {{ $canvas->creator?->name ?? 'there' }},</p>
        <p>
            CanvasCue checked the links on <strong style="color: #111;">{{ $canvas->title }}</strong> and found
            {{ $issueCount }} newly broken {{ $issueCount === 1 ? 'link' : 'links' }}.
            Open the canvas and use “Fix broken links” at the bottom of the comments sidebar to turn each one into a comment.
        </p>
        <p style="margin-bottom: 0;">
            <a href="{{ route('canvases.review', $canvas->public_id) }}" style="display: inline-block; background-color: #0F766E; color: #ffffff; text-decoration: none; padding: 10px 18px; border-radius: 6px; font-weight: 500; font-size: 13px;">Review broken links</a>
        </p>
    </div>
</body>
</html>
