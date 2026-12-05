-- The games imported from iMafia and EMO say they have the deaths, but only the one killed the first night is
-- there: everybody else looks as if they survived. Their time is made up too - the next round an hour later,
-- every game 35 minutes long. Two letters of the features say so now (see GAME_FEATURE_FLAG_DEATH_FIRST_NIGHT_ONLY
-- and GAME_FEATURE_FLAG_TIME_ESTIMATED in include/game.php): "f" - of the deaths only the first night is entered,
-- "e" - the time is estimated. The importers set them from now on; here they are added to the games imported before.
--
-- An imported game is a game of a tournament imported from iMafia or EMO whose features are still the ones the
-- importer gave it: "ldut", or "dutl" if it was saved again since. A game someone has entered more of has other
-- features and is left as it is. Both the json (the features of the game) and feature_flags (made of them) change.
UPDATE games SET
	json = REPLACE(REPLACE(json, '"features":"ldut"', '"features":"ldutfe"'), '"features":"dutl"', '"features":"dutlfe"'),
	feature_flags = feature_flags | 0x60000
WHERE tournament_id IN (SELECT id FROM tournaments WHERE imafia_id IS NOT NULL OR emo_id IS NOT NULL)
	AND (json LIKE '%"features":"ldut"%' OR json LIKE '%"features":"dutl"%');
