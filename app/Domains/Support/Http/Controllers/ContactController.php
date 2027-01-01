<?php

namespace App\Domains\Support\Http\Controllers;

use App\Http\Controllers\Controller;

use App\Models\Core\ContactMessage;
use App\Models\Core\NewsletterSubscriber;
use App\Mail\NewsletterWelcomeMail;
use App\Services\SiteSettingsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class ContactController extends Controller
{
    public function show()
    {
        return view('contact');
    }

    public function store(Request $request)
    {
        \App\Services\Captcha::check($request);

        $data = $request->validate([
            'name'    => 'required|string|max:100',
            'email'   => 'required|email|max:150',
            'subject' => 'nullable|string|max:200',
            'body'    => 'required|string|max:5000',
        ]);

        ContactMessage::create($data);

        $email = app(SiteSettingsService::class)->get()['email'] ?? [];
        // The Email page's address wins; otherwise the contact address from General settings.
        $email['contact_email'] = ($email['contact_email'] ?? null) ?: (app(SiteSettingsService::class)->get()['contact_email'] ?? null);
        if (!empty($email['contact_forward']) && !empty($email['contact_email'])) {
            // Sent after the page is returned; the message is already saved if mail fails.
            dispatch(function () use ($data, $email) {
                try {
                    Mail::raw("From: {$data['name']} <{$data['email']}>\n\n{$data['body']}", function ($m) use ($data, $email) {
                        $m->to($email['contact_email'])->replyTo($data['email'], $data['name'])
                            ->subject('Contact form: ' . ($data['subject'] ?? 'no subject'));
                    });
                } catch (\Throwable $e) {
                    report($e);
                }
            })->afterResponse();
        }

        return back()->with('success', 'Your message has been sent! We will reply within 1-2 business days.');
    }

    public function subscribe(Request $request)
    {
        $data = $request->validate([
            'email' => 'required|email|max:150',
            'name'  => 'nullable|string|max:100',
        ]);

        $subscriber = NewsletterSubscriber::firstOrCreate(
            ['email' => $data['email']],
            ['name' => $data['name'] ?? null, 'token' => Str::random(64), 'is_active' => true]
        );

        // Send welcome email
        if ($subscriber->wasRecentlyCreated) {
            try {
                Mail::send(new NewsletterWelcomeMail($subscriber));
            } catch (\Exception $e) {
                // Silently fail if mail is not configured
            }
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => 'Subscribed!']);
        }
        return back()->with('success', 'Subscribed to newsletter! Check your email for confirmation.');
    }

    public function unsubscribe(string $token)
    {
        $sub = NewsletterSubscriber::where('token', $token)->first();
        if ($sub) $sub->update(['is_active' => false]);
        return view('newsletter.unsubscribed');
    }
}
