-- The conditions a club has to meet to join a league by itself - who may add clubs, where they
-- are, how much they play. A json object, NULL when the league asks for nothing; see
-- include/league_criteria.php.
ALTER TABLE leagues ADD COLUMN club_criteria TEXT NULL DEFAULT NULL;
