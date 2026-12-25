<?php

use App\Models\User;

test('a user can register', function () {
    $response = $this->postJson('/api/v1/auth/register', [
        'name' => 'Ameer',
        'email' => 'ameer@example.com',
        'password' => 'secret123',
        'password_confirmation' => 'secret123',
        'device_name' => 'Pixel 8',
    ]);

    $response->assertCreated()
        ->assertJson([
            'success' => true,
            'message' => 'Account created.',
            'data' => [
                'user' => ['name' => 'Ameer', 'email' => 'ameer@example.com'],
                'token_type' => 'Bearer',
            ],
        ])
        ->assertJsonStructure(['data' => ['user' => ['id', 'name', 'email', 'created_at'], 'token']]);

    expect($response->json('data.token'))->toBeString()->not->toBeEmpty();
    expect(User::where('email', 'ameer@example.com')->exists())->toBeTrue();
});

test('register validates input and rejects duplicates', function () {
    $this->postJson('/api/v1/auth/register', [])
        ->assertUnprocessable()
        ->assertJsonPath('success', false)
        ->assertJsonPath('code', 'VALIDATION_ERROR')
        ->assertJsonPath('message', 'The given data was invalid.')
        ->assertJsonValidationErrors(['name', 'email', 'password']);

    User::factory()->create(['email' => 'taken@example.com']);

    $this->postJson('/api/v1/auth/register', [
        'name' => 'Ameer',
        'email' => 'taken@example.com',
        'password' => 'secret123',
        'password_confirmation' => 'secret123',
    ])->assertUnprocessable()->assertJsonValidationErrors(['email']);
});

test('a user can login with correct credentials', function () {
    $user = User::factory()->create([
        'email' => 'ameer@example.com',
        'password' => 'secret123',
    ]);

    $this->postJson('/api/v1/auth/login', [
        'email' => 'ameer@example.com',
        'password' => 'secret123',
    ])->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.user.id', $user->id)
        ->assertJsonPath('data.token_type', 'Bearer');
});

test('login fails with wrong credentials', function () {
    User::factory()->create(['email' => 'ameer@example.com', 'password' => 'secret123']);

    $this->postJson('/api/v1/auth/login', [
        'email' => 'ameer@example.com',
        'password' => 'wrong-password',
    ])->assertUnprocessable()
        ->assertJson([
            'success' => false,
            'message' => 'The provided credentials are incorrect.',
            'code' => 'VALIDATION_ERROR',
        ]);
});

test('login is rate limited', function () {
    for ($i = 0; $i < 10; $i++) {
        $this->postJson('/api/v1/auth/login', [
            'email' => 'nobody@example.com',
            'password' => 'wrong-password',
        ]);
    }

    $this->postJson('/api/v1/auth/login', [
        'email' => 'nobody@example.com',
        'password' => 'wrong-password',
    ])->assertTooManyRequests()
        ->assertJsonPath('code', 'TOO_MANY_REQUESTS');
});

test('logout revokes the current token', function () {
    $user = User::factory()->create();
    $token = $user->createToken('test')->plainTextToken;
    $headers = ['Authorization' => "Bearer {$token}"];

    $this->postJson('/api/v1/auth/logout', [], $headers)
        ->assertOk()
        ->assertJson(['success' => true, 'message' => 'Logged out.', 'data' => null]);

    // Reset the cached guard user, as a new HTTP request would.
    app('auth')->forgetGuards();

    $this->withHeaders($headers)->getJson('/api/v1/auth/me')->assertUnauthorized();
    expect($user->tokens()->count())->toBe(0);
});

test('me requires authentication', function () {
    $this->getJson('/api/v1/auth/me')
        ->assertUnauthorized()
        ->assertJson([
            'success' => false,
            'message' => 'Unauthenticated.',
            'code' => 'UNAUTHENTICATED',
        ]);
});

test('me returns the current user', function () {
    $user = User::factory()->create();
    $token = $user->createToken('test')->plainTextToken;

    $this->withToken($token)->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('data.id', $user->id)
        ->assertJsonPath('data.email', $user->email)
        ->assertJsonMissingPath('data.password');
});

test('a user can update their profile', function () {
    $user = User::factory()->create(['name' => 'Old Name', 'email' => 'old@example.com']);
    $other = User::factory()->create(['email' => 'taken@example.com']);
    $token = $user->createToken('test')->plainTextToken;

    $this->withToken($token)->patchJson('/api/v1/auth/me', [
        'name' => 'New Name',
        'email' => 'new@example.com',
    ])->assertOk()->assertJsonPath('data.name', 'New Name')
        ->assertJsonPath('data.email', 'new@example.com');

    expect($user->refresh()->email)->toBe('new@example.com');

    $this->withToken($token)->patchJson('/api/v1/auth/me', [
        'email' => $other->email,
    ])->assertUnprocessable()->assertJsonValidationErrors(['email']);
});
