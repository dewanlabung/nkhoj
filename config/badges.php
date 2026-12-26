<?php

// Ready-made badges an admin can add from Admin → Badges. They are added switched off.
$rule = fn (string $metric, $value) => [['metric' => $metric, 'value' => (string) $value]];
$levels = fn (int $bronze, int $silver, int $gold) => [
    ['name' => 'Bronze', 'color' => '#b45309', 'threshold' => $bronze],
    ['name' => 'Silver', 'color' => '#64748b', 'threshold' => $silver],
    ['name' => 'Gold',   'color' => '#ca8a04', 'threshold' => $gold],
];
$badge = fn (string $name, string $icon, string $shape, string $color, string $category, string $description, array $more = []) =>
    compact('name', 'icon', 'shape', 'color', 'category', 'description') + $more;

return ['starter' => [
    $badge('Team', 'crown', 'shield', '#dc2626', 'Staff', 'Runs this community.', ['rules' => $rule('role', 'admin'), 'keep_earned' => false, 'always_show' => true]),
    $badge('Editor', 'shield-check', 'shield', '#7c3aed', 'Staff', 'Reviews and edits stories.', ['rules' => $rule('role', 'editor'), 'keep_earned' => false, 'always_show' => true]),
    $badge('Writer', 'pencil', 'squircle', '#4f46e5', 'Activity', 'Publishes stories.', ['rules' => $rule('posts', 5), 'levels' => $levels(5, 25, 100)]),
    $badge('Voice', 'chat', 'squircle', '#0891b2', 'Activity', 'Joins the conversation.', ['rules' => $rule('comments', 10), 'levels' => $levels(10, 100, 500)]),
    $badge('Helper', 'check', 'hexagon', '#16a34a', 'Activity', 'Answers other members’ questions.', ['rules' => $rule('answers', 5), 'levels' => $levels(5, 25, 100)]),
    $badge('Popular', 'star', 'rosette', '#db2777', 'Community', 'Has a following.', ['rules' => $rule('followers', 25), 'levels' => $levels(25, 100, 1000)]),
    $badge('On a Roll', 'flame', 'circle', '#ea580c', 'Activity', 'Posted seven days in a row.', ['rules' => $rule('posting_streak', 7)]),
    $badge('One Year', 'calendar', 'circle', '#0f766e', 'Community', 'A member for a full year.', ['rules' => $rule('account_days', 365)]),
    $badge('Photographer', 'camera', 'circle', '#2563eb', 'Special', 'Shares their own photography.', ['requestable' => true, 'request_hint' => 'Links to three of your own photo posts.']),
    $badge('Supporter', 'heart', 'hexagon', '#e11d48', 'Special', 'Supports the community.'),
]];
