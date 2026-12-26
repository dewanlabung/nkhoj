@include('emails.code', [
    'title'   => 'Reset your password',
    'name'    => $user->name,
    'intro'   => 'Use this code to choose a new password for your ' . config('app.name') . ' account.',
    'code'    => $code,
    'expires' => 'The code works for 15 minutes.',
    'warning' => 'If you did not ask to reset your password, ignore this email. Your password stays the same.',
])
