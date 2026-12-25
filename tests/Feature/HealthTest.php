<?php

test('health endpoint returns 200', function () {
    $this->get('/up')->assertOk();
});

test('unknown api route returns the error envelope', function () {
    $this->getJson('/api/v1/does-not-exist')
        ->assertNotFound()
        ->assertJson([
            'success' => false,
            'message' => 'Resource not found.',
            'code' => 'NOT_FOUND',
        ]);
});
