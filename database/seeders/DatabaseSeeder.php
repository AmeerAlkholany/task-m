<?php

namespace Database\Seeders;

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed one local user with one project and five tasks.
     * Login: test@example.com / password
     */
    public function run(): void
    {
        $user = User::factory()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

        $project = Project::factory()->for($user)->create([
            'name' => 'Work',
        ]);

        Task::factory()->for($user)->count(3)->create();
        Task::factory()->for($user)->count(2)->create([
            'project_id' => $project->id,
        ]);
    }
}
