-- The votes of a player in a game as the stats of the voting count them (include/votings.php): not in
-- round 0, and not in a round where the votes were split - only a round with one voting and one player
-- voted out. voted_civil, voted_mafia, voted_sheriff and voted_by_* stay as they were: the scoring gives
-- points by them (SCORING_FLAG_ALL_VOTES_VS_MAF, SCORING_FLAG_ALL_VOTES_VS_CIV), and api/get/player_stats.php
-- answers with them.
--
-- votes_*      - the votes against the civilians, the blacks (mafia and don) and the sheriff;
-- votes_by_*   - the votes of the civilians, the blacks and the sheriff against the player;
-- out_votes_*  - the deciding ones of votes_*: against the one voted out;
-- crit_votes_* - the ones of votes_* in a critical round: no more than two reds over the blacks.
--
-- NULL in the games written down before; recount_votes.php fills them in from the json.
ALTER TABLE players
	ADD COLUMN votes_civil TINYINT(2) NULL DEFAULT NULL AFTER voted_by_sheriff,
	ADD COLUMN votes_mafia TINYINT(2) NULL DEFAULT NULL AFTER votes_civil,
	ADD COLUMN votes_sheriff TINYINT(2) NULL DEFAULT NULL AFTER votes_mafia,
	ADD COLUMN votes_by_civil TINYINT(2) NULL DEFAULT NULL AFTER votes_sheriff,
	ADD COLUMN votes_by_mafia TINYINT(2) NULL DEFAULT NULL AFTER votes_by_civil,
	ADD COLUMN votes_by_sheriff TINYINT(2) NULL DEFAULT NULL AFTER votes_by_mafia,
	ADD COLUMN out_votes_civil TINYINT(2) NULL DEFAULT NULL AFTER votes_by_sheriff,
	ADD COLUMN out_votes_mafia TINYINT(2) NULL DEFAULT NULL AFTER out_votes_civil,
	ADD COLUMN out_votes_sheriff TINYINT(2) NULL DEFAULT NULL AFTER out_votes_mafia,
	ADD COLUMN crit_votes_civil TINYINT(2) NULL DEFAULT NULL AFTER out_votes_sheriff,
	ADD COLUMN crit_votes_mafia TINYINT(2) NULL DEFAULT NULL AFTER crit_votes_civil,
	ADD COLUMN crit_votes_sheriff TINYINT(2) NULL DEFAULT NULL AFTER crit_votes_mafia;
