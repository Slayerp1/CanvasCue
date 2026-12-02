<?php

namespace App\Support;

use Sentry\Event;
use Sentry\EventHint;
use Sentry\UserDataBag;

/**
 * Strips personal and customer data from Sentry events before they leave the server (AGENTS.md: never
 * send passwords, tokens, comment bodies, emails or target URL parameters).
 *
 * Kept: the request method and path, the user's internal id, the exception and its stack trace.
 * Removed: request bodies, cookies, headers, query strings (they can carry share tokens or target URLs)
 * and every other user field (email, name, IP address).
 */
class SentryScrubber
{
    public static function beforeSend(Event $event, ?EventHint $hint = null): ?Event
    {
        $request = $event->getRequest();
        if ($request !== []) {
            $url = isset($request['url']) && is_string($request['url']) ? strtok($request['url'], '?') : null;
            $event->setRequest(array_filter([
                'method' => $request['method'] ?? null,
                'url' => $url === false ? null : $url,
            ]));
        }

        $user = $event->getUser();
        if ($user !== null) {
            $id = $user->getId();
            $event->setUser($id === null ? null : UserDataBag::createFromUserIdentifier($id));
        }

        return $event;
    }
}
