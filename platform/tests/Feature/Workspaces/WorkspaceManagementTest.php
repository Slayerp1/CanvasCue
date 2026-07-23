<?php

namespace Tests\Feature\Workspaces;

use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WorkspaceManagementTest extends TestCase
{
    use RefreshDatabase;

    private function addWorkspaceMember(Workspace $workspace, User $user, string $role): void
    {
        $workspace->members()->create([
            'user_id' => $user->id,
            'role' => $role,
            'joined_at' => now(),
        ]);
    }

    public function test_owner_can_rename_workspace(): void
    {
        $user = User::factory()->create();
        $workspace = Workspace::factory()->create(['owner_user_id' => $user->id]);
        $this->addWorkspaceMember($workspace, $user, WorkspaceMember::ROLE_OWNER);

        $response = $this->actingAs($user)
            ->put(route('workspaces.update', $workspace->public_id), [
                'name' => 'Renamed Workspace Name',
            ]);

        $response->assertRedirect();
        $this->assertEquals('Renamed Workspace Name', $workspace->refresh()->name);
    }

    public function test_owner_cannot_rename_workspace_to_duplicate_owned_name(): void
    {
        $user = User::factory()->create();
        
        $workspace1 = Workspace::factory()->create(['owner_user_id' => $user->id, 'name' => 'Workspace One']);
        $this->addWorkspaceMember($workspace1, $user, WorkspaceMember::ROLE_OWNER);

        $workspace2 = Workspace::factory()->create(['owner_user_id' => $user->id, 'name' => 'Workspace Two']);
        $this->addWorkspaceMember($workspace2, $user, WorkspaceMember::ROLE_OWNER);

        $response = $this->actingAs($user)
            ->put(route('workspaces.update', $workspace2->public_id), [
                'name' => 'Workspace One',
            ]);

        $response->assertSessionHasErrors(['name']);
        $this->assertEquals('Workspace Two', $workspace2->refresh()->name);
    }

    public function test_owner_can_delete_workspace_if_multiple_exist(): void
    {
        $user = User::factory()->create();

        $workspace1 = Workspace::factory()->create(['owner_user_id' => $user->id]);
        $this->addWorkspaceMember($workspace1, $user, WorkspaceMember::ROLE_OWNER);

        $workspace2 = Workspace::factory()->create(['owner_user_id' => $user->id]);
        $this->addWorkspaceMember($workspace2, $user, WorkspaceMember::ROLE_OWNER);

        $response = $this->actingAs($user)
            ->delete(route('workspaces.destroy', $workspace2->public_id));

        $response->assertRedirect();
        $this->assertSoftDeleted($workspace2);
    }

    public function test_owner_cannot_delete_last_remaining_workspace(): void
    {
        $user = User::factory()->create();

        $workspace = Workspace::factory()->create(['owner_user_id' => $user->id]);
        $this->addWorkspaceMember($workspace, $user, WorkspaceMember::ROLE_OWNER);

        $response = $this->actingAs($user)
            ->delete(route('workspaces.destroy', $workspace->public_id));

        $response->assertRedirect();
        $this->assertNotSoftDeleted($workspace);
        $response->assertSessionHas('error');
    }

    public function test_user_cannot_create_more_than_5_workspaces(): void
    {
        $user = User::factory()->create();

        // Create 5 workspaces owned by user
        for ($i = 1; $i <= 5; $i++) {
            $ws = Workspace::factory()->create(['owner_user_id' => $user->id, 'name' => "Workspace {$i}"]);
            $this->addWorkspaceMember($ws, $user, WorkspaceMember::ROLE_OWNER);
        }

        // Try creating the 6th workspace
        $response = $this->actingAs($user)
            ->post(route('workspaces.store'), [
                'name' => 'Workspace Six',
            ]);

        $response->assertSessionHasErrors(['name']);
        $this->assertDatabaseMissing('workspaces', ['name' => 'Workspace Six']);
    }
}
