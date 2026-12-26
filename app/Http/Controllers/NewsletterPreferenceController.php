<?php

namespace App\Http\Controllers;

use App\Models\UserEngagement\User;
use Illuminate\Http\Request;

/** A member's choice to receive newsletters or not. */
class NewsletterPreferenceController extends Controller
{
    /** From the link in an email: asks first, so mail scanners cannot unsubscribe people. */
    public function show(Request $request, User $user)
    {
        return view('newsletter.leave', ['done' => false]);
    }

    public function leave(Request $request, User $user)
    {
        $user->forceFill(['newsletter_enabled' => false])->save();

        return view('newsletter.leave', ['done' => true]);
    }

    public function update(Request $request)
    {
        $request->user()->forceFill(['newsletter_enabled' => $request->boolean('newsletter_enabled')])->save();

        return back()->with('success', 'Newsletter preference saved.');
    }
}
