-- The technical fouls of a player in a game, apart from the warnings: until now they were not counted anywhere.
-- NULL in the games written down before; split_tech_fouls.php fills them in from the json.
ALTER TABLE players ADD COLUMN tech_fouls TINYINT(2) NULL DEFAULT NULL AFTER warns;
