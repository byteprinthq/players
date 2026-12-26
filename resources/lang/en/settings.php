<?php

return [
    'rights' => 'The people on a game server.',
    'right_view' => 'See who is and was there, their place, condition and statistics. Also needs the right to read file contents.',
    'right_inventory' => 'See what people carry, give them things, take or change single things and empty their inventory. Changing also needs the right to use the console.',
    'right_moderate' => 'Message, kick, ban, whitelist, teleport, game mode, heal, feed, damage, kill, experience, protection and saving. Also needs the right to use the console, or to change files while the server is off.',
    'right_operator' => 'Make people operators and take it back. Also needs the right to use the console, or to change files while the server is off.',
    'mojang' => 'Ask Mojang',
    'mojang_help' => 'For faces, and for the id of a name while a server is off. The panel asks, never the browser, and keeps the answers. Off: drawn faces only.',
    'console' => 'Ask the console who is on',
    'console_help' => 'When the server list gives no names, the command list is sent, at most every 25 seconds and only while somebody has the page open. It shows in the console. Off: the log is read instead.',
    'live' => 'Ask how somebody is now',
    'live_help' => 'While somebody looks at a person\'s page, the server is asked for health, place and inventory, at most once a minute and when Read again is pressed. The commands show in the console, and operators who see the messages of commands see them too. Off: the page shows what the server saved last.',
    'strict' => 'Also ask for the panel\'s own rights',
    'strict_help' => 'On: a subuser also needs the right for the console or the files. Off: the rights of Players are enough, so a helper can moderate without the whole console.',
    'profiles' => 'Your own games',
    'profiles_help' => 'A JSON list of profiles for games this extension does not know, or to replace one. Only the console is used. See the README. Each profile needs id, name, way (console), match and actions; list is optional. With Plans installed, an egg Plans does not recognise stays closed until you open it: Admin, Plans, Eggs.',
];
