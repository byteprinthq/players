<?php

$done = [
    'message' => 'Sent a message to :name',
    'kick' => 'Kicked :name',
    'ban' => 'Banned :name',
    'unban' => 'Lifted the ban of :name',
    'allow' => 'Put :name on the whitelist',
    'disallow' => 'Took :name off the whitelist',
    'whitelist-on' => 'Turned the whitelist on',
    'whitelist-off' => 'Turned the whitelist off',
    'op' => 'Made :name an operator',
    'deop' => 'Took operator rights from :name',
    'mode' => 'Changed the game mode of :name to :mode',
    'to' => 'Teleported :name to :other',
    'spawn' => 'Teleported :name to the spawn',
    'heal' => 'Healed :name',
    'feed' => 'Fed :name',
    'give' => 'Gave :name :count of :item',
    'clear' => 'Emptied the inventory of :name',
    'ban-until' => 'Banned :name until :until',
    'lifted' => 'Lifted the ban of :name, its time was over',
    'say' => 'Sent a message to everybody: :text',
    'note' => 'Wrote a note about :name',
    'note-gone' => 'Removed a note about :name',
];

// The same sentences for what nobody confirmed.
foreach ($done as $key => $text) {
    $done["$key-unsure"] = $text.' (no answer from the server)';
    $done["$key-meanwhile"] = $text.' (the server was just starting, so it may not count)';
}

return ['server' => ['players' => $done]];
