<?php

use App\Models\Project;
use App\Models\Task;
use App\Models\User;

function authToken(User $user): string
{
    return $user->createToken('test')->plainTextToken;
}

test('a user can list their projects with active filter by default', function () {
    $user = User::factory()->create();
    $active = Project::factory()->for($user)->create(['name' => 'Work']);
    $archived = Project::factory()->for($user)->archived()->create(['name' => 'Old']);
    Project::factory()->create(['name' => 'Other user project']);

    $this->withToken(authToken($user))->getJson('/api/v1/projects')
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.id', $active->id)
        ->assertJsonPath('data.0.tasks_count', 0);

    $this->withToken(authToken($user))->getJson('/api/v1/projects?is_archived=true')
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.id', $archived->id);
});

test('projects list supports search, sort and pagination', function () {
    $user = User::factory()->create();
    Project::factory()->for($user)->create(['name' => 'Beta']);
    Project::factory()->for($user)->create(['name' => 'Alpha']);
    Project::factory()->for($user)->create(['name' => 'Gamma']);

    $this->withToken(authToken($user))->getJson('/api/v1/projects?sort=-name&per_page=2&page=1')
        ->assertOk()
        ->assertJsonPath('data.0.name', 'Gamma')
        ->assertJsonPath('data.1.name', 'Beta')
        ->assertJsonPath('meta.per_page', 2)
        ->assertJsonPath('meta.total', 3)
        ->assertJsonPath('meta.last_page', 2);

    $this->withToken(authToken($user))->getJson('/api/v1/projects?search=Alp')
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.name', 'Alpha');
});

test('a user can create a project', function () {
    $user = User::factory()->create();

    $response = $this->withToken(authToken($user))->postJson('/api/v1/projects', [
        'name' => 'Work',
        'color' => '#FF0000',
    ]);

    $response->assertCreated()
        ->assertJsonPath('message', 'Project created.')
        ->assertJsonPath('data.name', 'Work')
        ->assertJsonPath('data.color', '#FF0000')
        ->assertJsonPath('data.is_archived', false)
        ->assertJsonPath('data.tasks_count', 0);

    expect(Project::where('user_id', $user->id)->where('name', 'Work')->exists())->toBeTrue();
});

test('project create validates input', function () {
    $user = User::factory()->create();
    $token = authToken($user);
    Project::factory()->for($user)->create(['name' => 'Work']);

    $this->withToken($token)->postJson('/api/v1/projects', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name']);

    $this->withToken($token)->postJson('/api/v1/projects', [
        'name' => 'Work',
    ])->assertUnprocessable()->assertJsonValidationErrors(['name']);

    $this->withToken($token)->postJson('/api/v1/projects', [
        'name' => 'Home',
        'color' => 'red',
    ])->assertUnprocessable()->assertJsonValidationErrors(['color']);
});

test('a user can get, update and delete their project', function () {
    $user = User::factory()->create();
    $project = Project::factory()->for($user)->create(['name' => 'Work']);
    $token = authToken($user);

    $this->withToken($token)->getJson("/api/v1/projects/{$project->id}")
        ->assertOk()
        ->assertJsonPath('data.id', $project->id)
        ->assertJsonPath('data.tasks_count', 0);

    $this->withToken($token)->patchJson("/api/v1/projects/{$project->id}", [
        'name' => 'Job',
        'is_archived' => true,
    ])->assertOk()
        ->assertJsonPath('data.name', 'Job')
        ->assertJsonPath('data.is_archived', true);

    $this->withToken($token)->deleteJson("/api/v1/projects/{$project->id}")
        ->assertOk()
        ->assertJson(['success' => true, 'message' => 'Project deleted.', 'data' => null]);

    expect(Project::find($project->id))->toBeNull();
});

test('deleting a project keeps its tasks and clears the link', function () {
    $user = User::factory()->create();
    $project = Project::factory()->for($user)->create();
    $task = Task::factory()->for($user)->create(['project_id' => $project->id]);

    $this->withToken(authToken($user))->deleteJson("/api/v1/projects/{$project->id}")->assertOk();

    expect($task->refresh()->project_id)->toBeNull();
});

test('project names are unique per user and update allows the same name', function () {
    $user = User::factory()->create();
    $project = Project::factory()->for($user)->create(['name' => 'Work']);
    Project::factory()->for($user)->create(['name' => 'Home']);
    $token = authToken($user);

    $this->withToken($token)->postJson('/api/v1/projects', ['name' => 'Home'])
        ->assertUnprocessable()->assertJsonValidationErrors(['name']);

    $this->withToken($token)->patchJson("/api/v1/projects/{$project->id}", ['name' => 'Work'])
        ->assertOk();
});

test('a user cannot access another user project', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $project = Project::factory()->for($other)->create();
    $token = authToken($user);

    $this->withToken($token)->getJson("/api/v1/projects/{$project->id}")->assertNotFound();
    $this->withToken($token)->patchJson("/api/v1/projects/{$project->id}", ['name' => 'Hack'])->assertNotFound();
    $this->withToken($token)->deleteJson("/api/v1/projects/{$project->id}")->assertNotFound();
    expect($project->fresh()->name)->not->toBe('Hack');
});

test('projects require authentication', function () {
    $this->getJson('/api/v1/projects')->assertUnauthorized();
    $this->postJson('/api/v1/projects', ['name' => 'Work'])->assertUnauthorized();
});
