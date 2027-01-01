<?php

// Coins members earn from activity. "daily" is the most times a day each one pays.
return [
    'post'     => ['coins' => 10, 'daily' => 3,  'label' => 'Publish a post'],
    'comment'  => ['coins' => 2,  'daily' => 10, 'label' => 'Someone comments on your post'],
    'reaction' => ['coins' => 1,  'daily' => 20, 'label' => 'Someone reacts to your post'],
    'answer'   => ['coins' => 3,  'daily' => 5,  'label' => "Answer someone's question"],
    'referral' => ['coins' => 50, 'daily' => 10, 'label' => 'A friend you invited joins and takes part'],
    'welcome'  => ['coins' => 20, 'daily' => 1,  'label' => 'Welcome bonus for joining by invitation'],
];
