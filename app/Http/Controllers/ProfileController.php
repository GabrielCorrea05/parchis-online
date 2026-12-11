<?php

namespace App\Http\Controllers;

use App\Application\Profile\Queries\GetUserProfile;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class ProfileController extends Controller
{
    public function __construct(private readonly GetUserProfile $profiles) {}

    public function show(Request $request): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(401);
        }

        return Inertia::render('Profile/Show', [
            'profile' => [
                'username' => $user->displayName(),
                'email' => (string) $user->email,
                'memberSince' => $user->created_at?->toJSON(),
            ],
            ...$this->profiles->handle($user),
        ]);
    }
}
