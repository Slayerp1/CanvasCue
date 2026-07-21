<!DOCTYPE html>
<html>
<head>
    <title>Workspace Invitation</title>
</head>
<body>
    <h1>You have been invited to join {{ $invitation->workspace->name }}</h1>
    <p>Hi there,</p>
    <p>{{ $invitation->inviter->name }} has invited you to join the <strong>{{ $invitation->workspace->name }}</strong> workspace on CanvasCue as a {{ $invitation->role }}.</p>
    <p>Click the link below to accept the invitation:</p>
    <p>
        <a href="{{ $acceptUrl }}" style="display: inline-block; padding: 10px 20px; background-color: #000; color: #fff; text-decoration: none; border-radius: 5px;">
            Accept Invitation
        </a>
    </p>
    <p>If you don't have an account yet, you can create one during the acceptance process.</p>
    <p>This link will expire in 7 days.</p>
</body>
</html>
