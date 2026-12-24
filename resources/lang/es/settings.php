<?php

return [
    'rights' => 'La gente de un servidor de juego.',
    'right_view' => 'Ver quién está y estuvo, con lugar, estado y estadísticas. También requiere leer el contenido de archivos.',
    'right_inventory' => 'Ver lo que llevan los jugadores, darles objetos y vaciar su inventario. Dar y vaciar también requiere el permiso de consola.',
    'right_moderate' => 'Mensajes, expulsar, vetar, lista blanca, teletransportar, modo de juego, curar y alimentar. También requiere el permiso de consola, o cambiar archivos con el servidor apagado.',
    'right_operator' => 'Nombrar operadores y quitarlos. También requiere el permiso de consola, o cambiar archivos con el servidor apagado.',
    'mojang' => 'Consultar a Mojang',
    'mojang_help' => 'Para las caras y para el id de un nombre con el servidor apagado. Pregunta el panel, nunca el navegador, y guarda las respuestas. Desactivado: solo caras dibujadas.',
    'console' => 'Preguntar a la consola quién está',
    'console_help' => 'Si la lista de servidores no da nombres, se envía el comando list, como mucho cada 25 segundos y solo con la página abierta. Se ve en la consola. Desactivado: se lee el registro.',
    'strict' => 'Exigir también los permisos del panel',
    'strict_help' => 'Activado: un subusuario también necesita el permiso de consola o archivos. Desactivado: bastan los permisos de Jugadores, y un ayudante puede moderar sin toda la consola.',
    'profiles' => 'Tus propios juegos',
    'profiles_help' => 'Una lista JSON de perfiles para juegos que la extensión no conoce, o para sustituir uno. Solo se usa la consola. Consulta el README. Cada perfil necesita id, name, way (console), match y actions; list es opcional. Con Plans instalado, un egg que Plans no reconoce sigue cerrado hasta que lo abras: Administración, Plans, Eggs.',
];
