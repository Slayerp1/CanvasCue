<?php

use App\Models\Canvas;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
});

Broadcast::channel('canvas.{public_id}', function ($user, $public_id) {
    $canvas = Canvas::where('public_id', $public_id)->first();

    return $canvas && $user->can('view', $canvas);
});
