<?php

$done = [
    'message' => 'Envió un mensaje a :name',
    'kick' => 'Expulsó a :name',
    'ban' => 'Vetó a :name',
    'unban' => 'Quitó el veto a :name',
    'allow' => 'Puso a :name en la lista blanca',
    'disallow' => 'Quitó a :name de la lista blanca',
    'whitelist-on' => 'Activó la lista blanca',
    'whitelist-off' => 'Desactivó la lista blanca',
    'op' => 'Hizo operador a :name',
    'deop' => 'Quitó a :name los derechos de operador',
    'mode' => 'Cambió el modo de juego de :name a :mode',
    'to' => 'Teletransportó a :name hacia :other',
    'spawn' => 'Teletransportó a :name al inicio',
    'heal' => 'Curó a :name',
    'feed' => 'Alimentó a :name',
    'give' => 'Dio a :name :count de :item',
    'clear' => 'Vació el inventario de :name',
    'ban-until' => 'Vetó a :name hasta el :until',
    'lifted' => 'Quitó el veto a :name, su plazo había terminado',
    'say' => 'Mensaje enviado a todos: :text',
    'note' => 'Nota escrita sobre :name',
    'note-gone' => 'Nota sobre :name eliminada',
    'place' => 'Teletransportó a :name a :place',
    'damage' => 'Hizo :amount de daño a :name',
    'starve' => 'Dio hambre a :name',
    'kill' => 'Mató a :name',
    'xp' => 'Cambió la experiencia de :name en :amount :unit',
    'protect-on' => 'Hizo invulnerable a :name',
    'protect-off' => 'Hizo de nuevo vulnerable a :name',
    'fly-on' => 'Permitió volar a :name',
    'fly-off' => 'Ya no permite volar a :name',
    'save' => 'Guardó los mundos',
    'take' => 'Quitó :count de :item a :name',
    'amount' => 'Cambió la cantidad de :item de :name a :count',
    'put' => 'Puso :count de :item en el inventario de :name',
];

// The same sentences for what nobody confirmed.
foreach ($done as $key => $text) {
    $done["$key-unsure"] = $text.' (sin respuesta del servidor)';
    $done["$key-meanwhile"] = $text.' (el servidor se estaba iniciando, puede que no cuente)';
}

return ['server' => ['players' => $done]];
