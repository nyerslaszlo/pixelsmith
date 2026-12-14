<?php

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('users.{id}.generations', function (User $user, string $id): bool {
    return (string) $user->id === $id;
});
