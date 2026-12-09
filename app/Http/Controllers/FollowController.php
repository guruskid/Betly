<?php

namespace App\Http\Controllers;

use App\Models\League;
use App\Models\Team;
use App\Models\UserFollow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class FollowController extends Controller
{
    public function toggle(Request $request, string $type, int $id): RedirectResponse
    {
        $followableClass = match ($type) {
            'team' => Team::class,
            'league' => League::class,
            default => abort(404),
        };

        $followableClass::query()->findOrFail($id);
        $attributes = [
            'user_id' => $request->user()->id,
            'followable_type' => $followableClass,
            'followable_id' => $id,
        ];

        $follow = UserFollow::query()->where($attributes)->first();

        if ($follow !== null) {
            $follow->delete();

            return back()->with('success', 'Follow removed.');
        }

        UserFollow::create($attributes);

        return back()->with('success', 'Follow added.');
    }
}
