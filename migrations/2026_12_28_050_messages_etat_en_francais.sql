-- Messages d'état en français (« TO HIGHT », « off », « Pause timer »…). Un message n'est réécrit que lorsque l'état
-- change : ceux déjà enregistrés sont traduits ici. Dates et suivi des notifications inchangés.
UPDATE `core_config_state` SET `created_at` = `created_at`, `message` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(
    `message`, 'niveau eau TO HIGHT', 'niveau d''eau trop haut'), 'niveau eau OK', 'niveau d''eau OK'), 'Pause timer', 'en pause'),
    'Osmolateur - off', 'Osmolateur - arrêté'), 'Ecumeur - off', 'Écumeur - arrêté'), 'Cron controle', 'Cron contrôle');
UPDATE `core_config_state` SET `created_at` = `created_at`, `message` = REPLACE(`message`, 'Ecumeur - ', 'Écumeur - ') WHERE `path` = 'ecumeur';
UPDATE `core_config_state` SET `created_at` = `created_at`, `message` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(
    `message`, 'ERREUR Trop froid', 'ERREUR - eau trop froide'), 'ERREUR Trop chaud', 'ERREUR - eau trop chaude'),
    'Temperature - ', 'Température - '), '.', ','), '°C', ' °C')
    WHERE `path` = 'temperature' AND `value` IN ('state_5', 'state_6', 'state_7') AND `message` NOT LIKE '% °C';
