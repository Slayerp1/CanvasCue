<?php

use App\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('registration screen can be rendered', function () {
    $response = $this->get('/register');

    $response->assertStatus(200);
});

test('new users can register', function () {
    $response = $this->post('/register', [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $this->assertAuthenticated();
    $response->assertRedirect(route('dashboard', absolute: false));

    $user = auth()->user();

    expect($user->ownedWorkspaces)->toHaveCount(1)
        ->and($user->workspaceMemberships)->toHaveCount(1)
        ->and($user->workspaceMemberships->first()->role)->toBe(WorkspaceMember::ROLE_OWNER)
        ->and($user->ownedWorkspaces->first()->name)->toBe("Test User's Workspace");
});
