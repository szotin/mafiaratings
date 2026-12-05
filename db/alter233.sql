-- Rating games are no longer set by hand. The flag a game had for it (games.flags 0x1) now says only whether
-- the game counts in its event and tournament - "out of competition" when it is not set - and the games
-- that go into the ratings are the ones where everybody at the table is a rating player (games.flags 0x10,
-- GAME_FLAG_RATING).
--
-- A player becomes a rating player with their 10th game, or with their first game in a tournament,
-- whichever comes first. users.rating_since is the end time of that game, NULL while the player is not
-- one yet. See update_game_rating_flag() and get_rating_since() in include/game_ratings.php: this script
-- does the same for everybody at once, and the two have to agree.
ALTER TABLE users ADD COLUMN rating_since INT NULL;

-- The players table holds only the games that were not canceled. LEAST() with a NULL is NULL, so a
-- missing moment is taken as "never" and turned back into NULL at the end.
UPDATE users u SET u.rating_since = NULLIF(LEAST(
	COALESCE((SELECT p.game_end_time FROM players p WHERE p.user_id = u.id ORDER BY p.game_end_time, p.game_id LIMIT 9, 1), 2147483647),
	COALESCE((SELECT MIN(p.game_end_time) FROM players p JOIN games g ON g.id = p.game_id WHERE p.user_id = u.id AND g.tournament_id IS NOT NULL), 2147483647)),
	2147483647);

-- A rating game: not canceled, all ten seats taken by registered players, and each of them a rating
-- player by the time the game ended.
UPDATE games SET flags = flags & ~16;
UPDATE games g SET g.flags = g.flags | 16
	WHERE (g.flags & 2) = 0
	AND (SELECT COUNT(*) FROM players p JOIN users u ON u.id = p.user_id
		WHERE p.game_id = g.id AND u.rating_since IS NOT NULL AND u.rating_since <= p.game_end_time) = 10;
UPDATE players p JOIN games g ON g.id = p.game_id SET p.is_rating = IF((g.flags & 16) <> 0, 1, 0);

-- The ratings are rebuilt from the very first game by rebuild_ratings.php. Every player's red and black
-- rating is taken again from their rating games then - none at all for the players who have no rating
-- games any more.
UPDATE users SET flags = flags | 393216; -- USER_FLAG_RESET_RED_RATING | USER_FLAG_RESET_BLACK_RATING
UPDATE rebuild_ratings SET game_id = NULL WHERE start_time = 0;
INSERT INTO rebuild_ratings (game_id, start_time, end_time, average_game_proceeding_time, batch_size, games_proceeded, ratings_changed)
	SELECT NULL, 0, 0, 0, 0, 0, 0 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM rebuild_ratings WHERE start_time = 0);
