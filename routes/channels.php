<?php

use App\Models\Generation;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('generations.{uuid}', function (User $user, string $uuid): bool {
    $generation = Generation::query()->where('uuid', $uuid)->first();

    return $generation !== null && $user->can('view', $generation);
});

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (string) $user->id === (string) $id;
});
