<?php

$done = [
    'message' => 'أرسل رسالة إلى :name',
    'kick' => 'طرد :name',
    'ban' => 'حظر :name',
    'unban' => 'رفع الحظر عن :name',
    'allow' => 'أضاف :name إلى القائمة البيضاء',
    'disallow' => 'أزال :name من القائمة البيضاء',
    'whitelist-on' => 'فعّل القائمة البيضاء',
    'whitelist-off' => 'عطّل القائمة البيضاء',
    'op' => 'عيّن :name مشغّلًا',
    'deop' => 'سحب صلاحيات المشغّل من :name',
    'mode' => 'غيّر طور لعب :name إلى :mode',
    'to' => 'نقل :name إلى :other',
    'spawn' => 'نقل :name إلى نقطة البداية',
    'heal' => 'شفى :name',
    'feed' => 'أطعم :name',
    'give' => 'أعطى :name العدد :count من :item',
    'clear' => 'أفرغ حقيبة :name',
    'ban-until' => 'حظر :name حتى :until',
    'lifted' => 'رفع الحظر عن :name بعد انتهاء مدته',
    'say' => 'أُرسلت رسالة إلى الجميع: :text',
    'note' => 'كُتبت ملاحظة عن :name',
    'note-gone' => 'حُذفت ملاحظة عن :name',
];

// The same sentences for what nobody confirmed.
foreach ($done as $key => $text) {
    $done["$key-unsure"] = $text.' (لم يُجب الخادم)';
    $done["$key-meanwhile"] = $text.' (كان الخادم قيد التشغيل، فقد لا يُحتسب)';
}

return ['server' => ['players' => $done]];
