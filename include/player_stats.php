<?php

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/scoring.php';
require_once __DIR__ . '/game.php';

// Set to any date in the future to lock stats.
define('LOCK_DATE', '2022-01-01');

define("AVERAGE_PLAYER", -1);

// Not every game has everything written down: a referee may leave out the voting, the warnings, the checks.
// A number is counted only in the games where it was entered, and divided by how many of those there were -
// a game without warnings entered is not a game without warnings.
function stats_feature_sql($flags)
{
	return '(g.feature_flags & ' . $flags . ') = ' . $flags;
}

// Any of the two kinds of the legacy.
function stats_legacy_sql()
{
	return '(g.feature_flags & ' . (GAME_FEATURE_FLAG_LEGACY | GAME_FEATURE_FLAG_SIMPLIFIED_LEGACY) . ') <> 0';
}

// Who died, when and how.
define('STATS_DEATH_FLAGS', GAME_FEATURE_FLAG_DEATH | GAME_FEATURE_FLAG_DEATH_ROUND | GAME_FEATURE_FLAG_DEATH_TYPE);

// The deaths of the whole game, not only of the first night: the games imported from iMafia and EMO have only
// the one killed the first night, whoever else was killed there looks as if they survived.
function stats_all_deaths_sql()
{
	return stats_feature_sql(STATS_DEATH_FLAGS) . ' AND (g.feature_flags & ' . GAME_FEATURE_FLAG_DEATH_FIRST_NIGHT_ONLY . ') = 0';
}

// The time of the game is real: the imported games have it made up, the next round an hour later, every game 35 minutes.
function stats_time_sql()
{
	return '(g.feature_flags & ' . GAME_FEATURE_FLAG_TIME_ESTIMATED . ') = 0';
}

// What the scorings of the games give points for (scoring_versions.matters). A tournament whose scoring has
// nothing for the best player gave no best player - the referees did not choose one, so showing that the player
// never was one says nothing. The games of a tournament are scored by its scoring, the other games by the scoring
// of their event. -1 when it is not known.
function stats_scoring_matters($user_id, $condition)
{
	$matters = 0;
	$query = new DbQuery(
		'SELECT DISTINCT v.matters' .
		' FROM players p JOIN games g ON g.id = p.game_id JOIN events e ON e.id = g.event_id LEFT JOIN tournaments t ON t.id = g.tournament_id' .
		' JOIN scoring_versions v ON v.scoring_id = IF(t.id IS NULL, e.scoring_id, t.scoring_id) AND v.version = IF(t.id IS NULL, e.scoring_version, t.scoring_version)' .
		' WHERE p.user_id = ?', $user_id, $condition);
	while ($row = $query->next())
	{
		if ($row[0] < 0)
		{
			return -1;
		}
		$matters |= (int)$row[0];
	}
	return $matters;
}

class Surviving
{
	public $round;
	public $type;
	public $count;

	function __construct($round, $type, $count)
	{
		$this->round = $round;
		$this->type = $type;
		$this->count = $count;
	}
}

class PlayerStats
{
    public $user_id;
	public $games_played;
	public $games_won;
	public $rating;
	public $best_player;
	public $best_move;
	public $worst_move;
	public $bonus;

	public $roles;

	// in the games with the voting entered, the votes as the stats count them (include/votings.php): not
	// in round 0, not in a round where the votes were split
	public $voting_games;
    public $voted_civil;
    public $voted_mafia;
    public $voted_sheriff;
    public $voted_by_mafia;
    public $voted_by_civil;
    public $voted_by_sheriff;
	// of them, the deciding ones - against the one voted out - and the ones in the critical rounds
	public $out_civil;
	public $out_mafia;
	public $out_sheriff;
	public $crit_civil;
	public $crit_mafia;
	public $crit_sheriff;
	// how they voted for killing all: the votings of round 0 they voted in, the yes ones of them, the same in the other rounds
	// but the ones with four left, and the same with four left
	public $kill_all_0;
	public $kill_all_yes_0;
	public $kill_all;
	public $kill_all_yes;
	public $kill_all_4;
	public $kill_all_yes_4;

	// in the games with the nominations entered
	public $nominating_games;
    public $nominated_civil;
    public $nominated_mafia;
    public $nominated_sheriff;
    public $nominated_by_mafia;
    public $nominated_by_civil;
    public $nominated_by_sheriff;

	// in the games with the warnings entered
	public $warning_games;
	public $warnings;

	// in the games with the technical fouls entered
	public $tech_foul_games;
	public $tech_fouls;

	// in the games with the mafia arrangement entered
	public $arrangement_games;
	public $arranged;

	// in the games with the checks of the don, and of the sheriff, entered
	public $don_check_games;
	public $checked_by_don;
	public $sheriff_found_first_night;
	public $sheriff_check_games;
	public $checked_by_sheriff;

	// in the games with the deaths entered
	public $death_games;
	// in the games with the deaths of the whole game entered, not only of the first night
	public $surviving_games;
	public $killed_first_night;
	public $sheriff_killed_first_night;
	public $surviving;

	// killed the first night in the games with the legacy entered, and how many mafiosi they guessed
	public $legacy_games;
	public $guess3maf;
	public $guess2maf;
	public $guess1maf;

	// if $user_id <= 0: gives stats of an average player
	function __construct($user_id, $roles, $condition = NULL)
	{
		$this->user_id = $user_id;
		$this->roles = $roles;

		$this->games_played = 0;
		$this->games_won = 0;
		$this->rating = 0;
		$this->best_player = 0;
		$this->best_move = 0;
		$this->worst_move = 0;
		$this->bonus = 0;
		$this->voting_games = 0;
		$this->voted_civil = 0;
		$this->voted_mafia = 0;
		$this->voted_sheriff = 0;
		$this->voted_by_mafia = 0;
		$this->voted_by_civil = 0;
		$this->voted_by_sheriff = 0;
		$this->out_civil = 0;
		$this->out_mafia = 0;
		$this->out_sheriff = 0;
		$this->crit_civil = 0;
		$this->crit_mafia = 0;
		$this->crit_sheriff = 0;
		$this->kill_all_0 = 0;
		$this->kill_all_yes_0 = 0;
		$this->kill_all = 0;
		$this->kill_all_yes = 0;
		$this->kill_all_4 = 0;
		$this->kill_all_yes_4 = 0;
		$this->nominating_games = 0;
		$this->nominated_civil = 0;
		$this->nominated_mafia = 0;
		$this->nominated_sheriff = 0;
		$this->nominated_by_mafia = 0;
		$this->nominated_by_civil = 0;
		$this->nominated_by_sheriff = 0;
		$this->warning_games = 0;
		$this->warnings = 0;
		$this->tech_foul_games = 0;
		$this->tech_fouls = 0;
		$this->arrangement_games = 0;
		$this->arranged = 0;
		$this->don_check_games = 0;
		$this->checked_by_don = 0;
		$this->sheriff_found_first_night = 0;
		$this->sheriff_check_games = 0;
		$this->checked_by_sheriff = 0;
		$this->death_games = 0;
		$this->surviving_games = 0;
		$this->killed_first_night = 0;
		$this->sheriff_killed_first_night = 0;
		$this->legacy_games = 0;
		$this->guess3maf = 0;
		$this->guess2maf = 0;
		$this->guess1maf = 0;
		$this->surviving = array();

		if ($condition == NULL)
		{
			$condition = new SQL();
		}
		else
		{
			$condition = clone $condition;
		}
		$condition->add(get_roles_condition($roles));

		$count = 1;
		if ($user_id > 0)
		{
			$condition->add(' AND p.user_id = ?', $user_id);
		}
		else
		{
			list ($count) = Db::record(get_label('player'), 'SELECT count(DISTINCT p.user_id) FROM players p JOIN games g ON g.id = p.game_id WHERE TRUE', $condition);
			if ($count <= 0)
			{
				$count = 1;
			}
		}

		$voting = stats_feature_sql(GAME_FEATURE_FLAG_VOTING);
		$nominating = stats_feature_sql(GAME_FEATURE_FLAG_NOMINATING);
		$warnings = stats_feature_sql(GAME_FEATURE_FLAG_WARNINGS);
		$tech_fouls = stats_feature_sql(GAME_FEATURE_FLAG_TECH_FOULS);
		$arrangement = stats_feature_sql(GAME_FEATURE_FLAG_ARRANGEMENT);
		$don_checks = stats_feature_sql(GAME_FEATURE_FLAG_DON_CHECKS);
		$sheriff_checks = stats_feature_sql(GAME_FEATURE_FLAG_SHERIFF_CHECKS);
		$death = stats_feature_sql(STATS_DEATH_FLAGS);
		$all_deaths = stats_all_deaths_sql();
		$first_night = $death . ' AND (p.flags & ' . SCORING_FLAG_KILLED_FIRST_NIGHT . ') <> 0';
		$legacy = $first_night . ' AND ' . stats_legacy_sql();

		$query = new DbQuery(
			'SELECT count(*), SUM(p.won), SUM(p.rating_earned), SUM(p.extra_points), ' .
				'SUM(IF((p.flags & ' . SCORING_FLAG_BEST_PLAYER . ') <> 0, 1, 0)), ' .
				'SUM(IF((p.flags & ' . SCORING_FLAG_BEST_MOVE . ') <> 0, 1, 0)), ' .
				'SUM(IF((p.flags & ' . SCORING_FLAG_WORST_MOVE . ') <> 0, 1, 0)), ' .
				'SUM(IF(' . $voting . ', 1, 0)), ' .
				'SUM(IF(' . $voting . ', p.votes_civil, 0)), SUM(IF(' . $voting . ', p.votes_mafia, 0)), SUM(IF(' . $voting . ', p.votes_sheriff, 0)), ' .
				'SUM(IF(' . $voting . ', p.votes_by_civil, 0)), SUM(IF(' . $voting . ', p.votes_by_mafia, 0)), SUM(IF(' . $voting . ', p.votes_by_sheriff, 0)), ' .
				'SUM(IF(' . $voting . ', p.out_votes_civil, 0)), SUM(IF(' . $voting . ', p.out_votes_mafia, 0)), SUM(IF(' . $voting . ', p.out_votes_sheriff, 0)), ' .
				'SUM(IF(' . $voting . ', p.crit_votes_civil, 0)), SUM(IF(' . $voting . ', p.crit_votes_mafia, 0)), SUM(IF(' . $voting . ', p.crit_votes_sheriff, 0)), ' .
				'SUM(IF(' . $voting . ', p.kill_all_votes_0, 0)), SUM(IF(' . $voting . ', p.kill_all_yes_0, 0)), SUM(IF(' . $voting . ', p.kill_all_votes, 0)), SUM(IF(' . $voting . ', p.kill_all_yes, 0)), SUM(IF(' . $voting . ', p.kill_all_votes_4, 0)), SUM(IF(' . $voting . ', p.kill_all_yes_4, 0)), ' .
				'SUM(IF(' . $nominating . ', 1, 0)), ' .
				'SUM(IF(' . $nominating . ', p.nominated_civil, 0)), SUM(IF(' . $nominating . ', p.nominated_mafia, 0)), SUM(IF(' . $nominating . ', p.nominated_sheriff, 0)), ' .
				'SUM(IF(' . $nominating . ', p.nominated_by_civil, 0)), SUM(IF(' . $nominating . ', p.nominated_by_mafia, 0)), SUM(IF(' . $nominating . ', p.nominated_by_sheriff, 0)), ' .
				'SUM(IF(' . $warnings . ', 1, 0)), SUM(IF(' . $warnings . ', p.warns, 0)), ' .
				'SUM(IF(' . $tech_fouls . ', 1, 0)), SUM(IF(' . $tech_fouls . ', p.tech_fouls, 0)), ' .
				'SUM(IF(' . $arrangement . ', 1, 0)), SUM(IF(' . $arrangement . ' AND p.was_arranged >= 0, 1, 0)), ' .
				'SUM(IF(' . $don_checks . ', 1, 0)), SUM(IF(' . $don_checks . ' AND p.checked_by_don >= 0, 1, 0)), ' .
				'SUM(IF(' . $don_checks . ' AND (p.flags & ' . SCORING_FLAG_SHERIFF_FOUND_FIRST_NIGHT . ') <> 0, 1, 0)), ' .
				'SUM(IF(' . $sheriff_checks . ', 1, 0)), SUM(IF(' . $sheriff_checks . ' AND p.checked_by_sheriff >= 0, 1, 0)), ' .
				'SUM(IF(' . $death . ', 1, 0)), SUM(IF(' . $all_deaths . ', 1, 0)), SUM(IF(' . $first_night . ', 1, 0)), ' .
				'SUM(IF(' . $death . ' AND (p.flags & ' . SCORING_FLAG_SHERIFF_KILLED_FIRST_NIGHT . ') <> 0, 1, 0)), ' .
				'SUM(IF(' . $legacy . ', 1, 0)), ' .
				'SUM(IF(' . $legacy . ' AND (p.flags & ' . SCORING_FLAG_FIRST_LEGACY_3 . ') <> 0, 1, 0)), ' .
				'SUM(IF(' . $legacy . ' AND (p.flags & ' . SCORING_FLAG_FIRST_LEGACY_2 . ') <> 0, 1, 0)), ' .
				'SUM(IF(' . $legacy . ' AND (p.flags & ' . SCORING_FLAG_FIRST_LEGACY_1 . ') <> 0, 1, 0)) ' .
				'FROM players p JOIN games g ON g.id = p.game_id WHERE TRUE',
			$condition);

		$row = $query->record(get_label('player'));
		$this->games_played = $row[0] / $count;
		if ($this->games_played > 0)
		{
			list (, $this->games_won, $this->rating, $this->bonus,
				$this->best_player, $this->best_move, $this->worst_move,
				$this->voting_games, $this->voted_civil, $this->voted_mafia, $this->voted_sheriff, $this->voted_by_civil, $this->voted_by_mafia, $this->voted_by_sheriff,
				$this->out_civil, $this->out_mafia, $this->out_sheriff, $this->crit_civil, $this->crit_mafia, $this->crit_sheriff,
				$this->kill_all_0, $this->kill_all_yes_0, $this->kill_all, $this->kill_all_yes, $this->kill_all_4, $this->kill_all_yes_4,
				$this->nominating_games, $this->nominated_civil, $this->nominated_mafia, $this->nominated_sheriff, $this->nominated_by_civil, $this->nominated_by_mafia, $this->nominated_by_sheriff,
				$this->warning_games, $this->warnings,
				$this->tech_foul_games, $this->tech_fouls,
				$this->arrangement_games, $this->arranged,
				$this->don_check_games, $this->checked_by_don, $this->sheriff_found_first_night,
				$this->sheriff_check_games, $this->checked_by_sheriff,
				$this->death_games, $this->surviving_games, $this->killed_first_night, $this->sheriff_killed_first_night,
				$this->legacy_games, $this->guess3maf, $this->guess2maf, $this->guess1maf) = $row;
			foreach (get_object_vars($this) as $name => $value)
			{
				if ($name != 'user_id' && $name != 'roles' && $name != 'games_played' && $name != 'surviving')
				{
					$this->$name = $value / $count;
				}
			}
		}

		$query = new DbQuery('SELECT p.kill_round, p.kill_type, count(*) FROM players p JOIN games g ON g.id = p.game_id WHERE ' . $all_deaths, $condition);
		$query->add(' GROUP BY p.kill_type, p.kill_round ORDER BY p.kill_round, p.kill_type');
		while ($row = $query->next())
		{
			$this->surviving[] = new Surviving($row[0], $row[1], $row[2] / $count);
		}
	}
}

// in the games with the sheriff's checks entered
class SheriffStats
{
    public $user_id;
	public $games_played;

    public $civil_found;
    public $mafia_found;

	// if $user_id <= 0: gives stats of an average player
	function __construct($user_id, $condition = NULL)
	{
		$this->games_played = 0;
		$this->civil_found = 0;
		$this->mafia_found = 0;

		$this->user_id = $user_id;

		if ($condition == NULL)
		{
			$condition = new SQL();
		}
		else
		{
			$condition = clone $condition;
		}
		$condition->add(' AND ' . stats_feature_sql(GAME_FEATURE_FLAG_SHERIFF_CHECKS));

		$count = 1;
		if ($user_id > 0)
		{
			$condition->add(' AND p.user_id = ?', $user_id);
		}
		else
		{
			list ($count) = Db::record(get_label('player'),
				'SELECT count(DISTINCT s.user_id)' .
					' FROM sheriffs s ' .
					' JOIN players p ON p.game_id = s.game_id AND p.user_id = s.user_id' .
					' JOIN games g ON g.id = s.game_id' .
					' WHERE TRUE', $condition);
			if ($count <= 0)
			{
				$count = 1;
			}
		}

		$row = Db::record(get_label('player'),
			'SELECT count(*), SUM(s.civil_found), SUM(s.mafia_found)' .
				' FROM sheriffs s ' .
				' JOIN players p ON p.game_id = s.game_id AND p.user_id = s.user_id' .
				' JOIN games g ON g.id = s.game_id' .
				' WHERE TRUE', $condition);
		$this->games_played = $row[0] / $count;
		if ($this->games_played > 0)
		{
			$this->civil_found = $row[1] / $count;
			$this->mafia_found = $row[2] / $count;
		}
	}
}

// in the games with the shooting entered
class MafiaStats
{
    public $user_id;
	public $games_played;

	public $role;

    public $shots1_ok;
    public $shots1_miss;
    public $shots2_ok;        // 2 mafia players are alive: successful shots
    public $shots2_miss;      // 2 mafia players are alive: missed shot
    public $shots2_blank;     // 2 mafia players are alive: this player didn't shoot
    public $shots2_rearrange; // 2 mafia players are alive: killed a player who was not arranged
    public $shots3_ok;        // 3 mafia players are alive: successful shots
    public $shots3_miss;      // 3 mafia players are alive: missed shot
    public $shots3_blank;     // 3 mafia players are alive: this player didn't shoot
    public $shots3_fail;      // 3 mafia players are alive: missed because of this player (others shoot the same person)
    public $shots3_rearrange; // 3 mafia players are alive: killed a player who was not arranged

	// if $user_id <= 0: gives stats of an average player
	function __construct($user_id, $role, $condition = NULL)
	{
		$this->user_id = $user_id;
		$this->role = $role;

		$this->games_played = 0;
		$this->shots1_ok = 0;
		$this->shots1_miss = 0;
		$this->shots2_ok = 0;
		$this->shots2_miss = 0;
		$this->shots2_blank = 0;
		$this->shots2_rearrange = 0;
		$this->shots3_ok = 0;
		$this->shots3_miss = 0;
		$this->shots3_blank = 0;
		$this->shots3_fail = 0;
		$this->shots3_rearrange = 0;

		if ($condition == NULL)
		{
			$condition = new SQL();
		}
		else
		{
			$condition = clone $condition;
		}
		$condition->add(' AND ' . stats_feature_sql(GAME_FEATURE_FLAG_SHOOTING));

		if ($role == POINTS_MAFIA)
		{
			$condition->add(' AND m.is_don = false');
		}
		else if ($role == POINTS_DON)
		{
			$condition->add(' AND m.is_don = true');
		}

		$count = 1;
		if ($user_id > 0)
		{
			$condition->add(' AND m.user_id = ?', $user_id);
		}
		else
		{
			list ($count) = Db::record(get_label('player'),
				'SELECT count(DISTINCT m.user_id)' .
					' FROM mafiosos m' .
					' JOIN players p ON p.game_id = m.game_id AND p.user_id = m.user_id' .
					' JOIN games g ON g.id = m.game_id' .
					' WHERE TRUE', $condition);
			if ($count <= 0)
			{
				$count = 1;
			}
		}

		$query = new DbQuery(
			'SELECT count(*), ' .
				'SUM(m.shots1_ok), SUM(m.shots1_miss), ' .
				'SUM(m.shots2_ok), SUM(m.shots2_miss), SUM(m.shots2_blank), SUM(m.shots2_rearrange), ' .
				'SUM(m.shots3_ok), SUM(m.shots3_miss), SUM(m.shots3_blank), SUM(m.shots3_fail), SUM(m.shots3_rearrange)' .
					' FROM mafiosos m' .
					' JOIN players p ON p.game_id = m.game_id AND p.user_id = m.user_id' .
					' JOIN games g ON g.id = m.game_id' .
					' WHERE TRUE', $condition);
		$row = $query->record(get_label('player'));
		$this->games_played = $row[0] / $count;
		if ($this->games_played > 0)
		{
			$this->shots1_ok = $row[1] / $count;
			$this->shots1_miss = $row[2] / $count;
			$this->shots2_ok = $row[3] / $count;
			$this->shots2_miss = $row[4] / $count;
			$this->shots2_blank = $row[5] / $count;
			$this->shots2_rearrange = $row[6] / $count;
			$this->shots3_ok = $row[7] / $count;
			$this->shots3_miss = $row[8] / $count;
			$this->shots3_blank = $row[9] / $count;
			$this->shots3_fail = $row[10] / $count;
			$this->shots3_rearrange = $row[11] / $count;
		}
	}
}

class DonStats
{
    public $user_id;

	// in the games with the don's checks entered
	public $found_games;
    public $sheriff_found;

	// in the games with the mafia arrangement entered
	public $arranged_games;
    public $sheriff_arranged;

	// if $user_id <= 0: gives stats of an average player
	function __construct($user_id, $condition = NULL)
	{
		$this->user_id = $user_id;
		$this->found_games = 0;
		$this->sheriff_found = 0;
		$this->arranged_games = 0;
		$this->sheriff_arranged = 0;

		if ($condition == NULL)
		{
			$condition = new SQL();
		}
		else
		{
			$condition = clone $condition;
		}

		$count = 1;
		if ($user_id > 0)
		{
			$condition->add(' AND p.user_id = ?', $user_id);
		}
		else
		{
			list($count) = Db::record(get_label('player'),
				'SELECT count(DISTINCT d.user_id)' .
				' FROM dons d' .
				' JOIN players p ON p.game_id = d.game_id AND p.user_id = d.user_id' .
				' JOIN games g ON g.id = d.game_id' .
				' WHERE TRUE', $condition);
			if ($count <= 0)
			{
				$count = 1;
			}
		}

		$checks = stats_feature_sql(GAME_FEATURE_FLAG_DON_CHECKS);
		$arrangement = stats_feature_sql(GAME_FEATURE_FLAG_ARRANGEMENT);
		$row = Db::record(get_label('player'),
			'SELECT SUM(IF(' . $checks . ', 1, 0)), SUM(IF(' . $checks . ' AND d.sheriff_found >= 0, 1, 0)),' .
				' SUM(IF(' . $arrangement . ', 1, 0)), SUM(IF(' . $arrangement . ' AND d.sheriff_arranged >= 0, 1, 0))' .
				' FROM dons d' .
				' JOIN players p ON p.game_id = d.game_id AND p.user_id = d.user_id' .
				' JOIN games g ON g.id = d.game_id' .
				' WHERE TRUE', $condition);
		$this->found_games = $row[0] / $count;
		$this->sheriff_found = $row[1] / $count;
		$this->arranged_games = $row[2] / $count;
		$this->sheriff_arranged = $row[3] / $count;
	}
}

?>
