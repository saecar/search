<?php

test('health endpoint returns ok', function () {
    $response = $this->get('/up');

    $response->assertOk();
});
