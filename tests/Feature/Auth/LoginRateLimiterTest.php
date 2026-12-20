<?php

it('rejects a malformed login username with a validation error instead of crashing the rate limiter', function () {
    $this->post('/login', [
        'email' => ['someone@example.com'],
        'password' => 'password',
    ])->assertSessionHasErrors('email');

    $this->assertGuest();
});
