<?php

use App\Broadcasting\CanvasChannel;
use App\Broadcasting\WorkspaceChannel;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
});

Broadcast::channel('workspace.{public_id}', WorkspaceChannel::class);
Broadcast::channel('canvas.{public_id}', CanvasChannel::class);
