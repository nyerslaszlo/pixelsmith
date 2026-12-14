<?php

use App\Models\Generation;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('generations.{uuid}', function (User $user, string $uuid): bool {
    $generation = Generation::query()->where('uuid', $uuid)->first();

    return $generation !== null && $user->can('view', $generation);
});

Broadcast::channel('users.{id}.generations', function (User $user, string $id): bool {
    return (string) $user->id === $id;
});

Broadcast::channel('admin.generations', function (User $user): bool {
    return $user->can('admin', User::class);
});

Broadcast::channel('App.Models.User.{id}', function (User $user, string $id): bool {
    return (string) $user->id === $id;
});
