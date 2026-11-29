<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;

test('users who must change their password are redirected to the change password page', function () {
    $user = User::factory()->create(['must_change_password' => true]);

    $this->actingAs($user)
        ->get('/admin/dashboard')
        ->assertRedirect(route('password.change'));
});

test('users can change a forced password', function () {
    $user = User::factory()->create(['must_change_password' => true]);

    $response = $this->actingAs($user)->put(route('password.change.update'), [
        'current_password' => 'password',
        'password' => 'NewPassword@123',
        'password_confirmation' => 'NewPassword@123',
    ]);

    $response->assertRedirect('/');

    $user->refresh();

    expect($user->must_change_password)->toBeFalse()
        ->and(Hash::check('NewPassword@123', $user->password))->toBeTrue();
});

test('weak new passwords are rejected', function () {
    $user = User::factory()->create(['must_change_password' => true]);

    $this->actingAs($user)->put(route('password.change.update'), [
        'current_password' => 'password',
        'password' => 'weakpassword',
        'password_confirmation' => 'weakpassword',
    ])->assertSessionHasErrors('password');

    expect($user->fresh()->must_change_password)->toBeTrue();
});
