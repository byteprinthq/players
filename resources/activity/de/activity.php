<?php

$done = [
    'message' => 'Nachricht an :name geschickt',
    'kick' => ':name gekickt',
    'ban' => ':name gebannt',
    'unban' => 'Bann von :name aufgehoben',
    'allow' => ':name auf die Whitelist gesetzt',
    'disallow' => ':name von der Whitelist genommen',
    'whitelist-on' => 'Whitelist eingeschaltet',
    'whitelist-off' => 'Whitelist ausgeschaltet',
    'op' => ':name zum Operator gemacht',
    'deop' => ':name die Operator-Rechte entzogen',
    'mode' => 'Spielmodus von :name auf :mode geändert',
    'to' => ':name zu :other teleportiert',
    'spawn' => ':name zum Startpunkt teleportiert',
    'heal' => ':name geheilt',
    'feed' => ':name satt gemacht',
    'give' => ':name :count von :item gegeben',
    'clear' => 'Inventar von :name geleert',
    'ban-until' => ':name gebannt bis :until',
    'lifted' => 'Bann von :name aufgehoben, die Zeit war um',
    'say' => 'Eine Nachricht an alle gesendet: :text',
    'note' => 'Eine Notiz zu :name geschrieben',
    'note-gone' => 'Eine Notiz zu :name entfernt',
];

// The same sentences for what nobody confirmed.
foreach ($done as $key => $text) {
    $done["$key-unsure"] = $text.' (keine Antwort vom Server)';
    $done["$key-meanwhile"] = $text.' (der Server startete gerade, gilt vielleicht nicht)';
}

return ['server' => ['players' => $done]];
