import type { CSSProperties, ReactNode } from 'react';

/**
 * Our own signs for things: one drawing for each kind, in the colour of its material. The pictures of the game belong to its maker and are not used.
 * --m is the colour, --d a darker one, --l a lighter one, --w the wood of handles.
 */
const wood = <rect x='14.4' y='9' width='3.2' height='21' rx='1.6' fill='var(--w)' />;
const turned = (inside: ReactNode) => <g transform='rotate(45 16 16)'>{inside}</g>;
const cube = (
    <>
        <path d='M15 3.6a2 2 0 0 1 2 0l9.9 5.3-10.9 6-10.9-6z' fill='var(--l)' />
        <path d='M4 10.6 15.2 16.7v12.6L5 23.8a2 2 0 0 1-1-1.7z' fill='var(--m)' />
        <path d='M28 10.6 16.8 16.7v12.6L27 23.8a2 2 0 0 0 1-1.7z' fill='var(--d)' />
    </>
);
const bottle = (
    <>
        <rect x='12.5' y='3' width='7' height='3.4' rx='1.2' fill='var(--w)' />
        <path d='M13.5 7.4h5v5.2a9 9 0 1 1-5 0z' fill='#c9d6df' />
        <path d='M8.6 19.5h14.8a7.4 7.4 0 1 1-14.8 0z' fill='var(--m)' />
    </>
);
const bucket = (
    <>
        <path d='M7.5 11a8.5 7 0 0 1 17 0' fill='none' stroke='#9aa1ad' strokeWidth='1.8' />
        <path d='M5.5 11.5h21l-2.6 15a2.4 2.4 0 0 1-2.4 2h-11a2.4 2.4 0 0 1-2.4-2z' fill='#c4c9d1' />
        <ellipse cx='16' cy='11.5' rx='10.5' ry='3.4' fill='var(--m)' />
    </>
);

const signs = {
    sword: turned(<><path d='M16 1.5 20 6.5v14.7a1 1 0 0 1-1 1h-6a1 1 0 0 1-1-1V6.5z' fill='var(--m)' /><path d='M16 1.5 20 6.5v14.7a1 1 0 0 1-1 1h-3z' fill='var(--d)' /><rect x='13.7' y='23.6' width='4.6' height='7' rx='1.8' fill='var(--w)' /></>),
    pickaxe: turned(<>{wood}<path d='M2.5 12.5C6.5 5 11 2.5 16 2.5S25.5 5 29.5 12.5C24.5 9.3 20.5 8.3 16 8.3S7.5 9.3 2.5 12.5z' fill='var(--m)' /></>),
    axe: turned(<>{wood}<path d='M12.8 4.5c0-1 .8-1.8 1.8-1.8H18c6 0 9.5 4.2 9.5 11-3-2.2-6-2.7-9.5-1.7h-3.4c-1 0-1.8-.8-1.8-1.8z' fill='var(--m)' /></>),
    shovel: turned(<><rect x='14.4' y='14' width='3.2' height='16.5' rx='1.6' fill='var(--w)' /><path d='M16 1.5c3.7 1.9 5.5 4.7 5.5 8.3v4.7c0 1-.8 1.7-1.7 1.7h-7.6c-1 0-1.7-.8-1.7-1.7V9.8c0-3.6 1.8-6.4 5.5-8.3z' fill='var(--m)' /></>),
    hoe: turned(<>{wood}<path d='M5 9.5C5.5 5.5 8 3.5 12 3.5h5.5c1.2 0 2 .8 2 2v2c0 1.2-.8 2-2 2H12c-3 0-5 0-7 0z' fill='var(--m)' /></>),
    spear: turned(<><rect x='14.7' y='10' width='2.6' height='21' rx='1.3' fill='var(--w)' /><path d='M16 .5 20 7l-2.5 5h-3L12 7z' fill='var(--m)' /></>),
    trident: turned(<><rect x='14.7' y='12' width='2.6' height='19' rx='1.3' fill='var(--d)' /><path d='M8 3v6.5c0 3 2 4.5 4.5 4.5h7c2.5 0 4.5-1.5 4.5-4.5V3M16 1.5V13' fill='none' stroke='var(--m)' strokeWidth='2.8' strokeLinecap='round' /></>),
    mace: turned(<>{wood}<rect x='9' y='2' width='14' height='11' rx='3' fill='var(--m)' /><rect x='9' y='6.3' width='14' height='2.4' fill='var(--d)' /></>),
    bow: <><path d='M7 4c13 1 20 8 21 21' fill='none' stroke='var(--m)' strokeWidth='3.2' strokeLinecap='round' /><path d='M7 4 28 25' stroke='#c9ced6' strokeWidth='1.2' /></>,
    crossbow: turned(<><rect x='13.8' y='6' width='4.4' height='24' rx='2' fill='var(--w)' /><path d='M3 13C6 6 11 3.5 16 3.5S26 6 29 13' fill='none' stroke='var(--m)' strokeWidth='3' strokeLinecap='round' /></>),
    arrow: turned(<><rect x='15' y='7' width='2' height='18' fill='var(--w)' /><path d='M16 1 20 8.5h-8z' fill='var(--m)' /><path d='M16 22l4 3.5V31l-4-3-4 3v-5.5z' fill='#c9ced6' /></>),
    shield: <><path d='M16 2.5c3 1.5 6.5 2.3 11 2.3V16c0 6.5-4.5 11-11 13.8C9.5 27 5 22.5 5 16V4.8c4.5 0 8-.8 11-2.3z' fill='var(--m)' /><path d='M16 2.5c3 1.5 6.5 2.3 11 2.3V16c0 6.5-4.5 11-11 13.8z' fill='var(--d)' /></>,
    helmet: <><path d='M5 17C5 9 9.5 4.5 16 4.5S27 9 27 17v7.5c0 1-.7 1.7-1.7 1.7h-3.1c-1 0-1.7-.7-1.7-1.7V19h-9v5.5c0 1-.7 1.7-1.7 1.7H6.7c-1 0-1.7-.7-1.7-1.7z' fill='var(--m)' /><path d='M5 14.5h22v2.8H5z' fill='var(--d)' /></>,
    chestplate: <><path d='M10.5 4c1 3 3 4.3 5.5 4.3S20.5 7 21.5 4l6 2.7c.7.3 1 1 .9 1.7l-1 6.6-4.4-.8V26c0 1-.8 1.8-1.8 1.8H10.8C9.8 27.8 9 27 9 26V14.2L4.6 15l-1-6.6c-.1-.7.2-1.4.9-1.7z' fill='var(--m)' /><path d='M9 18h14v2.6H9z' fill='var(--d)' /></>,
    leggings: <><path d='M9 3.5h14c.9 0 1.6.6 1.7 1.5L26.6 27c.1 1-.7 1.9-1.7 1.9h-4.1c-.9 0-1.5-.6-1.7-1.4L16 14l-3.1 13.5c-.2.8-.8 1.4-1.7 1.4H7.1c-1 0-1.8-.9-1.7-1.9L7.3 5c.1-.9.8-1.5 1.7-1.5z' fill='var(--m)' /><path d='M7.3 5c.1-.9.8-1.5 1.7-1.5h14c.9 0 1.6.6 1.7 1.5l.2 3H7.1z' fill='var(--d)' /></>,
    boots: <><path d='M6.5 6h6c.8 0 1.5.7 1.5 1.5v17c0 .8-.7 1.5-1.5 1.5H4c-.8 0-1.5-.7-1.5-1.5v-1.7c0-3 2.5-3.3 2.5-6V7.5C5 6.7 5.7 6 6.5 6zM25.5 6h-6c-.8 0-1.5.7-1.5 1.5v17c0 .8.7 1.5 1.5 1.5H28c.8 0 1.5-.7 1.5-1.5v-1.7c0-3-2.5-3.3-2.5-6V7.5C27 6.7 26.3 6 25.5 6z' fill='var(--m)' /><path d='M5 10.5h9V13H5zM18 10.5h9V13h-9z' fill='var(--d)' /></>,
    wings: <><path d='M15 6C8 3.5 3 8.5 3 17c0 4.5.7 8 2 11.5C10 27 15 20 15 12z' fill='var(--m)' /><path d='M17 6c7-2.5 12 2.5 12 11 0 4.5-.7 8-2 11.5C22 27 17 20 17 12z' fill='var(--d)' /></>,
    block: cube,
    ore: <>{cube}<path d='M8 15.5l2.5 1.4v2.8L8 18.3zM11 21.5l2.2 1.2v2.6L11 24.1zM6 20.5l1.8 1v2.2l-1.8-1zM19 18.5l2.3-1.3V20L19 21.3zM23.5 20.5l2.2-1.2v2.6l-2.2 1.2zM14 7.5l2.5-1.3 2.5 1.3-2.5 1.4zM20 10l2-1 2 1-2 1.1z' fill='var(--o)' /></>,
    log: <><path d='M5 8.5h22V24c0 2.8-5 4.7-11 4.7S5 26.8 5 24z' fill='var(--d)' /><ellipse cx='16' cy='8.5' rx='11' ry='5' fill='var(--l)' /><ellipse cx='16' cy='8.5' rx='6.2' ry='2.6' fill='none' stroke='var(--m)' strokeWidth='1.5' /></>,
    slab: <><path d='M15 9.6a2 2 0 0 1 2 0l9.9 5.3-10.9 6-10.9-6z' fill='var(--l)' /><path d='M4 16.6l11.2 6.1v5.6L5 22.8a2 2 0 0 1-1-1.7z' fill='var(--m)' /><path d='M28 16.6l-11.2 6.1v5.6L27 22.8a2 2 0 0 0 1-1.7z' fill='var(--d)' /></>,
    stairs: <path d='M4 27.5V20c0-1 .7-1.7 1.7-1.7H12v-5.6c0-1 .7-1.7 1.7-1.7H20V5.7C20 4.7 20.7 4 21.7 4h4.6c1 0 1.7.7 1.7 1.7v21.8c0 1-.7 1.7-1.7 1.7H5.7c-1 0-1.7-.7-1.7-1.7z' fill='var(--m)' />,
    pane: <><rect x='5' y='4' width='22' height='24' rx='2.5' fill='var(--m)' opacity='.55' /><path d='M9 17 18 7.5M10 23.5 23 10' stroke='#fff' strokeOpacity='.7' strokeWidth='2' strokeLinecap='round' /></>,
    plant: <><path d='M16 30V13' stroke='var(--d)' strokeWidth='2.6' strokeLinecap='round' /><path d='M16 20C8 20 4.5 15.5 4 8.5 11.5 9 16 13 16 20z' fill='var(--m)' /><path d='M16 15c0-7 4-11 12-12 0 7.5-4 12-12 12z' fill='var(--l)' /></>,
    flower: <><path d='M16 30V16' stroke='#4f9a52' strokeWidth='2.6' strokeLinecap='round' /><path d='M16 26c4.5 0 7-2 7.5-6-4.5 0-7.5 2-7.5 6z' fill='#4f9a52' /><g fill='var(--m)'><circle cx='16' cy='5.8' r='4' /><circle cx='21' cy='9.4' r='4' /><circle cx='19.1' cy='15.2' r='4' /><circle cx='12.9' cy='15.2' r='4' /><circle cx='11' cy='9.4' r='4' /></g><circle cx='16' cy='10.8' r='3' fill='#f2c84b' /></>,
    grain: <><path d='M16 30V12' stroke='var(--d)' strokeWidth='2.2' strokeLinecap='round' /><path d='M16 2c2.5 2 2.5 5 0 7-2.5-2-2.5-5 0-7zM15 15C11 15 9 12.5 9 9c4 0 6 2.5 6 6zM17 15c4 0 6-2.5 6-6-4 0-6 2.5-6 6zM15 22c-4 0-6-2.5-6-6 4 0 6 2.5 6 6zM17 22c4 0 6-2.5 6-6-4 0-6 2.5-6 6z' fill='var(--m)' /></>,
    mushroom: <><path d='M12.5 16h7l1 10.5c.1 1-.7 2-1.7 2h-5.6c-1 0-1.8-1-1.7-2z' fill='#e9dfcb' /><path d='M3.5 16.5C3.5 9 9 3.5 16 3.5S28.5 9 28.5 16.5c0 1-.7 1.7-1.7 1.7H5.2c-1 0-1.7-.7-1.7-1.7z' fill='var(--m)' /></>,
    ingot: <><path d='M10.7 8.5h10.6c.7 0 1.3.4 1.6 1l2 4H7.1l2-4c.3-.6.9-1 1.6-1z' fill='var(--l)' /><path d='M6.6 14.5h18.8l3.5 7.7c.5 1.2-.3 2.5-1.6 2.5H4.7c-1.3 0-2.1-1.3-1.6-2.5z' fill='var(--m)' /></>,
    nugget: <><path d='M8 13l6-4 6 2 3 6-3 6-8 1-5-5z' fill='var(--m)' /><path d='M14 9l6 2 3 6-7-1z' fill='var(--l)' /></>,
    raw: <><path d='M9 7l8-3 7 4 5 9-3 8-9 3-9-2-5-8z' fill='var(--m)' /><path d='M17 4l7 4 5 9-8-1-6-5z' fill='var(--l)' /><path d='M13 28l9-7 4 4-9 3z' fill='var(--d)' /></>,
    gem: <><path d='M9.5 5h13L29 12.5 16 28.5 3 12.5z' fill='var(--m)' /><path d='M9.5 5h13l-3 7.5h-7zM3 12.5h9.5L16 28.5z' fill='var(--l)' /><path d='M29 12.5h-9.5L16 28.5z' fill='var(--d)' /></>,
    shard: <><path d='M17 2l5 6-3 21-6-3-1-16z' fill='var(--m)' /><path d='M17 2l5 6-3 21-1-18z' fill='var(--d)' /><path d='M8 14l4 3 .8 9L8 24l-2-6zM24.5 16l3 3-2 6-4.5 3z' fill='var(--l)' /></>,
    dust: <><path d='M3 25.5C6 17 11 12.5 16 12.5S26 17 29 25.5c.3 1-.4 2-1.5 2h-23c-1.1 0-1.8-1-1.5-2z' fill='var(--m)' /><path d='M16 12.5c5 0 10 4.5 13 13 .3 1-.4 2-1.5 2H20c1-6-.500-11-4-15z' fill='var(--d)' /><circle cx='10' cy='8' r='1.7' fill='var(--m)' /><circle cx='21' cy='6.5' r='1.4' fill='var(--m)' /></>,
    meat: <><path d='M20 20l5.5 5.5' stroke='#eee3d0' strokeWidth='3.4' strokeLinecap='round' /><circle cx='27.5' cy='24.8' r='2.3' fill='#eee3d0' /><circle cx='24.8' cy='27.5' r='2.3' fill='#eee3d0' /><path d='M4 11.5C4 6.5 8 3 13 3c6.5 0 11.5 5.5 11.5 11 0 4.8-3.5 9-8.5 9C9 23 4 17.5 4 11.5z' fill='var(--m)' /><path d='M8 10.5C8.3 8 10 6.5 12.5 6.5' fill='none' stroke='var(--l)' strokeWidth='2.2' strokeLinecap='round' /></>,
    bread: <><path d='M3 17c0-6 5.5-9.5 13-9.5S29 11 29 17v5.5c0 1.4-1.1 2.5-2.5 2.5h-21A2.5 2.5 0 0 1 3 22.5z' fill='var(--m)' /><path d='M10 12l2 5M16 11v5.5M22 12l-2 5' stroke='var(--l)' strokeWidth='2.4' strokeLinecap='round' /></>,
    apple: <><path d='M16 10c-2-2-11.5-2.5-11.5 7 0 6 4 12 8 12 1.5 0 2.2-.7 3.5-.7s2 .7 3.5.7c4 0 8-6 8-12 0-9.5-9.5-9-11.5-7z' fill='var(--m)' /><path d='M16 10c0-3 .7-5 2.5-7' fill='none' stroke='#7b5836' strokeWidth='2.2' strokeLinecap='round' /><path d='M19 7.5c2.5.5 5-.5 6-3.5-3-.5-5.5.8-6 3.5z' fill='#58a05a' /></>,
    root: <><path d='M20 9.5c3 1.5 3.7 4 2 7C18.5 22.5 12 27.5 4.5 28.7c-.9.2-1.5-.5-1.3-1.3C4.5 20 9.5 13.5 15.5 10c1.6-1 3-1.2 4.5-.5z' fill='var(--m)' /><path d='M20.5 11C20 7.5 21 4.5 23.5 2.5M21.5 11.5c1.5-2.5 4-4 7.5-4' fill='none' stroke='#58a05a' strokeWidth='2.6' strokeLinecap='round' /></>,
    melon: <><path d='M3 10.5h26C29 19.5 23.5 26 16 26S3 19.5 3 10.5z' fill='#58a05a' /><path d='M6 10.5h20c0 7-4 12-10 12s-10-5-10-12z' fill='var(--m)' /><g fill='#3a2a2a'><circle cx='12' cy='14' r='1.1' /><circle cx='17' cy='17' r='1.1' /><circle cx='21' cy='13.5' r='1.1' /></g></>,
    fish: <><path d='M22 16l7-6.5v13z' fill='var(--d)' /><path d='M2.5 16C5.5 10 10 7.5 15 7.5S23 11 25 16c-2 5-5 8.5-10 8.5S5.5 22 2.5 16z' fill='var(--m)' /><circle cx='9' cy='14.5' r='1.5' fill='#26282e' /></>,
    bowl: <><ellipse cx='16' cy='13' rx='13' ry='5' fill='var(--m)' /><path d='M3 13.5h26C29 21.5 24 27 16 27S3 21.5 3 13.5z' fill='var(--w)' /></>,
    cake: <><path d='M4 15h24v10c0 1.4-1.1 2.5-2.5 2.5h-19A2.5 2.5 0 0 1 4 25z' fill='var(--w)' /><path d='M4 14.5C4 10 9 7.5 16 7.5S28 10 28 14.5v3c0 1.5-2 2-3 .8-1 1.6-3 1.6-4 0-1 1.6-3.5 1.6-4.8 0-1.2 1.6-3.7 1.6-4.7 0-1 1.6-3 1.6-4 0-1.2 1.2-3.5.7-3.5-.8z' fill='#f1e9e4' /><circle cx='12' cy='11.5' r='1.7' fill='var(--m)' /><circle cx='20' cy='11.5' r='1.7' fill='var(--m)' /></>,
    cookie: <><circle cx='16' cy='16' r='12.5' fill='var(--m)' /><g fill='#5b3a24'><circle cx='11.5' cy='12' r='2' /><circle cx='19.5' cy='11' r='1.7' /><circle cx='14.5' cy='20' r='2' /><circle cx='21.5' cy='19' r='1.7' /></g></>,
    egg: <><path d='M16 3c5.5 0 10 8.5 10 15.5C26 25 21.5 29 16 29S6 25 6 18.5C6 11.5 10.5 3 16 3z' fill='var(--m)' /><path d='M10.5 17c.2-3.5 1.5-6.5 3.2-8.5' fill='none' stroke='var(--l)' strokeWidth='2.2' strokeLinecap='round' /></>,
    spawn: <><path d='M16 3c5.5 0 10 8.5 10 15.5C26 25 21.5 29 16 29S6 25 6 18.5C6 11.5 10.5 3 16 3z' fill='var(--m)' /><g fill='var(--l)'><circle cx='12.5' cy='13' r='2.2' /><circle cx='19.5' cy='16' r='2.6' /><circle cx='13' cy='21.5' r='2.3' /></g></>,
    potion: bottle,
    book: <><path d='M8.5 3.5H24c1 0 1.7.7 1.7 1.7v20.6c0 1-.7 1.7-1.7 1.7H8.5A3.5 3.5 0 0 1 5 24V7a3.5 3.5 0 0 1 3.5-3.5z' fill='var(--m)' /><path d='M8.8 21.8h16.9v3.4H8.8a1.7 1.7 0 0 1 0-3.4z' fill='#efe7d8' /><path d='M11 9h9M11 13h6' stroke='var(--l)' strokeWidth='2' strokeLinecap='round' /></>,
    paper: <><path d='M8.5 3H19l6.5 6.5V27c0 1.1-.9 2-2 2h-15c-1.1 0-2-.9-2-2V5c0-1.1.9-2 2-2z' fill='var(--m)' /><path d='M19 3l6.5 6.5h-5c-.8 0-1.5-.7-1.5-1.5z' fill='var(--d)' /><path d='M11 15h10M11 19.5h10M11 24h6' stroke='var(--d)' strokeWidth='1.8' strokeLinecap='round' /></>,
    map: <><path d='M3 7l8.5-3 9 3L29 4v21l-8.5 3-9-3L3 28z' fill='var(--m)' /><path d='M11.5 4v21l-8.5 3V7zM20.5 7 29 4v21l-8.5 3z' fill='var(--l)' /><path d='M7 20c3-6 6 1 9-4s5-3 8-7' fill='none' stroke='#c0563f' strokeWidth='1.8' strokeLinecap='round' strokeDasharray='2.6 3' /></>,
    bucket,
    chest: <><path d='M4 14V11c0-3 2-5 5-5h14c3 0 5 2 5 5v3z' fill='var(--l)' /><path d='M4 15.5h24V25c0 1.1-.9 2-2 2H6c-1.1 0-2-.9-2-2z' fill='var(--m)' /><rect x='13.5' y='12.5' width='5' height='6.5' rx='1.5' fill='#d9dde3' /></>,
    shulker: <><path d='M4 15.5V9c0-1.9 1.6-3.5 3.5-3.5h17c1.9 0 3.5 1.6 3.5 3.5v6.5l-4 3h-3.5l-3-2.5h-3l-3 2.5H8z' fill='var(--m)' /><path d='M4 18.5l3.3 2.5h5l3-2.5h1.4l3 2.5h5l3.3-2.5V24c0 1.9-1.6 3.5-3.5 3.5h-17A3.5 3.5 0 0 1 4 24z' fill='var(--d)' /></>,
    bed: <><path d='M3 10v16M29 18v8' stroke='var(--w)' strokeWidth='2.6' strokeLinecap='round' /><path d='M3 17h22c2.2 0 4 1.5 4 3.5v2H3z' fill='var(--m)' /><rect x='5' y='12.5' width='8' height='5' rx='2' fill='#efece6' /></>,
    door: <><rect x='7' y='2.5' width='18' height='27' rx='2.2' fill='var(--m)' /><rect x='10.5' y='6' width='11' height='8' rx='1.2' fill='var(--d)' /><circle cx='21' cy='18.5' r='1.5' fill='#e8d9b0' /></>,
    sign: <><path d='M16 20v10' stroke='var(--w)' strokeWidth='3' strokeLinecap='round' /><rect x='3' y='4.5' width='26' height='16' rx='2.2' fill='var(--m)' /><path d='M8 10h16M8 15h10' stroke='var(--d)' strokeWidth='2' strokeLinecap='round' /></>,
    banner: <><path d='M8 3v27' stroke='var(--w)' strokeWidth='2.6' strokeLinecap='round' /><path d='M10.5 4.5H26v18l-7.7-4.2-7.8 4.2z' fill='var(--m)' /></>,
    torch: <><path d='M16 14.5V29' stroke='var(--w)' strokeWidth='4' strokeLinecap='round' /><path d='M16 2.5c4 4 5.5 6.5 5.5 9A5.5 5.5 0 0 1 16 17a5.5 5.5 0 0 1-5.5-5.5c0-2.5 1.5-5 5.5-9z' fill='var(--m)' /><path d='M16 8.5c1.7 1.7 2.3 2.8 2.3 4a2.3 2.3 0 0 1-4.6 0c0-1.2.6-2.3 2.3-4z' fill='#fff0c2' /></>,
    lantern: <><path d='M12 7.5a4 4 0 0 1 8 0' fill='none' stroke='#7d838e' strokeWidth='2.2' /><path d='M8.5 9.5c0-1.1.9-2 2-2h11c1.1 0 2 .9 2 2V26c0 1.7-1.3 3-3 3h-9c-1.7 0-3-1.3-3-3z' fill='#7d838e' /><rect x='11.5' y='12.5' width='9' height='12' rx='2' fill='var(--m)' /></>,
    candle: <><path d='M16 2.5c2 2.3 2.7 3.5 2.7 4.8a2.7 2.7 0 0 1-5.4 0c0-1.3.7-2.5 2.7-4.8z' fill='#f2b84b' /><rect x='11.5' y='12' width='9' height='17' rx='2' fill='var(--m)' /></>,
    rail: <><path d='M13 8h6M13 16h6M13 24h6' stroke='var(--w)' strokeWidth='3.4' /><path d='M10.5 3.5v25M21.5 3.5v25' stroke='var(--m)' strokeWidth='2.6' strokeLinecap='round' /></>,
    minecart: <><path d='M3.5 9.5h25l-2.7 12c-.2.9-1 1.5-1.9 1.5H8.1c-.9 0-1.7-.6-1.9-1.5z' fill='var(--m)' /><circle cx='10.5' cy='25.5' r='3' fill='var(--d)' /><circle cx='21.5' cy='25.5' r='3' fill='var(--d)' /></>,
    boat: <><path d='M2.5 14.5h27c0 6-3.5 10.5-8 10.5h-11c-4.5 0-8-4.5-8-10.5z' fill='var(--m)' /><path d='M4 14.5c2-2.5 6-4 12-4s10 1.5 12 4z' fill='var(--d)' /></>,
    saddle: <><path d='M4 12c4-1 5.5-5 9-5 4 0 3.5 3.5 8 3.5 3 0 4.5-1.5 7-1 .5 5-2 9-7 9.5v3c0 1.1-.9 2-2 2h-5c-1.1 0-2-.9-2-2v-3.3C7.5 18.2 4.5 16 4 12z' fill='var(--m)' /><circle cx='16.5' cy='26.5' r='2.8' fill='none' stroke='#b9bec7' strokeWidth='1.8' /></>,
    stick: turned(<rect x='14.2' y='2' width='3.6' height='28' rx='1.8' fill='var(--m)' />),
    rod: <><path d='M4 28 23 5' stroke='var(--w)' strokeWidth='3' strokeLinecap='round' /><path d='M23 5c3 5 3.5 9 3.5 15' fill='none' stroke='#c9ced6' strokeWidth='1.4' /><path d='M26.5 20v3.5a2.5 2.5 0 0 1-5 0' fill='none' stroke='var(--m)' strokeWidth='2' strokeLinecap='round' /></>,
    string: <path d='M5 25c0-9 7-2 8-8s-5-6-3-10 10-2 9 4-1 6 3 6 5 3 4 8' fill='none' stroke='var(--m)' strokeWidth='2.2' strokeLinecap='round' />,
    feather: <><path d='M27.5 4C16 3.5 8.5 10 8 21.5 19 22 27 15 27.5 4z' fill='var(--m)' /><path d='M4 28 21 11' stroke='var(--d)' strokeWidth='2.2' strokeLinecap='round' /></>,
    bone: <><path d='M9.5 22.5l13-13' stroke='var(--m)' strokeWidth='4.6' /><circle cx='6.5' cy='21.5' r='3.5' fill='var(--m)' /><circle cx='10.5' cy='25.5' r='3.5' fill='var(--m)' /><circle cx='21.5' cy='6.5' r='3.5' fill='var(--m)' /><circle cx='25.5' cy='10.5' r='3.5' fill='var(--m)' /></>,
    orb: <><circle cx='16' cy='16' r='12.5' fill='var(--m)' /><path d='M8.5 14.5a7.7 7.7 0 0 1 6-6' fill='none' stroke='var(--l)' strokeWidth='2.6' strokeLinecap='round' /><path d='M27.5 21A12.5 12.5 0 0 1 9 26.4c7 1.1 14-1 18.5-5.4z' fill='var(--d)' /></>,
    disc: <><circle cx='16' cy='16' r='13' fill='#4c505a' /><circle cx='16' cy='16' r='9.3' fill='none' stroke='#6b707c' strokeWidth='1.2' /><circle cx='16' cy='16' r='5.5' fill='var(--m)' /><circle cx='16' cy='16' r='1.5' fill='#4c505a' /></>,
    tag: <><path d='M17 4h9c1.1 0 2 .9 2 2v9c0 .5-.2 1-.6 1.4L16.2 27.6c-.8.8-2 .800-2.8 0l-9-9c-.8-.8-.8-2 0-2.8L15.6 4.6c.4-.4.9-.6 1.4-.6z' fill='var(--m)' /><circle cx='23' cy='9' r='2' fill='var(--card)' /></>,
    dial: <><circle cx='16' cy='16' r='13' fill='var(--m)' /><circle cx='16' cy='16' r='9.5' fill='#f0ece2' /><path d='M16 16 21 9.5' stroke='#c0453a' strokeWidth='2.6' strokeLinecap='round' /><path d='M16 16l-4 5' stroke='#5a5f6a' strokeWidth='2.6' strokeLinecap='round' /></>,
    shears: <><path d='M10 3.5 14.2 17M22 3.5 17.8 17' stroke='#c4c9d1' strokeWidth='3.6' strokeLinecap='round' /><path d='M14 17.5a6 6 0 1 0 4 0' fill='none' stroke='var(--m)' strokeWidth='3' strokeLinecap='round' /></>,
    rocket: <><path d='M16 1.5 22 8.5v13.3c0 .7-.5 1.2-1.2 1.2h-9.6c-.7 0-1.2-.5-1.2-1.2V8.5z' fill='var(--m)' /><path d='M16 1.5 22 8.5H10z' fill='#efece6' /><path d='M16 23v7.5' stroke='var(--w)' strokeWidth='2.2' strokeLinecap='round' /></>,
    head: <><rect x='4.5' y='4.5' width='23' height='23' rx='4' fill='var(--m)' /><path d='M4.5 12V8.5a4 4 0 0 1 4-4h15a4 4 0 0 1 4 4V12z' fill='var(--d)' /><circle cx='11.5' cy='17' r='2.2' fill='#26282e' /><circle cx='20.5' cy='17' r='2.2' fill='#26282e' /></>,
    lump: <><path d='M6 13c1-6 7-9.5 12-8s10 6 9.5 12-6 11-12 11S5 21 6 13z' fill='var(--m)' /><path d='M10 13c.8-3 3-4.7 6-4.7' fill='none' stroke='var(--l)' strokeWidth='2.4' strokeLinecap='round' /></>,
    cloth: <><path d='M5 8c4-3 8 1 11 0s7-3 11 0v16c-4-3-8 1-11 0s-7 3-11 0z' fill='var(--m)' /><path d='M5 14c4-3 8 1 11 0s7-3 11 0v3.5c-4-3-8 1-11 0s-7 3-11 0z' fill='var(--d)' /></>,
    device: <><rect x='4' y='6' width='24' height='21' rx='3' fill='var(--m)' /><rect x='8' y='10' width='16' height='8' rx='1.8' fill='var(--d)' /><circle cx='11' cy='22.5' r='1.7' fill='var(--l)' /><circle cx='16' cy='22.5' r='1.7' fill='var(--l)' /><circle cx='21' cy='22.5' r='1.7' fill='var(--l)' /></>,
    star: <path d='M16 2.5l3.7 8.4 9.1 1-6.8 6.1 1.9 9L16 22.4 8.1 27l1.9-9-6.8-6.1 9.1-1z' fill='var(--m)' />,
    key: <><circle cx='11' cy='10' r='6' fill='none' stroke='var(--m)' strokeWidth='3.6' /><path d='M15.5 14.5 27 26l-2.5 2.5-2.3-2.3-2 2-2.5-2.5 2-2-6.7-6.7z' fill='var(--m)' /></>,
    horn: <path d='M4 8c8 0 11 3 13 8 1.5 3.5 4 5.5 9 5.5 1 0 1.7.7 1.7 1.7v3c0 1-.7 1.7-1.7 1.7C13 28 5 21 3 10c-.2-1.1.3-2 1-2z' fill='var(--m)' />,
    unknown: <><path d='M14.5 3.3a3 3 0 0 1 3 0l8.5 4.9a3 3 0 0 1 1.5 2.6v10.4a3 3 0 0 1-1.5 2.6l-8.5 4.9a3 3 0 0 1-3 0L6 23.8a3 3 0 0 1-1.5-2.6V10.8A3 3 0 0 1 6 8.2z' fill='none' stroke='var(--m)' strokeWidth='2.2' /><g fill='var(--m)'><circle cx='10.5' cy='16' r='1.7' /><circle cx='16' cy='16' r='1.7' /><circle cx='21.5' cy='16' r='1.7' /></g></>,
};
export type Sign = keyof typeof signs;

/** Materials, dyes and woods, by the word in the id. The longer words come first. */
const colours: [RegExp, string][] = [
    [/leather|saddle|bundle/, '#ab6a42'], [/turtle|scute|creeper|zombie/, '#5ba86a'], [/sapling|propagule|bush$|experience|cactus/, '#5ba552'], [/enchanted_book|elytra/, '#a77bdc'], [/potion/, '#d873b4'], [/book$/, '#a86a45'], [/soul_/, '#4fb9c4'], [/(^|_)torch|lantern|campfire|dandelion|sunflower/, '#f0a63c'], [/music_disc_(\w*[aeiou])$/, '#57a99c'], [/music_disc/, '#d2574c'], [/orchid|cornflower|bluet/, '#6c97e0'], [/allium|lilac/, '#b77bd0'], [/player_head/, '#c99572'],
    [/netherite|ancient_debris/, '#81757f'], [/diamond/, '#4fcfd0'], [/emerald/, '#3fbf6e'], [/gold|glowstone|honey|bee_/, '#efb93c'], [/iron|anvil|hopper|chain|cauldron/, '#cdd2da'], [/copper/, '#cf7f54'], [/lapis/, '#4169cf'], [/redstone|repeater|comparator/, '#d6493e'],
    [/amethyst|chorus|purpur|dragon/, '#a77bdc'], [/quartz|bone|calcite|skeleton|ghast/, '#e6e0d5'], [/obsidian|ender|shulker_shell/, '#7a5fa8'], [/prismarine|heart_of_the_sea|nautilus|trident/, '#57a99c'], [/coal|charcoal|flint|blackstone|basalt|deepslate|sculk|wither/, '#6c717d'],
    [/pale_oak/, '#d8cfc7'], [/dark_oak/, '#79532f'], [/spruce/, '#8b643c'], [/birch/, '#d6c58d'], [/jungle/, '#b78559'], [/acacia/, '#c66f3c'], [/mangrove/, '#9a4943'], [/cherry/, '#e6a9b5'], [/bamboo/, '#c9b44e'], [/crimson|nether_wart|nether_brick|netherrack|crimson/, '#a0405a'], [/warped/, '#3c9a95'],
    [/light_blue/, '#6cb4e4'], [/light_gray/, '#a9adb5'], [/magenta/, '#c65fc0'], [/purple/, '#8d53c4'], [/orange/, '#ea8a3a'], [/yellow/, '#efc940'], [/lime|slime/, '#80c94a'], [/pink|pig|pork/, '#ea96b4'], [/cyan/, '#36a3ac'], [/blue|water|(^|_)ice/, '#5b8fe0'], [/brown|cocoa/, '#8f6040'], [/green|cactus|kelp|leaves|grass|vine|moss|fern/, '#5ba552'], [/red|tnt|lava|blaze|magma|fire/, '#d9593f'], [/black|ink/, '#575b66'], [/white|snow|wool|milk|sugar|web|(^|_)egg$/, '#eceae6'], [/gray/, '#858a95'],
    [/oak|wooden|wood|plank|stick|chest|barrel|crafting|bow|composter|lectern|bookshelf|bowl/, '#b18a54'],
    [/sand|birch|hay|wheat|bread|potato|glow/, '#dcc688'], [/dirt|mud|podzol|farmland|brick|terracotta|clay|pot|rabbit|cookie/, '#a87251'], [/apple|beef|melon|beet|berries|rose|poppy|mutton/, '#d2574c'], [/carrot|pumpkin|salmon/, '#ec8a3c'], [/chicken|cod|fish/, '#d9a066'],
    [/stone|cobble|andesite|gravel|furnace|dispenser|dropper|observer|piston|stonecutter|smoker|spawner|tuff|bedrock|rail|minecart|shears|bucket/, '#9499a4'],
];

const kinds: [RegExp, Sign][] = [
    [/_spawn_egg$/, 'spawn'], [/(^|_)sword$/, 'sword'], [/pickaxe$/, 'pickaxe'], [/(^|_)axe$/, 'axe'], [/shovel$|brush$/, 'shovel'], [/(^|_)hoe$/, 'hoe'], [/spear$/, 'spear'], [/^trident$/, 'trident'], [/^mace$/, 'mace'], [/crossbow$/, 'crossbow'], [/(^|_)bow$/, 'bow'], [/arrow$/, 'arrow'], [/shield$/, 'shield'],
    [/helmet$|_cap$/, 'helmet'], [/chestplate$|_tunic$|_armor$/, 'chestplate'], [/leggings$/, 'leggings'], [/(^|_)boots$/, 'boots'], [/^elytra$/, 'wings'],
    [/shulker_box$/, 'shulker'], [/bucket$/, 'bucket'], [/potion$|bottle$|_breath$/, 'potion'], [/book$/, 'book'], [/(^|_)map$/, 'map'], [/^paper$|pottery_sherd$|banner_pattern$|smithing_template$/, 'paper'],
    [/chest$|barrel$|bundle$/, 'chest'], [/(^|_)bed$/, 'bed'], [/door$|gate$/, 'door'], [/sign$/, 'sign'], [/banner$/, 'banner'], [/candle$/, 'candle'], [/lantern$/, 'lantern'], [/torch$|campfire$/, 'torch'], [/rail$|^ladder$/, 'rail'], [/minecart$/, 'minecart'], [/boat$|raft$/, 'boat'], [/saddle$/, 'saddle'], [/harness$/, 'saddle'],
    [/^(diamond|emerald|lapis_lazuli|prismarine_crystals)$/, 'gem'], [/ingot$|(^|_)brick$|netherite_scrap$/, 'ingot'], [/nugget$/, 'nugget'], [/^raw_\w+(?<!block)$/, 'raw'], [/shard$|^quartz$|crystal$|^flint$|_pearl_shard$/, 'shard'], [/^(coal|charcoal|clay_ball|slime_ball|magma_cream|resin_clump|leather|rabbit_hide|scute|turtle_scute|armadillo_scute|phantom_membrane|shulker_shell|honeycomb)$/, 'lump'], [/dust$|powder$|^redstone$|_dye$|^sugar$|gunpowder|bone_meal|_meal$|_seeds$|cocoa_beans/, 'dust'],
    [/apple$/, 'apple'], [/^(bread|baked_potato|potato|poisonous_potato|pumpkin_pie)$/, 'bread'], [/carrot|beetroot$|_root$/, 'root'], [/melon_slice$/, 'melon'], [/(beef|porkchop|mutton|chicken|rabbit|rotten_flesh|spider_eye|rabbit_foot)$/, 'meat'], [/(cod|salmon|fish|kelp)$/, 'fish'], [/(stew|soup|bowl)$/, 'bowl'], [/cake$/, 'cake'], [/cookie$/, 'cookie'], [/berries$|chorus_fruit$/, 'apple'], [/(^|_)egg$/, 'egg'],
    [/ore$|ancient_debris$/, 'ore'], [/(log|wood|stem|hyphae|bamboo|bamboo_block)$/, 'log'], [/slab$|carpet$|pressure_plate$|button$|trapdoor$|_snow$/, 'slab'], [/stairs$/, 'stairs'], [/glass|pane$|bars$/, 'pane'], [/mushroom$|fungus$/, 'mushroom'], [/(torchflower|wildflowers|\w+_flower|tulip|dandelion|poppy|orchid|allium|bluet|daisy|cornflower|valley|rose|lilac|peony|sunflower|blossom|eyeblossom|petals)$/, 'flower'], [/^(wheat|hay|sugar_cane)$/, 'grain'],
    [/(coral|coral_fan|lichen|vein|pickle|chorus_plant|pitcher_plant|pitcher_pod|bud|cluster|dry_grass|frogspawn|sapling|propagule|short_grass|tall_grass|^grass|fern|dead_bush|vine|vines|roots|sprouts|seagrass|lily_pad|leaf_litter|bush|dripleaf|azalea|wart|crop)$/, 'plant'],
    [/(ender_pearl|ender_eye|snowball|heart_of_the_sea|fire_charge|wind_charge|slimeball|firework_star)$/, 'orb'], [/^music_disc|disc_fragment/, 'disc'], [/name_tag$/, 'tag'], [/compass$|^clock$/, 'dial'], [/shears$/, 'shears'], [/fishing_rod$|on_a_stick$|^lead$/, 'rod'], [/firework_rocket$/, 'rocket'], [/(head|skull)$/, 'head'], [/string$/, 'string'], [/feather$/, 'feather'], [/(^|_)bone$/, 'bone'], [/(stick|rod)$/, 'stick'],
    [/^nether_star$/, 'star'], [/key$/, 'key'], [/horn$/, 'horn'], [/totem|statue$|armor_stand$/, 'head'], [/cobweb$|chain$/, 'string'], [/(tear|ink_sac|nautilus_shell)$/, 'lump'], [/(^|_)pot$/, 'bowl'], [/^lever$|tripwire_hook$/, 'stick'], [/^flint_and_steel$/, 'shard'], [/painting$|item_frame$/, 'map'], [/^bell$/, 'helmet'],
    [/wool$/, 'cloth'], [/(repeater|comparator|observer|dispenser|dropper|crafter|furnace|smoker|hopper|jukebox|note_block|command_block|structure_block|daylight_detector|table|loom|lectern|beacon|sensor|shrieker|shelf|piston|brewing_stand|spawner|anvil|grindstone|stonecutter)$/, 'device'],
    [/(block|stone|dirt|sand|gravel|planks|bricks|terracotta|concrete|concrete_powder|obsidian|netherrack|leaves|ice|cobblestone|andesite|diorite|granite|tuff|deepslate|basalt|mud|clay|podzol|mycelium|moss|sponge|pumpkin|melon|tnt|bookshelf|bedrock|glowstone|prismarine|purpur|shroomlight|sculk|snow|cactus|\w*copper|\w*copper_(?:grate|bulb)|smooth_quartz|budding_amethyst|deepslate_tiles|bamboo_mosaic|catalyst|portal_frame|barrier|light|dirt_path|void|dried_ghast|conduit|scaffolding|target|jigsaw|composter|nest|beehive|anchor|vault|cauldron|heart|quartz_\w+|wall|fence|pillar|nylium|soil|farmland|calcite|sandstone|lamp|froglight|magma)$/, 'block'],
];
/** Which drawing and which colour stand for an id. Things of mods are recognised by the same words. */
export function signOf(id: string): { sign: Sign; colour: string; spots?: string } {
    const name = id.replace(/^[^:]*:/, '').replace(/.*\//, '');
    const sign = kinds.find(([test]) => test.test(name))?.[1] ?? 'unknown';
    const colour = colours.find(([test]) => test.test(name))?.[1] ?? '#9aa1ad';
    if (sign === 'ore') return { sign, colour: /deepslate/.test(name) ? '#5d616c' : /nether|debris/.test(name) ? '#8a4148' : '#9499a4', spots: colours.find(([test]) => test.test(name.replace(/deepslate_|nether_(?!ite)/g, '')))?.[1] ?? colour };
    return { sign, colour };
}

export function Thing({ id, size }: { id: string; size?: number }) {
    const { sign, colour, spots } = signOf(id);
    const style = { '--m': colour, '--d': `color-mix(in oklab, ${colour} 78%, black)`, '--l': `color-mix(in oklab, ${colour} 72%, white)`, '--w': '#9a7046', '--o': spots, ...(size ? { width: size, height: size } : {}) } as CSSProperties;
    return (
        <svg className='plrs-thing' viewBox='0 0 32 32' style={style} data-sign={sign} aria-hidden focusable='false'>
            {signs[sign]}
        </svg>
    );
}
/** For looking at all of them at once. */
export const everySign = Object.keys(signs) as Sign[];
