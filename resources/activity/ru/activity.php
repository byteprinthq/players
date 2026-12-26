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
    'place' => 'Телепортировал :name в :place',
    'damage' => 'Нанёс :name урон :amount',
    'starve' => 'Вызвал голод у :name',
    'kill' => 'Убил :name',
    'xp' => 'Изменил опыт :name на :amount :unit',
    'protect-on' => 'Сделал :name неуязвимым',
    'protect-off' => 'Снова сделал :name уязвимым',
    'fly-on' => 'Разрешил :name летать',
    'fly-off' => 'Больше не разрешает :name летать',
    'save' => 'Сохранил миры',
    'take' => 'Забрал :count :item у :name',
    'amount' => 'Изменил количество :item у :name на :count',
    'put' => 'Положил :count :item в инвентарь :name',
];

// The same sentences for what nobody confirmed.
foreach ($done as $key => $text) {
    $done["$key-unsure"] = $text.' (сервер не ответил)';
    $done["$key-meanwhile"] = $text.' (сервер как раз запускался, могло не подействовать)';
}

return ['server' => ['players' => $done]];
