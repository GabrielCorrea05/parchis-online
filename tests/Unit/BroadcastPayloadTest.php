<?php

use App\Infrastructure\Broadcasting\BroadcastPayload;

it('quita el tablero del payload sin mutar el original', function () {
    $payload = [
        'board' => ['cells' => [['index' => 0]]],
        'version' => 3,
    ];

    $compact = BroadcastPayload::withoutBoard($payload);

    expect($compact)->toBe(['version' => 3])
        ->and($payload)->toHaveKey('board');
});
