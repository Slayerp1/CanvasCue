<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Canvas review invitation</title>
</head>
<body>
    <h1>You have been invited to review {{ $invitation->canvas->title }}</h1>
    @if ($invitation->message)
        <p>{{ $invitation->message }}</p>
    @endif
    <p><a href="{{ $acceptUrl }}">Open review</a></p>
    <p>This invitation expires {{ $invitation->expires_at->toDayDateTimeString() }}.</p>
</body>
</html>
