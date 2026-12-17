-- How a player voted for killing all - the voting a split ends with - in round 0 and in the other rounds
-- apart (kill_all_votes() in include/votings.php):
--
-- kill_all_votes_0 - the votings for killing all of round 0 the player voted in;
-- kill_all_yes_0   - the ones of them they voted for killing all in;
-- kill_all_votes   - the same in the other rounds, but the ones with four players left;
-- kill_all_yes     - the ones of them they voted for killing all in;
-- kill_all_votes_4 - the same with four players left: four voted in it;
-- kill_all_yes_4   - the ones of them they voted for killing all in.
--
-- NULL in the games written down before; recount_kill_all.php fills them in from the json.
ALTER TABLE players
	ADD COLUMN kill_all_votes_0 TINYINT(2) NULL DEFAULT NULL AFTER crit_votes_sheriff,
	ADD COLUMN kill_all_yes_0 TINYINT(2) NULL DEFAULT NULL AFTER kill_all_votes_0,
	ADD COLUMN kill_all_votes TINYINT(2) NULL DEFAULT NULL AFTER kill_all_yes_0,
	ADD COLUMN kill_all_yes TINYINT(2) NULL DEFAULT NULL AFTER kill_all_votes,
	ADD COLUMN kill_all_votes_4 TINYINT(2) NULL DEFAULT NULL AFTER kill_all_yes,
	ADD COLUMN kill_all_yes_4 TINYINT(2) NULL DEFAULT NULL AFTER kill_all_votes_4;
