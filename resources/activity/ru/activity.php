<?php

$done = [
    'message' => 'Сообщение отправлено :name',
    'kick' => ':name: кик',
    'ban' => ':name: бан',
    'unban' => 'Снят бан с :name',
    'allow' => ':name внесён в белый список',
    'disallow' => ':name убран из белого списка',
    'whitelist-on' => 'Белый список включён',
    'whitelist-off' => 'Белый список выключен',
    'op' => ':name назначен оператором',
    'deop' => 'У :name забраны права оператора',
    'mode' => 'Режим игры :name изменён на :mode',
    'to' => ':name телепортирован к :other',
    'spawn' => ':name телепортирован к точке возрождения',
    'heal' => ':name вылечен',
    'feed' => ':name накормлен',
    'give' => ':name получает :item, количество: :count',
    'clear' => 'Инвентарь :name очищен',
    'ban-until' => ':name: бан до :until',
    'lifted' => 'Снят бан с :name, срок истёк',
    'say' => 'Отправлено сообщение всем: :text',
    'note' => 'Добавлена заметка об игроке :name',
    'note-gone' => 'Удалена заметка об игроке :name',
];

// The same sentences for what nobody confirmed.
foreach ($done as $key => $text) {
    $done["$key-unsure"] = $text.' (сервер не ответил)';
    $done["$key-meanwhile"] = $text.' (сервер как раз запускался, могло не подействовать)';
}

return ['server' => ['players' => $done]];
