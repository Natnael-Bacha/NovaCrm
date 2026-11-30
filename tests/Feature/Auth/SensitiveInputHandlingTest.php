<?php

test('validation failures do not flash password values back to the session', function () {
    $response = $this->post(route('login'), [
        'email' => 'not-an-email',
        'password' => 'SecretPassword123',
    ])->assertSessionHasErrors('email');

    $response->assertSessionHasInput('email', 'not-an-email');
    $response->assertSessionMissingInput('password');
});
