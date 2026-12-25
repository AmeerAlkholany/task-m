<?php

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Carbon;

test('a user can create a task with defaults', function () {
    $user = User::factory()->create();

    $this->withToken(authToken($user))->postJson('/api/v1/tasks', [
        'title' => 'Write the report',
    ])->assertCreated()
        ->assertJsonPath('message', 'Task created.')
        ->assertJsonPath('data.title', 'Write the report')
        ->assertJsonPath('data.status', 'todo')
        ->assertJsonPath('data.priority', 'medium')
        ->assertJsonPath('data.completed_at', null)
        ->assertJsonPath('data.project', null);

    expect(Task::where('user_id', $user->id)->where('title', 'Write the report')->exists())->toBeTrue();
});

test('a user can create a task in their project', function () {
    $user = User::factory()->create();
    $project = Project::factory()->for($user)->create(['name' => 'Work', 'color' => '#111111']);
    $due = Carbon::now()->addDays(2)->startOfSecond();

    $this->withToken(authToken($user))->postJson('/api/v1/tasks', [
        'title' => 'Write the report',
        'description' => 'Quarterly report.',
        'status' => 'in_progress',
        'priority' => 'high',
        'due_at' => $due->toISOString(),
        'project_id' => $project->id,
    ])->assertCreated()
        ->assertJsonPath('data.status', 'in_progress')
        ->assertJsonPath('data.priority', 'high')
        ->assertJsonPath('data.due_at', $due->toISOString())
        ->assertJsonPath('data.project.id', $project->id)
        ->assertJsonPath('data.project.name', 'Work')
        ->assertJsonPath('data.project.color', '#111111');
});

test('task create validates input', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $otherProject = Project::factory()->for($other)->create();
    $token = authToken($user);

    $this->withToken($token)->postJson('/api/v1/tasks', [])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'VALIDATION_ERROR')
        ->assertJsonValidationErrors(['title']);

    $this->withToken($token)->postJson('/api/v1/tasks', ['title' => str_repeat('a', 256)])
        ->assertUnprocessable()->assertJsonValidationErrors(['title']);

    $this->withToken($token)->postJson('/api/v1/tasks', [
        'title' => 'Bad enum',
        'status' => 'unknown',
        'priority' => 'urgent',
    ])->assertUnprocessable()->assertJsonValidationErrors(['status', 'priority']);

    $this->withToken($token)->postJson('/api/v1/tasks', [
        'title' => 'Past due',
        'due_at' => Carbon::now()->subDay()->toISOString(),
    ])->assertUnprocessable()->assertJsonValidationErrors(['due_at']);

    $this->withToken($token)->postJson('/api/v1/tasks', [
        'title' => 'Other project',
        'project_id' => $otherProject->id,
    ])->assertUnprocessable()->assertJsonValidationErrors(['project_id']);
});

test('a user can get, update and delete their task', function () {
    $user = User::factory()->create();
    $task = Task::factory()->for($user)->create(['title' => 'Old']);
    $token = authToken($user);

    $this->withToken($token)->getJson("/api/v1/tasks/{$task->id}")
        ->assertOk()
        ->assertJsonPath('data.id', $task->id)
        ->assertJsonPath('data.title', 'Old');

    $this->withToken($token)->patchJson("/api/v1/tasks/{$task->id}", [
        'title' => 'New',
        'priority' => 'high',
    ])->assertOk()
        ->assertJsonPath('data.title', 'New')
        ->assertJsonPath('data.priority', 'high');

    $this->withToken($token)->deleteJson("/api/v1/tasks/{$task->id}")
        ->assertOk()
        ->assertJson(['success' => true, 'message' => 'Task deleted.', 'data' => null]);

    expect(Task::find($task->id))->toBeNull();
});

test('status change sets and clears completed_at', function () {
    $user = User::factory()->create();
    $task = Task::factory()->for($user)->create();
    $token = authToken($user);

    $this->withToken($token)->patchJson("/api/v1/tasks/{$task->id}", ['status' => 'done'])
        ->assertOk()
        ->assertJsonPath('data.status', 'done');

    expect($task->refresh()->completed_at)->not->toBeNull();

    $this->withToken($token)->patchJson("/api/v1/tasks/{$task->id}", ['status' => 'todo'])
        ->assertOk()
        ->assertJsonPath('data.completed_at', null);

    expect($task->refresh()->completed_at)->toBeNull();
});

test('a task created as done gets completed_at and client cannot set it', function () {
    $user = User::factory()->create();
    $token = authToken($user);

    $response = $this->withToken($token)->postJson('/api/v1/tasks', [
        'title' => 'Already done',
        'status' => 'done',
        'completed_at' => Carbon::now()->subDays(5)->toISOString(),
    ])->assertCreated();

    expect($response->json('data.completed_at'))->not->toBeNull();
    expect(Carbon::parse($response->json('data.completed_at'))->isToday())->toBeTrue();
});

test('task update allows past due dates and validates fields', function () {
    $user = User::factory()->create();
    $task = Task::factory()->for($user)->create();
    $token = authToken($user);
    $past = Carbon::now()->subDays(3)->startOfSecond();

    $this->withToken($token)->patchJson("/api/v1/tasks/{$task->id}", [
        'due_at' => $past->toISOString(),
    ])->assertOk()->assertJsonPath('data.due_at', $past->toISOString());

    $this->withToken($token)->patchJson("/api/v1/tasks/{$task->id}", [
        'title' => '',
        'status' => 'bad',
    ])->assertUnprocessable()->assertJsonValidationErrors(['title', 'status']);
});

test('task list returns only the user tasks with pagination meta', function () {
    $user = User::factory()->create();
    Task::factory()->for($user)->count(2)->create();
    Task::factory()->create();

    $this->withToken(authToken($user))->getJson('/api/v1/tasks?per_page=1')
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('meta.total', 2)
        ->assertJsonPath('meta.per_page', 1)
        ->assertJsonPath('meta.last_page', 2)
        ->assertJsonCount(1, 'data');
});

test('task list filters by status, priority, project and unassigned', function () {
    $user = User::factory()->create();
    $project = Project::factory()->for($user)->create();
    $a = Task::factory()->for($user)->create([
        'status' => TaskStatus::Done, 'priority' => TaskPriority::High, 'project_id' => $project->id,
    ]);
    $b = Task::factory()->for($user)->create([
        'status' => TaskStatus::Todo, 'priority' => TaskPriority::Low, 'project_id' => null,
    ]);
    $token = authToken($user);

    $this->withToken($token)->getJson('/api/v1/tasks?status=done')
        ->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $a->id);

    $this->withToken($token)->getJson('/api/v1/tasks?priority=low')
        ->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $b->id);

    $this->withToken($token)->getJson("/api/v1/tasks?project_id={$project->id}")
        ->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $a->id);

    $this->withToken($token)->getJson('/api/v1/tasks?project_id=0')
        ->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $b->id);

    $this->withToken($token)->getJson('/api/v1/tasks?status=invalid')
        ->assertUnprocessable()->assertJsonValidationErrors(['status']);
});

test('task list search and due date range', function () {
    $user = User::factory()->create();
    $now = Carbon::now()->startOfSecond();
    $early = Task::factory()->for($user)->create([
        'title' => 'Buy milk', 'description' => null, 'due_at' => $now->copy()->addDay(),
    ]);
    $late = Task::factory()->for($user)->create([
        'title' => 'Report', 'description' => 'Write the milk report', 'due_at' => $now->copy()->addDays(5),
    ]);
    $token = authToken($user);

    $this->withToken($token)->getJson('/api/v1/tasks?search=milk')
        ->assertOk()->assertJsonPath('meta.total', 2);

    $this->withToken($token)->getJson('/api/v1/tasks?search=Report')
        ->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $late->id);

    $this->withToken($token)->getJson('/api/v1/tasks?due_from='.$now->copy()->addDays(3)->toISOString())
        ->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $late->id);

    $this->withToken($token)->getJson('/api/v1/tasks?due_to='.$now->copy()->addDays(2)->toISOString())
        ->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $early->id);

    $this->withToken($token)->getJson('/api/v1/tasks?due_from='.$now->copy()->addDays(5)->toISOString().'&due_to='.$now->copy()->addDay()->toISOString())
        ->assertUnprocessable()->assertJsonValidationErrors(['due_to']);
});

test('task list sorting works for due date, priority and created date', function () {
    $user = User::factory()->create();
    $now = Carbon::now()->startOfSecond();
    $noDue = Task::factory()->for($user)->create(['title' => 'No due', 'due_at' => null, 'priority' => TaskPriority::Low]);
    $soon = Task::factory()->for($user)->create(['title' => 'Soon', 'due_at' => $now->copy()->addDay(), 'priority' => TaskPriority::High]);
    $later = Task::factory()->for($user)->create(['title' => 'Later', 'due_at' => $now->copy()->addDays(3), 'priority' => TaskPriority::Medium]);

    // Give each task a distinct created_at value.
    $noDue->forceFill(['created_at' => $now->copy()->subDays(3)])->save();
    $soon->forceFill(['created_at' => $now->copy()->subDays(2)])->save();
    $later->forceFill(['created_at' => $now->copy()->subDay()])->save();
    $noDue->refresh();
    $soon->refresh();
    $later->refresh();

    $token = authToken($user);

    // Default: due date asc, nulls last.
    $this->withToken($token)->getJson('/api/v1/tasks')
        ->assertOk()
        ->assertJsonPath('data.0.id', $soon->id)
        ->assertJsonPath('data.1.id', $later->id)
        ->assertJsonPath('data.2.id', $noDue->id);

    $this->withToken($token)->getJson('/api/v1/tasks?sort=-due_at')
        ->assertOk()
        ->assertJsonPath('data.0.id', $later->id)
        ->assertJsonPath('data.1.id', $soon->id)
        ->assertJsonPath('data.2.id', $noDue->id);

    // priority desc: high, medium, low.
    $this->withToken($token)->getJson('/api/v1/tasks?sort=-priority')
        ->assertOk()
        ->assertJsonPath('data.0.id', $soon->id)
        ->assertJsonPath('data.1.id', $later->id)
        ->assertJsonPath('data.2.id', $noDue->id);

    // priority asc: low, medium, high.
    $this->withToken($token)->getJson('/api/v1/tasks?sort=priority')
        ->assertOk()
        ->assertJsonPath('data.0.id', $noDue->id)
        ->assertJsonPath('data.1.id', $later->id)
        ->assertJsonPath('data.2.id', $soon->id);

    $this->withToken($token)->getJson('/api/v1/tasks?sort=-created_at')
        ->assertOk()
        ->assertJsonPath('data.0.id', $later->id)
        ->assertJsonPath('data.2.id', $noDue->id);

    $this->withToken($token)->getJson('/api/v1/tasks?sort=bad')
        ->assertUnprocessable()->assertJsonValidationErrors(['sort']);
});

test('a user cannot access another user task', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $project = Project::factory()->for($other)->create();
    $task = Task::factory()->for($other)->create(['title' => 'Secret']);
    $token = authToken($user);

    $this->withToken($token)->getJson("/api/v1/tasks/{$task->id}")->assertNotFound();
    $this->withToken($token)->patchJson("/api/v1/tasks/{$task->id}", ['title' => 'Hack'])->assertNotFound();
    $this->withToken($token)->deleteJson("/api/v1/tasks/{$task->id}")->assertNotFound();

    // Reset the cached guard user, as a new HTTP request would.
    app('auth')->forgetGuards();

    $this->withToken(authToken($other))->patchJson("/api/v1/tasks/{$task->id}", [
        'project_id' => null,
    ])->assertOk();

    $this->withToken(authToken($other))->patchJson("/api/v1/tasks/{$task->id}", [
        'project_id' => Project::factory()->for($user)->create()->id,
    ])->assertUnprocessable()->assertJsonValidationErrors(['project_id']);

    expect($task->fresh()->title)->toBe('Secret');
    expect($project->fresh()->user_id)->toBe($other->id);
});

test('tasks require authentication', function () {
    $this->getJson('/api/v1/tasks')->assertUnauthorized();
    $this->postJson('/api/v1/tasks', ['title' => 'Task'])->assertUnauthorized();
});
