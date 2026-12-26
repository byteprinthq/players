<?php

return [
    'rights' => 'Les personnes d\'un serveur de jeu.',
    'right_view' => 'Voir qui est et était là, avec lieu, état et statistiques. Exige aussi le droit de lire le contenu des fichiers.',
    'right_inventory' => 'Voir ce que les personnes portent, leur donner des objets, en retirer ou en modifier un par un et vider leur inventaire. Pour modifier, il faut aussi le droit d\'utiliser la console.',
    'right_moderate' => 'Message, expulsion, bannissement, liste blanche, téléportation, mode de jeu, soin, nourriture, dégâts, mort, expérience, protection et enregistrement. Demande aussi le droit d\'utiliser la console, ou de modifier les fichiers quand le serveur est arrêté.',
    'right_operator' => 'Nommer des opérateurs et retirer ce droit. Exige aussi le droit d\'utiliser la console, ou de modifier les fichiers serveur arrêté.',
    'mojang' => 'Interroger Mojang',
    'mojang_help' => 'Pour les visages, et pour l\'identifiant d\'un nom quand un serveur est arrêté. C\'est le panel qui demande, jamais le navigateur, et il garde les réponses. Désactivé : visages dessinés seulement.',
    'console' => 'Demander à la console qui est en ligne',
    'console_help' => 'Quand la liste des serveurs ne donne pas de noms, la commande list est envoyée, au plus toutes les 25 secondes et seulement si la page est ouverte. Elle apparaît dans la console. Désactivé : le journal est lu à la place.',
    'live' => 'Demander l\'état actuel d\'une personne',
    'live_help' => 'Tant que quelqu\'un regarde la page d\'une personne, le serveur est interrogé sur la santé, le lieu et l\'inventaire, au plus une fois par minute et quand on appuie sur Relire. Les commandes apparaissent dans la console, et les opérateurs qui voient les messages des commandes les voient aussi. Désactivé : la page montre ce que le serveur a enregistré en dernier.',
    'strict' => 'Exiger aussi les droits du panel',
    'strict_help' => 'Activé : un sous-utilisateur doit aussi avoir le droit de la console ou des fichiers. Désactivé : les droits de Joueurs suffisent, un assistant peut modérer sans toute la console.',
    'profiles' => 'Vos propres jeux',
    'profiles_help' => 'Une liste JSON de profils pour les jeux que l\'extension ne connaît pas, ou pour en remplacer un. Seule la console est utilisée. Voir le README. Chaque profil demande id, name, way (console), match et actions ; list est facultatif. Avec Plans, un egg que Plans ne reconnaît pas reste fermé tant que vous ne l’ouvrez pas : Administration, Plans, Eggs.',
];
