<?php

use App\Support\SentryScrubber;
use Sentry\Event;
use Sentry\UserDataBag;

test('request bodies, cookies, headers and query strings never leave the server', function () {
    $event = Event::createEvent();
    $event->setRequest([
        'method' => 'POST',
        'url' => 'https://app.example/guest/c/secret-share-token?password=hunter2&target=https://client.example/?token=abc',
        'data' => ['body' => 'Private comment text', 'password' => 'hunter2'],
        'cookies' => ['canvascue_session' => 'session-cookie'],
        'headers' => ['authorization' => ['Bearer api-token'], 'x-health-token' => ['health-secret']],
        'query_string' => 'password=hunter2',
    ]);

    $scrubbed = SentryScrubber::beforeSend($event);

    expect($scrubbed->getRequest())->toBe([
        'method' => 'POST',
        'url' => 'https://app.example/guest/c/secret-share-token',
    ]);
    expect(json_encode($scrubbed->getRequest()))
        ->not->toContain('hunter2')
        ->not->toContain('Private comment')
        ->not->toContain('api-token')
        ->not->toContain('session-cookie');
});

test('only the user id is kept', function () {
    $event = Event::createEvent();
    $event->setUser(UserDataBag::createFromArray([
        'id' => '42',
        'email' => 'reviewer@client.example',
        'username' => 'Reviewer Name',
        'ip_address' => '203.0.113.7',
    ]));

    $user = SentryScrubber::beforeSend($event)->getUser();

    expect($user->getId())->toBe('42')
        ->and($user->getEmail())->toBeNull()
        ->and($user->getUsername())->toBeNull()
        ->and($user->getIpAddress())->toBeNull();
});

test('events without request or user data pass through', function () {
    $event = Event::createEvent();

    expect(SentryScrubber::beforeSend($event))->toBe($event)
        ->and($event->getRequest())->toBe([]);
});
