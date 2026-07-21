<div>
    <h1>Hello, {{ $user->name }}</h1>
    <p>Here is your daily digest of activities in CanvasCue:</p>
    <ul>
        @foreach($digests as $digest)
            <li>{{ $digest }}</li>
        @endforeach
    </ul>
</div>
