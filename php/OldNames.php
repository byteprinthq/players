<?php

declare(strict_types=1);

namespace Players;

/**
 * Before Minecraft 1.8 things had numbers, and enchantments had them until 1.12.
 * The names are from minecraft-data by PrismarineJS (MIT), versions 1.7, 1.8 and 1.12: https://github.com/PrismarineJS/minecraft-data
 */
final class OldNames
{
    public const array ITEMS = [
        0 => 'Air', 1 => 'Stone', 2 => 'Grass block', 3 => 'Dirt', 4 => 'Cobblestone', 5 => 'Wood planks', 6 => 'Sapling', 7 => 'Bedrock', 8 => 'Water', 9 => 'Stationary water',
        10 => 'Lava', 11 => 'Stationary lava', 12 => 'Sand', 13 => 'Gravel', 14 => 'Gold ore', 15 => 'Iron ore', 16 => 'Coal ore', 17 => 'Wood', 18 => 'Leaves', 19 => 'Sponge',
        20 => 'Glass', 21 => 'Lapis lazuli ore', 22 => 'Lapis lazuli block', 23 => 'Dispenser', 24 => 'Sandstone', 25 => 'Note block', 26 => 'Bed', 27 => 'Powered rail',
        28 => 'Detector rail', 29 => 'Sticky piston', 30 => 'Cobweb', 31 => 'Grass', 32 => 'Dead bush', 33 => 'Piston', 34 => 'Piston extension', 35 => 'Wool',
        36 => 'Block moved by piston', 37 => 'Dandelion', 38 => 'Poppy', 39 => 'Brown mushroom', 40 => 'Red mushroom', 41 => 'Block of gold', 42 => 'Block of iron',
        43 => 'Double stone slab', 44 => 'Stone slab', 45 => 'Bricks', 46 => 'Tnt', 47 => 'Bookshelf', 48 => 'Moss stone', 49 => 'Obsidian', 50 => 'Torch', 51 => 'Fire',
        52 => 'Monster spawner', 53 => 'Oak wood stairs', 54 => 'Chest', 55 => 'Redstone wire', 56 => 'Diamond ore', 57 => 'Block of diamond', 58 => 'Crafting table',
        59 => 'Wheat', 60 => 'Farmland', 61 => 'Furnace', 62 => 'Burning furnace', 63 => 'Standing sign', 64 => 'Wooden door', 65 => 'Ladder', 66 => 'Rail',
        67 => 'Cobblestone stairs', 68 => 'Wall sign', 69 => 'Lever', 70 => 'Stone pressure plate', 71 => 'Iron door', 72 => 'Wooden pressure plate', 73 => 'Redstone ore',
        74 => 'Glowing redstone ore', 75 => 'Redstone torch', 76 => 'Redstone torch', 77 => 'Stone button', 78 => 'Snow', 79 => 'Ice', 80 => 'Snow', 81 => 'Cactus',
        82 => 'Clay', 83 => 'Sugar cane', 84 => 'Jukebox', 85 => 'Fence', 86 => 'Pumpkin', 87 => 'Netherrack', 88 => 'Soul sand', 89 => 'Glowstone', 90 => 'Nether portal',
        91 => 'Jack o\'lantern', 92 => 'Cake', 93 => 'Redstone repeater', 94 => 'Redstone repeater', 95 => 'Stained glass', 96 => 'Trapdoor', 97 => 'Monster egg',
        98 => 'Stone bricks', 99 => 'Huge brown mushroom', 100 => 'Huge red mushroom', 101 => 'Iron bars', 102 => 'Glass pane', 103 => 'Melon', 104 => 'Pumpkin stem',
        105 => 'Melon stem', 106 => 'Vines', 107 => 'Fence gate', 108 => 'Brick stairs', 109 => 'Stone brick stairs', 110 => 'Mycelium', 111 => 'Lily pad',
        112 => 'Nether brick', 113 => 'Nether brick fence', 114 => 'Nether brick stairs', 115 => 'Nether wart', 116 => 'Enchantment table', 117 => 'Brewing stand',
        118 => 'Cauldron', 119 => 'End portal', 120 => 'End portal block', 121 => 'End stone', 122 => 'Dragon egg', 123 => 'Redstone lamp', 124 => 'Redstone lamp',
        125 => 'Double wooden slab', 126 => 'Wooden slab', 127 => 'Cocoa', 128 => 'Sandstone stairs', 129 => 'Emerald ore', 130 => 'Ender chest', 131 => 'Tripwire hook',
        132 => 'Tripwire', 133 => 'Block of emerald', 134 => 'Spruce wood stairs', 135 => 'Birch wood stairs', 136 => 'Jungle wood stairs', 137 => 'Command block',
        138 => 'Beacon', 139 => 'Cobblestone wall', 140 => 'Flower pot', 141 => 'Carrot', 142 => 'Potato', 143 => 'Wooden button', 144 => 'Mob head', 145 => 'Anvil',
        146 => 'Trapped chest', 147 => 'Light weighted pressure plate', 148 => 'Heavy weighted pressure plate', 149 => 'Redstone comparator', 150 => 'Redstone comparator',
        151 => 'Daylight sensor', 152 => 'Block of redstone', 153 => 'Nether quartz ore', 154 => 'Hopper', 155 => 'Block of quartz', 156 => 'Quartz stairs',
        157 => 'Activator rail', 158 => 'Dropper', 159 => 'Stained clay', 160 => 'Stained glass pane', 161 => 'Leaves', 162 => 'Wood', 163 => 'Acacia wood stairs',
        164 => 'Dark oak wood stairs', 165 => 'Slime block', 166 => 'Barrier', 167 => 'Iron trapdoor', 168 => 'Prismarine', 169 => 'Sea lantern', 170 => 'Hay block',
        171 => 'Carpet', 172 => 'Hardened clay', 173 => 'Block of coal', 174 => 'Packed ice', 175 => 'Large flowers', 256 => 'Iron shovel', 257 => 'Iron pickaxe',
        258 => 'Iron axe', 259 => 'Flint and steel', 260 => 'Apple', 261 => 'Bow', 262 => 'Arrow', 263 => 'Coal', 264 => 'Diamond', 265 => 'Iron ingot', 266 => 'Gold ingot',
        267 => 'Iron sword', 268 => 'Wooden sword', 269 => 'Wooden shovel', 270 => 'Wooden pickaxe', 271 => 'Wooden axe', 272 => 'Stone sword', 273 => 'Stone shovel',
        274 => 'Stone pickaxe', 275 => 'Stone axe', 276 => 'Diamond sword', 277 => 'Diamond shovel', 278 => 'Diamond pickaxe', 279 => 'Diamond axe', 280 => 'Stick',
        281 => 'Bowl', 282 => 'Mushroom stew', 283 => 'Golden sword', 284 => 'Golden shovel', 285 => 'Golden pickaxe', 286 => 'Golden axe', 287 => 'String', 288 => 'Feather',
        289 => 'Gunpowder', 290 => 'Wooden hoe', 291 => 'Stone hoe', 292 => 'Iron hoe', 293 => 'Diamond hoe', 294 => 'Golden hoe', 295 => 'Seeds', 296 => 'Wheat',
        297 => 'Bread', 298 => 'Leather cap', 299 => 'Leather tunic', 300 => 'Leather pants', 301 => 'Leather boots', 302 => 'Chain helmet', 303 => 'Chain chestplate',
        304 => 'Chain leggings', 305 => 'Chain boots', 306 => 'Iron helmet', 307 => 'Iron chestplate', 308 => 'Iron leggings', 309 => 'Iron boots', 310 => 'Diamond helmet',
        311 => 'Diamond chestplate', 312 => 'Diamond leggings', 313 => 'Diamond boots', 314 => 'Golden helmet', 315 => 'Golden chestplate', 316 => 'Golden leggings',
        317 => 'Golden boots', 318 => 'Flint', 319 => 'Raw porkchop', 320 => 'Cooked porkchop', 321 => 'Painting', 322 => 'Golden apple', 323 => 'Sign', 324 => 'Oak door',
        325 => 'Bucket', 326 => 'Water bucket', 327 => 'Lava bucket', 328 => 'Minecart', 329 => 'Saddle', 330 => 'Iron door', 331 => 'Redstone', 332 => 'Snowball',
        333 => 'Boat', 334 => 'Leather', 335 => 'Milk', 336 => 'Brick', 337 => 'Clay', 338 => 'Sugar canes', 339 => 'Paper', 340 => 'Book', 341 => 'Slimeball',
        342 => 'Minecart with chest', 343 => 'Minecart with furnace', 344 => 'Egg', 345 => 'Compass', 346 => 'Fishing rod', 347 => 'Clock', 348 => 'Glowstone dust',
        349 => 'Fish', 350 => 'Cooked fish', 351 => 'Dye', 352 => 'Bone', 353 => 'Sugar', 354 => 'Cake', 355 => 'Bed', 356 => 'Redstone repeater', 357 => 'Cookie', 358 => 'Map',
        359 => 'Shears', 360 => 'Melon', 361 => 'Pumpkin seeds', 362 => 'Melon seeds', 363 => 'Raw beef', 364 => 'Steak', 365 => 'Raw chicken', 366 => 'Cooked chicken',
        367 => 'Rotten flesh', 368 => 'Ender pearl', 369 => 'Blaze rod', 370 => 'Ghast tear', 371 => 'Gold nugget', 372 => 'Nether wart', 373 => 'Potion', 374 => 'Glass bottle',
        375 => 'Spider eye', 376 => 'Fermented spider eye', 377 => 'Blaze powder', 378 => 'Magma cream', 379 => 'Brewing stand', 380 => 'Cauldron', 381 => 'Eye of ender',
        382 => 'Glistering melon', 383 => 'Spawn egg', 384 => 'Bottle o\' enchanting', 385 => 'Fire charge', 386 => 'Book and quill', 387 => 'Written book', 388 => 'Emerald',
        389 => 'Item frame', 390 => 'Flower pot', 391 => 'Carrot', 392 => 'Potato', 393 => 'Baked potato', 394 => 'Poisonous potato', 395 => 'Empty map', 396 => 'Golden carrot',
        397 => 'Skull', 398 => 'Carrot on a stick', 399 => 'Nether star', 400 => 'Pumpkin pie', 401 => 'Firework rocket', 402 => 'Firework star', 403 => 'Enchanted book',
        404 => 'Redstone comparator', 405 => 'Nether brick', 406 => 'Nether quartz', 407 => 'Minecart with tnt', 408 => 'Minecart with hopper', 417 => 'Iron horse armor',
        418 => 'Gold horse armor', 419 => 'Diamond horse armor', 420 => 'Lead', 421 => 'Name tag', 422 => 'Minecart with command block', 425 => 'Banner', 2256 => '13 disc',
        2257 => 'Cat disc', 2258 => 'Blocks disc', 2259 => 'Chirp disc', 2260 => 'Far disc', 2261 => 'Mall disc', 2262 => 'Mellohi disc', 2263 => 'Stal disc',
        2264 => 'Strad disc', 2265 => 'Ward disc', 2266 => '11 disc', 2267 => 'Wait disc',
    ];

    public const array ENCHANTMENTS = [
        0 => 'Protection', 1 => 'Fire protection', 2 => 'Feather falling', 3 => 'Blast protection', 4 => 'Projectile protection', 5 => 'Respiration', 6 => 'Aqua affinity',
        7 => 'Thorns', 8 => 'Depth strider', 9 => 'Frost walker', 10 => 'Curse of binding', 16 => 'Sharpness', 17 => 'Smite', 18 => 'Bane of arthropods', 19 => 'Knockback',
        20 => 'Fire aspect', 21 => 'Looting', 22 => 'Sweeping edge', 32 => 'Efficiency', 33 => 'Silk touch', 34 => 'Unbreaking', 35 => 'Fortune', 48 => 'Power', 49 => 'Punch',
        50 => 'Flame', 51 => 'Infinity', 61 => 'Luck of the sea', 62 => 'Lure', 70 => 'Mending', 71 => 'Curse of vanishing',
    ];
}
