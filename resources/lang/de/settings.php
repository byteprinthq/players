<?php

return [
    'rights' => 'Die Leute auf einem Spielserver.',
    'right_view' => 'Sehen, wer da ist und war, mit Ort, Zustand und Statistik. Braucht auch das Recht, Dateiinhalte zu lesen.',
    'right_inventory' => 'Sehen, was Personen bei sich haben, ihnen Dinge geben, einzelne wegnehmen oder ändern und ihr Inventar leeren. Zum Ändern ist auch das Recht für die Konsole nötig.',
    'right_moderate' => 'Nachrichten, Kick, Bann, Whitelist, Teleport, Spielmodus, Heilen, Sättigen, Schaden, Töten, Erfahrung, Schutz und Speichern. Braucht auch das Recht für die Konsole, oder zum Ändern von Dateien, solange der Server aus ist.',
    'right_operator' => 'Personen zu Operatoren machen und das zurücknehmen. Braucht auch das Recht für die Konsole oder, bei ausgeschaltetem Server, zum Ändern von Dateien.',
    'mojang' => 'Mojang fragen',
    'mojang_help' => 'Für Gesichter und für die ID eines Namens, solange ein Server aus ist. Es fragt das Panel, nie der Browser, und es merkt sich die Antworten. Aus: nur gezeichnete Gesichter.',
    'console' => 'Die Konsole fragen, wer da ist',
    'console_help' => 'Wenn die Serverliste keine Namen liefert, wird der Befehl list geschickt, höchstens alle 25 Sekunden und nur, solange jemand die Seite offen hat. Er steht in der Konsole. Aus: Stattdessen wird das Log gelesen.',
    'live' => 'Fragen, wie es jemandem gerade geht',
    'live_help' => 'Solange jemand die Seite einer Person ansieht, wird der Server nach Gesundheit, Ort und Inventar gefragt, höchstens einmal je Minute und beim Drücken von Neu lesen. Die Befehle stehen in der Konsole, und Operatoren, die Befehlsmeldungen sehen, sehen auch diese. Aus: Die Seite zeigt, was der Server zuletzt gespeichert hat.',
    'strict' => 'Auch die Rechte des Panels verlangen',
    'strict_help' => 'An: Ein Unterbenutzer braucht auch das Recht für Konsole oder Dateien. Aus: Die Rechte von Spieler reichen, so kann jemand helfen, ohne die ganze Konsole zu haben.',
    'profiles' => 'Eigene Spiele',
    'profiles_help' => 'Eine JSON-Liste mit Profilen für Spiele, die diese Erweiterung nicht kennt, oder um eines zu ersetzen. Es wird nur die Konsole benutzt. Siehe README. Jedes Profil braucht id, name, way (console), match und actions; list ist freiwillig. Mit Plans bleibt ein Egg, das Plans nicht erkennt, geschlossen, bis Sie es öffnen: Verwaltung, Plans, Eggs.',
];
