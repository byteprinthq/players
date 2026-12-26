<?php

$done = [
    'message' => 'A envoyé un message à :name',
    'kick' => 'A expulsé :name',
    'ban' => 'A banni :name',
    'unban' => 'A levé le bannissement de :name',
    'allow' => 'A mis :name sur la liste blanche',
    'disallow' => 'A retiré :name de la liste blanche',
    'whitelist-on' => 'A activé la liste blanche',
    'whitelist-off' => 'A désactivé la liste blanche',
    'op' => 'A nommé :name opérateur',
    'deop' => 'A retiré les droits d\'opérateur à :name',
    'mode' => 'A changé le mode de jeu de :name en :mode',
    'to' => 'A téléporté :name vers :other',
    'spawn' => 'A téléporté :name au point d\'apparition',
    'heal' => 'A soigné :name',
    'feed' => 'A nourri :name',
    'give' => 'A donné :count de :item à :name',
    'clear' => 'A vidé l\'inventaire de :name',
    'ban-until' => 'A banni :name jusqu\'au :until',
    'lifted' => 'A levé le bannissement de :name, arrivé à son terme',
    'say' => 'Message envoyé à tout le monde : :text',
    'note' => 'Note écrite au sujet de :name',
    'note-gone' => 'Note au sujet de :name supprimée',
    'place' => 'A téléporté :name vers :place',
    'damage' => 'A infligé :amount de dégâts à :name',
    'starve' => 'A affamé :name',
    'kill' => 'A tué :name',
    'xp' => 'A modifié l\'expérience de :name de :amount :unit',
    'protect-on' => 'A rendu :name invulnérable',
    'protect-off' => 'A rendu :name de nouveau vulnérable',
    'fly-on' => 'A permis à :name de voler',
    'fly-off' => 'Ne permet plus à :name de voler',
    'save' => 'A enregistré les mondes',
    'take' => 'A retiré :count de :item à :name',
    'amount' => 'A changé le nombre de :item de :name en :count',
    'put' => 'A mis :count de :item dans l\'inventaire de :name',
];

// The same sentences for what nobody confirmed.
foreach ($done as $key => $text) {
    $done["$key-unsure"] = $text.' (sans réponse du serveur)';
    $done["$key-meanwhile"] = $text.' (le serveur démarrait, sans effet garanti)';
}

return ['server' => ['players' => $done]];
