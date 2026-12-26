<?php

$done = [
    'message' => '向 :name 发送了消息',
    'kick' => '踢出了 :name',
    'ban' => '封禁了 :name',
    'unban' => '解除了 :name 的封禁',
    'allow' => '将 :name 加入了白名单',
    'disallow' => '将 :name 移出了白名单',
    'whitelist-on' => '开启了白名单',
    'whitelist-off' => '关闭了白名单',
    'op' => '将 :name 设为管理员',
    'deop' => '取消了 :name 的管理员权限',
    'mode' => '将 :name 的游戏模式改为 :mode',
    'to' => '将 :name 传送到 :other',
    'spawn' => '将 :name 传送到出生点',
    'heal' => '治疗了 :name',
    'feed' => '喂饱了 :name',
    'give' => '给了 :name :count 个 :item',
    'clear' => '清空了 :name 的物品栏',
    'ban-until' => '封禁了 :name，直到 :until',
    'lifted' => '封禁到期，已解除 :name 的封禁',
    'say' => '向所有人发送了消息：:text',
    'note' => '添加了关于 :name 的备注',
    'note-gone' => '删除了关于 :name 的备注',
    'place' => '将 :name 传送到 :place',
    'damage' => '对 :name 造成了 :amount 点伤害',
    'starve' => '使 :name 饥饿',
    'kill' => '杀死了 :name',
    'xp' => '将 :name 的经验更改了 :amount :unit',
    'protect-on' => '使 :name 不会受伤',
    'protect-off' => '使 :name 重新可以受伤',
    'fly-on' => '允许 :name 飞行',
    'fly-off' => '不再允许 :name 飞行',
    'save' => '保存了世界',
    'take' => '从 :name 拿走了 :count 个 :item',
    'amount' => '将 :name 的 :item 数量更改为 :count',
    'put' => '在 :name 的物品栏放入了 :count 个 :item',
];

// The same sentences for what nobody confirmed.
foreach ($done as $key => $text) {
    $done["$key-unsure"] = $text.' (服务器没有答复)';
    $done["$key-meanwhile"] = $text.' (服务器当时正在启动，可能不会生效)';
}

return ['server' => ['players' => $done]];
