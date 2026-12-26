# Changelog

## 1.2.0

A person's page on a Minecraft Java server is now a control desk.

- The state of this moment for somebody who is on: health, food, experience, place, mode and things, with the time it was read. When the server does not answer, the saved file, and the page says so
- Teleport to a place in any world the server has, and back to where somebody last died. Copy a place
- Damage by an amount, make hungry, kill, and give or take experience, next to heal and feed
- The inventory as the grid of the game, with armour, off hand and ender chest. Take away, change the number, put something into an empty place. What lies there now is compared first
- Our own signs for things, by kind and material
- "Cannot be hurt" as a switch, and "May fly" where EssentialsX runs
- Statistics with four lists, all entries and search, and a button that makes the server save
- Bedrock: teleport to a place in any world, kill, damage, make hungry, levels and "Cannot be hurt"
- The list can show only who is not on now
- For somebody who is not on, what cannot be done is shown switched off with the reason
- New for the owner: a setting for the state of this moment, and five more kinds of actions to open or close in Plans
- Answers of the server are matched to the question that was asked: a late or missing answer is "unsure", never "done"
- Kick, ban, whitelist and operators follow the server's own answer about this very person too. Before, any good news in the console at that moment counted
- The job that lifts bans for a time is one instead of two, and does not run while no ban is over. It asks the nodes in the queue: a node that is away no longer holds up the panel or the bans on other nodes
- A ban whose lifting nobody confirmed keeps its end
- How somebody is right now is asked once for everybody who looks, only about people who are on, and at most 60 times a minute for a server. A game that hangs holds up one request, not all
- A name found in the files of one server is no longer taken for the same person on another server
- The styles no longer slow down the other pages of the panel
- A file with only a number for a name in the folder of the players no longer breaks the page
- On a Factorio server with the extension Factorio there is a link to its own page

## 1.1.3

- The README says more clearly when Plans keeps a game of your own closed

## 1.1.2

- Every page of the panel starts faster: the addresses of Players are only read when somebody asks for them
- The README says which tables stay when it is removed, and how to delete them

## 1.1.1

- A full disk can no longer cut a list such as the whitelist: it is written beside the old one first. The page says that the disk is full instead of "node"
- A list that changed, or a server that started, while it was being written is not overwritten; a write that broke off in the middle is put right at the next look

## 1.1.0

- Minecraft 26.4 (Paper) writes "System chat:" before its messages: who came and went and the answers to commands are read again.
- 19 more games: who is on, kick, ban, lists, notes and history, each only as far as the game has it.
- The owner can describe further games as JSON.
- Notes and a history on every person's page, Minecraft too.
- What the plan of a server has switched off is named instead of silently missing.
- A game is recognised by its start command, variables and image too, not only by the name of its egg.
- The page is there at once; the answer of the game follows.

## 1.0.0

- With Plans: open per game and egg; a choice of the things people may do.
- First version
