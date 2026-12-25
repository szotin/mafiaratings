<?php

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/names.php';
require_once __DIR__ . '/constants.php';
require_once __DIR__ . '/evaluator.php';
require_once __DIR__ . '/utilities.php';
require_once __DIR__ . '/table_hiding.php';

// scorings.flags and normalizers.flags: the default system of the site. A club and a league point
// to their own default system (clubs.scoring_id, leagues.normalizer_id...); the site has nothing
// to point from, so its default is marked instead - see db/alter213.sql.
define('SYSTEM_FLAG_SITE_DEFAULT', 1);

// scorings.flags, normalizers.flags and gainings.flags: a system that is not to be picked any more.
// What uses it goes on using it - the tournaments, the rounds, the series, the schemas - and a select
// that has it set keeps it among its choices, but no list offers it to anything new. See
// get_available_systems(). A default system can not be deprecated: it is what everything new of its
// owner starts with.
define('SYSTEM_FLAG_DEPRECATED', 2);

// gainings.flags: the types of series a gaining system is not for. A series of a type its system is
// not for is not offered that system - see show_gaining_select() in series.php. The bits say what
// a system is NOT for, so a system nobody has said anything about, every one that existed before
// them included, is for all three types. The bit of a type is GAINING_FLAG_NOT_FOR_SERIES shifted
// by the type - SERIES_TYPE_SERIES 0, SERIES_TYPE_SEASON 1, SERIES_TYPE_RECURRING 2 - see
// gaining_not_for_flag().
define('GAINING_FLAG_NOT_FOR_SERIES', 4);
define('GAINING_FLAG_NOT_FOR_SEASON', 8);
define('GAINING_FLAG_NOT_FOR_RECURRING', 16);
define('GAINING_FLAGS_NOT_FOR_MASK', 28);

function gaining_not_for_flag($series_type)
{
	return GAINING_FLAG_NOT_FOR_SERIES << (int)$series_type;
}

//define('SCORING_TRACK_ROLE', -1); //ROLE_CIVILIAN);

define('SCORING_ROLE_FLAGS_CIV', 1);
define('SCORING_ROLE_FLAGS_SHERIFF', 2);
define('SCORING_ROLE_FLAGS_RED', 3);
define('SCORING_ROLE_FLAGS_MAF', 4);
define('SCORING_ROLE_FLAGS_CIV_MAF', 5);
define('SCORING_ROLE_FLAGS_SHERIFF_MAF', 6);
define('SCORING_ROLE_FLAGS_EXCEPT_DON', 7);
define('SCORING_ROLE_FLAGS_DON', 8);
define('SCORING_ROLE_FLAGS_CIV_DON', 9);
define('SCORING_ROLE_FLAGS_SHERIFF_DON', 10);
define('SCORING_ROLE_FLAGS_EXCEPT_MAF', 11);
define('SCORING_ROLE_FLAGS_BLACK', 12);
define('SCORING_ROLE_FLAGS_EXCEPT_SHERIFF', 13);
define('SCORING_ROLE_FLAGS_EXCEPT_CIV', 14);
define('SCORING_ROLE_FLAGS_ALL', 15);

define('SCORING_FLAG_PLAY', 0x1); // 1: Matter 0 - Played the game
define('SCORING_FLAG_WIN', 0x2); //  2: Matter 1 - Player wins
define('SCORING_FLAG_LOSE', 0x4); // 4: Matter 2 - Player loses
define('SCORING_FLAG_CLEAR_WIN', 0x8); // 8: Matter 3 - All players killed in a daytime were from another team
define('SCORING_FLAG_CLEAR_LOSE', 0x10); // 16: Matter 4 - All players killed in a daytime were from player's team
define('SCORING_FLAG_BEST_PLAYER', 0x20); // 32: Matter 5 - Best player
define('SCORING_FLAG_BEST_MOVE', 0x40); // 64: Matter 6 - Best move
define('SCORING_FLAG_SURVIVE', 0x80); // 128: Matter 7 - Survived in the game
define('SCORING_FLAG_KILLED_FIRST_NIGHT', 0x100); // 256: Matter 8 - Killed in the first night
define('SCORING_FLAG_KILLED_NIGHT', 0x200); // 512: Matter 9 - Killed in the night
define('SCORING_FLAG_FIRST_LEGACY_3', 0x400); // 1024: Matter 10 - Guessed 3 mafia after being killed first night
define('SCORING_FLAG_FIRST_LEGACY_2', 0x800); // 2048: Matter 11 - Guessed 2 mafia after being killed first night
define('SCORING_FLAG_WARNINGS_4', 0x1000); // 4096: Matter 12 - Killed by warnings
define('SCORING_FLAG_KICK_OUT', 0x2000); // 8192: Matter 13 - Kicked out
define('SCORING_FLAG_SURRENDERED', 0x4000); // 16384: Matter 14 - Surrendered
define('SCORING_FLAG_ALL_VOTES_VS_MAF', 0x8000); // 32768: Matter 15 - All votes vs mafia (>3 votings)
define('SCORING_FLAG_ALL_VOTES_VS_CIV', 0x10000); // 65536: Matter 16 - All votes vs civs (>3 votings)
define('SCORING_FLAG_SHERIFF_KILLED_AFTER_FINDING', 0x20000); // 131072: Matter 17 - Killed sheriff next day after finding
define('SCORING_FLAG_SHERIFF_FOUND_FIRST_NIGHT', 0x40000); // 262144: Matter 18 - Sheriff was found first night
define('SCORING_FLAG_SHERIFF_KILLED_FIRST_NIGHT', 0x80000); // 524288: Matter 19 - Sheriff was killed the first night
define('SCORING_FLAG_BLACK_CHECKS', 0x100000); // 1048576: Matter 20 - Sheriff did three black checks in a row
define('SCORING_FLAG_RED_CHECKS', 0x200000); // 2097152: Matter 21 - All sheriff checks are red
define('SCORING_FLAG_EXTRA_POINTS', 0x400000); // 4194304: Matter 22 - Extra points are assigned manually
define('SCORING_FLAG_FIRST_LEGACY_1', 0x800000); // 8388608: Matter 23 - Guessed 1 mafia after being killed first night
define('SCORING_FLAG_WORST_MOVE', 0x1000000); // 16777216: Matter 24 - Worst move
define('SCORING_FLAG_TEAM_KICK_OUT', 0x2000000); // 33554432: Matter 25 - Team kicked out (opposite team wins)
define('SCORING_FLAG_TIE', 0x4000000); // 67108864: Matter 26 - Tie
define('SCORING_FLAG_TECH_FOULS', 0x8000000); // 134217728: Matter 27 - Killed by two technical fouls
define('SCORING_FLAG_END', 0x10000000); // 268435456: Just marks the end of flags for loops

define('SCORING_SORTING_MAIN_POINTS', 'm');
define('SCORING_SORTING_LEGACY_POINTS', 'g');
define('SCORING_SORTING_EXTRA_POINTS', 'e');
define('SCORING_SORTING_PENALTY_POINTS', 'p');
define('SCORING_SORTING_NIGHT1_POINTS', 'n');
define('SCORING_SORTING_WIN', 'w');
define('SCORING_SORTING_SPECIAL_ROLE_WIN', 's');
define('SCORING_SORTING_KILLED_FIRST_NIGHT', 'k');

define('SCORING_DEFAULT_SORTING', '(epg)wsk');

define('COMPETITION_EVENT', 0);
define('COMPETITION_TOURNAMENT', 1);
define('COMPETITION_CLUB', 2);
define('COMPETITION_LEAGUE', 3);

define('COMPETITION_FLAG_EVENT', 0x01);
define('COMPETITION_FLAG_EVENT_OPT', 0x02);
define('COMPETITION_FLAG_TOURNAMENT', 0x04);
define('COMPETITION_FLAG_TOURNAMENT_OPT', 0x08);
define('COMPETITION_FLAG_CLUB', 0x10);
define('COMPETITION_FLAG_CLUB_OPT', 0x20);
define('COMPETITION_FLAG_LEAGUE', 0x40);
define('COMPETITION_FLAG_LEAGUE_OPT', 0x80);

define('SCORING_GROUP_MAIN', 'main'); // points for wins/loses
define('SCORING_GROUP_LEGACY', 'legacy'); // points for guessing 3 mafs by first night victim.
define('SCORING_GROUP_EXTRA', 'extra'); // extra points assigned by moderator, or earned by custom actions
define('SCORING_GROUP_PENALTY', 'penalty'); // points (most likely negative) for taking warnings and other discipline offences
define('SCORING_GROUP_NIGHT1', 'night1'); // points for being killed first night

define('SCORING_LOD_PER_GROUP', 1); // scoring returns points per group in $player->main, $player->legacy, $player->extra, $player->penalty, and $player->night1 fields.
define('SCORING_LOD_PER_POLICY', 2); // scoring returns points per policy for each group in $player->main_points, $player->legacy_points, $player->extra_points, $player->penalty_points, and $player->night1_policies fields.
define('SCORING_LOD_HISTORY', 4); // scoring returns player history in $player->history field. It contains an array of points with timestamp and scores according to SCORING_LOD_PER_GROUP, and SCORING_LOD_PER_POLICY flags.
define('SCORING_LOD_PER_GAME', 8); // scoring returns scores for every game a player played in $player->games field. It contains an array of games with timestamp, game_id, and scores according to SCORING_LOD_PER_GROUP, and SCORING_LOD_PER_POLICY flags.
define('SCORING_LOD_NO_SORTING', 16); // When set sorting returns associative array player_id => player. When not set scoring returns array of players sorted by total score.
define('SCORING_LOD_TEAMS', 32); // Outputs team scores instead of player scores. Works for team tournaments only.
define('SCORING_LOD_PER_ROLE', 64); // adds scores per role

// Not a level of detail: it goes into the flags the scores are cached under, never into what is
// asked for. A table that a tournament hides something of is a different table from the actual
// one a manager asks to see, and the two must not be cached in each other's place. See
// _scores_cache_flags().
define('SCORING_CACHE_HIDDEN', 0x10000);

define('SCORING_OPTION_NO_NIGHT_KILLS', 1); // Do not use policies dependent on the night kills
define('SCORING_OPTION_NO_GAME_DIFFICULTY', 2); // Do not use policies dependent on the game difficulty

define('SCORING_FUNCTION_ROUND',      0x0001); //      1
define('SCORING_FUNCTION_FLOOR',      0x0002); //      2
define('SCORING_FUNCTION_CEIL',       0x0004); //      4
define('SCORING_FUNCTION_LOG',        0x0008); //      8
define('SCORING_FUNCTION_MIN',        0x0010); //     16
define('SCORING_FUNCTION_MAX',        0x0020); //     32
define('SCORING_FUNCTION_COUNTER',    0x0040); //     64
define('SCORING_FUNCTION_BONUS',      0x0080); //    128
define('SCORING_FUNCTION_ROLE',       0x0100); //    256
define('SCORING_FUNCTION_DIFFICULTY', 0x0200); //    512
define('SCORING_FUNCTION_MATTER',     0x0400); //   1024
define('SCORING_FUNCTION_MR_POINTS',  0x0800); //   2048

$_scoring_groups = array(SCORING_GROUP_MAIN, SCORING_GROUP_EXTRA, SCORING_GROUP_LEGACY, SCORING_GROUP_PENALTY, SCORING_GROUP_NIGHT1);

class EvFuncMatter extends EvFunction
{
	// Any one of them is enough: matter(12, 27) is 1 when the player got four warnings or two
	// technical fouls, which beats writing the same thing as matter(12) || matter(27). One
	// argument reads exactly as it always did.
	public function evaluate($evaluator, $args)
	{
		$flags = $evaluator->get_var('matter');
		if (count($args) <= 0)
		{
			return ($flags & 1) ? 1 : 0; // matter() alone has always asked about matter 0
		}

		foreach ($args as $arg)
		{
			if ($flags & (1 << round($arg->evaluate())))
			{
				return 1;
			}
		}
		return 0;
	}

	public function name()
	{
		return 'matter';
	}

	public function id()
	{
		return 'matter';
	}
	
	public function is_deterministic()
	{
		return false;
	}
}

function get_scoring_functions()
{
	return array(
		new EvFuncRound(), 
		new EvFuncFloor(), 
		new EvFuncCeil(), 
		new EvFuncLog(), 
		new EvFuncMin(), 
		new EvFuncMax(), 
		new EvFuncParam('counter'),
		new EvFuncParam('bonus'),
		new EvFuncParam('role'), // 0-civ,1-sheriff;2-maf;3-don
		new EvFuncParam('difficulty'),
		new EvFuncMatter());
}

function compare_role_scores($role, $player1, $player2)
{
	if (is_null($player1))
	{
		return -1;
	}
	if (is_null($player2))
	{
		return 1;
	}
	
	switch ($role)
	{
	case 0: // COMPETITION_BEST_CIV
		$games_count1 = $player1->roles[ROLE_CIVILIAN]->games_count;
		$mvp_points1 = $player1->roles[ROLE_CIVILIAN]->mvp_points;
		$points1 = $player1->roles[ROLE_CIVILIAN]->points;
		$games_count2 = $player2->roles[ROLE_CIVILIAN]->games_count;
		$mvp_points2 = $player2->roles[ROLE_CIVILIAN]->mvp_points;
		$points2 = $player2->roles[ROLE_CIVILIAN]->points;
		break;
	case 1: // COMPETITION_BEST_SHERIFF
		$games_count1 = $player1->roles[ROLE_SHERIFF]->games_count;
		$mvp_points1 = $player1->roles[ROLE_SHERIFF]->mvp_points;
		$points1 = $player1->roles[ROLE_SHERIFF]->points;
		$games_count2 = $player2->roles[ROLE_SHERIFF]->games_count;
		$mvp_points2 = $player2->roles[ROLE_SHERIFF]->mvp_points;
		$points2 = $player2->roles[ROLE_SHERIFF]->points;
		break;
	case 2:// COMPETITION_BEST_RED
		$games_count1 = $player1->roles[ROLE_CIVILIAN]->games_count + $player1->roles[ROLE_SHERIFF]->games_count;
		$mvp_points1 = $player1->roles[ROLE_CIVILIAN]->mvp_points + $player1->roles[ROLE_SHERIFF]->mvp_points;
		$points1 = $player1->roles[ROLE_CIVILIAN]->points + $player1->roles[ROLE_SHERIFF]->points;
		$games_count2 = $player2->roles[ROLE_CIVILIAN]->games_count + $player2->roles[ROLE_SHERIFF]->games_count;
		$mvp_points2 = $player2->roles[ROLE_CIVILIAN]->mvp_points + $player2->roles[ROLE_SHERIFF]->mvp_points;
		$points2 = $player2->roles[ROLE_CIVILIAN]->points + $player2->roles[ROLE_SHERIFF]->points;
		break;
	case 3: // COMPETITION_BEST_MAF
		$games_count1 = $player1->roles[ROLE_MAFIA]->games_count;
		$mvp_points1 = $player1->roles[ROLE_MAFIA]->mvp_points;
		$points1 = $player1->roles[ROLE_MAFIA]->points;
		$games_count2 = $player2->roles[ROLE_MAFIA]->games_count;
		$mvp_points2 = $player2->roles[ROLE_MAFIA]->mvp_points;
		$points2 = $player2->roles[ROLE_MAFIA]->points;
		break;
	case 4: // COMPETITION_BEST_DON
		$games_count1 = $player1->roles[ROLE_DON]->games_count;
		$mvp_points1 = $player1->roles[ROLE_DON]->mvp_points;
		$points1 = $player1->roles[ROLE_DON]->points;
		$games_count2 = $player2->roles[ROLE_DON]->games_count;
		$mvp_points2 = $player2->roles[ROLE_DON]->mvp_points;
		$points2 = $player2->roles[ROLE_DON]->points;
		break;
	case 5: // COMPETITION_BEST_BLACK
		$games_count1 = $player1->roles[ROLE_MAFIA]->games_count + $player1->roles[ROLE_DON]->games_count;
		$mvp_points1 = $player1->roles[ROLE_MAFIA]->mvp_points + $player1->roles[ROLE_DON]->mvp_points;
		$points1 = $player1->roles[ROLE_MAFIA]->points + $player1->roles[ROLE_DON]->points;
		$games_count2 = $player2->roles[ROLE_MAFIA]->games_count + $player2->roles[ROLE_DON]->games_count;
		$mvp_points2 = $player2->roles[ROLE_MAFIA]->mvp_points + $player2->roles[ROLE_DON]->mvp_points;
		$points2 = $player2->roles[ROLE_MAFIA]->points + $player2->roles[ROLE_DON]->points;
		break;
	}
	
	// if ($role == SCORING_TRACK_ROLE)
	// {
		// echo $player1->name . ' - ' . $mvp_points1 . '(' . $games_count1 . ') : ' . $player2->name . ' - ' . $mvp_points2 . '(' . $games_count2 . ')';
	// }
	
	if ($games_count1 <= 0)
	{
		if ($games_count2 <= 0)
		{
			return 0;
		}
		return -1;
	}
	if ($games_count2 <= 0)
	{
		return 1;
	}
	
	if (abs($mvp_points1 - $mvp_points2) > 0.001)
	{
		return $mvp_points1 - $mvp_points2;
	}
	
	return $games_count2 - $games_count1;
}

/*  Scoring systems, normalizers and gaining systems are kept the same way, and so are their
    defaults: clubs.<column> and leagues.<column> point to a system the club or the league owns,
    and the site's default is its system with SYSTEM_FLAG_SITE_DEFAULT. This is what differs
    between them: the column that points to a system, the table of its versions, and what a
    version holds. */
function _system_table_info($table)
{
	switch ($table)
	{
		case 'scorings':
			return array('scoring_id', 'scoring_versions', 'scoring, functions');
		case 'normalizers':
			return array('normalizer_id', 'normalizer_versions', 'normalizer');
		case 'gainings':
			return array('gaining_id', 'gaining_versions', 'gaining, functions');
	}
	throw new Exc('Unknown system table ' . $table);
}

// The default system of the site: the one a new club or league gets a copy of. The first system
// of the site stands in for it if none is flagged.
function get_site_system_id($table)
{
	_system_table_info($table);
	$query = new DbQuery('SELECT id FROM ' . $table . ' WHERE club_id IS NULL AND league_id IS NULL ORDER BY (flags & ' . SYSTEM_FLAG_SITE_DEFAULT . ') DESC, id LIMIT 1');
	if ($row = $query->next())
	{
		return (int)$row[0];
	}
	return NULL;
}

function get_site_scoring_id()
{
	$id = get_site_system_id('scorings');
	if ($id == NULL)
	{
		throw new Exc(get_label('Unknown [0]', get_label('scoring system')));
	}
	return $id;
}

function get_site_normalizer_id()
{
	return get_site_system_id('normalizers');
}

function get_site_gaining_id()
{
	$id = get_site_system_id('gainings');
	if ($id == NULL)
	{
		throw new Exc(get_label('Unknown [0]', get_label('gaining system')));
	}
	return $id;
}

function _system_choice($id, $name)
{
	$s = new stdClass();
	$s->id = (int)$id;
	$s->name = $name;
	return $s;
}

function _sort_system_choices(&$choices)
{
	usort($choices, function($a, $b)
	{
		return strcmp(mb_strtolower($a->name, 'UTF-8'), mb_strtolower($b->name, 'UTF-8'));
	});
}

/*  The scoring systems ($table = 'scorings') or the normalizers ($table = 'normalizers') a club
    can use, in the order they are offered - the same order as the rules, see get_available_rules().
    Each is an object with ->id and ->name.

    1. The default system of the club, called by the name of the club.
    2. The other systems of the club, "club: name", and the systems of the site, together, by
       name. The default system of the site is called by the name of the site.
    3. Then, together and by name: the default system of each league the club belongs to, called
       by the name of the league; the other systems of those leagues, "league: name"; and the
       default systems of the global leagues it does not belong to.

    Without a club there is no first entry, and only the systems of the site and the defaults of
    the global leagues are offered - unless $league_id is given: then what a league can use is
    offered, its default system called by the name of the league first, and its other systems,
    "league: name", together with the systems of the site. $current_id is the system that is in use already; if it is
    none of these (an old tournament can use a system of a league its club has left), it is added
    at the end so that it can stay selected.

    A deprecated system - SYSTEM_FLAG_DEPRECATED - is left out, unless it is $current_id: then it
    stays where it would have been, marked as deprecated, so that what uses it can keep it. */
function get_available_systems($table, $club_id = NULL, $current_id = NULL, $league_id = NULL)
{
	global $_lang;

	list($column) = _system_table_info($table);
	$site_default_id = get_site_system_id($table);

	$deprecated = array();
	$query = new DbQuery('SELECT id FROM ' . $table . ' WHERE (flags & ' . SYSTEM_FLAG_DEPRECATED . ') <> 0');
	while ($row = $query->next())
	{
		$deprecated[(int)$row[0]] = true;
	}

	$top = array();
	$club_default_id = NULL;
	$league_default_id = NULL;
	if ($club_id != NULL)
	{
		list($club_name, $club_default_id) = Db::record(get_label('club'), 'SELECT n.name, c.' . $column . ' FROM clubs c JOIN names n ON n.id = c.name_id AND (n.langs & '.$_lang.') <> 0 WHERE c.id = ?', $club_id);
		if ($club_default_id != NULL)
		{
			$club_default_id = (int)$club_default_id;
			$top[] = _system_choice($club_default_id, $club_name);
		}
	}
	else if ($league_id != NULL)
	{
		list($league_name, $league_default_id) = Db::record(get_label('league'), 'SELECT n.name, l.' . $column . ' FROM leagues l JOIN names n ON n.id = l.name_id AND (n.langs & '.$_lang.') <> 0 WHERE l.id = ?', $league_id);
		if ($league_default_id != NULL)
		{
			$top[] = _system_choice($league_default_id, $league_name);
		}
	}

	$own = array();
	if ($club_id != NULL)
	{
		$query = new DbQuery('SELECT s.id, ns.name, s.club_id FROM ' . $table . ' s JOIN names ns ON ns.id = s.name_id AND (ns.langs & '.$_lang.') <> 0 WHERE (s.club_id = ? AND s.id <> ?) OR (s.club_id IS NULL AND s.league_id IS NULL)', $club_id, (int)$club_default_id);
	}
	else if ($league_id != NULL)
	{
		$query = new DbQuery('SELECT s.id, ns.name, s.league_id FROM ' . $table . ' s JOIN names ns ON ns.id = s.name_id AND (ns.langs & '.$_lang.') <> 0 WHERE (s.league_id = ? AND s.club_id IS NULL AND s.id <> ?) OR (s.club_id IS NULL AND s.league_id IS NULL)', $league_id, (int)$league_default_id);
	}
	else
	{
		$query = new DbQuery('SELECT s.id, ns.name, s.club_id FROM ' . $table . ' s JOIN names ns ON ns.id = s.name_id AND (ns.langs & '.$_lang.') <> 0 WHERE s.club_id IS NULL AND s.league_id IS NULL');
	}
	while ($row = $query->next())
	{
		list($id, $name, $owner_id) = $row;
		if ($owner_id != NULL)
		{
			$name = ($club_id != NULL ? $club_name : $league_name) . ': ' . $name;
		}
		else if ($id == $site_default_id)
		{
			$name = PRODUCT_NAME;
		}
		$own[] = _system_choice($id, $name);
	}
	_sort_system_choices($own);

	$others = array();
	if ($club_id != NULL)
	{
		$query = new DbQuery(
			'SELECT l.' . $column . ', nl.name FROM leagues l' .
			' JOIN names nl ON nl.id = l.name_id AND (nl.langs & '.$_lang.') <> 0' .
			' LEFT OUTER JOIN league_clubs lc ON lc.league_id = l.id AND lc.club_id = ?' .
			' WHERE l.' . $column . ' IS NOT NULL AND (lc.club_id IS NOT NULL OR (l.flags & ' . LEAGUE_FLAG_GLOBAL . ') <> 0)', $club_id);
	}
	else
	{
		$query = new DbQuery('SELECT l.' . $column . ', n.name FROM leagues l JOIN names n ON n.id = l.name_id AND (n.langs & '.$_lang.') <> 0 WHERE l.' . $column . ' IS NOT NULL AND (l.flags & ' . LEAGUE_FLAG_GLOBAL . ') <> 0');
	}
	while ($row = $query->next())
	{
		list($id, $name) = $row;
		$others[] = _system_choice($id, $name);
	}
	if ($club_id != NULL)
	{
		$query = new DbQuery(
			'SELECT s.id, nl.name, ns.name FROM ' . $table . ' s' .
			' JOIN names ns ON ns.id = s.name_id AND (ns.langs & '.$_lang.') <> 0' .
			' JOIN leagues l ON l.id = s.league_id' .
			' JOIN names nl ON nl.id = l.name_id AND (nl.langs & '.$_lang.') <> 0' .
			' JOIN league_clubs lc ON lc.league_id = s.league_id' .
			' WHERE lc.club_id = ? AND s.id <> IFNULL(l.' . $column . ', 0)', $club_id);
		while ($row = $query->next())
		{
			list($id, $league_name, $name) = $row;
			$others[] = _system_choice($id, $league_name . ': ' . $name);
		}
	}
	_sort_system_choices($others);

	// A system of both a club and a league would be there twice.
	$result = array();
	$ids = array();
	foreach (array_merge($top, $own, $others) as $s)
	{
		if (isset($ids[$s->id]))
		{
			continue;
		}
		if (isset($deprecated[$s->id]))
		{
			if ($s->id != (int)$current_id)
			{
				continue;
			}
			$s->name = get_label('[0] (deprecated)', $s->name);
		}
		$ids[$s->id] = true;
		$result[] = $s;
	}

	if ($current_id != NULL && $current_id > 0 && !isset($ids[(int)$current_id]))
	{
		$query = new DbQuery(
			'SELECT s.id, ns.name, nc.name, nl.name FROM ' . $table . ' s' .
			' JOIN names ns ON ns.id = s.name_id AND (ns.langs & '.$_lang.') <> 0' .
			' LEFT OUTER JOIN clubs c ON c.id = s.club_id' .
			' LEFT OUTER JOIN names nc ON nc.id = c.name_id AND (nc.langs & '.$_lang.') <> 0' .
			' LEFT OUTER JOIN leagues l ON l.id = s.league_id' .
			' LEFT OUTER JOIN names nl ON nl.id = l.name_id AND (nl.langs & '.$_lang.') <> 0' .
			' WHERE s.id = ?', $current_id);
		if ($row = $query->next())
		{
			list($id, $name, $owner_club_name, $owner_league_name) = $row;
			if ($owner_club_name != NULL)
			{
				$name = $owner_club_name . ': ' . $name;
			}
			else if ($owner_league_name != NULL)
			{
				$name = $owner_league_name . ': ' . $name;
			}
			if (isset($deprecated[(int)$id]))
			{
				$name = get_label('[0] (deprecated)', $name);
			}
			$result[] = _system_choice($id, $name);
		}
	}
	return $result;
}

// A copy of the current version of a scoring system ($table = 'scorings') or a normalizer
// ($table = 'normalizers'), owned by a club or by a league, under the same names - the copy shares the set of
// names of the system it is copied from. This is how a club or a league gets its own default system. Returns
// the id of the copy.
function copy_system($table, $source_id, $club_id, $league_id)
{
	list($key, $versions, $fields) = _system_table_info($table);

	list($name_id, $version) = Db::record(get_label('scoring system'), 'SELECT name_id, version FROM ' . $table . ' WHERE id = ?', $source_id);
	Db::exec(get_label('scoring system'), 'INSERT INTO ' . $table . ' (club_id, league_id, name_id, version) VALUES (?, ?, ?, NULL)', $club_id, $league_id, $name_id);
	list($id) = Db::record(get_label('scoring system'), 'SELECT LAST_INSERT_ID()');
	if ($version != NULL)
	{
		Db::exec(get_label('scoring system'), 'INSERT INTO ' . $versions . ' (' . $key . ', version, ' . $fields . ') SELECT ?, 1, ' . $fields . ' FROM ' . $versions . ' WHERE ' . $key . ' = ? AND version = ?', $id, $source_id, $version);
		Db::exec(get_label('scoring system'), 'UPDATE ' . $table . ' SET version = 1 WHERE id = ?', $id);
	}
	return (int)$id;
}

// The system itself if it already belongs to this club or league, a copy of it otherwise; NULL
// for no system. What a club or a league is given as its default.
function own_system($table, $id, $club_id, $league_id)
{
	if ($id == NULL || $id <= 0)
	{
		return NULL;
	}
	list($owner_club_id, $owner_league_id) = Db::record(get_label('scoring system'), 'SELECT club_id, league_id FROM ' . $table . ' WHERE id = ?', $id);
	if ($club_id != NULL ? $owner_club_id == $club_id : ($league_id != NULL && $owner_league_id == $league_id))
	{
		return (int)$id;
	}
	return copy_system($table, $id, $club_id, $league_id);
}

// What own_system() gives, unless the system the owner has now - $current_id - already holds the
// same as the current version of $id: then it is kept rather than copied once more.
function own_system_unless_same($table, $id, $current_id, $club_id, $league_id)
{
	list($key, $versions, $fields) = _system_table_info($table);
	$field = explode(',', $fields)[0];
	if ($id != NULL && $current_id != NULL)
	{
		$query = new DbQuery(
			'SELECT a.' . $field . ' = b.' . $field . ' FROM ' . $table . ' sa' .
			' JOIN ' . $versions . ' a ON a.' . $key . ' = sa.id AND a.version = sa.version' .
			' JOIN ' . $table . ' sb ON sb.id = ?' .
			' JOIN ' . $versions . ' b ON b.' . $key . ' = sb.id AND b.version = sb.version' .
			' WHERE sa.id = ?', $current_id, $id);
		if (($row = $query->next()) && $row[0])
		{
			return (int)$current_id;
		}
	}
	return own_system($table, $id, $club_id, $league_id);
}

// Whether a system is the default of anyone - a club, a league, or the site.
function is_default_system($table, $id)
{
	list($column) = _system_table_info($table);
	$query = new DbQuery('SELECT id FROM ' . $table . ' WHERE id = ? AND (flags & ' . SYSTEM_FLAG_SITE_DEFAULT . ') <> 0', $id);
	if ($query->next())
	{
		return true;
	}
	$query = new DbQuery('SELECT id FROM clubs WHERE ' . $column . ' = ? LIMIT 1', $id);
	if ($query->next())
	{
		return true;
	}
	$query = new DbQuery('SELECT id FROM leagues WHERE ' . $column . ' = ? LIMIT 1', $id);
	return $query->next() ? true : false;
}

// How many of the tournaments, the events or the series using a system check_system_not_used() names.
define('SYSTEM_USES_SHOWN', 10);

// Refuses to delete a system that something is scored by - tournaments and events by a scoring
// system, tournaments by a normalizer, series by a gaining system - and says what, so that the
// manager can move it to another system first. Each kind of thing is a line of links to it, the
// newest first, the first few of them and how many more. An event of a tournament scored by the same
// system is told about by its tournament. $name is the name of the system.
function check_system_not_used($table, $id, $name)
{
	global $_lang;

	require_once __DIR__ . '/localization.php'; // format_date()
	list($column) = _system_table_info($table);
	$text = '';
	if ($table == 'gainings')
	{
		// A series has no place of its own, so its date is said in the time of the one asking.
		$text .= _system_uses(get_label('Series'), 'series_info.php', new DbQuery(
			'SELECT s.id, n.name, s.start_time, NULL FROM series s' .
			' JOIN names n ON n.id = s.name_id AND (n.langs & '.$_lang.') <> 0' .
			' WHERE s.gaining_id = ? ORDER BY s.start_time DESC, s.id DESC', $id));
	}
	else
	{
		$text .= _system_uses(get_label('Tournaments'), 'tournament_info.php', new DbQuery(
			'SELECT t.id, n.name, t.start_time, ct.timezone FROM tournaments t' .
			' JOIN names n ON n.id = t.name_id AND (n.langs & '.$_lang.') <> 0' .
			' JOIN addresses a ON a.id = t.address_id' .
			' JOIN cities ct ON ct.id = a.city_id' .
			' WHERE t.' . $column . ' = ? ORDER BY t.start_time DESC, t.id DESC', $id));
	}
	if ($table == 'scorings')
	{
		$text .= _system_uses(get_label('Events'), 'event_info.php', new DbQuery(
			'SELECT e.id, n.name, e.start_time, ct.timezone FROM events e' .
			' JOIN names n ON n.id = e.name_id AND (n.langs & '.$_lang.') <> 0' .
			' JOIN addresses a ON a.id = e.address_id' .
			' JOIN cities ct ON ct.id = a.city_id' .
			' LEFT OUTER JOIN tournaments t ON t.id = e.tournament_id' .
			' WHERE e.scoring_id = ? AND (t.id IS NULL OR t.scoring_id <> e.scoring_id) ORDER BY e.start_time DESC, e.id DESC', $id));
	}
	if ($text != '')
	{
		throw new Exc(get_label('Unable to delete [0] because it is used by:', $name) . $text);
	}
}

// One line of check_system_not_used(): $title, then links to $page for the first SYSTEM_USES_SHOWN
// rows of $query (id, name, start time, timezone - NULL for the one of the user), and how many more.
// Empty when $query finds nothing. The links open in a tab of their own, the dialog staying.
function _system_uses($title, $page, $query)
{
	$items = array();
	$count = 0;
	while ($row = $query->next())
	{
		++$count;
		if ($count <= SYSTEM_USES_SHOWN)
		{
			list($use_id, $use_name, $start_time, $timezone) = $row;
			$items[] = '<a href="' . $page . '?bck=1&id=' . (int)$use_id . '" target="_blank">' . htmlspecialchars($use_name, ENT_QUOTES) . '</a> (' .
				format_date((int)$start_time, is_null($timezone) ? get_timezone() : $timezone) . ')';
		}
	}
	if ($count == 0)
	{
		return '';
	}
	$html = '<p><b>' . $title . '</b>: ' . implode(', ', $items);
	if ($count > SYSTEM_USES_SHOWN)
	{
		$html .= ' ' . get_label('and [0] more', $count - SYSTEM_USES_SHOWN);
	}
	return $html . '</p>';
}

// Refuses whoever may not change a system of $table: the managers of the club and of the league
// owning it may, an admin may change a system of the site. Returns its owner and its flags as
// array(club_id, league_id, flags).
function check_system_permissions($table, $id)
{
	_system_table_info($table);
	list($club_id, $league_id, $flags) = Db::record(get_label('scoring system'), 'SELECT club_id, league_id, flags FROM ' . $table . ' WHERE id = ?', $id);
	if (!is_null($club_id))
	{
		check_permissions(PERMISSION_CLUB_MANAGER, $club_id);
		if (!is_null($league_id))
		{
			check_permissions(PERMISSION_LEAGUE_MANAGER, $league_id);
		}
	}
	else if (!is_null($league_id))
	{
		check_permissions(PERMISSION_LEAGUE_MANAGER, $league_id);
	}
	else
	{
		check_permissions(PERMISSION_ADMIN);
	}
	return array($club_id, $league_id, (int)$flags);
}

// Marks a system of $table as deprecated, or as not any more - see SYSTEM_FLAG_DEPRECATED. Who may
// do it is who may change the system - see check_system_permissions(). $log_object is what the log
// calls the kind. Returns whether anything changed.
function set_system_deprecated($table, $id, $deprecated, $log_object)
{
	list($club_id, $league_id, $flags) = check_system_permissions($table, $id);

	if ($deprecated && is_default_system($table, $id))
	{
		throw new Exc(get_label('A default system can not be deprecated.'));
	}
	$new_flags = $deprecated ? ((int)$flags | SYSTEM_FLAG_DEPRECATED) : ((int)$flags & ~SYSTEM_FLAG_DEPRECATED);
	if ($new_flags == (int)$flags)
	{
		return false;
	}
	Db::exec(get_label('scoring system'), 'UPDATE ' . $table . ' SET flags = ? WHERE id = ?', $new_flags, $id);
	$log_details = new stdClass();
	$log_details->deprecated = $deprecated ? 1 : 0;
	db_log($log_object, 'changed', $log_details, $id, $club_id, $league_id);
	return true;
}

// Makes a system of the site the default of the site - see get_site_system_id(): the flag
// SYSTEM_FLAG_SITE_DEFAULT moves to it from the one that had it. A system of a club or a league
// can not be the default of the site - it has to be copied to the site first; nor a deprecated one,
// which is not offered for anything new. The clubs and the leagues that have a copy of the old
// default keep it; only the new ones get a copy of this one. Returns whether anything changed.
function set_site_default_system($table, $id, $log_object)
{
	list($club_id, $league_id, $flags) = check_system_permissions($table, $id);

	if (!is_null($club_id) || !is_null($league_id))
	{
		throw new Exc(get_label('Only a system of the site can be its default.'));
	}
	if ($flags & SYSTEM_FLAG_DEPRECATED)
	{
		throw new Exc(get_label('A deprecated system can not be the default.'));
	}
	$old_id = get_site_system_id($table);
	if ($old_id == $id && ($flags & SYSTEM_FLAG_SITE_DEFAULT))
	{
		return false;
	}
	Db::exec(get_label('scoring system'), 'UPDATE ' . $table . ' SET flags = flags & ~' . SYSTEM_FLAG_SITE_DEFAULT . ' WHERE club_id IS NULL AND league_id IS NULL AND id <> ? AND (flags & ' . SYSTEM_FLAG_SITE_DEFAULT . ') <> 0', $id);
	Db::exec(get_label('scoring system'), 'UPDATE ' . $table . ' SET flags = flags | ' . SYSTEM_FLAG_SITE_DEFAULT . ' WHERE id = ?', $id);
	$log_details = new stdClass();
	$log_details->site_default = 1;
	if (!is_null($old_id) && $old_id != $id)
	{
		$log_details->old_default_id = $old_id;
	}
	db_log($log_object, 'changed', $log_details, $id, NULL, NULL);
	return true;
}

// The names of a system of $table ('scorings', 'normalizers' or 'gainings') from the request: name, and name_xx
// for the languages that have their own. $label is what the name is called in the messages. Every name is checked
// the way a system name always was - it is given, it holds only the characters a name may have, and no other
// system of the same owner has it in a language it is for. The default system of a club or a league is often a
// copy of one of the site under the same names, so the site's do not count.
function get_system_names($table, $label, $club_id, $league_id, $id = -1)
{
	$names = new Names(0, $label, NULL, 0, NULL, 'name', true);
	if (count($names->names) == 0 || $names->names[0]->name == '')
	{
		throw new Exc(get_label('Please enter [0].', $label));
	}
	check_name($names->names[0]->name, $label);

	foreach ($names->names as $n)
	{
		$query = new DbQuery(
			'SELECT s.id FROM ' . $table . ' s JOIN names n ON n.id = s.name_id' .
			' WHERE n.name = ? AND (n.langs & ?) <> 0 AND s.club_id <=> ? AND s.league_id <=> ? AND s.id <> ?',
			$n->name, $n->langs, $club_id, $league_id, $id);
		if ($query->next())
		{
			throw new Exc(get_label('[0] "[1]" is already used. Please try another one.', $label, $n->name));
		}
	}
	return $names;
}

// A default system is called by the name of its owner - the club, the league, or the site - and
// its own name is not shown or edited. Returns that name, or NULL when $id is not a default system.
function get_default_system_name($table, $id)
{
	global $_lang;

	list($column) = _system_table_info($table);
	$query = new DbQuery('SELECT n.name FROM clubs c JOIN names n ON n.id = c.name_id AND (n.langs & '.$_lang.') <> 0 WHERE c.' . $column . ' = ? ORDER BY c.id LIMIT 1', $id);
	if ($row = $query->next())
	{
		return $row[0];
	}
	$query = new DbQuery('SELECT n.name FROM leagues l JOIN names n ON n.id = l.name_id AND (n.langs & '.$_lang.') <> 0 WHERE l.' . $column . ' = ? ORDER BY l.id LIMIT 1', $id);
	if ($row = $query->next())
	{
		return $row[0];
	}
	$query = new DbQuery('SELECT id FROM ' . $table . ' WHERE id = ? AND (flags & ' . SYSTEM_FLAG_SITE_DEFAULT . ') <> 0', $id);
	if ($query->next())
	{
		return PRODUCT_NAME;
	}
	return NULL;
}

// Shows the options of a system select.
function show_system_options($table, $club_id, $selected_id, $league_id = NULL)
{
	foreach (get_available_systems($table, $club_id, $selected_id, $league_id) as $s)
	{
		show_option($s->id, (int)$selected_id, $s->name);
	}
}

define('SCORING_SELECT_FLAG_NO_PREFIX', 1);
define('SCORING_SELECT_FLAG_NO_VERSION', 2);
define('SCORING_SELECT_FLAG_NO_FLAGS_OPTION', 8);
define('SCORING_SELECT_FLAG_NO_WEIGHT_OPTION', 16);
define('SCORING_SELECT_FLAG_NO_GROUP_OPTION', 32);
define('SCORING_SELECT_FLAG_NO_NORMALIZER', 64);
define('SCORING_SELECT_FLAG_NO_OPTIONS', SCORING_SELECT_FLAG_NO_FLAGS_OPTION | SCORING_SELECT_FLAG_NO_WEIGHT_OPTION | SCORING_SELECT_FLAG_NO_GROUP_OPTION);

// $league_id is for a select of a league, with no club: the systems offered are then the league's
// and the site's - see get_available_systems().
function show_scoring_select($club_id, $scoring_id, $scoring_version, $normalizer_id, $normalizer_version, $options, $options_separator, $on_change, $flags, $name = NULL, $league_id = NULL)
{
	if ($name == NULL)
	{
		$name = 'scoring';
	}
	
	if (($flags & SCORING_SELECT_FLAG_NO_PREFIX) == 0)
	{
		echo '<a href="#" onclick="mr.showScoring(\'' . $name . '\')" title="' . get_label('Show scoring rules.') . '">' . get_label('Scoring system') . ':</a> ';
	}
	echo '<select id="' . $name . '-sel" name="' . $name . '_id" onChange="mr.onChangeScoring(\'' . $name . '\', 0, ' . $on_change . ')" title="' . get_label('Scoring system') . '">';
	show_system_options('scorings', $club_id, $scoring_id, $league_id);
	echo '</select>';
	if (($flags & SCORING_SELECT_FLAG_NO_VERSION) == 0)
	{
		echo ' <label for="' . $name . '-ver">' . get_label('version') . ':</label> <select id="' . $name . '-ver" name="' . $name . '_ver" onchange="mr.onChangeScoringVersion(\'' . $name . '\', null, ' . $on_change . ')"></select><span id="' . $name . '-opt"></span>';
	}
	
	if (($flags & SCORING_SELECT_FLAG_NO_OPTIONS) != SCORING_SELECT_FLAG_NO_OPTIONS)
	{
		echo $options_separator;
		if (($flags & SCORING_SELECT_FLAG_NO_WEIGHT_OPTION) == 0)
		{
			$options_weight = 1;
			if (isset($options->weight))
			{
				$options_weight = $options->weight;
			}
			echo $options_separator . '<label for="' . $name . '-weight">' . get_label('Points weight') . ':</label> <input type="number" style="width: 90px;" step="0.1" min="0.1" id="' . $name . '-weight" value="' . $options_weight . '" onchange="optionChanged()">';
		}
		if (($flags & SCORING_SELECT_FLAG_NO_FLAGS_OPTION) == 0)
		{
			$options_flags = 0;
			if (isset($options->flags))
			{
				$options_flags = $options->flags;
			}
		
			echo $options_separator . '<label><input type="checkbox" class="toggle" id="' . $name . '-night1" onclick="optionChanged()"';
			if (($options_flags & SCORING_OPTION_NO_NIGHT_KILLS) == 0)
			{
				echo ' checked';
			}
			echo '> ' . get_label('use first night kill rate factor') . '</label>';

			echo $options_separator . '<label><input type="checkbox" class="toggle" id="' . $name . '-difficulty" onclick="optionChanged()"';
			if (($options_flags & SCORING_OPTION_NO_GAME_DIFFICULTY) == 0)
			{
				echo ' checked';
			}
			echo '> ' . get_label('use game difficulty factor') . '</label>';
		}
		if (($flags & SCORING_SELECT_FLAG_NO_GROUP_OPTION) == 0)
		{
			$options_group = '';
			if (isset($options->group))
			{
				$options_group = $options->group;
			}
			echo $options_separator . '<div id="' . $name . '-group-div"><label for="' . $name . '-group">' . get_label('Tournament group') . ':</label> <select id="' . $name . '-group" onchange="optionChanged()" title="' . get_label('Tournament rounds can be grouped to calculate stats required for scoring seperately. For example, compensation for being shot first night (Ci) can be calculated in the finals separately. In this case main round and semi-finals can belong to \'main\' group, and finals to \'final\' group.') . '">';
			show_option('', $options_group, '');
			show_option('pre', $options_group, get_label('preliminary rounds'));
			show_option('main', $options_group, get_label('main rounds'));
			show_option('final', $options_group, get_label('final rounds'));
			echo '</select></div>';
		}
	}
	
	if (($flags & SCORING_SELECT_FLAG_NO_NORMALIZER) == 0)
	{
		echo '<p>';
		if (is_null($normalizer_id) || $normalizer_id < 0)
		{
			$normalizer_id = 0;
		}
		
		echo '<label for="' . $name . '-norm-sel">' . get_label('Scoring normalizer') . ':</label> ';
		echo '<select id="' . $name . '-norm-sel" name="' . $name . '-norm-sel" onChange="mr.onChangeNormalizer(\'' . $name . '\', 0, ' . $on_change . ')" title="' . get_label('Scoring normalizer') . '">';
		// The default normalizer of the club - or of the league - first, if it has one; no
		// normalization right after it.
		$normalizers = get_available_systems('normalizers', $club_id, $normalizer_id, $league_id);
		$first = 0;
		if (($club_id != NULL || $league_id != NULL) && count($normalizers) > 0)
		{
			if ($club_id != NULL)
			{
				list($club_normalizer_id) = Db::record(get_label('club'), 'SELECT normalizer_id FROM clubs WHERE id = ?', $club_id);
			}
			else
			{
				list($club_normalizer_id) = Db::record(get_label('league'), 'SELECT normalizer_id FROM leagues WHERE id = ?', $league_id);
			}
			if ($club_normalizer_id != NULL && $normalizers[0]->id == $club_normalizer_id)
			{
				show_option($normalizers[0]->id, (int)$normalizer_id, $normalizers[0]->name);
				$first = 1;
			}
		}
		show_option(0, (int)$normalizer_id, get_label('No scoring normalization'));
		for ($i = $first; $i < count($normalizers); ++$i)
		{
			show_option($normalizers[$i]->id, (int)$normalizer_id, $normalizers[$i]->name);
		}
		echo '</select>';
		echo '<span id="' . $name . '-norm-version"> <label for="' . $name . '-norm-ver">' . get_label('version') . ':</label> <select id="' . $name . '-norm-ver" name="' . $name . '-norm-ver" onChange="mr.onChangeNormalizerVersion(\'' . $name . '\', ' . $on_change . ')"></select></span></p>';
	}
	
	echo '<script>';
	echo 'function optionChanged() { mr.onChangeScoringOptions(\'' . $name . '\', ' . $on_change . '); } ';
	echo 'mr.onChangeScoring("' . $name . '", ' . $scoring_version . '); ';
	if (($flags & SCORING_SELECT_FLAG_NO_NORMALIZER) == 0)
	{
		echo 'mr.onChangeNormalizer("' . $name . '", ' . $normalizer_version . '); ';
	}
	echo '</script>';
}

define('ROLE_NAME_FLAG_LOWERCASE', 1);
define('ROLE_NAME_FLAG_SINGLE', 2);
define('ROLE_NAME_MASK_ALL', 3);

function get_role_name($role, $flags = 0)
{
	switch ($flags & ROLE_NAME_MASK_ALL)
	{
		case 0:
			switch ($role)
			{
			case POINTS_ALL:
				return get_label('All roles');
			case POINTS_RED:
				return get_label('Reds');
			case POINTS_BLACK:
				return get_label('Blacks');
			case POINTS_CIVIL:
				return get_label('Civilians');
			case POINTS_SHERIFF:
				return get_label('Sheriff');
			case POINTS_MAFIA:
				return get_label('Mafiosi');
			case POINTS_DON:
				return get_label('Don');
			}
			break;
			
		case ROLE_NAME_FLAG_LOWERCASE:
			switch ($role)
			{
			case POINTS_ALL:
				return get_label('all roles');
			case POINTS_RED:
				return get_label('reds');
			case POINTS_BLACK:
				return get_label('blacks');
			case POINTS_CIVIL:
				return get_label('civilians');
			case POINTS_SHERIFF:
				return get_label('sheriff');
			case POINTS_MAFIA:
				return get_label('mafiosi');
			case POINTS_DON:
				return get_label('don');
			}
			break;
			
		case ROLE_NAME_FLAG_SINGLE:
			switch ($role)
			{
			case POINTS_ALL:
				return get_label('Any role');
			case POINTS_RED:
				return get_label('Red');
			case POINTS_BLACK:
				return get_label('Black');
			case POINTS_CIVIL:
				return get_label('Civilian');
			case POINTS_SHERIFF:
				return get_label('Sheriff');
			case POINTS_MAFIA:
				return get_label('Mafiosi');
			case POINTS_DON:
				return get_label('Don');
			}
			break;
			
		case ROLE_NAME_MASK_ALL:
			switch ($role)
			{
			case POINTS_ALL:
				return get_label('any role');
			case POINTS_RED:
				return get_label('red');
			case POINTS_BLACK:
				return get_label('black');
			case POINTS_CIVIL:
				return get_label('civilian');
			case POINTS_SHERIFF:
				return get_label('sheriff');
			case POINTS_MAFIA:
				return get_label('mafiosi');
			case POINTS_DON:
				return get_label('don');
			}
			break;
	}
	return '';
}

function show_roles_select($roles, $on_change, $title, $flags = 0)
{
	$roles = (int)$roles;
	echo '<select name="roles" id="roles" onChange="' . $on_change . '" title="' . $title . '">';
	show_option(POINTS_ALL, $roles, get_role_name(POINTS_ALL, $flags));
	show_option(POINTS_RED, $roles, get_role_name(POINTS_RED, $flags));
	show_option(POINTS_BLACK, $roles, get_role_name(POINTS_BLACK, $flags));
	show_option(POINTS_CIVIL, $roles, get_role_name(POINTS_CIVIL, $flags));
	show_option(POINTS_SHERIFF, $roles, get_role_name(POINTS_SHERIFF, $flags));
	show_option(POINTS_MAFIA, $roles, get_role_name(POINTS_MAFIA, $flags));
	show_option(POINTS_DON, $roles, get_role_name(POINTS_DON, $flags));
	echo '</select>';
}

// The roles as links in three groups: all of them, the reds with the civilians and the sheriff, the blacks
// with the mafiosi and the don - so that what a role belongs to is seen at once. A dot marks the reds and
// the blacks. $urls is array(role => the address of the page with it), $current the role chosen, $class
// one more class of the nav. The look is .rgroups in site.css: light on a page, dark in the band of the
// comparison of players, where .cmp-roles puts the reds over the blacks.
function show_role_groups($current, $urls, $label, $class = '')
{
	$groups = array(
		array('all', array(POINTS_ALL)),
		array('red', array(POINTS_RED, POINTS_CIVIL, POINTS_SHERIFF)),
		array('black', array(POINTS_BLACK, POINTS_MAFIA, POINTS_DON)));
	echo '<nav class="rgroups' . ($class == '' ? '' : ' ' . $class) . '" aria-label="' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '">';
	foreach ($groups as $group)
	{
		list($color, $roles) = $group;
		echo '<span class="rgroup rgroup-' . $color . '">';
		foreach ($roles as $i => $role)
		{
			echo '<a href="' . htmlspecialchars($urls[$role], ENT_QUOTES, 'UTF-8') . '"' . ($role == $current ? ' aria-current="true"' : '') . '>';
			if ($color != 'all' && $i == 0)
			{
				echo '<i class="rdot rdot-' . $color . '"></i>';
			}
			echo get_role_name($role) . '</a>';
		}
		echo '</span>';
	}
	echo '</nav>';
}

// The addresses of this page with each of the roles, for show_role_groups(): what else the page was asked
// stays, the page of a list goes back to the first, and all the roles is no parameter at all.
function role_urls($param = 'roles')
{
	$urls = array();
	foreach (array(POINTS_ALL, POINTS_RED, POINTS_BLACK, POINTS_CIVIL, POINTS_SHERIFF, POINTS_MAFIA, POINTS_DON) as $role)
	{
		$query = $_GET;
		unset($query['page'], $query['bck']);
		if ($role == POINTS_ALL)
		{
			unset($query[$param]);
		}
		else
		{
			$query[$param] = $role;
		}
		$urls[$role] = '?' . http_build_query($query);
	}
	return $urls;
}

function get_roles_condition($roles)
{
	$role_condition = new SQL();
	switch ($roles)
	{
	case POINTS_RED:
		$role_condition->add(' AND p.role < 2');
		break;
	case POINTS_BLACK:
		$role_condition->add(' AND p.role > 1');
		break;
	case POINTS_CIVIL:
		$role_condition->add(' AND p.role = 0');
		break;
	case POINTS_SHERIFF:
		$role_condition->add(' AND p.role = 1');
		break;
	case POINTS_MAFIA:
		$role_condition->add(' AND p.role = 2');
		break;
	case POINTS_DON:
		$role_condition->add(' AND p.role = 3');
		break;
	}
	return $role_condition;
}

function init_player_score($player, $scoring, $lod_flags)
{
    global $_scoring_groups;
    
    $player->points = 0;
    $player->mvp_points = 0;
	// Two rows of counters, one for the games already played and one for the game being
	// scored, with a place in each for every counter the scoring names. A scoring that names
	// none gets two empty rows rather than no rows at all: add_player_counters below asks for
	// a row by reference, and a row that is not there is made out of nothing on the way in -
	// an absent property becomes a list holding one null, which the count() at the top of
	// that function then refuses. PHP 7 counted the null as nothing and wrote a warning
	// nobody was reading; PHP 8 throws, and a TypeError is not an Exception, so nothing on
	// the way out caught it and the page died where it stood - which is what the details of
	// a player in an event had been doing. An empty row counts as nothing and says the same
	// thing: every loop over it does nothing, which is what a scoring with no counters asks
	// for.
	$counters_count = isset($scoring->counters) ? count($scoring->counters) : 0;
	$player->counters = array(
		array_fill(0, $counters_count, 0),
		array_fill(0, $counters_count, 0));
	
    if ($lod_flags & SCORING_LOD_PER_GROUP)
    {
        foreach ($_scoring_groups as $group)
        {
            $g = $group . '_points';
            $player->$g = 0;
        }
    }
    
    if ($lod_flags & SCORING_LOD_PER_POLICY)
    {
        foreach ($_scoring_groups as $group)
        {
            $a = array();
            if (isset($scoring->$group))
            {
                foreach ($scoring->$group as $policy)
                {
                    $a[] = 0;
                }
            }
            $player->$group = $a;
        }
		$player->extra[] = 0;
    }
    
    if ($lod_flags & SCORING_LOD_HISTORY)
    {
        $player->history = array();
    }
    
    if ($lod_flags & SCORING_LOD_PER_GAME)
    {
        $player->games = array();
    }
	
	if ($lod_flags & SCORING_LOD_PER_ROLE)
	{
		$player->roles = array();
		for ($i = 0; $i < 4; ++$i)
		{
			$role_points = new stdClass();
			$role_points->points = 0;
			$role_points->mvp_points = 0;
			$role_points->games_count = 0;
			if ($lod_flags & SCORING_LOD_PER_GROUP)
			{
				foreach ($_scoring_groups as $group)
				{
					$g = $group . '_points';
					$role_points->$g = 0;
				}
			}
			
			if ($lod_flags & SCORING_LOD_PER_POLICY)
			{
				foreach ($_scoring_groups as $group)
				{
					$a = array();
					if (isset($scoring->$group))
					{
						foreach ($scoring->$group as $policy)
						{
							$a[] = 0;
						}
					}
					$role_points->$group = $a;
				}
				$role_points->extra[] = 0;
			}
			$player->roles[] = $role_points;
		}
	}
}

// returns true if game difficulty is used
function create_scoring_evaluators($scoring)
{
	global $_scoring_groups;
	$scoring->is_game_difficulty_used = false;
	$functions = get_scoring_functions();
	
	foreach ($_scoring_groups as $group_name)
	{
		if (!isset($scoring->$group_name))
		{
			continue;
		}
		 
		$group = &$scoring->$group_name;
		for ($i = 0; $i < count($group); ++$i)
		{
			$policy = $group[$i];
			if (isset($policy->points))
			{
				if (is_string($policy->points))
				{
					if (!isset($policy->evaluator))
					{
						$policy->evaluator = new Evaluator($policy->points, $functions);
					}
					$scoring->is_game_difficulty_used = $scoring->is_game_difficulty_used || $policy->evaluator->has_function('difficulty');
				}
			}
			else
			{
				$policy->points = 0;
			}
			
			if (isset($policy->mvp) && is_string($policy->mvp))
			{
				if (!isset($policy->mvpEvaluator))
				{
					$policy->mvpEvaluator = new Evaluator($policy->mvp, $functions);
				}
				$scoring->is_game_difficulty_used = $scoring->is_game_difficulty_used || $policy->mvpEvaluator->has_function('difficulty');
			}
		}
	}
}

function remove_scoring_evaluators($scoring)
{
	global $_scoring_groups;
	
	$functions = get_scoring_functions();
	foreach ($_scoring_groups as $group_name)
	{
		if (!isset($scoring->$group_name))
		{
			continue;
		}
		 
		$group = &$scoring->$group_name;
		for ($i = 0; $i < count($group); ++$i)
		{
			$policy = $group[$i];
			if (isset($policy->evaluator))
			{
				unset($policy->evaluator);
			}
			if (isset($policy->mvpEvaluator))
			{
				unset($policy->mvpEvaluator);
			}
		}
	}
}

// The player the scoring never scored: one whose details are asked for in an event or a
// tournament where they played no game that counted. Those pages build such a player out of
// the users table rather than out of the standings, and then print them the same table of
// scores as everybody else - so they need the same rows of zeroes init_player_score lays out,
// and the raw twins normalize_player_scores would have put beside them. Without those the
// totals row reached into a property that was never there: on PHP 7 a warning for every
// policy of every group, tens of thousands of them a day and the greater part of what the
// error log on the production server was made of, and on the page itself a row of empty cells
// under a row of headings. A player who played nothing scored nothing, and nothing is zero.
function init_unscored_player($player, $scoring)
{
	global $_scoring_groups;

	init_player_score($player, $scoring, SCORING_LOD_PER_GROUP | SCORING_LOD_PER_POLICY);
	$player->normalization = 1;
	$player->raw_points = $player->points;
	$player->raw_mvp_points = $player->mvp_points;
	foreach ($_scoring_groups as $group)
	{
		$g = $group . '_points';
		$rg = 'raw_' . $g;
		$player->$rg = $player->$g;
		$rg = 'raw_' . $group;
		$player->$rg = $player->$group;
	}
}

function add_player_counters(&$counters, $scoring, $game_flags, $game_role)
{
	$role = 1 << $game_role;
	for ($i = 0; $i < count($counters); ++$i)
	{
		$policy = $scoring->counters[$i];
		if (
			($policy->matter & $game_flags) == $policy->matter &&
			(!isset($policy->roles) || ($policy->roles & $role) != 0))
		{
			++$counters[$i];
		}
	}
}

function add_player_score($player, &$counters, $scoring, $game_id, $game_end_time, $game_flags, $game_role, $extra_pts, $red_win_rate, $lod_flags, $options, $mr_points, $event_name = NULL, $table_num = NULL, $game_num = NULL)
{
	global $_scoring_groups;
	
	// if ($player->id == 4030)
	// {
		// print_json($counters);
	// }
	
	$options_flags = 0;
	if (isset($options->flags))
	{
		$options_flags = $options->flags;
	}
	
	$weight = 1;
	if (isset($options->weight))
	{
		$weight = $options->weight;
	}
	
	$total_points = 0;
	$total_mvp_points = 0;
	if ($lod_flags & SCORING_LOD_PER_GROUP)
	{
		foreach ($_scoring_groups as $group)
		{
            $g = $group . '_points';
			$$g = 0;
		}
	}
	if ($lod_flags & SCORING_LOD_PER_POLICY)
	{
		$per_policy = new stdClass();
		foreach ($_scoring_groups as $group)
		{
			$a = array();
			if (isset($scoring->$group))
			{
				foreach ($scoring->$group as $policy)
				{
					$a[] = 0;
				}
			}
			$per_policy->$group = $a;
		}
	}
	
	$role = 1 << $game_role;
	if ($options_flags & SCORING_OPTION_NO_GAME_DIFFICULTY)
	{
		$difficulty = 0.5;
	}
	else
	{
		$difficulty = max(min($red_win_rate, 1), 0);
		if ($role & SCORING_ROLE_FLAGS_RED)
		{
			$difficulty = 1 - $difficulty;
		}
	}
	
	foreach ($_scoring_groups as $group_name)
	{
		if (!isset($scoring->$group_name))
		{
			continue;
		}
		if (($options_flags & SCORING_OPTION_NO_NIGHT_KILLS) != 0 && $group_name == SCORING_GROUP_NIGHT1)
		{
			continue;
		}
		 
		$group = $scoring->$group_name;
		for ($i = 0; $i < count($group); ++$i)
		{
			$policy = $group[$i];
			if (($policy->matter & $game_flags) != $policy->matter)
			{
				continue;
			}
			
			if (isset($policy->roles) && ($policy->roles & $role) == 0)
			{
				continue;
			}
			
			if (isset($policy->evaluator))
			{
				$policy->evaluator->set_var('difficulty', $difficulty);
				$policy->evaluator->set_var('counter', $counters);
				$policy->evaluator->set_var('bonus', $extra_pts);
				$policy->evaluator->set_var('role', $game_role);
				$policy->evaluator->set_var('matter', $game_flags);
				$policy->evaluator->set_var('mr_points', $mr_points);
				$points = $policy->evaluator->evaluate();
			}
			else
			{
				$points = $policy->points;
			}
			
			$policy_weight = $weight;
			if (isset($policy->noWeight) && $policy->noWeight)
			{
				$policy_weight = 1;
			}
			
			if (isset($policy->mvp))
			{
				if (is_string($policy->mvp))
				{
					$policy->mvpEvaluator->set_var('difficulty', $difficulty);
					$policy->mvpEvaluator->set_var('counter', $counters);
					$policy->mvpEvaluator->set_var('bonus', $extra_pts);
					$policy->mvpEvaluator->set_var('role', $game_role);
					$policy->mvpEvaluator->set_var('matter', $game_flags);
					$policy->mvpEvaluator->set_var('mr_points', $mr_points);
					$mvp_points = $policy->mvpEvaluator->evaluate();
				}
				else if (is_bool($policy->mvp))
				{
					if ($policy->mvp)
					{
						$mvp_points = $points;
					}
					else
					{
						$mvp_points = 0;
					}
				}
				else if (is_numeric($policy->mvp))
				{
					$mvp_points = $policy->mvp;
				}
				$total_mvp_points += $mvp_points * $policy_weight;
			}
			
			// if ($player->id == 25)
			// {
				// echo 'game_id: ' . $game_id . '; matter: ' . $policy->matter . '; points: ' . $points;
				// if ($policy_weight != 1)
				// {
					// echo ' * ' . $policy_weight . ' = ' . ($points * $policy_weight);
				// }
				// echo '<br>';
			// } 
            $points *= $policy_weight;
			$total_points += $points;
			if ($lod_flags & SCORING_LOD_PER_GROUP)
			{
                $g = $group_name . '_points';
				$$g += $points;
			}
			if ($lod_flags & SCORING_LOD_PER_POLICY)
			{
				$g_array = &$per_policy->$group_name;
				$g_array[$i] += $points;
			}
		}
	}
	
	$player->points += $total_points;
	$player->mvp_points += $total_mvp_points;
    if ($lod_flags & SCORING_LOD_PER_GROUP)
    {
        foreach ($_scoring_groups as $group)
        {
            $g = $group . '_points';
            $player->$g += $$g;
        }
    }
	
	// A tournament whose normalizer counts only the best games of a player keeps what each game
	// brought, so that the ones left out can be taken back once all of them are in - see
	// apply_max_games(). The list is started by the tournament, only when it is needed.
	if (isset($player->__game_parts))
	{
		$part = new stdClass();
		$part->points = $total_points;
		$part->mvp_points = $total_mvp_points;
		$part->role = (int)$game_role;
		$part->groups = array();
		if ($lod_flags & SCORING_LOD_PER_GROUP)
		{
			foreach ($_scoring_groups as $group)
			{
				$g = $group . '_points';
				$part->groups[$g] = $$g;
			}
		}
		$part->policies = ($lod_flags & SCORING_LOD_PER_POLICY) ? $per_policy : NULL;
		$part->game = ($lod_flags & SCORING_LOD_PER_GAME) ? count($player->games) : -1; // the index it is about to get
		$player->__game_parts[] = $part;
	}

    if ($lod_flags & SCORING_LOD_PER_POLICY)
    {
        foreach ($_scoring_groups as $group)
        {
			$pg_array = &$player->$group;
			$ppg_array = &$per_policy->$group;
            for ($i = 0; $i < count($ppg_array); ++$i)
            {
				$pg_array[$i] += $ppg_array[$i];
            }
        }
    }
    
    if ($lod_flags & SCORING_LOD_HISTORY)
    {
        $history_point = new stdClass();
        $history_point->game_id = (int)$game_id;
        $history_point->time = (int)$game_end_time;
        $history_point->points = $player->points;
        $history_point->mvp_points = $player->mvp_points;
        if ($lod_flags & SCORING_LOD_PER_GROUP)
        {
            foreach ($_scoring_groups as $group)
            {
                $g = $group . '_points';
                $history_point->$g = $player->$g;
            }
        }
        if ($lod_flags & SCORING_LOD_PER_POLICY)
        {
            foreach ($_scoring_groups as $group)
            {
                $history_point->$group = $player->$group; // arrays are copied by value in php
            }
        }
        $player->history[] = $history_point;
    }
    
    if ($lod_flags & SCORING_LOD_PER_GAME)
    {
        $game = new stdClass();
        $game->game_id = (int)$game_id;
		$game->flags = (int)$game_flags;
        $game->time = (int)$game_end_time;
        $game->points = $total_points;
        $game->mvp_points = $total_mvp_points;
		$game->role = (int)$game_role;
		$game->won = ($game_flags & SCORING_FLAG_WIN) ? true : false;
		if (!is_null($event_name))
		{
			$game->event_name = $event_name;
		}
		if (!is_null($table_num))
		{
			$game->table_num = (int)$table_num;
		}
		if (!is_null($game_num))
		{
			$game->game_num = (int)$game_num;
		}
        if ($lod_flags & SCORING_LOD_PER_GROUP)
        {
            foreach ($_scoring_groups as $group)
            {
                $g = $group . '_points';
                $game->$g = $$g;
            }
        }
        if ($lod_flags & SCORING_LOD_PER_POLICY)
        {
            foreach ($_scoring_groups as $group)
            {
                $game->$group = $per_policy->$group;
            }
        }
        $player->games[] = $game;
    }
	
	if ($lod_flags & SCORING_LOD_PER_ROLE)
	{
		if ($game_role >= 4)
		{
			trigger_error('Invalid game role ' . $game_role, E_USER_ERROR);
		}
		$r = $player->roles[$game_role];
		$r->points += $total_points;
		$r->mvp_points += $total_mvp_points;
		++$r->games_count;
        if ($lod_flags & SCORING_LOD_PER_GROUP)
        {
            foreach ($_scoring_groups as $group)
            {
                $g = $group . '_points';
                $r->$g += $$g;
            }
        }
        if ($lod_flags & SCORING_LOD_PER_POLICY)
        {
			foreach ($_scoring_groups as $group)
			{
				$pg_array = &$r->$group;
				$ppg_array = &$per_policy->$group;
				for ($i = 0; $i < count($ppg_array); ++$i)
				{
					$pg_array[$i] += $ppg_array[$i];
				}
			}
        }
	}
}

// A normalizer with maxGames counts only that many of a player's best games in a tournament - the
// ones that brought the most points, an earlier game before a later one when two brought the same.
// It is done before the policies of the normalizer, so an average per game is over these games.
// Once every game is scored, this takes back what the others brought: from the points, the mvp
// points, the groups, the policies and the roles. The games left out stay in the list of games, marked ->counted =
// false, and they still count as played - for the number of games, the wins and the ties. The
// running totals of the history are not taken back: they say how the tournament went game after
// game, and which games are the best is only known at the end of it.
//
// $player->counted_games_count is the number of games that count. It is there only when the
// normalizer has maxGames; without it every game counts and nothing is added to the player.
function apply_max_games($player, $normalizer)
{
	global $_scoring_groups;

	if (!isset($player->__game_parts))
	{
		return;
	}
	$parts = $player->__game_parts;
	unset($player->__game_parts);

	$max_games = isset($normalizer->maxGames) ? (int)$normalizer->maxGames : 0;
	if ($max_games < 1 || count($parts) <= $max_games)
	{
		$player->counted_games_count = min($player->games_count, count($parts));
		return;
	}

	$order = array_keys($parts);
	usort($order, function($a, $b) use ($parts)
	{
		if ($parts[$a]->points > $parts[$b]->points + 0.00001)
		{
			return -1;
		}
		if ($parts[$b]->points > $parts[$a]->points + 0.00001)
		{
			return 1;
		}
		return $a - $b;
	});

	for ($n = $max_games; $n < count($order); ++$n)
	{
		$part = $parts[$order[$n]];
		$targets = array($player);
		if (isset($player->roles[$part->role]))
		{
			$targets[] = $player->roles[$part->role];
		}
		foreach ($targets as $t)
		{
			$t->points -= $part->points;
			$t->mvp_points -= $part->mvp_points;
			foreach ($part->groups as $g => $value)
			{
				if (isset($t->$g))
				{
					$t->$g -= $value;
				}
			}
			if (!is_null($part->policies))
			{
				foreach ($_scoring_groups as $group)
				{
					if (!isset($t->$group) || !isset($part->policies->$group))
					{
						continue;
					}
					$values = $part->policies->$group;
					$target = &$t->$group;
					for ($i = 0; $i < count($values) && $i < count($target); ++$i)
					{
						$target[$i] -= $values[$i];
					}
					unset($target);
				}
			}
		}
		if ($part->game >= 0 && isset($player->games[$part->game]))
		{
			$player->games[$part->game]->counted = false;
		}
	}
	$player->counted_games_count = $max_games;
}

function compare_scores($player1, $player2, $scoring)
{
	if ($player2->points > $player1->points + 0.00001)
	{
		return 1;
	}
	else if ($player2->points < $player1->points - 0.00001)
	{
		return -1;
	}
	
	$sorting = SCORING_DEFAULT_SORTING;
	if (isset($scoring->sorting))
	{
		$sorting = $scoring->sorting;
	}
	
	$in_brackets = false;
	$value1 = 0;
	$value2 = 0;
	$sign = 1;
	for ($i = 0; $i < strlen($sorting); ++$i)
	{
		$char = $sorting[$i];
		if (!$in_brackets)
		{
			$value1 = 0;
			$value2 = 0;
		}
		
		//'legacy', 'penalty', 'night1'
		switch ($char)
		{
			// continue 2, and not continue: inside a switch, continue means break. Breaking
			// out here runs the comparison below and the $sign = 1 that ends the loop body, so
			// the minus was thrown away before the criterion it belongs to had been read - a
			// sorting of 'ewk-s' broke its ties by the most special role wins rather than the
			// fewest. The bracket reads the same either way, and is said the same way for it.
			case '-':
				$sign = -1;
				continue 2;
			case '(':
				$in_brackets = true;
				continue 2;
			case ')':
				$in_brackets = false;
				break;
			case SCORING_SORTING_MAIN_POINTS:
				if (isset($player1->main_points))
				{
					$value1 += $player1->main_points * $sign;
				}
				if (isset($player2->main_points))
				{
					$value2 += $player2->main_points * $sign;
				}
				break;
			case SCORING_SORTING_LEGACY_POINTS:
				if (isset($player1->legacy_points))
				{
					$value1 += $player1->legacy_points * $sign;
				}
				if (isset($player2->legacy_points))
				{
					$value2 += $player2->legacy_points * $sign;
				}
				break;
			case SCORING_SORTING_EXTRA_POINTS:
				if (isset($player1->extra_points))
				{
					$value1 += $player1->extra_points * $sign;
				}
				if (isset($player2->extra_points))
				{
					$value2 += $player2->extra_points * $sign;
				}
				break;
			case SCORING_SORTING_PENALTY_POINTS:
				if (isset($player1->penalty_points))
				{
					$value1 += $player1->penalty_points * $sign;
				}
				if (isset($player2->penalty_points))
				{
					$value2 += $player2->penalty_points * $sign;
				}
				break;
			case SCORING_SORTING_NIGHT1_POINTS:
				if (isset($player1->night1_points))
				{
					$value1 += $player1->night1_points * $sign;
				}
				if (isset($player2->night1_points))
				{
					$value2 += $player2->night1_points * $sign;
				}
				break;
			case SCORING_SORTING_WIN:
				$value1 += $player1->wins * $sign;
				$value2 += $player2->wins * $sign;
				break;
			case SCORING_SORTING_SPECIAL_ROLE_WIN:
				$value1 += $player1->special_role_wins * $sign;
				$value2 += $player2->special_role_wins * $sign;
				break;
			case SCORING_SORTING_KILLED_FIRST_NIGHT:
				$value1 += $player1->killed_first_count * $sign;
				$value2 += $player2->killed_first_count * $sign;
				break;
		}
		
		if (!$in_brackets)
		{
			if ($value2 > $value1 + 0.00001)
			{
				return 1;
			}
			else if ($value2 < $value1 - 0.00001)
			{
				return -1;
			}
		}
		$sign = 1;
	}
	
	if ($player1->id > $player2->id)
	{
		return 1;
	}
	else if ($player1->id < $player2->id)
	{
		return -1;
	}
	return 0;
}

function get_user_page($players, $user_id, $page_size)
{
	$count = count($players);
	for ($i = 0; $i < $count; ++$i)
	{
		if ($players[$i]->id == $user_id)
		{
			return floor($i / $page_size);
		}
	}
	return -1;
}
    
function get_players_condition($players_list)
{
    $players_condition_str = '';
    if (is_array($players_list) && count($players_list) > 0)
    {
        $delimiter = ' AND p.user_id IN (';
        foreach ($players_list as $player_id)
        {
            if (is_object($player_id))
            {
                $player_id = $player_id->id;
            }
            if (is_numeric($player_id))
            {
                $players_condition_str .= $delimiter . $player_id;
                $delimiter = ', ';
            }
        }
        $players_condition_str .= ')';
    }
	else if (is_numeric($players_list))
	{
		$players_condition_str = ' AND p.user_id = ' . $players_list;
	}
    return new SQL($players_condition_str);
}
    
function _event_scores($event_id, $players_list, $lod_flags, $scoring, $options, $tournament_flags, $round_num)
{
	global $_scoring_groups, $_lang;
	if (is_null($scoring))
	{
		$scoring = new stdClass();
	}

	// What the tournament hides of this round - see include/table_hiding.php. A round hidden as a
	// whole has nothing to show. A round hidden from one of its tours shows the tours before it,
	// and not its extra points, which are given when the round is over.
	$hiding_tournament_id = event_hiding_tournament($event_id, $tournament_flags);
	$table_hiding = table_hiding($hiding_tournament_id, $tournament_flags);
	$bonus_hiding = bonus_hiding($hiding_tournament_id, $tournament_flags);
	if (is_round_hidden($table_hiding, $round_num))
	{
		return array();
	}
	$hiding_condition = new SQL();
	$hiding_red_condition = '';
	$show_extra_points = true;
	if (is_round_partly_hidden($table_hiding, $round_num))
	{
		$first_hidden = hiding_first_game_num($table_hiding);
		$hiding_condition = new SQL(' AND IFNULL(g.game_num, 0) < ' . $first_hidden);
		$hiding_red_condition = ' AND IFNULL(game_num, 0) < ' . $first_hidden;
		$show_extra_points = false;
	}

	// todo: replace user name with name id
	if (!isset($_lang))
	{
		$_lang = 1;
	}
    
    // prepare additional filter
    $condition = get_players_condition($players_list);
	$condition->add($hiding_condition);
	
	// Create players array
	$players = array();
	$query = new DbQuery(
		'SELECT u.id, nu.name, u.flags, u.icon, u.languages, c.id, nc.name, c.flags, c.icon, COUNT(g.id)' .
		', SUM(IF(p.kill_round = 1 AND p.kill_type = ' . KILL_TYPE_NIGHT . ' AND p.role < 2, 1, 0))' .
		', SUM(p.won)' .
		', SUM(IF(p.won > 0 AND (p.role = 1 OR p.role = 3), 1, 0))' .
		', eu.nickname, eu.icon, tu.icon, cu.icon' .
			' FROM players p' .
			' JOIN games g ON g.id = p.game_id' .
			' JOIN users u ON u.id = p.user_id' .
			' JOIN names nu ON nu.id = u.name_id AND (nu.langs & '.$_lang.') <> 0'.
			' JOIN events e ON e.id = g.event_id' .
			' LEFT OUTER JOIN clubs c ON c.id = u.club_id' .
			' LEFT OUTER JOIN names nc ON nc.id = c.name_id AND (nc.langs & '.$_lang.') <> 0' .
			' LEFT OUTER JOIN event_regs eu ON eu.user_id = u.id AND eu.event_id = e.id' .
			' LEFT OUTER JOIN tournament_regs tu ON tu.user_id = u.id AND tu.tournament_id = e.tournament_id' .
			' LEFT OUTER JOIN club_regs cu ON cu.user_id = u.id AND cu.club_id = e.club_id' .
			' WHERE g.event_id = ? AND (g.flags & '.(GAME_FLAG_COUNTED | GAME_FLAG_CANCELED).') = '.GAME_FLAG_COUNTED.
			' AND (eu.flags IS NULL OR (eu.flags & '.USER_FLAG_EXHIBITION_PLAYER.') = 0)', $event_id, $condition);
    $query->add(' GROUP BY u.id');
	while ($row = $query->next())
	{
		$player = new stdClass();
		$player->id = (int)$row[0];
		$player->name = $row[1];
		$player->flags = (int)$row[2];
		$player->icon = is_null($row[3]) ? NULL : (int)$row[3];
		$player->langs = (int)$row[4];
		$player->club_id = (int)$row[5];
		$player->club_name = $row[6];
		$player->club_flags = (int)$row[7];
		$player->club_icon = is_null($row[8]) ? NULL : (int)$row[8];
		$player->games_count = (int)$row[9];
		$player->killed_first_count = (int)$row[10];
		$player->wins = (int)$row[11];
		$player->special_role_wins = (int)$row[12];
		$player->nickname = $row[13];
		$player->event_reg_icon = is_null($row[14]) ? NULL : (int)$row[14];
		$player->tournament_reg_icon = is_null($row[15]) ? NULL : (int)$row[15];
		$player->club_reg_icon = is_null($row[16]) ? NULL : (int)$row[16];

        init_player_score($player, $scoring, $lod_flags);
        $players[$player->id] = $player;
	}
	
	// Create evaluators
	create_scoring_evaluators($scoring);
	
	// Calculate town win rate
	$red_win_rate = 0;
	if ($scoring->is_game_difficulty_used)
	{
		list ($count, $red_wins) = Db::record(get_label('event'), 'SELECT count(id), SUM(IF(result = ' . GAME_RESULT_TOWN . ', 1, 0)) FROM games WHERE event_id = ? AND (flags & '.(GAME_FLAG_COUNTED | GAME_FLAG_CANCELED).') = '.GAME_FLAG_COUNTED . $hiding_red_condition, $event_id);
		if ($count > 0)
		{
			$red_win_rate = max(min((float)($red_wins / $count), 1), 0);
		}
	}
	
	// echo '<pre>';
	// print_r($scoring);
	// echo '</pre><br>';
	
	// Calculate final values for counters
	$games = array();
	$query = new DbQuery('SELECT p.user_id, p.flags, p.role, p.extra_points, p.mr_points, g.id, g.end_time, g.table_num, g.game_num FROM players p JOIN games g ON g.id = p.game_id JOIN users u ON u.id = p.user_id LEFT OUTER JOIN clubs c ON c.id = u.club_id LEFT OUTER JOIN event_regs eu ON eu.user_id = u.id AND eu.event_id = g.event_id WHERE g.event_id = ? AND (g.flags & '.(GAME_FLAG_COUNTED | GAME_FLAG_CANCELED).') = '.GAME_FLAG_COUNTED.' AND (eu.flags IS NULL OR (eu.flags & '.USER_FLAG_EXHIBITION_PLAYER.') = 0)', $event_id, $condition);
    $query->add(' ORDER BY g.end_time');
	while ($row = $query->next())
	{
		$games[] = $row;
		list ($player_id, $flags, $role) = $row;
		// A player the games were read for but the standings above did not list. It happens,
		// for reasons nobody has got to the bottom of - the tournament scoring below says the
		// same and has said it for years. Reached by reference, as the counters are here, a
		// player who is not there is made out of nothing and comes out null, and PHP 8 will
		// not make an object out of a null at all.
		if (isset($players[$player_id]))
		{
			add_player_counters($players[$player_id]->counters[0], $scoring, $flags, $role);
		}
	}

	// Calculate scores
	foreach ($games as $row)
	{
		list ($player_id, $flags, $role, $extra_points, $mr_points, $game_id, $game_end_time, $table_num, $game_num) = $row;
		if (is_game_hidden($bonus_hiding, $round_num, $game_num))
		{
			$extra_points = 0;
			$flags &= ~(SCORING_FLAG_BEST_PLAYER | SCORING_FLAG_BEST_MOVE | SCORING_FLAG_EXTRA_POINTS | SCORING_FLAG_WORST_MOVE);
		}
		if (!isset($players[$player_id]))
		{
			continue;
		}
		$p = $players[$player_id];
		add_player_counters($p->counters[1], $scoring, $flags, $role);
		add_player_score($p, $p->counters, $scoring, $game_id, $game_end_time, $flags, $role, $extra_points, $red_win_rate, $lod_flags, $options, $mr_points, NULL, $table_num, $game_num);
	}
	
	// Add event extra points
	$query = new DbQuery('SELECT user_id, points, mvp FROM event_extra_points WHERE event_id = ?', $event_id);
	if (!$show_extra_points)
	{
		$query->add(' AND FALSE');
	}
	while ($row = $query->next())
	{
		list ($player_id, $points, $mvp) = $row;
		if (isset($players[$player_id]))
		{
			$player = $players[$player_id];
			
			if (isset($options->weight))
			{
				$points *= $options->weight;
			}
			if ($mvp)
			{
				$player->mvp_points += $points;
			}
			$player->points += $points;
		}
	}
	
	set_mvp_flags($players);
	
	// Prepare and sort scores
	if ($lod_flags & SCORING_LOD_NO_SORTING)
	{
		return $players;
	}

	$scores = array();
	foreach ($players as $user_id => $player)
	{
		// echo '<pre>';
		// print_r($player);
		// echo '</pre><br>';
		if ($player->games_count > 0)
		{
			$scores[] = $player;
		}
	}
    usort($scores, function($a, $b) use ($scoring) { return compare_scores($a, $b, $scoring); } );
	
	return $scores;
}
                          
// What a player is called is not kept in the cache, only which player they are.
//
// A player can be written down in more than one alphabet - the names table holds a row per
// language, and the same user is Фантомас in Russian and Fantomas everywhere else - so a name
// stored in the cache would be shown to everybody in whichever language happened to fill it
// in. These two keep it out: the names are dropped on the way in and read back on the way
// out, in the language of the page that asked for the table. It costs one query by id, and it
// buys something besides the language: a player who changes their name is called by the new
// one at once, rather than whenever somebody next clears the cache.
//
// A tournament played in teams has teams for rows, and a team's name is its own - it has
// nothing to do with the users table and must be left alone. A team is known by the players
// it carries rather than by anything about its own row.
function _scores_player_rows($scores, &$rows)
{
	foreach ($scores as $row)
	{
		if (!is_object($row))
		{
			continue;
		}
		if (isset($row->players) && is_array($row->players))
		{
			_scores_player_rows($row->players, $rows);
		}
		else if (isset($row->id))
		{
			$rows[] = $row;
		}
	}
}

function scores_forget_names($scores)
{
	$rows = array();
	_scores_player_rows($scores, $rows);
	foreach ($rows as $row)
	{
		unset($row->name);
	}
}

function scores_read_names($scores)
{
	global $_lang;

	$rows = array();
	_scores_player_rows($scores, $rows);
	if (empty($rows))
	{
		return;
	}

	$ids = array();
	foreach ($rows as $row)
	{
		$ids[(int)$row->id] = true;
	}

	// Same reckoning as the queries that build the scores: whichever name of this player is
	// written in the language being asked for.
	$lang = isset($_lang) ? (int)$_lang : LANG_DEFAULT;
	$names = array();
	$icons = array();
	$clubs = array();
	// The club of a player is read the same way, for the same two reasons: somebody moved to another
	// club is shown in it at once - the cache is not cleared when a player changes clubs - and the
	// club is called by its name in the language of the page.
	$query = new DbQuery(
		'SELECT u.id, n.name, u.icon, u.club_id, nc.name, c.flags, c.icon FROM users u'.
		' JOIN names n ON n.id = u.name_id AND (n.langs & '.$lang.') <> 0'.
		' LEFT OUTER JOIN clubs c ON c.id = u.club_id'.
		' LEFT OUTER JOIN names nc ON nc.id = c.name_id AND (nc.langs & '.$lang.') <> 0'.
		' WHERE u.id IN ('.implode(',', array_keys($ids)).')');
	while ($row = $query->next())
	{
		$names[(int)$row[0]] = $row[1];
		// The picture of a player can change too, and the cache is not cleared for it either.
		$icons[(int)$row[0]] = is_null($row[2]) ? NULL : (int)$row[2];
		$clubs[(int)$row[0]] = array((int)$row[3], $row[4], (int)$row[5], is_null($row[6]) ? NULL : (int)$row[6]);
	}

	foreach ($rows as $row)
	{
		$id = (int)$row->id;
		if (isset($names[$id]))
		{
			$row->name = $names[$id];
		}
		else if (!isset($row->name))
		{
			$row->name = ''; // a player the users table no longer has
		}
		if (array_key_exists($id, $icons) && property_exists($row, 'icon'))
		{
			$row->icon = $icons[$id];
		}
		if (isset($clubs[$id]) && property_exists($row, 'club_id'))
		{
			list($row->club_id, $row->club_name, $row->club_flags, $row->club_icon) = $clubs[$id];
		}
	}
}

// The flags the scores are cached under: what is asked for, and whether the tournament is hiding
// anything of it - see SCORING_CACHE_HIDDEN.
function _scores_cache_flags($lod_flags, $tournament_flags)
{
	$tournament_flags = (int)$tournament_flags;
	if (($tournament_flags & TOURNAMENT_FLAG_FINISHED) == 0 && ($tournament_flags & (TOURNAMENT_HIDE_TABLE_MASK | TOURNAMENT_HIDE_BONUS_MASK)) != 0)
	{
		return $lod_flags | SCORING_CACHE_HIDDEN;
	}
	return $lod_flags;
}

function event_scores($event_id, $players_list, $lod_flags, $scoring, $options, $tournament_flags, $round_num)
{
	if (is_null($players_list) && isset($scoring->id) && isset($scoring->version) && (!isset($options->custom) || !$options->custom))
	{
		$scoring->id = max(0, $scoring->id);
		$scoring->version = max(0, $scoring->version);
		
		Db::begin();
		$query = new DbQuery('SELECT scores FROM event_scores_cache WHERE event_id = ? AND flags = ? AND scoring_id = ? AND scoring_version = ?',
			$event_id, _scores_cache_flags($lod_flags, $tournament_flags), $scoring->id, $scoring->version); 
		if ($row = $query->next())
		{
			list ($scores) = $row;
			Db::commit();
			$scores = json_decode($scores);
			scores_read_names($scores);
			return $scores;
		}
		$scores = _event_scores($event_id, $players_list, $lod_flags, $scoring, $options, $tournament_flags, $round_num);
		scores_forget_names($scores);
		Db::exec(get_label('score'), 'INSERT INTO event_scores_cache (event_id, flags, scoring_id, scoring_version, scores) VALUES (?, ?, ?, ?, ?)',
			$event_id, _scores_cache_flags($lod_flags, $tournament_flags), $scoring->id, $scoring->version, json_encode($scores)); 
		Db::commit();
		scores_read_names($scores);
		return $scores;
	}
	return _event_scores($event_id, $players_list, $lod_flags, $scoring, $options, $tournament_flags, $round_num);
}

function is_same_scoring_options_group($options1, $options2)
{
	if (isset($options1->group))
	{
		if (isset($options2->group))
		{
			return $options1->group == $options2->group;
		}
		return false;
	}
	return !isset($options2->group);
	
}

function set_player_normalization($player, $max_games_played, $max_rounds_played)
{
	global $_scoring_groups;
	
	$normalization = 1;
	if (isset($player->normalizer) && $player->normalizer != NULL)
	{
		$normalizer = $player->normalizer;
		if (isset($normalizer->policies))
		{
			foreach ($normalizer->policies as $policy)
			{
				$cond = NULL;
				if (isset($policy->games))
				{
					$cond_value = $player->games_count;
					$cond = $policy->games;
				}
				else if (isset($policy->gamesPerc))
				{
					$cond_value = $max_games_played == 0 ? 0 : ($player->games_count * 100) / $max_games_played;
					// echo '......<br>';
					// echo 'cond_value: ' . $cond_value . '%<br>';
					// echo 'games_count: ' . $player->games_count . '<br>';
					// echo 'max_games_played: ' . $max_games_played . '<br>';
					// echo 'max_rounds_played: ' . $max_rounds_played . '<br>';
					$cond = $policy->gamesPerc;
				}
				else if (isset($policy->rounds))
				{
					$cond_value = $player->events_count;
					$cond = $policy->rounds;
				}
				else if (isset($policy->roundsPerc))
				{
					$cond_value = $max_rounds_played == 0 ? 0 : $player->events_count * 100 / $max_rounds_played;
					$cond = $policy->roundsPerc;
				}
				else if (isset($policy->winPerc))
				{
					$cond_value = $player->games_count == 0 ? 0 : $player->wins * 100 / $player->games_count;
					$cond = $policy->winPerc;
				}
				
				if ($cond != NULL)
				{
					if (isset($cond->min) && $cond_value < $cond->min)
					{
						continue;
					}
					
					if (isset($cond->max) && $cond_value >= $cond->max)
					{
						continue;
					}
				}
				
				$multiplier = 1;
				if (isset($policy->multiply))
				{
					if (isset($policy->multiply->val))
					{
						if (isset($policy->multiply->max) && $cond != NULL && isset($cond->min) && isset($cond->max) && $cond->min < $cond->max)
						{
							$multiplier = ($policy->multiply->val * ($cond->max - $cond_value) + $policy->multiply->max * ($cond_value - $cond->min)) / ($cond->max - $cond->min);
						}
						else
						{
							$multiplier = $policy->multiply->val;
						}
					}
					else if (isset($policy->multiply->max))
					{
						$multiplier = $policy->multiply->max;
					}
				}
				else if (isset($policy->gameAv))
				{
					$add = isset($policy->gameAv->add) ? $policy->gameAv->add : 0;
					$min = isset($policy->gameAv->min) ? $policy->gameAv->min : 0;
					$minPercOfMax = isset($policy->gameAv->minPercOfMax) ? round($policy->gameAv->minPercOfMax * $max_games_played / 100) : 0;
					// An average over the games that count: with only the best of them counted, the
					// points are those of the best games, and so is what they are divided by.
					$counted = isset($player->counted_games_count) ? $player->counted_games_count : $player->games_count;
					$games_count = max(max($counted + $add, $min), $minPercOfMax);
					if ($games_count > 0)
					{
						$multiplier = 1 / $games_count;
					}
				}
				else if (isset($policy->roundAv))
				{
					$add = isset($policy->roundAv->add) ? $policy->roundAv->add : 0;
					$min = isset($policy->roundAv->min) ? $policy->roundAv->min : 0;
					$rounds_count = max($player->events_count + $add, $min);
					if ($rounds_count > 0)
					{
						$multiplier = 1 / $rounds_count;
					}
				}
				else if (isset($policy->byWinRate))
				{
					if ($player->games_count > 0)
					{
						$multiplier = $player->wins / $player->games_count;
					}
				}
				$normalization *= $multiplier;
			}
		}
	}
	
	$player->normalization = $normalization;
	$player->raw_points = $player->points;
	$player->raw_mvp_points = $player->mvp_points;
	$player->points *= $normalization;
	$player->mvp_points *= $normalization;
	foreach ($_scoring_groups as $group)
	{
		$g = $group . '_points';
		if (isset($player->$g))
		{
			$rg = 'raw_' . $g;
			$player->$rg = $player->$g;
			$player->$g *= $normalization;
		}
		if (isset($player->$group))
		{
			$rg = 'raw_' . $group;
			$player->$rg = $player->$group;
			foreach($player->$group as &$p) 
			{
				$p *= $normalization;
			}			
		}
	}
	if (isset($player->games))
	{
		foreach($player->games as $game) 
		{
			$game->raw_points = $game->points;
			$game->raw_mvp_points = $game->mvp_points;
			$game->points *= $normalization;
			$game->mvp_points *= $normalization;
			foreach ($_scoring_groups as $group)
			{
				if (isset($game->$group))
				{
					$rg = 'raw_' . $group;
					$game->$rg = $game->$group;
					foreach($game->$group as &$p) 
					{
						$p *= $normalization;
					}			
				}
			}
		}			
	}
	if (isset($player->history))
	{
		foreach($player->history as $hp)
		{
			$hp->raw_points = $hp->points;
			$hp->raw_mvp_points = $hp->mvp_points;
			$hp->points *= $normalization;
			$hp->mvp_points *= $normalization;
		}
	}
}

function team_add_field($team, $player, $field_name)
{
	if (isset($player->$field_name))
	{
		if (isset($team->$field_name))
		{
			$team->$field_name += $player->$field_name;
		}
		else
		{
			$team->$field_name = $player->$field_name;
		}
	}
}

function team_max_field($team, $player, $field_name)
{
	if (isset($player->$field_name))
	{
		if (isset($team->$field_name))
		{
			$team->$field_name = max($team->$field_name, $player->$field_name);
		}
		else
		{
			$team->$field_name = $player->$field_name;
		}
	}
}

function team_set_field($team, $player, $field_name)
{
	if (isset($player->$field_name))
	{
		$team->$field_name = $player->$field_name;
	}
}

function team_add_player($team, $player)
{
	$team->players[] = $player;
	team_add_field($team, $player, 'games_count');
	team_max_field($team, $player, 'events_count');
	team_add_field($team, $player, 'killed_first_count');
	team_add_field($team, $player, 'wins');
	team_add_field($team, $player, 'special_role_wins');
	
	team_add_field($team, $player, 'points');
	team_add_field($team, $player, 'mvp_points');
	team_add_field($team, $player, 'main_points');
	team_add_field($team, $player, 'extra_points');
	team_add_field($team, $player, 'legacy_points');
	team_add_field($team, $player, 'penalty_points');
	team_add_field($team, $player, 'night1_points');
	
    team_add_field($team, $player, 'raw_points');
	team_add_field($team, $player, 'raw_mvp_points');
    team_add_field($team, $player, 'raw_main_points');
    team_add_field($team, $player, 'raw_extra_points');
    team_add_field($team, $player, 'raw_legacy_points');
    team_add_field($team, $player, 'raw_penalty_points');
    team_add_field($team, $player, 'raw_night1_points');
}

// $before is a moment to show the standings at - see hiding_before() in include/table_hiding.php -
// or NULL for the standings as they are.
function _tournament_scores($tournament_id, $tournament_flags, $players_list, $lod_flags, $scoring, $normalizer, $options, $before = NULL)
{
	global $_lang;
	
	if (is_null($scoring))
	{
		$scoring = new stdClass();
	}
	
	// todo: replace user name with user name id
	if (!isset($_lang))
	{
		$_lang = 1;
	}
	if (is_null($normalizer))
	{
		$normalizer = new stdClass();
	}
	
	// What the tournament hides - see include/table_hiding.php. The games from the moment the
	// table is hidden from are left out of it, and with them the rounds played after it.
	// A moment asked for is a hiding too, and of the two the earlier one is what is left out.
	$table_hiding = earlier_hiding(table_hiding($tournament_id, $tournament_flags), $before);
	$bonus_hiding = bonus_hiding($tournament_id, $tournament_flags);
	if (!is_null($table_hiding) && $table_hiding->mode == TOURNAMENT_HIDE_ALL)
	{
		return array();
	}
	$hide_table_condition = hiding_games_condition($table_hiding);
	
    $condition = get_players_condition($players_list);
	$condition->add($hide_table_condition);

	// Calculate first night kill rates and games count per player
	$max_games_played = 0;
	$max_rounds_played = 0;
	if (!$condition->is_empty())
	{
		$query = new DbQuery('SELECT p.user_id, COUNT(DISTINCT g.id), COUNT(DISTINCT g.event_id) FROM players p JOIN games g ON g.id = p.game_id JOIN events e ON e.id = g.event_id WHERE g.tournament_id = ? AND (g.flags & '.(GAME_FLAG_COUNTED | GAME_FLAG_CANCELED).') = '.GAME_FLAG_COUNTED, $tournament_id, $hide_table_condition);
		$query->add(' GROUP BY p.user_id');
		while ($row = $query->next())
		{
			list($uid, $games_played, $rounds_played) = $row;
			$max_games_played = max($max_games_played, $games_played);
			$max_rounds_played = max($max_rounds_played, $rounds_played);
		}
	}
	
    $players = array();
	$query = new DbQuery(
		'SELECT u.id, nu.name, u.flags, u.icon, u.languages, c.id, nc.name, c.flags, c.icon,' .
		' COUNT(g.id), COUNT(DISTINCT g.event_id),' .
		' SUM(IF(p.kill_round = 1 AND p.kill_type = ' . KILL_TYPE_NIGHT . ' AND p.role < 2, 1, 0)),' .
		' SUM(p.won), SUM(IF(p.won > 0 AND (p.role = 1 OR p.role = 3), 1, 0)),' .
		' tu.icon, cu.icon, ct.id, ct.lat, ct.lon, ct1.id, ct1.lat, ct1.lon' .
			' FROM players p' .
			' JOIN games g ON g.id = p.game_id' .
			' JOIN events e ON e.id = g.event_id' .
			' JOIN users u ON u.id = p.user_id' .
			' JOIN cities ct ON ct.id = u.city_id' .
			' JOIN names nu ON nu.id = u.name_id AND (nu.langs & '.$_lang.') <> 0'.
			' LEFT OUTER JOIN clubs c ON c.id = u.club_id' .
			' LEFT OUTER JOIN names nc ON nc.id = c.name_id AND (nc.langs & '.$_lang.') <> 0' .
			' LEFT OUTER JOIN tournament_regs tu ON tu.user_id = u.id AND tu.tournament_id = g.tournament_id' .
			' LEFT OUTER JOIN cities ct1 ON ct1.id = tu.city_id' .
			' LEFT OUTER JOIN club_regs cu ON cu.user_id = u.id AND cu.club_id = g.club_id' .
			' LEFT OUTER JOIN event_regs eu ON eu.user_id = u.id AND eu.event_id = e.id' .
			' WHERE g.tournament_id = ? AND (g.flags & '.(GAME_FLAG_COUNTED | GAME_FLAG_CANCELED).') = '.GAME_FLAG_COUNTED.
			' AND (tu.flags IS NULL OR (tu.flags & '.USER_FLAG_EXHIBITION_PLAYER.') = 0)'.
			' AND (eu.flags IS NULL OR (eu.flags & '.USER_FLAG_EXHIBITION_PLAYER.') = 0)', $tournament_id, $condition);
	$query->add(' GROUP BY u.id');
	while ($row = $query->next())
	{
		$player = new stdClass();
		list (
			$player->id, $player->name, $player->flags, $player->icon, $player->langs, $player->club_id, $player->club_name, $player->club_flags, $player->club_icon,
			$player->games_count, $player->events_count, $player->killed_first_count, $player->wins, $player->special_role_wins, 
			$player->tournament_reg_icon, $player->club_reg_icon, $city1_id, $lat1, $lon1, $city_id, $lat, $lon) = $row;
		$player->id = (int)$player->id;
		$player->flags = (int)$player->flags;
		$player->icon = is_null($player->icon) ? NULL : (int)$player->icon;
		$player->langs = (int)$player->langs;
		$player->club_id = (int)$player->club_id;
		$player->club_flags = (int)$player->club_flags;
		$player->club_icon = is_null($player->club_icon) ? NULL : (int)$player->club_icon;
		$player->games_count = (int)$player->games_count;
		$player->events_count = (int)$player->events_count;
		$player->killed_first_count = (int)$player->killed_first_count;
		$player->wins = (int)$player->wins;
		$player->special_role_wins = (int)$player->special_role_wins;
		$player->normalizer = $normalizer;
		$player->tournament_reg_icon = is_null($player->tournament_reg_icon) ? NULL : (int)$player->tournament_reg_icon;
		$player->club_reg_icon = is_null($player->club_reg_icon) ? NULL : (int)$player->club_reg_icon;
		if (is_null($city_id))
		{
			$player->city_id = $city1_id;
			$player->lat = (double)$lat1;
			$player->lon = (double)$lon1;
		}
		else
		{
			$player->city_id = $city_id;
			$player->lat = (double)$lat;
			$player->lon = (double)$lon;
		}
		
		$max_games_played = max($max_games_played, $player->games_count);
		$max_rounds_played = max($max_rounds_played, $player->events_count);
		
		init_player_score($player, $scoring, $lod_flags);
		if (isset($normalizer->maxGames))
		{
			$player->__game_parts = array(); // see apply_max_games()
		}
		$players[$player->id] = $player;
	}
	
	// Create evaluators
	create_scoring_evaluators($scoring);
	
    if ($tournament_flags & TOURNAMENT_FLAG_LONG_TERM)
    {
        // echo '<pre>';
        // print_r($scoring);
        // echo '</pre><br>';
        
		// Calculate red win rate
		$red_win_rate = 0;
		if ($scoring->is_game_difficulty_used)
		{
			list ($count, $red_wins) = Db::record(get_label('tournament'), 'SELECT count(g.id), SUM(IF(g.result = '.GAME_RESULT_TOWN.', 1, 0)) FROM games g JOIN events e ON e.id = g.event_id WHERE g.tournament_id = ? AND (g.flags & '.(GAME_FLAG_COUNTED | GAME_FLAG_CANCELED).') = '.GAME_FLAG_COUNTED, $tournament_id, $hide_table_condition);
			if ($count > 0)
			{
				$red_win_rate = max(min((float)($red_wins / $count), 1), 0);
			}
        }
		
		// Calculate final values for counters
		$games = array();
		$query = new DbQuery('SELECT p.user_id, p.flags, p.role, p.extra_points, p.mr_points, g.id, g.end_time, ne.name, e.round, p.rating_before, g.table_num, g.game_num FROM players p JOIN games g ON g.id = p.game_id JOIN events e ON e.id = g.event_id JOIN names ne ON ne.id = e.name_id AND (ne.langs & '.$_lang.') <> 0 JOIN users u ON u.id = p.user_id LEFT OUTER JOIN clubs c ON c.id = u.club_id LEFT OUTER JOIN tournament_regs tu ON tu.user_id = u.id AND tu.tournament_id = g.tournament_id LEFT OUTER JOIN event_regs eu ON eu.user_id = u.id AND eu.event_id = e.id WHERE g.tournament_id = ? AND (g.flags & '.(GAME_FLAG_COUNTED | GAME_FLAG_CANCELED).') = '.GAME_FLAG_COUNTED.' AND (tu.flags IS NULL OR (tu.flags & '.USER_FLAG_EXHIBITION_PLAYER.') = 0) AND (eu.flags IS NULL OR (eu.flags & '.USER_FLAG_EXHIBITION_PLAYER.') = 0)', $tournament_id, $condition);
		$query->add(' ORDER BY g.end_time');
		while ($row = $query->next())
		{
			$games[] = $row;
			list ($player_id, $flags, $role) = $row;
			if (isset($players[$player_id])) // It happens that it is not set but I have no idea why. To be investigated.
			{
				add_player_counters($players[$player_id]->counters[0], $scoring, $flags, $role);
			}
		}

        // Calculate scores
		foreach ($games as $row)
		{
            list ($player_id, $flags, $role, $extra_points, $mr_points, $game_id, $game_end_time, $event_name, $round_num, $rating_before, $table_num, $game_num) = $row;
			if (is_game_hidden($bonus_hiding, $round_num, $game_num))
			{
				$extra_points = 0;
				$flags &= ~(SCORING_FLAG_BEST_PLAYER | SCORING_FLAG_BEST_MOVE | SCORING_FLAG_EXTRA_POINTS | SCORING_FLAG_WORST_MOVE);
			}
			if (isset($players[$player_id])) // It happens that it is not set but I have no idea why. To be investigated.
			{
				$p = $players[$player_id];
				if (!isset($p->first_game_end) || $p->first_game_end > $game_end_time)
				{
					$p->first_game_end = $game_end_time;
					$p->rating = $rating_before;
				}
				add_player_counters($p->counters[1], $scoring, $flags, $role);
				add_player_score($p, $p->counters, $scoring, $game_id, $game_end_time, $flags, $role, $extra_points, $red_win_rate, $lod_flags, $options, $mr_points, $event_name, $table_num, $game_num);
			}
        }
    }
    else
    {
		// prepare scorings per event
		$groups = array();
		$event_options = array();
		$query = new DbQuery('SELECT e.id, ne.name, e.scoring_options FROM events e JOIN names ne ON ne.id = e.name_id AND (ne.langs & '.$_lang.') <> 0 WHERE e.tournament_id = ?', $tournament_id, hiding_events_condition($table_hiding));
		while ($row = $query->next())
		{
            list($event_id, $event_name, $event_scoring_options) = $row;
			$event_scoring_options = json_decode($event_scoring_options);
			$group = NULL;
			foreach ($groups as $g)
			{
				if (is_same_scoring_options_group($g->options, $event_scoring_options))
				{
					$group = $g;
					$group->events .= ', ' . $event_id;
					if (isset($event_scoring_options->flags))
					{
						$group->scoring_flags &= $event_scoring_options->flags;
					}
					break;
				}
			}
			
			if (is_null($group))
			{
				$group = new stdClass();
				$group->options = new stdClass();
				if (isset($event_scoring_options->group))
				{
					$group->options->group = $event_scoring_options->group;
				}
				if (isset($event_scoring_options->flags))
				{
					$group->scoring_flags = $event_scoring_options->flags;
				}
				else
				{
					$group->scoring_flags = 0;
				}
				$group->events = '' . $event_id;
				$groups[] = $group;
			}
			$event_options[$event_id] = $event_scoring_options;
        }
		
		// Generate condition for groups and find main group
		$main_group = NULL;
		$pre_group = NULL;
		foreach ($groups as $group)
		{
			if (isset($group->options->group))
			{
				if ($group->options->group == 'main')
				{
					$main_group = $group;
				}
				if ($group->options->group == 'pre')
				{
					$pre_group = $group;
				}
			}
			$group->cond = ' AND e.id IN (' . $group->events . ')';
		}
		
		// Check if games from non-tournament events exist, if yes - add them to the main group
		list ($gcount) = Db::record(get_label('game'), 'SELECT count(*) FROM games g JOIN events e ON e.id = g.event_id WHERE e.tournament_id <> g.tournament_id AND g.tournament_id = ?', $tournament_id);
		if ($gcount > 0)
		{
			if (is_null($main_group))
			{
				$main_group = $pre_group;
			}
			
			if (is_null($main_group))
			{
				$group = new stdClass();
				$group->options = new stdClass();
				$group->options->group = 'main';
				$group->options->flags = 0;
				$group->cond = ' AND e.tournament_id <> g.tournament_id';
				$groups[] = $group;
			}
			else
			{
				$main_group->cond = ' AND (e.id IN (' . $main_group->events . ') OR e.tournament_id <> g.tournament_id)';
			}
		}
		
		// Calculate scores
		foreach ($groups as $group)
		{
			// Calculate town win rate per group
			$group->red_win_rate = 0;
			if ($scoring->is_game_difficulty_used)
			{
				list ($count, $red_wins) = Db::record(get_label('event'), 'SELECT count(g.id), SUM(IF(g.result = '.GAME_RESULT_TOWN.', 1, 0)) FROM games g JOIN events e ON e.id = g.event_id WHERE g.tournament_id = ? AND (g.flags & '.(GAME_FLAG_COUNTED | GAME_FLAG_CANCELED).') = '.GAME_FLAG_COUNTED . $group->cond, $tournament_id, $hide_table_condition);
				if ($count > 0)
				{
					$group->red_win_rate = max(min((float)($red_wins / $count), 1), 0);
				}
			}
			
			// Calculate final values for counters per group
			$counters = array();
			$games = array();
			$query = new DbQuery(
				'SELECT p.user_id, p.flags, p.role, p.extra_points, p.mr_points, g.id, g.end_time, g.event_id, e.round, ne.name, p.rating_before, g.table_num, g.game_num'.
				' FROM players p'.
				' JOIN games g ON g.id = p.game_id'.
				' JOIN events e ON e.id = g.event_id'.
				' JOIN names ne ON ne.id = e.name_id AND (ne.langs & '.$_lang.') <> 0'.
				' JOIN users u ON u.id = p.user_id'.
				' LEFT OUTER JOIN clubs c ON c.id = u.club_id'.
				' LEFT OUTER JOIN tournament_regs tu ON tu.user_id = u.id AND tu.tournament_id = g.tournament_id'.
				' LEFT OUTER JOIN event_regs eu ON eu.user_id = u.id AND eu.event_id = e.id'.
				' WHERE g.tournament_id = ? AND (g.flags & '.(GAME_FLAG_COUNTED | GAME_FLAG_CANCELED).') = '.GAME_FLAG_COUNTED.
				' AND (tu.flags IS NULL OR (tu.flags & '.USER_FLAG_EXHIBITION_PLAYER.') = 0)'.
				' AND (eu.flags IS NULL OR (eu.flags & '.USER_FLAG_EXHIBITION_PLAYER.') = 0)' . $group->cond, $tournament_id, $condition);
            $query->add(' ORDER BY g.end_time');
            while ($row = $query->next())
            {
				$games[] = $row;
				list ($player_id, $flags, $role) = $row;

				// A player the games were read for but the standings did not list - the same case
				// the scoring of an event and of a tournament without groups step over. Reached by
				// reference, his counters were made out of nothing as a null, and count() of a
				// null is a fatal error on PHP 8: the whole page of the tournament went down with
				// it. He is skipped here as he is when the scores are added up below.
				if (!isset($counters[$player_id]))
				{
					if (!isset($players[$player_id]->counters))
					{
						continue;
					}
					$counters[$player_id] = $players[$player_id]->counters;
				}
				add_player_counters($counters[$player_id][0], $scoring, $flags, $role);
			}

			// Calculate scores of this group
			foreach ($games as $row)
			{
				list ($player_id, $flags, $role, $extra_points, $mr_points, $game_id, $game_end_time, $event_id, $round_num, $event_name, $rating_before, $table_num, $game_num) = $row;
				if (!array_key_exists($player_id, $players))
				{
					continue;
				}
				$p = $players[$player_id];
				if (is_null($p))
				{
					continue;
				}
				if (!isset($p->first_game_end) || $p->first_game_end > $game_end_time)
				{
					$p->first_game_end = $game_end_time;
					$p->rating = $rating_before;
				}					
				if (is_game_hidden($bonus_hiding, $round_num, $game_num))
				{
					$extra_points = 0;
					$flags &= ~(SCORING_FLAG_BEST_PLAYER | SCORING_FLAG_BEST_MOVE | SCORING_FLAG_EXTRA_POINTS | SCORING_FLAG_WORST_MOVE);
				}
				$player_couters = &$counters[$player_id];
				if (isset($event_options[$event_id]))
				{
					$scoring_options = $event_options[$event_id];
				}
				else
				{
					if (!isset($group->options))
					{
						$group->options = new stdClass();
						$group->options->flags = $group->scoring_flags;
					}
					$scoring_options = $group->options;
				}
				add_player_counters($player_couters[1], $scoring, $flags, $role);
				add_player_score($p, $player_couters, $scoring, $game_id, $game_end_time, $flags, $role, $extra_points, $group->red_win_rate, $lod_flags, $scoring_options, $mr_points, $event_name, $table_num, $game_num);
			}
		}
    }
	
	// Only the best games of each player, if the normalizer says so. The extra points of the rounds
	// below are not a game, so they are added whatever was left out here.
	foreach ($players as $player)
	{
		apply_max_games($player, $normalizer);
	}

	// Add event extra points
	$query = new DbQuery('SELECT p.event_id, p.user_id, p.points, p.mvp FROM event_extra_points p JOIN events e ON e.id = p.event_id WHERE e.tournament_id = ?', $tournament_id, hiding_events_condition($table_hiding, true));
	while ($row = $query->next())
	{
		list ($event_id, $player_id, $points, $mvp) = $row;
		if (isset($players[$player_id]))
		{
			$player = $players[$player_id];
			if (isset($event_options[$event_id]->weight))
			{
				$points *= $event_options[$event_id]->weight;
			}
			
			if ($mvp)
			{
				$player->mvp_points += $points;
			}
			$player->points += $points;
		}
	}
	
	// Normalize scores
	foreach ($players as $user_id => $player)
	{
		set_player_normalization($player, $max_games_played, $max_rounds_played);
	}
	
	if (($lod_flags & SCORING_LOD_TEAMS) != 0 && is_team_tournament($tournament_id))
	{
		return _team_scores($tournament_id, $players, $lod_flags, $scoring);
	}
	
	set_mvp_flags($players);
	
	// Prepare and sort scores
	if ($lod_flags & SCORING_LOD_NO_SORTING)
	{
		return $players;
	}
	
	$scores = array();
	foreach ($players as $user_id => $player)
	{
		if ($player->games_count > 0)
		{
			$scores[] = $player;
		}
	}
    usort($scores, function($a, $b) use ($scoring) { return compare_scores($a, $b, $scoring); } );
    return $scores;
}

function is_team_tournament($tournament_id)
{
	list ($team_size) = Db::record(get_label('tournament'), 'SELECT team_size FROM tournaments WHERE id = ?', $tournament_id);
	return (int)$team_size > 1;
}

// The teams of a tournament out of its players, whichever way the points of the players came to be:
// added up from the games or typed in. $players is player_id => player; who has no team is left out.
function _team_scores($tournament_id, $players, $lod_flags, $scoring)
{
	// Prepare teams
	$scores = array();
	$query = new DbQuery('SELECT u.user_id, u.team_id, t.name FROM tournament_regs u JOIN tournament_teams t ON t.id = u.team_id WHERE u.tournament_id = ?', $tournament_id);
	while ($row = $query->next())
	{
		list($user_id, $team_id, $team_name) = $row;
		if (!isset($players[$user_id]))
		{
			continue;
		}
		
		if (isset($scores[$team_id]))
		{
			$team = $scores[$team_id];
		}
		else
		{
			$scores[$team_id] = $team = new stdClass();
			$team->id = $team_id;
			$team->name = $team_name;
			$team->players = array();
		}
		team_add_player($team, $players[$user_id]);
	}
	foreach ($scores as $team)
	{
		// What is known of none of the players is not known of the team - see
		// _manual_tournament_scores() - and the games of a part of them are not the games of it.
		foreach (array('main', 'legacy', 'extra', 'penalty', 'night1') as $group)
		{
			$team->{$group . '_points'} = isset($team->{$group . '_points'}) ? $team->{$group . '_points'} : NULL;
			$team->{'raw_' . $group . '_points'} = isset($team->{'raw_' . $group . '_points'}) ? $team->{'raw_' . $group . '_points'} : NULL;
		}
		foreach (array('events_count', 'killed_first_count', 'wins', 'special_role_wins') as $field)
		{
			$team->$field = isset($team->$field) ? $team->$field : NULL;
		}
		foreach ($team->players as $player)
		{
			if (!isset($player->games_count))
			{
				$team->games_count = NULL;
			}
		}
	}
	set_mvp_flags($scores);
	
	// Sort scores
	if ($lod_flags & SCORING_LOD_NO_SORTING)
	{
		return $scores;
	}
	
	foreach ($scores as $team)
	{
		usort($team->players, function($a, $b) use ($scoring) { return compare_scores($a, $b, $scoring); } );
	}
    usort($scores, function($a, $b) use ($scoring) { return compare_scores($a, $b, $scoring); } );
    return $scores;
}

// The scores of a tournament whose table is typed in by hand (TOURNAMENT_FLAG_MANUAL_SCORE), in the
// shape the scores added up from the games have, so that whoever shows them has nothing to tell
// apart. They are read from tournament_places, where api/ops/tournament.php writes them, and come in
// the order of the places there.
//
// What nobody typed is NULL and not zero. Of the points only the main ones, the bonus and the ones
// for being shot the first night are ever typed: the bonus is extra_points, and the legacy and the
// penalties, which are somewhere in it, are unknown. So are the wins, and the games where the
// number of them was left empty.
function _manual_tournament_scores($tournament_id, $tournament_flags, $players_list, $lod_flags, $scoring)
{
	global $_lang, $_scoring_groups;
	
	if (is_null($scoring))
	{
		$scoring = new stdClass();
	}
	$lang = isset($_lang) ? (int)$_lang : LANG_DEFAULT;
	
	// There are no rounds to hide the table from: it is either closed as a whole or open.
	$table_hiding = table_hiding($tournament_id, $tournament_flags);
	if (!is_null($table_hiding) && $table_hiding->mode == TOURNAMENT_HIDE_ALL)
	{
		return array();
	}
	
	$players = array();
	$wins_known = false;
	$query = new DbQuery(
		'SELECT u.id, nu.name, u.flags, u.icon, u.languages, c.id, nc.name, c.flags, c.icon,' .
		' p.main_points, p.bonus_points, p.shot_points, p.games_count, p.wins, p.flags,' .
		' tu.icon, cu.icon, ct.id, ct.lat, ct.lon, ct1.id, ct1.lat, ct1.lon,' .
		// The rating a player came to the tournament with: the games of it are not here to tell.
		' (SELECT p1.rating_before FROM players p1 WHERE p1.user_id = p.user_id AND p1.game_end_time < t.start_time ORDER BY p1.game_end_time DESC, p1.game_id DESC LIMIT 1)' .
			' FROM tournament_places p' .
			' JOIN tournaments t ON t.id = p.tournament_id' .
			' JOIN users u ON u.id = p.user_id' .
			' JOIN cities ct ON ct.id = u.city_id' .
			' JOIN names nu ON nu.id = u.name_id AND (nu.langs & '.$lang.') <> 0'.
			' LEFT OUTER JOIN clubs c ON c.id = u.club_id' .
			' LEFT OUTER JOIN names nc ON nc.id = c.name_id AND (nc.langs & '.$lang.') <> 0' .
			' LEFT OUTER JOIN tournament_regs tu ON tu.user_id = p.user_id AND tu.tournament_id = p.tournament_id' .
			' LEFT OUTER JOIN cities ct1 ON ct1.id = tu.city_id' .
			' LEFT OUTER JOIN club_regs cu ON cu.user_id = p.user_id AND cu.club_id = t.club_id' .
			' WHERE p.tournament_id = ?' .
			' AND (tu.flags IS NULL OR (tu.flags & '.USER_FLAG_EXHIBITION_PLAYER.') = 0)', $tournament_id, get_players_condition($players_list));
	$query->add(' ORDER BY p.place, p.user_id');
	while ($row = $query->next())
	{
		$player = new stdClass();
		list (
			$player->id, $player->name, $player->flags, $player->icon, $player->langs, $player->club_id, $player->club_name, $player->club_flags, $player->club_icon,
			$main_points, $bonus_points, $shot_points, $games_count, $wins, $nom_flags,
			$player->tournament_reg_icon, $player->club_reg_icon, $city1_id, $lat1, $lon1, $city_id, $lat, $lon, $rating) = $row;
		$player->id = (int)$player->id;
		$player->flags = (int)$player->flags;
		$player->icon = is_null($player->icon) ? NULL : (int)$player->icon;
		$player->langs = (int)$player->langs;
		$player->club_id = (int)$player->club_id;
		$player->club_flags = (int)$player->club_flags;
		$player->club_icon = is_null($player->club_icon) ? NULL : (int)$player->club_icon;
		$player->tournament_reg_icon = is_null($player->tournament_reg_icon) ? NULL : (int)$player->tournament_reg_icon;
		$player->club_reg_icon = is_null($player->club_reg_icon) ? NULL : (int)$player->club_reg_icon;
		$player->city_id = is_null($city_id) ? $city1_id : $city_id;
		$player->lat = (float)(is_null($city_id) ? $lat1 : $lat);
		$player->lon = (float)(is_null($city_id) ? $lon1 : $lon);
		$player->rating = is_null($rating) ? NULL : (float)$rating;
		
		init_player_score($player, $scoring, $lod_flags);
		$player->main_points = (float)$main_points;
		$player->extra_points = is_null($bonus_points) ? NULL : (float)$bonus_points;
		$player->legacy_points = NULL;
		$player->penalty_points = NULL;
		$player->night1_points = is_null($shot_points) ? NULL : (float)$shot_points;
		$player->points = $player->main_points + $player->extra_points + $player->night1_points;
		$player->nom_flags = (int)$nom_flags;
		
		$player->games_count = is_null($games_count) ? NULL : (int)$games_count;
		$player->wins = (int)$wins;
		$wins_known = $wins_known || $player->wins > 0;
		$player->events_count = NULL;
		$player->killed_first_count = NULL;
		$player->special_role_wins = NULL;
		
		// The points are final: there is nothing to normalize them by.
		$player->normalization = 1;
		$player->raw_points = $player->points;
		$player->raw_mvp_points = $player->mvp_points;
		foreach ($_scoring_groups as $group)
		{
			$player->{'raw_' . $group . '_points'} = $player->{$group . '_points'};
			if (isset($player->$group))
			{
				$player->{'raw_' . $group} = $player->$group;
			}
		}
		$players[$player->id] = $player;
	}
	
	// The column of the wins has no NULL to say that they are unknown: a zero for everybody does.
	if (!$wins_known)
	{
		foreach ($players as $player)
		{
			$player->wins = NULL;
		}
	}
	
	if (($lod_flags & SCORING_LOD_TEAMS) != 0 && is_team_tournament($tournament_id))
	{
		return _team_scores($tournament_id, $players, $lod_flags, $scoring);
	}
	if ($lod_flags & SCORING_LOD_NO_SORTING)
	{
		return $players;
	}
	return array_values($players);
}

// The scores of a tournament, however they come to be: added up from its games, or - when the table
// of it is typed in by hand - read from what was typed. The answer has the same shape either way, and
// nobody who shows it has to ask which of the two it was; what is not known of a typed table is NULL.
function tournament_scores($tournament_id, $tournament_flags, $players_list, $lod_flags, $scoring, $normalizer, $options, $before = NULL)
{
	if ($tournament_flags & TOURNAMENT_FLAG_MANUAL_SCORE)
	{
		// Not cached: it is read with one query, and nothing has to be cleared when it is retyped.
		if ($lod_flags & (SCORING_LOD_HISTORY | SCORING_LOD_PER_GAME))
		{
			// What every game brought is not in a typed table. Some of the games can be known all the
			// same, and whoever asks for the games gets those.
			$played = _tournament_scores($tournament_id, $tournament_flags, $players_list, $lod_flags, $scoring, $normalizer, $options);
			if (($lod_flags & SCORING_LOD_PER_GAME) == 0 || ($lod_flags & SCORING_LOD_NO_SORTING) == 0)
			{
				return $played;
			}
			$scores = _manual_tournament_scores($tournament_id, $tournament_flags, $players_list, $lod_flags, $scoring);
			foreach ($played as $user_id => $player)
			{
				if (isset($scores[$user_id]))
				{
					$scores[$user_id]->games = $player->games;
				}
				else
				{
					$scores[$user_id] = $player;
				}
			}
			return $scores;
		}
		return _manual_tournament_scores($tournament_id, $tournament_flags, $players_list, $lod_flags, $scoring);
	}
	
	// The standings at a moment in the past are not cached: they are only looked at now and then.
	if (is_null($players_list) && is_null($before) && isset($scoring->id) && isset($scoring->version) && (!isset($options->custom) || !$options->custom))
	{
		$scoring->id = max(0, $scoring->id);
		$scoring->version = max(0, $scoring->version);
		
		$normalizer_id = $normalizer_version = 0;
		if ($normalizer != null && isset($normalizer->id))
		{
			$normalizer_id = max(0, (int)$normalizer->id);
			if (isset($normalizer->version))
			{
				$normalizer_version = max(0, (int)$normalizer->version);
			}
		}
		
		Db::begin();
		$query = new DbQuery('SELECT scores FROM tournament_scores_cache WHERE tournament_id = ? AND flags = ? AND scoring_id = ? AND scoring_version = ? AND normalizer_id = ? AND normalizer_version = ?',
			$tournament_id, _scores_cache_flags($lod_flags, $tournament_flags), $scoring->id, $scoring->version, $normalizer_id, $normalizer_version);
		if ($row = $query->next())
		{
			list ($scores) = $row;
			Db::commit();
			$scores = json_decode($scores);
			scores_read_names($scores);
			return $scores;
		}
		$scores = _tournament_scores($tournament_id, $tournament_flags, $players_list, $lod_flags, $scoring, $normalizer, $options);
		scores_forget_names($scores);
		Db::exec(get_label('score'), 'INSERT INTO tournament_scores_cache (tournament_id, flags, scoring_id, scoring_version, normalizer_id, normalizer_version, scores) VALUES (?, ?, ?, ?, ?, ?, ?)',
			$tournament_id, _scores_cache_flags($lod_flags, $tournament_flags), $scoring->id, $scoring->version, $normalizer_id, $normalizer_version, json_encode($scores));
		Db::commit();
		scores_read_names($scores);
		return $scores;
	}
	return _tournament_scores($tournament_id, $tournament_flags, $players_list, $lod_flags, $scoring, $normalizer, $options, $before);
}

function set_mvp_flags($players)
{
	$p = reset($players);
	if ($p == NULL)
	{
		return;
	}
	$with_roles = isset($p->roles);
	if ($with_roles)
	{
		$roles = array(NULL, NULL, NULL, NULL, NULL, NULL);
		$roles_winners_count = array(0, 0, 0, 0, 0, 0);
	}
    $mvp = NULL;
    $mvp_winner_count = 0;
	foreach ($players as $user_id => $player)
	{
		$player->nom_flags = 0;
		if ($mvp == NULL)
		{
			$mvp = $player;
			$mvp_winner_count = 1;
		}
		else if (abs($player->mvp_points - $mvp->mvp_points) < 0.001)
		{
			$mvp = $player; // the one with the lower place wins
			++$mvp_winner_count;
		}
		else if ($player->mvp_points > $mvp->mvp_points)
		{
			$mvp = $player;
			$mvp_winner_count = 1;
		}
		
		if ($with_roles)
		{
			for ($i = 0; $i < 6; ++$i)
			{
				$cmp = compare_role_scores($i, $player, $roles[$i]);
				// if ($i == SCORING_TRACK_ROLE)
				// {
					// if ($cmp > 0)
					// {
						// echo ' winner - ' . $player->name . '<br>';
					// }
					// else if ($cmp == 0)
					// {
						// echo ' tie - ' . $player->name . '<br>';
					// }
					// else
					// {
						// echo ' winner - ' . $roles[$i]->name . '<br>';
					// }
				// }
				
				if ($cmp > 0)
				{
					$roles[$i] = $player;
					$roles_winners_count[$i] = 1;
				}
				else if ($cmp == 0)
				{
					$roles[$i] = $player; // the player with a lower place wins
					++$roles_winners_count[$i];
				}
			}
		}
	}
	
    $flags = COMPETITION_MVP;
    if ($mvp && $mvp_winner_count <= 2) // we give a win by lower place only when there are 2 or less pretenders
    {
        $mvp->nom_flags |= $flags;
    }
	if ($with_roles)
	{
		for ($i = 0; $i < 6; ++$i)
		{
			$flags <<= 1;
			if ($roles[$i] != NULL && $roles_winners_count[$i] <= 2) // we give a win by lower place only when there are 2 or less pretenders
			{
				$roles[$i]->nom_flags |= $flags;
			}
		}
	}
}

function get_scoring_roles_label($role_flags)
{
	switch ($role_flags & SCORING_ROLE_FLAGS_ALL)
	{
		case SCORING_ROLE_FLAGS_CIV:
			return get_label('Civilians');
		case SCORING_ROLE_FLAGS_SHERIFF:
			return get_label('Sheriff');
		case SCORING_ROLE_FLAGS_RED:
			return get_label('Red players');
		case SCORING_ROLE_FLAGS_MAF:
			return get_label('Mafs');
		case SCORING_ROLE_FLAGS_CIV_MAF:
			return get_label('Mafs and civilians');
		case SCORING_ROLE_FLAGS_SHERIFF_MAF:
			return get_label('Mafs and sheriff');
		case SCORING_ROLE_FLAGS_EXCEPT_DON:
			return get_label('All players except don');
		case SCORING_ROLE_FLAGS_DON:
			return get_label('Don');
		case SCORING_ROLE_FLAGS_CIV_DON:
			return get_label('Civilians and don');
		case SCORING_ROLE_FLAGS_SHERIFF_DON:
			return get_label('Sheriff and don');
		case SCORING_ROLE_FLAGS_EXCEPT_MAF:
			return get_label('All players except ordinary mafs');
		case SCORING_ROLE_FLAGS_BLACK:
			return get_label('Black players');
		case SCORING_ROLE_FLAGS_EXCEPT_SHERIFF:
			return get_label('All players except sheriff');
		case SCORING_ROLE_FLAGS_EXCEPT_CIV:
			return get_label('All players except ordinary civilians');
		case SCORING_ROLE_FLAGS_ALL:
			return get_label('All players');
	}
	return get_label('No players');
}

function get_scoring_matter_label($policy, $include_roles = false)
{
	$matter = 0;
	if (is_int($policy))
	{
		$matter = $policy;
	}
	else if (isset($policy->matter))
	{
		$matter = $policy->matter;
	}
	
	$label = '';
	$delim = NULL;
	while ($matter)
	{
		$new_matter = ($matter - 1) & $matter;
		$l = '?';
		switch ($new_matter ^ $matter)
		{
			case SCORING_FLAG_PLAY:
				$l = get_label('playing the game');
				break;
			case SCORING_FLAG_WIN:
				$l = get_label('winning');
				break;
			case SCORING_FLAG_LOSE:
				$l = get_label('loosing');
				break;
			case SCORING_FLAG_CLEAR_WIN:
				$l = get_label('clear winning (all day-kills were from the opposite team)');
				break;
			case SCORING_FLAG_CLEAR_LOSE:
				$l = get_label('clear loosing (all day-kills were from the player\'s team)');
				break;
			case SCORING_FLAG_BEST_PLAYER:
				$l = get_label('being the best player');
				break;
			case SCORING_FLAG_BEST_MOVE:
				$l = get_label('the best move');
				break;
			case SCORING_FLAG_SURVIVE:
				$l = get_label('surviving the game');
				break;
			case SCORING_FLAG_KILLED_FIRST_NIGHT:
				$l = get_label('being killed the first night');
				break;
			case SCORING_FLAG_KILLED_NIGHT:
				$l = get_label('being killed in the night');
				break;
			case SCORING_FLAG_FIRST_LEGACY_3:
				$l = get_label('guessing [0] mafia (after being killed the first night)', 3);
				break;
			case SCORING_FLAG_FIRST_LEGACY_2:
				$l = get_label('guessing [0] mafia (after being killed the first night)', 2);
				break;
			case SCORING_FLAG_WARNINGS_4:
				$l = get_label('getting 4 warnigs');
				break;
			case SCORING_FLAG_TECH_FOULS:
				$l = get_label('getting 2 technical fouls');
				break;
			case SCORING_FLAG_KICK_OUT:
				$l = get_label('beign kicked out from the game');
				break;
			case SCORING_FLAG_SURRENDERED:
				$l = get_label('surrender (leaving the game by accepting the loss)');
				break;
			case SCORING_FLAG_ALL_VOTES_VS_MAF:
				$l = get_label('voting against mafia only (should participate in at least 3 votings)');
				break;
			case SCORING_FLAG_ALL_VOTES_VS_CIV:
				$l = get_label('voting against civilians only (should participate in at least 3 votings)');
				break;
			case SCORING_FLAG_SHERIFF_KILLED_AFTER_FINDING:
				$l = get_label('sheriff being killed the next day after don found them');
				break;
			case SCORING_FLAG_SHERIFF_FOUND_FIRST_NIGHT:
				$l = get_label('sheriff being found by don the first night');
				break;
			case SCORING_FLAG_SHERIFF_KILLED_FIRST_NIGHT:
				$l = get_label('sheriff being killed the first night');
				break;
			case SCORING_FLAG_BLACK_CHECKS:
				$l = get_label('the first three checks of the sheriff being black');
				break;
			case SCORING_FLAG_RED_CHECKS:
				$l = get_label('the first three checks of the sheriff being red');
				break;
			case SCORING_FLAG_EXTRA_POINTS:
				$l = get_label('actions in the game rated by the referee');
				break;
			case SCORING_FLAG_FIRST_LEGACY_1:
				$l = get_label('guessing [0] mafia (after being killed the first night)', 1);
				break;
			case SCORING_FLAG_WORST_MOVE:
				$l = get_label('removed auto-bonus');
				break;
			case SCORING_FLAG_TEAM_KICK_OUT:
				$l = get_label('making the opposite team win');
				break;
			case SCORING_FLAG_TIE:
				$l = get_label('tie');
				break;
		}
		if ($delim == NULL)
		{
			$delim = get_label(' and ');
			$label .= get_label('for ');
		}
		else
		{
			$label .= $delim;
		}
		$label .= $l;
		$matter = $new_matter;
	}
	
	if ($include_roles && isset($policy->roles) && ($policy->roles & SCORING_ROLE_FLAGS_ALL) != SCORING_ROLE_FLAGS_ALL)
	{
		$label .= ' ';
		switch ($policy->roles)
		{
		case SCORING_ROLE_FLAGS_CIV:
			$label .= get_label('as a civilian');
			break;
		case SCORING_ROLE_FLAGS_SHERIFF:
			$label .= get_label('as the sheriff');
			break;
		case SCORING_ROLE_FLAGS_RED:
			$label .= get_label('as a red player');
			break;
		case SCORING_ROLE_FLAGS_MAF:
			$label .= get_label('as an ordinary mafia player');
			break;
		case SCORING_ROLE_FLAGS_CIV_MAF:
			$label .= get_label('as the don');
			break;
		case SCORING_ROLE_FLAGS_SHERIFF_MAF:
			$label .= get_label('as an ordinary mafia player or the sheriff');
			break;
		case SCORING_ROLE_FLAGS_EXCEPT_DON:
			$label .= get_label('as any player except the don');
			break;
		case SCORING_ROLE_FLAGS_DON:
			$label .= get_label('as the don');
			break;
		case SCORING_ROLE_FLAGS_CIV_DON:
			$label .= get_label('as an ordinary civilian or the don');
			break;
		case SCORING_ROLE_FLAGS_SHERIFF_DON:
			$label .= get_label('as the sheriff or the don');
			break;
		case SCORING_ROLE_FLAGS_EXCEPT_MAF:
			$label .= get_label('as any player except an ordinary maf');
			break;
		case SCORING_ROLE_FLAGS_BLACK:
			$label .= get_label('as a black player');
			break;
		case SCORING_ROLE_FLAGS_EXCEPT_SHERIFF:
			$label .= get_label('as any player except the sheriff');
			break;
		case SCORING_ROLE_FLAGS_EXCEPT_CIV:
			$label .= get_label('as any player except an ordinary civilian');
			break;
		}
	}
	return $label;
}

function is_scoring_policy_on($policy, $options)
{
	// In the past some of them could be off. May be it will be needed in the future, so I don't remove the function
	return true;
}

function get_scoring_group_policies_count($group, $scoring, $options = NULL)
{
	$flags = 0;
	if ($options != NULL && isset($options->flags))
	{
		$flags = $options->flags;
	}
	if (($flags & SCORING_OPTION_NO_NIGHT_KILLS) != 0 && $group == SCORING_GROUP_NIGHT1)
	{
		return 0;
	}
	
	$count = 0;
	if (isset($scoring->$group))
	{
		if ($flags != 0)
		{
			for ($i = 0; $i < count($scoring->$group); ++$i)
			{
				$g = &$scoring->$group;
				if (is_scoring_policy_on($g[$i], $options))
				{
					++$count;
				}
			}
		}
		else
		{
			$count = count($scoring->$group);
		}
	}
	return $count;
}

// The help of the API on the json of a scoring system, of its options and of a normalizer. $param is
// a request or a response parameter of ApiHelp: both take a sub-parameter by its name, its
// description and what it is when missing, and a sub-parameter that has nothing for when missing is
// a required one.

// The things that can happen to a player in a game - what a policy and a counter are for, and what
// the function matter() asks about. The bit of each is 1 shifted by its number.
function _api_scoring_matters_help()
{
	$matters = array(
		'played the game',
		'won',
		'lost',
		'clear win: all the players killed in the daytime were from the other team',
		'clear loss: all the players killed in the daytime were from the player\'s team',
		'the best player, by the referee',
		'the best move, by the referee',
		'survived the game',
		'killed the first night',
		'killed in the night',
		'guessed 3 mafia after being killed the first night',
		'guessed 2 mafia after being killed the first night',
		'killed by four warnings',
		'kicked out',
		'surrendered',
		'voted against mafia only (in more than 3 votings)',
		'voted against civilians only (in more than 3 votings)',
		'sheriff killed the next day after the don found them',
		'sheriff found by the don the first night',
		'sheriff killed the first night',
		'the first three checks of the sheriff were black',
		'all the checks of the sheriff were red',
		'bonus points given by the referee',
		'guessed 1 mafia after being killed the first night',
		'the worst move, by the referee (taken auto-bonus)',
		'the team kicked out - the other team wins',
		'tie',
		'killed by two technical fouls');
	$html = '<table class="bordered light"><tr class="darker"><th>Bit</th><th>Matter</th><th>What happened</th></tr>';
	foreach ($matters as $number => $text)
	{
		$html .= '<tr><td align="right">' . (1 << $number) . '</td><td align="right">' . $number . '</td><td>' . $text . '</td></tr>';
	}
	return $html . '</table>';
}

function _api_scoring_roles_help()
{
	return 'A bit mask of the roles: 1 - civilian, 2 - sheriff, 4 - mafia, 8 - don. For example 3 is the red team, 12 the black one, 15 all of them.';
}

function api_scoring_help($param)
{
	$functions = array();
	foreach (array('round', 'floor', 'ceil', 'log', 'min', 'max', 'counter', 'bonus', 'role', 'difficulty', 'matter') as $function)
	{
		$functions[] = _api_function_link($function);
	}
	$expression =
		'<p>An expression is a string with numbers, the operators <code>+ - * / ^</code>, the comparisons <code>== != &lt; &gt; &lt;= &gt;=</code>, ' .
		'<code>&amp;&amp; || !</code>, <code>condition ? value : value</code>, brackets, and the functions ' . implode(', ', $functions) . '. ' .
		'A comparison is 1 when it holds and 0 when not. For example: <code>"matter(10) ? 0.4 : (matter(11) ? 0.25 : 0)"</code>.</p>';

	$param->add_description(
		'<p>A json object. The points of a player in a game are the sum of the points of all the policies of all the groups that apply to the game; ' .
		'the points of a player in a tournament or a round are the sum of their games. ' .
		'For example: <code>{"main":[{"matter":2,"points":1}],"extra":[{"matter":4194304,"points":"bonus()","mvp":true}],' .
		'"penalty":[{"matter":4096,"points":-0.5}],"night1":[{"matter":260,"roles":3,"points":"max(min(counter(0,1)*0.4/round(counter(0,0)*0.4),0.4),0)"}],' .
		'"counters":[{"matter":1},{"matter":256,"roles":3}]}</code>.</p>');

	$group = $param->sub_param('main', 'Main points: the points for winning and losing. An array of policies, each of them an object:', 'there are no main points.');
		$group->sub_param('matter', 'What has to happen to the player in the game for the policy to apply: a bit mask of the following. All the bits that are set have to happen. For example 2 is a win, 6 can never happen, 260 is being killed the first night (256) in a game the player lost (4).' . _api_scoring_matters_help());
		$group->sub_param('roles', 'The roles the policy applies to. ' . _api_scoring_roles_help(), 'all the roles.');
		$group->sub_param('points', 'The points the policy gives: a number, or an expression that is worked out for every game the policy applies to.' . $expression, '0.');
		$group->sub_param('mvp', 'Whether the points count for the MVP of the tournament - the player with the most of such points: <code>true</code> - the same points as <q>points</q>; <code>false</code> - none of them; a number, or an expression as in <q>points</q> - the points to count for MVP instead of the points of the policy.', 'the points do not count for MVP.');
		$group->sub_param('noWeight', 'When <code>true</code>, the points are not multiplied by the weight of the round (<q>weight</q> in the scoring options).', 'they are multiplied.');
		$group->sub_param('name', 'The name of the policy. When it is the only policy of its group, it is the heading of the group in the tables of scores.', 'the group is headed by its own name.');
		$group->sub_param('name_en, name_ru, name_ua', 'The name of the policy in English, Russian and Ukrainian, used instead of <q>name</q> on a page in that language.', '<q>name</q> is used.');
	$param->sub_param('legacy', 'Legacy points: the points for the legacy of the player killed the first night. An array of policies, the same as in <q>main</q>.', 'there are no legacy points.');
	$param->sub_param('extra', 'Extra points: the bonus points given by the referee, or the points for other things the player did. An array of policies, the same as in <q>main</q>.', 'there are no extra points.');
	$param->sub_param('penalty', 'Penalty points: the points (most likely negative) for warnings, being kicked out and other discipline offences. An array of policies, the same as in <q>main</q>.', 'there are no penalty points.');
	$param->sub_param('night1', 'The points for being killed the first night - a compensation for the players killed first night too often. An array of policies, the same as in <q>main</q>. The group is left out of the rounds where the scoring options turn it off.', 'there are no such points.');

	$counters = $param->sub_param('counters', 'Counters: how many games of the tournament or the round a player had of a kind. The expressions read them with ' . _api_function_link('counter') . ': <code>counter(0, i)</code> is the counter number <code>i</code> (from 0) over all the games of the player, <code>counter(1, i)</code> over the games up to the current one, the current one included. An array of objects:', 'there are no counters.');
		$counters->sub_param('matter', 'What has to happen to the player in a game for the game to count: a bit mask, the same as in the policies. For example 1 counts every game the player played.');
		$counters->sub_param('roles', 'The roles the counter counts. ' . _api_scoring_roles_help(), 'all the roles.');

	$param->sub_param('sorting', 'Who goes higher when the points are the same: a string of letters, each of them a value to compare, the first one first. ' .
		'<code>m</code> - main points, <code>g</code> - legacy points, <code>e</code> - extra points, <code>p</code> - penalty points, <code>n</code> - points for being killed the first night, ' .
		'<code>w</code> - the number of wins, <code>s</code> - the number of wins in a special role (sheriff or don), <code>k</code> - the number of times killed the first night. ' .
		'The more the higher, unless the value has <code>-</code> before it. The letters in brackets are compared by their sum. ' .
		'For example <code>(epg)wsk</code> compares the sum of extra, penalty and legacy points first, then the wins, then the special role wins, then the first night kills.', 'is <code>' . SCORING_DEFAULT_SORTING . '</code>.');
}

function api_scoring_options_help($param)
{
	$param->add_description(' A json object. For example: <code>{"weight":1.3,"flags":2,"group":"final"}</code>. ' .
		'The games of a round are scored by the options of the round. A long-term tournament scores its games by the options of the tournament.');
	$param->sub_param('weight', 'The weight of the round: the points of every policy are multiplied by it, except the policies with <q>noWeight</q>. So are the extra points given to the players for the round.', '1.');
	$param->sub_param('flags', 'A bit mask: 1 - do not use the points for being killed the first night (the <q>night1</q> group); 2 - do not use the game difficulty: ' . _api_function_link('difficulty') . ' is 0.5 in every game.', '0.');
	$param->sub_param('group', 'The group of the round in a tournament: <code>pre</code> - preliminary rounds, <code>main</code> - main rounds, <code>final</code> - final rounds. The counters and the game difficulty are worked out separately for every group, out of the games of its rounds. For example, the compensation for being killed the first night can be worked out for the finals alone. The rounds without a group make a group together.', 'the round is in the group of the rounds without one.');
}

function api_normalizer_help($param)
{
	$param->add_description(
		'<p>A json object. A normalizer makes the scores of the players of a long tournament comparable when they played different numbers of games - in a long-term tournament, say. ' .
		'All the points of a player are multiplied by a number: the product of what every policy that applies to the player gives. ' .
		'For example: <code>{"policies":[{"gameAv":{"minPercOfMax":50,"min":20}}]}</code> divides the points of a player by the number of their games, ' .
		'but by not less than 20 and not less than half the games of the one who played most. ' .
		'<code>{"policies":[{"gamesPerc":{"min":33},"gameAv":{}},{"gamesPerc":{"max":33},"multiply":{"val":0}}]}</code> divides the points by the number of games, ' .
		'and takes them all away from those who played less than a third of the games of the one who played most.</p>');
	$param->sub_param('maxGames', 'Only the best this many games of a player count: the games that brought the most points. The others still count as played - for the number of games and the wins. It is done before the policies, so an average per game is the average over the games that count.', 'all the games count.');
	$policies = $param->sub_param('policies', 'An array of policies, each of them an object. A policy has a condition saying which players it applies to, and an action saying what it multiplies their points by. A policy without a condition applies to every player; a policy without an action changes nothing. When it has more than one condition, only the first of them in the order below counts; so does the first action.', 'the points are not changed.');
		$policies->sub_param('games', 'Condition: the number of games of the player. An object with <code>min</code> and <code>max</code>: the policy applies when <code>min &lt;= games &lt; max</code>. Either of them can be left out.', 'not checked.');
		$policies->sub_param('gamesPerc', 'Condition: the number of games of the player in percent of the games of the one who played most. An object with <code>min</code> and <code>max</code>, the same as in <q>games</q>.', 'not checked.');
		$policies->sub_param('rounds', 'Condition: the number of rounds the player played in. An object with <code>min</code> and <code>max</code>, the same as in <q>games</q>.', 'not checked.');
		$policies->sub_param('roundsPerc', 'Condition: the number of rounds of the player in percent of the rounds of the one who played in most. An object with <code>min</code> and <code>max</code>, the same as in <q>games</q>.', 'not checked.');
		$policies->sub_param('winPerc', 'Condition: the percent of games the player won. An object with <code>min</code> and <code>max</code>, the same as in <q>games</q>.', 'not checked.');
		$policies->sub_param('multiply', 'Action: multiply the points by <code>val</code>. With <code>max</code> as well, and a condition with both <code>min</code> and <code>max</code>, the number goes evenly from <code>val</code> at the <code>min</code> of the condition to <code>max</code> at its <code>max</code>. With <code>max</code> alone, the points are multiplied by <code>max</code>.', 'not used.');
		$policies->sub_param('gameAv', 'Action: the average per game - divide the points by the number of games of the player plus <code>add</code>, but not by less than <code>min</code>, and not by less than <code>minPercOfMax</code> percent of the games of the one who played most. Any of the three can be left out: <code>{}</code> divides by the number of games.', 'not used.');
		$policies->sub_param('roundAv', 'Action: the average per round - divide the points by the number of rounds of the player plus <code>add</code>, but not by less than <code>min</code>. Either of them can be left out.', 'not used.');
		$policies->sub_param('byWinRate', 'Action: multiply the points by the share of games the player won. An empty object: <code>{}</code>.', 'not used.');
}

function get_scoring_group_label($scoring, $group_name, $short = false)
{
	global $_lang;
	
	if (isset($scoring->$group_name))
	{
		$group = &$scoring->$group_name;
		if (count($scoring->$group_name) == 1)
		{
			$policy = $group[0];
			$name = 'name_' . get_lang_code($_lang);
			if (isset($policy->$name))
			{
				return $policy->$name;
			}
			else if (isset($policy->name))
			{
				return $policy->name;
			}
		}
	}
	
	switch ($group_name)
	{
		case SCORING_GROUP_MAIN:
			if ($short)
			{
				return get_label('Main');
			}
			return get_label('Main points');
		case SCORING_GROUP_EXTRA:
			if ($short)
			{
				return get_label('Bonus');
			}
			return get_label('Bonus points');
		case SCORING_GROUP_LEGACY:
			if ($short)
			{
				return get_label('Legacy');
			}
			return get_label('Legacy points');
		case SCORING_GROUP_PENALTY:
			if ($short)
			{
				return get_label('Penlt');
			}
			return get_label('Penalty points');
		case SCORING_GROUP_NIGHT1:
			if ($short)
			{
				return get_label('FK');
			}
			return get_label('Points for being killed first night');
	}
	return '';
}

// The columns of the points of a player's games (tournament_player.php, event_player.php): one for every
// policy that is on. Each is [group, index of the policy in the group, heading, title]. A group of one
// policy is headed by its short name; the policies of a bigger one by the short name of the group and a
// letter, which the legend under the table (the returned $legend) explains.
function get_scoring_columns($scoring, $options, &$legend)
{
	global $_scoring_groups;

	$columns = array();
	$legend = array();
	$letter = 'A';
	foreach ($_scoring_groups as $group)
	{
		$on_count = get_scoring_group_policies_count($group, $scoring, $options);
		if ($on_count <= 0)
		{
			continue;
		}
		$policies = &$scoring->$group;
		$count = get_scoring_group_policies_count($group, $scoring);
		for ($i = 0; $i < $count; ++$i)
		{
			if (!is_scoring_policy_on($policies[$i], $options))
			{
				continue;
			}
			if ($on_count == 1)
			{
				$columns[] = array($group, $i, get_scoring_group_label($scoring, $group, true), get_scoring_group_label($scoring, $group));
			}
			else
			{
				$label = get_scoring_policy_label($policies[$i]);
				$columns[] = array($group, $i, get_scoring_group_label($scoring, $group, true) . ' ' . $letter, $label);
				$legend[] = array($letter, $label);
				++$letter;
			}
		}
	}
	return $columns;
}

// The role of a player in a game as its picture, and whether they won as a chip: the first cells of a
// row of the games of a player.
function get_player_game_role_pic($role)
{
	switch ($role)
	{
		case 0:
			return '<img src="images/civ.png" alt="' . get_label('civil') . '" title="' . get_label('civil') . '">';
		case 1:
			return '<img src="images/sheriff.png" alt="' . get_label('sheriff') . '" title="' . get_label('sheriff') . '">';
		case 2:
			return '<img src="images/maf.png" alt="' . get_label('mafia') . '" title="' . get_label('mafia') . '">';
		case 3:
			return '<img src="images/don.png" alt="' . get_label('don') . '" title="' . get_label('don') . '">';
	}
	return '';
}

function get_player_game_result_chip($won)
{
	return $won ? '<span class="chip res win">' . get_label('win') . '</span>' : '<span class="chip res loss">' . get_label('loss') . '</span>';
}

// The letters of the headings of get_scoring_columns() explained, under the table.
function show_scoring_columns_legend($legend)
{
	if (count($legend) == 0)
	{
		return;
	}
	echo '<dl class="pg-legend">';
	foreach ($legend as $item)
	{
		echo '<div><dt>' . $item[0] . '</dt><dd>' . $item[1] . '</dd></div>';
	}
	echo '</dl>';
}

function get_scoring_policy_label($policy)
{
	global $_lang;
	
	$name = 'name_' . get_lang_code($_lang);
	if (isset($policy->$name))
	{
		return $policy->$name;
	}
	else if (isset($policy->name))
	{
		return $policy->name;
	}
	return get_label('points') . ' ' . get_scoring_matter_label($policy, true);
}

function get_scoring_function_flags($scoring)
{
	global $_scoring_groups;
	
	$functions = get_scoring_functions();
	$function_list = array();
	foreach ($_scoring_groups as $group_name)
	{
		if (!isset($scoring->$group_name))
		{
			continue;
		}
		 
		$group = &$scoring->$group_name;
		for ($i = 0; $i < count($group); ++$i)
		{
			$policy = $group[$i];
			if (isset($policy->points) && is_string($policy->points))
			{
				$evaluator = new Evaluator($policy->points, $functions);
				$evaluator->add_functions($function_list);
			}
			
			if (isset($policy->mvp) && is_string($policy->mvp))
			{
				$evaluator = new Evaluator($policy->mvp, $functions);
				$evaluator->add_functions($function_list);
			}
		}
	}
	
	$flags = 0;
	foreach ($function_list as $name => $count)
	{
		switch ($name)
		{
		case 'round':
			$flags |= SCORING_FUNCTION_ROUND;
			break;
		case 'floor':
			$flags |= SCORING_FUNCTION_FLOOR;
			break;
		case 'ceil':
			$flags |= SCORING_FUNCTION_CEIL;
			break;
		case 'log':
			$flags |= SCORING_FUNCTION_LOG;
			break;
		case 'min':
			$flags |= SCORING_FUNCTION_MIN;
			break;
		case 'max':
			$flags |= SCORING_FUNCTION_MAX;
			break;
		case 'counter':
			$flags |= SCORING_FUNCTION_COUNTER;
			break;
		case 'bonus':
			$flags |= SCORING_FUNCTION_BONUS;
			break;
		case 'role':
			$flags |= SCORING_FUNCTION_ROLE;
			break;
		case 'difficulty':
			$flags |= SCORING_FUNCTION_DIFFICULTY;
			break;
		case 'matter':
			$flags |= SCORING_FUNCTION_MATTER;
			break;
		case 'mr_points':
			$flags |= SCORING_FUNCTION_MR_POINTS;
			break;
		}
	}
	return $flags;
}

// What the scoring gives points for: the matters (SCORING_FLAG_*) it looks at, in the "matter" of a policy or in
// matter(n) of a formula - matter(24) is the worst move, 1 << 24. Kept in scoring_versions.matters, so that a page
// knows that a tournament gave no best player, best move or auto-bonus without reading its scoring: where the
// scoring has nothing for the best player, the referees did not choose one.
function get_scoring_matter_flags($scoring)
{
	global $_scoring_groups;

	$flags = 0;
	foreach ($_scoring_groups as $group_name)
	{
		if (!isset($scoring->$group_name) || !is_array($scoring->$group_name))
		{
			continue;
		}
		foreach ($scoring->$group_name as $policy)
		{
			if (isset($policy->matter))
			{
				$flags |= (int)$policy->matter;
			}
			foreach (array('points', 'mvp') as $formula)
			{
				if (isset($policy->$formula) && is_string($policy->$formula) && preg_match_all('/matter\s*\(([^)]*)\)/', $policy->$formula, $matches))
				{
					foreach ($matches[1] as $args)
					{
						foreach (explode(',', $args) as $bit)
						{
							$bit = trim($bit);
							if (is_numeric($bit) && $bit >= 0 && $bit < 31)
							{
								$flags |= 1 << (int)$bit;
							}
						}
					}
				}
			}
		}
	}
	return $flags;
}

?>
