# Players

See and look after the people on a game server: who is on, who was there, and who may join. Minecraft Java and Bedrock in full, and 19 more games as far as each allows.

Made by [Zrzur](https://zrzur.com), part of [Byteprint](https://github.com/byteprinthq): extensions and a new look for Pterodactyl v2.

![The Players page of a Minecraft server: who is on and everybody who was there](art/page.webp)

## What you get

A page **Players** in the menu of each server of a supported game. Other servers do not show it. The rest of this list is Minecraft (Java and Bedrock).

- **Who is on now.** The panel asks the way a game client does for its server list. When that gives no names, it asks the console with `list`, and when that does not answer either, it reads the log. The page says which of the three it was.
- **Everybody who was ever there**, from the server's own files: names it remembers, whitelist, operators, bans and the saved file of each person. With search, filters and the time they were last seen.
- **A control desk for each person** on Minecraft Java: hearts, food and experience as they are this moment, the inventory as the grid the game shows, and buttons that act on them. More below.
- **A person's page**: face, name, id, first and last visit, health, food, level, game mode, place, last death, time played and other statistics, the last visits, and what they wear, carry and keep in the ender chest, with enchantments and the contents of boxes.
- **Doing something**: message, kick, ban and unban with a reason, whitelist, operators, game mode, heal, damage, feed, make hungry, kill, give and take experience, give things, empty the inventory.
- **A teleport**: to a place in any world the server has, to somebody, back to where they last died, or to the spawn.
- **An inventory viewer and editor**: the pack, the hot bar, what they wear, the off hand and the ender chest. Take a thing away, change its number, or put something into an empty place.
- **Statistics**: time played, people killed, deaths, and four lists with search: ways gone, blocks broken, things used, creatures killed.
- **Comings and goings**: a day at a glance, with a line for each person.

While the server runs, everything is done by commands, and you see what the server answered. While it is off, whitelist, operators, bans and the whitelist switch are changed in its files.

## Every feature in pictures

### See who is on and who was there

Search, filter and sort. The page says where its list of who is on comes from.

![Three people on the server and everybody who was there before](art/page.webp)

### Look at one person

Health, place, statistics, last visits and what they wear and carry.

![The page of Benno with condition, statistics and inventory](art/person.webp)

### Teleport to a place

Choose one of the worlds the server really has. The place they are at is filled in, and numbers outside the world are refused before anything is sent.

![Dialog to teleport Benno to a place in a chosen world](art/teleport.webp)

### See and change the inventory

Point at a place, or go there with the arrow keys, to read what lies in it. Click it to take it away, change the number, or put something in.

![The inventory of Benno as a grid, with the details of a sword](art/inventory.webp)

![Dialog to take away a thing or change its number](art/item.webp)

### Give and take experience

Levels or points, to give or to take.

![Dialog to change the experience of Benno](art/experience.webp)

### Read the statistics

The first ones of each list, and all of them with search.

![Statistics of Benno with four lists](art/statistics.webp)

### Add a person

Put somebody on the whitelist, make them an operator or ban them, also if they were never there.

![Dialog to add a person by name](art/add.webp)

### Send a message

A message appears in the chat of this person only.

![Dialog with a message to Benno](art/message.webp)

### Give something

Type the id of an item and the number.

![Dialog to give Benno an item](art/give.webp)

### Ban with a reason

The page asks before it bans.

![Dialog that asks before banning Benno](art/ban.webp)

### Read a day

Who came and went on one day, with a line for each person.

![A day with the times of three people](art/day.webp)

### Other games

The same page for another game shows what that game has, and says what is missing. These pictures come from pretended game servers.

![Players of a Rust server](art/rust.webp)

### Act on a person in another game

The actions the game offers, with your notes and the history of this person.

![The page of a person on a Rust server](art/rust-person.webp)

### Ban with a time

For games that allow it, choose how long the ban lasts.

![Dialog that asks how long to ban on a Rust server](art/rust-ban.webp)

### A game that offers less

Project Zomboid keeps its lists in a database. The page says so.

![A Project Zomboid server with what the game does not offer](art/zomboid.webp)

### Settings for the owner

The owner of the panel decides what the panel asks and which rights count.

![The settings of Players in the admin area](art/admin.webp)

### In Arabic and on a phone

<img src="art/arabic.webp" width="66%" alt="The Players page in Arabic, from right to left"> <img src="art/phone.webp" width="26%" alt="The Players page on a phone">

<img src="art/person-arabic.webp" width="66%" alt="The page of Benno in Arabic, from right to left"> <img src="art/person-phone.webp" width="26%" alt="The page of Benno on a phone">

## The control desk, exactly

While somebody is on, the page asks the server itself (`data get entity`) and says at what time it read. It asks when you open the page, after each thing you do, once a minute while the page is in sight, and when you press "Read again". When the server does not answer, or is off, the page shows the saved file and says how old it is.

The table is about Java. What Bedrock can do stands under [Limits](#limits).

| What | From Minecraft | With |
|---|---|---|
| Live state | 1.13, older ones show the saved file | `data get entity` |
| Teleport to a place in a chosen world | 1.13, older ones only in the world they are in | `execute in … run tp` |
| Back to where they last died | 1.19 | the place the game keeps itself |
| Damage by an exact amount | 1.19.4 | `damage`; before that the instant damage effect, which the page says |
| Make hungry | all | the hunger effect for a moment |
| Cannot be hurt | all | resistance at its highest level |
| Experience | all; points can only be taken from 1.13 | `xp` |
| Take away, change the number, put in | all | `item replace`, before 1.17 `replaceitem` |

Good to know:

- **"Cannot be hurt" is an effect**, because the game has no command for it. It stops hits, falls, fire and most else. It does not help against the void, the command `kill` or hunger, and drinking milk ends it.
- **Flying** is only offered where a plugin with a command for it runs ([EssentialsX](https://essentialsx.net)). The game itself has none; the page then points to the modes creative and spectator. EssentialsX takes flying away again when somebody without its permission leaves and comes back; the page then shows that.
- **Before a thing is taken or changed, the server is asked what lies there now**, and the command itself looks once more. When somebody moved it meanwhile, nothing is taken and the page says so. Before 1.13 the command cannot look by itself, so a blink of time is left between the look and the change.
- **A late answer is never called done.** When the server does not say in time whether it worked, the page and the log say that nobody knows.
- Where the state of this moment cannot be read, "Cannot be hurt" and "May fly" are two buttons, on and off, because a switch would show what the server saved last.
- For somebody who is not on, what a command cannot do is shown switched off, with the reason. This extension never writes the saved file of a person.
- Every sign of a thing is our own drawing and shows its kind and material. Things from mods it does not know get a neutral sign; the name is always there to read.

## Other games

The same page works for other games. It shows only what the game really has, and says why the rest is missing. **None of these was tried with a real server**: they are built from documents and the source of third-party tools, and tried against pretended servers that answer as documented. When an answer does not have the expected shape, the page shows the lines as they came.

| Game | Who is on | Actions | Lists shown | How the panel talks to it |
|---|---|---|---|---|
| Rust | names, ids, ping | message, kick, ban with time, unban, admins | bans, admins | console |
| Project Zomboid | names | message, kick, ban, unban, off the whitelist, admins | none (database) | console |
| ARK: Survival Evolved | names, ids | message, kick, ban, unban, whitelist, admins (file) | admins | console |
| ARK: Survival Ascended | names, ids | message, kick, ban, unban, whitelist | none | console |
| Palworld | names, ids | message, kick, ban, unban | bans (file) | console |
| 7 Days to Die | names, ids, ping | message, kick, ban with time, unban | bans as printed | console |
| Counter-Strike 2 | names, ping | message, kick | none | console |
| Garry's Mod | names, ids, ping | message, kick, ban with time, unban | ban file as it is | console |
| Team Fortress 2 | names, ids, ping | message, kick, ban with time, unban, SourceMod admins | ban file, admins | console |
| Factorio | names | message, kick, ban, unban, whitelist, admins | bans, whitelist and admins as printed | console, files |
| Unturned | as printed | message, kick, ban with time, unban, permits, admins | as printed | console |
| Valheim | not available | ban, allowed list, admins | all three | files |
| Don't Starve Together | names, ids | message, kick, ban with time; unban and lists with the server off | all three | console, files |
| Terraria (TShock) | names | message, kick; ban and unban with REST | bans (REST) | REST, else console |
| Conan Exiles | names, ids | none, read only | bans as printed | RCON |
| DayZ | names, ids, ping | message, kick, ban with time, unban | bans | BattlEye |
| Arma Reforger | names, ids | kick, ban with time, unban | bans as printed | BattlEye |
| Squad | names, ids | message, kick, ban with time, unban | bans, admins | RCON |
| FiveM | names, ids, ping | message, kick (resource `rconlog`) | none | HTTP list, console |

Left out: V Rising, Satisfactory and Enshrouded (their remote controls have no players to list or act on, or were not confirmed), Arma 3 (no confirmed setup), vanilla Terraria (commands not confirmed), Hytale and SCP: Secret Laboratory (shapes not confirmed).

**Which game a server is** does not depend on the name of its egg. The surest sign counts first: the program in the start command, then the variables of the egg (Steam's app number among them), the image, the features and tags, and last the name. A profile of your own comes before all of these, then what you told Plans the egg is. An egg that asks for the Minecraft licence and starts Java or Bedrock is Minecraft whatever it is called.

**Notes and history** are kept by the panel for every game: whom it saw, what was done from this page and by whom, and notes people wrote. For games whose ban has no end of its own, the panel lifts a timed ban when the time is over (scheduler and queue worker needed, server running).

**RCON, BattlEye and REST** are only used towards the server's own address and a port that belongs to the server, with the password or token from the server's own settings. It is never shown or logged. RCON, BattlEye, FiveM's list and TShock's REST are not encrypted: keep the panel and the node on networks you trust.

### A game of your own

Admin, Extensions, Players, "Your own games": a JSON list. It may only use the console.

```json
[{
  "id": "mygame", "name": "My game", "way": "console",
  "match": { "eggs": ["my game"], "startup": ["mygame_server"] },
  "list": { "command": "who", "line": "^player (?<name>.+)$" },
  "actions": {
    "kick": { "run": ["boot {name}"] },
    "ban": { "run": ["ban {name} {time}"], "time": { "form": "{minutes}", "forever": "0" } }
  }
}]
```

Placeholders: `{name}` `{id}` `{slot}` `{reason}` `{text}` `{time}`. A part in `[brackets]` is left out when a value in it is empty. `line` is a regular expression with the groups `name`, `id`, `slot`, `ping`. With Plans installed, an egg that Plans does not recognise has Players closed, also when your list describes its game. Open it under Admin, Plans, for that egg. Until then an administrator still finds Players in that server's menu, and the page says where to open it. Values can never start a second command: quotes, backslashes and line breaks are refused, as are the signs named in `forbid`.

## Install

    byp install https://github.com/byteprinthq/players

You need Pterodactyl v2 and [byp](https://github.com/byteprinthq/byteprint). Without byp: take the `.byp` file from the newest release, rename it to
`.pteroext` and upload it under Admin, Extensions.

## With Plans

With the extension [Plans](https://github.com/byteprinthq/plans) the owner of the panel decides per game and egg where Players is open and what people may do there: send messages, kick, ban, use the whitelist, make operators, change the game mode, teleport, heal and feed, harm, change experience, make somebody impossible to hurt, give items, change single places of the inventory, empty inventories, save the worlds. This comes on top of the rights below. Bans and lists stay as they are, and timed bans still end. The console of the panel is not touched by this. `tests/plans.php` tries this with a stand-in.

## Settings

Admin, Extensions, Players:

| Setting | At first | What it does |
|---|---|---|
| Ask Mojang | on | Faces, and the id that belongs to a name while a server is off. Off: only drawn faces, and somebody the server has never seen cannot be added while it is off, unless the server runs with `online-mode=false` |
| Ask the console who is on | on | Sends `list` when the server list gives no names: at most every 25 seconds, only while somebody has the page open. It is visible in the console. Off: the log is read instead |
| Ask how somebody is now | on | Asks a Minecraft Java server for health, food, place and things of the person whose page is open. It is visible in the console. It is asked once for everybody who looks, only about people who are on, and at most 60 times a minute for a server. Off: only the saved file is read |
| Also ask for the panel's own rights | on | See below |

## Rights

The owner of a server and administrators may do everything. For subusers there are four rights:

| Right | Allows | Needs as well |
|---|---|---|
| `ext.players.view` | see everybody, their place, condition, statistics and visits | read file contents |
| `ext.players.inventory` | see what somebody carries; give, take away, change, put in and empty | for all but seeing: the console |
| `ext.players.moderate` | message, kick, ban, whitelist, teleport, game mode, heal, damage, feed, make hungry, kill, experience, cannot be hurt, fly, save the worlds | the console; while the server is off: change files |
| `ext.players.operator` | make operators and take it back | the console; while the server is off: change files |

The last column only counts while "Also ask for the panel's own rights" is on. Switch it off if helpers should be able to moderate without getting the whole console.

Everything somebody changes is written into the server's activity log. When the server does not say whether a command worked, the log says that too, and not that it was done. Controls a person may not use are not shown.

## What leaves your panel

With "Ask Mojang" on, the panel (never the browser) asks Mojang's own servers:

| Address | When | What is sent |
|---|---|---|
| `sessionserver.mojang.com`, `textures.minecraft.net` | somebody with a real account is on the page | the id of that account |
| `api.minecraftservices.com` | somebody new is added while a server is off | the name |

Faces are kept for a week, ids for a day. All servers of the panel together ask at most 60 times a minute. Nothing else leaves the panel. Addresses of people (IP) in the logs are neither shown nor kept.

To see who is on, the panel also connects to the server's own address and port, as set by the administrator.

## Limits

- When the state of this moment cannot be read (Minecraft before 1.13, or the setting is off), health, place and things come from the file the server saves now and then and when somebody leaves. They can be some minutes old then.
- The inventory of somebody who is not on can be seen, not changed.
- Statistics are only as new as the server's last save. "Save now" makes it save.
- An operator's level can only be chosen while the server is off. While it runs, the game gives everybody the level from `server.properties`.
- **Bedrock** servers keep people in a database this extension does not read: the page shows the allowlist, operators and who is on, but no health, things, statistics or days. Its commands work all the same: teleport (into the Nether and the End too), heal, damage, feed, make hungry, levels, cannot be hurt, game mode, give, empty, kill. Nobody can be asked what is so now, so "Cannot be hurt" is two buttons instead of a switch, single things cannot be taken or changed, and Bedrock says "applied damage" even when armour or protection stopped it. Bedrock has no bans, and its allowlist can only be switched on and off while the server is off.
- People from Bedrock on a Java server (Geyser with Floodgate, a dot in front of the name) work like everybody else. Only adding one who was never there needs a running server. Prefixes other than the dot are not known here.
- The last visits and the day view come from `logs/`. When the server deletes its logs, they are gone here too. The times are those of the log. At most 40 logs or 48 MB per log are read at once; the page says so when that was not enough.
- At most 10 000 saved people per server are listed, the newest first.
- A list that is damaged, too large (4 MB, `server.properties` 1 MB) or not readable is named on the page and never written. Everything else keeps working. While `server.properties` cannot be read, nobody new can be added with the server off, because it says where ids come from.
- Nothing can keep a server from starting while a list is being saved. Its state is asked right before and right after; if it started in between, the page and the log say that the change may not count.
- A ban can last from an hour to 90 days. The game's own command knows no end, so the panel lifts such a ban itself: it looks every minute whether a ban is over, and does it later if the panel, its scheduler or the node was away. A ban somebody made anew meanwhile stays. This needs the panel's scheduler (its cron entry) and its queue worker, which the panel needs anyway. The nodes are asked in the queue, so one that is slow or away holds up neither the panel nor the bans on other nodes. A ban made while the server was off also has its end in the server's file.
- The game's own pictures of things are not shown: they belong to its maker. The signs and the drawn faces are our own.
- Things from before Minecraft 1.8 have numbers. Their names come from [minecraft-data](https://github.com/PrismarineJS/minecraft-data) by PrismarineJS (MIT); a number that is not in it is shown as one.
- When the server answers nothing to a command, the page can only say that it was sent.
- Plugins that replace commands such as `ban` or `kick` get them like any other line in the console. The page knows the answers of the game itself and of EssentialsX. When another plugin answers in its own words, the page says that nobody knows whether it worked.
- The panel's own activity page shows its sentences only in English. For any other language it needs the extension [Languages](https://github.com/byteprinthq/languages); the pages of this extension do not.

## Remove it

    byp remove players

It leaves nothing on the servers. Its three tables (ends of bans, people seen, history and notes) stay in the panel's database and are used again after a
new install. `DROP TABLE plrs_bans, plrs_seen, plrs_log;` and `DELETE FROM migrations WHERE migration LIKE '%_create_plrs_%';` remove them. What you changed (bans, whitelist, operators) belongs to the server and stays. A ban for a time that was made while the server ran then has no end any more: lift those first.

## Build it yourself

    byp dev

`bash tests/run.sh <panel>` runs every test on a test panel of your computer that has the extension installed, and ends with 0 when all is right.

Tests: `tests/lift.php` puts a silent, a slow and a broken node beside the real one, `tests/attack.php` tries every right alone and hostile input, and `tests/desk.php` tries the desk against a pretended console that is late, cut, crowded or gone. `php tests/units.php` and `php tests/others.php` need only PHP (`tests/games.php` runs in a test panel like `tests/panel.php`). `units.php` needs PHP with zlib, mbstring and gd. `tests/panel.php` runs inside a test panel with a real node and makes a server of its own; its first lines say how. Not on a panel people use.

Not an official Minecraft product. Not approved by or associated with Mojang or Microsoft. By Zrzur.

## Made by Zrzur

This is part of [Byteprint](https://github.com/byteprinthq), a volunteer project by [Zrzur](https://zrzur.com), the open-source group chat for friends and communities.
Questions and wishes: the issues here, or the [Zrzur server](https://zrzur.cc/zrzur).

## Licence

[PolyForm Perimeter 1.0.0](LICENSE). Copyright (c) 2026 [Zrzur](https://zrzur.com). In plain words (the licence itself is what counts):

- You may use it for free, also on a panel you earn money with.
- You may read the code, change it for yourself, and send changes back.
- You may not sell it, sell a changed version, or offer something in its place, not even for free.
- The notice with our name stays in every copy.
- Parts that came from others keep their own licence. They are named in the file.

The source is open to read; it is not "open source" in the sense of the Open Source Initiative, because of the third point.
