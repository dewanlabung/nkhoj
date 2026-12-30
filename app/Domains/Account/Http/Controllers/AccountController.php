<?php

namespace App\Domains\Account\Http\Controllers;

use App\Domains\Account\Services\AccountService;
use App\Domains\Admin\Models\CustomField;
use App\Domains\Admin\Services\CustomFieldValues;
use App\Http\Controllers\Controller;
use App\Models\Memberships\Subscription;
use App\Services\SpamGuard\SpamGuardService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;

class AccountController extends Controller
{
    public function __construct(private AccountService $account, private SpamGuardService $spamGuard) {}

    public function home()
    {
        $user = auth()->user();
        $sub  = $user->activeSubscription();
        return view('account.home', compact('user', 'sub'));
    }

    public function personalInfo()
    {
        $user = auth()->user();
        $saved = $user->customFieldValueMap();
        $customFields = CustomField::activeFor('user')->map(function (CustomField $f) use ($saved) {
            $f->value = $saved[$f->id] ?? null;
            return $f;
        });

        return view('account.personal-info', ['user' => $user, 'customFields' => $customFields]);
    }

    /** Admin-defined extra fields (Admin > Customization > Custom Fields). Kept separate from
     *  updatePersonalInfo so a validation error on one form doesn't blank out the other. */
    public function updateCustomFields(Request $request)
    {
        CustomFieldValues::save(auth()->user(), 'user', $request->input('custom_fields', []));

        return back()->with('success', 'Info updated.');
    }

    public function updatePersonalInfo(Request $request)
    {
        $user = auth()->user();
        $request->validate([
            'name'       => 'required|string|max:100',
            'first_name' => 'nullable|string|max:60',
            'last_name'  => 'nullable|string|max:60',
            'username'   => 'nullable|string|max:40|alpha_dash|unique:users,username,' . $user->id,
            'bio'        => 'nullable|string|max:500',
            'website'    => 'nullable|url|max:200',
            'country_code' => ['nullable', 'string', \Illuminate\Validation\Rule::in(array_keys(config('countries')))],
            'email_visibility' => ['nullable', \Illuminate\Validation\Rule::in(\App\Core\Services\AudienceVisibility::OPTIONS)],
        ]);

        $this->account->updatePersonalInfo($user, $request->all());

        if ($user->wasChanged('bio') || $user->wasChanged('website')) {
            $this->spamGuard->checkProfile($user);
        }

        return back()->with('success', 'Personal info updated.');
    }

    public function updateAvatar(Request $request)
    {
        $request->validate(['avatar' => 'required|image|max:2048']);
        $this->account->updateAvatar(auth()->user(), $request->file('avatar'));
        return back()->with('success', 'Avatar updated.');
    }

    public function security()
    {
        $user = auth()->user();
        return view('account.security', compact('user'));
    }

    public function changePassword(Request $request)
    {
        $user = auth()->user();
        $request->validate([
            'current_password' => 'required',
            'password'         => ['required', 'confirmed', Password::min(8)],
        ]);

        $this->account->changePassword($user, $request->current_password, $request->password);
        return back()->with('success', 'Password changed successfully.');
    }

    public function subscriptions()
    {
        $user = auth()->user();
        $subs = Subscription::with('plan')
            ->where('user_id', $user->id)
            ->latest()
            ->get();
        return view('account.subscriptions', compact('user', 'subs'));
    }

    public function privacy()
    {
        return view('account.privacy', ['user' => auth()->user()]);
    }

    public function loginHistory()
    {
        $histories = auth()->user()->loginHistories()->latest()->limit(50)->get();
        return view('account.login-history', compact('histories'));
    }

    public function linkedApps()
    {
        $socialAccounts = auth()->user()->socialAccounts()->get();
        return view('account.linked-apps', compact('socialAccounts'));
    }

    public function disconnectSocialAccount(int $id)
    {
        $account = auth()->user()->socialAccounts()->findOrFail($id);

        if (auth()->user()->socialAccounts()->count() <= 1 && !auth()->user()->password) {
            return back()->with('error', 'Cannot disconnect — you have no password set. Add a password first.');
        }

        $account->delete();
        return back()->with('success', ucfirst($account->provider) . ' account disconnected.');
    }

    public function deleteAccount(Request $request)
    {
        return redirect('/account/data-privacy');
    }
}
