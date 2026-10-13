<?php

use App\Enums\UserTypeEnum;

test('an install nobody has signed up to shows no stats row', function () {
    userOfType(UserTypeEnum::ADMIN);

    $this->get(route('home'))
        ->assertOk()
        ->assertDontSee('Articles published');
});
