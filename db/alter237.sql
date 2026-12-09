-- The scores of an event and of a tournament are kept as json in event_scores_cache and
-- tournament_scores_cache, and the row of a player in them now carries the slot of the picture the
-- player wears - their own, and the one they wear in the club, the game day and the tournament (see
-- icon in include/picture.php). The json written before db/alter236.sql has none of those fields, and
-- the cache is keyed by the scoring and its version, with nothing in the key to say what shape the
-- json is: a standings page read a cached row and found no picture on it at all.
--
-- So the cache is emptied. It costs nothing but the first reading of each page, which fills it again
-- in the shape the code now expects.
DELETE FROM event_scores_cache;
DELETE FROM tournament_scores_cache;
