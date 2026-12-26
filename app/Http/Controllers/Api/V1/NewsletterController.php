<?php

namespace App\Http\Controllers\Api\V1;

use Illuminate\Http\Request;

/** A member's newsletter choice, for the Android and iOS apps. */
class NewsletterController extends ContentController
{
    public function show(Request $request)
    {
        return $this->one(['enabled' => (bool) ($request->user()->newsletter_enabled ?? true)]);
    }

    public function update(Request $request)
    {
        $data = $request->validate(['enabled' => 'required|boolean']);
        $request->user()->forceFill(['newsletter_enabled' => $data['enabled']])->save();

        return $this->one(['enabled' => (bool) $data['enabled']]);
    }
}
