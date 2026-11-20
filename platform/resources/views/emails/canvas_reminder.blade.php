<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Canvas Feedback Reminder</title>
</head>
<body style="font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; background-color: #fbfaf9; color: #4b4642; margin: 0; padding: 40px 20px;">
    
    <div style="max-width: 600px; margin: 0 auto; background-color: #ffffff; border: 1px solid #ece8e4; border-radius: 12px; padding: 24px; box-shadow: 0 1px 2px rgba(0,0,0,0.05); font-size: 14px; line-height: 1.6;">
        <p style="margin-top: 0; margin-bottom: 12px;">Hey there,</p>
        
        @php
            $deadline = $reminder->canvas->feedback_deadline_at;
            $daysLeft = $deadline ? max(0, ceil(($deadline->getTimestamp() - now()->getTimestamp()) / (60 * 60 * 24))) : null;
            $deadlineDateStr = $deadline ? $deadline->timezone($reminder->canvas->workspace->timezone ?? 'UTC')->format('M j, Y \a\t g:i a') : null;
        @endphp

        <p style="margin-bottom: 20px;">
            Just a quick reminder! Feedback is requested on <span style="text-decoration: underline;">{{ $reminder->canvas->title }}</span>.
            @if($deadlineDateStr)
                You have <strong style="font-weight: 600; color: #111;">{{ $daysLeft }} {{ $daysLeft === 1 ? 'day' : 'days' }} left</strong> before commenting is paused on {{ $deadlineDateStr }}.
            @endif
        </p>

        <div style="margin-bottom: 20px;">
            <a href="{{ $reviewUrl ?? route('canvases.review', $reminder->canvas->public_id) }}" style="display: inline-block; background-color: #0F766E; color: #ffffff; text-decoration: none; padding: 10px 18px; border-radius: 6px; font-weight: 500; font-size: 13px;">Leave feedback</a>
        </div>
    </div>

    @if(!empty($unsubscribeUrl))
        <p style="max-width: 600px; margin: 16px auto 0; text-align: center; font-size: 12px; color: #86837f;">
            Don't want reminders about this canvas? <a href="{{ $unsubscribeUrl }}" style="color: #86837f;">Unsubscribe</a>
        </p>
    @endif

</body>
</html>
