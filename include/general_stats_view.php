<?php

require_once __DIR__ . '/player_stats_view.php';
require_once __DIR__ . '/ccc_filter.php';
require_once __DIR__ . '/checkbox_filter.php';
require_once __DIR__ . '/datetime.php';

// The filters of a stats page. $kinds are the switches of the kinds of games it shows, of 'tournament' and
// 'rating', two bits each of $filter in this order: 1 - only these, 2 - all but these.

// The toolbar (see site.css): where the games were - $ccc_filter, or NULL where the page is about one
// place already - and the dates, then what the page adds ($extra, html), and on a line of its own the kinds.
// $extra goes on the first line after the dates; $line starts the second one - the roles of a player - and
// moves the kinds of games to its right end.
function show_stats_toolbar($ccc_filter, $kinds, $filter, $extra = '', $on_change = NULL, $line = '')
{
	$labels = array('tournament' => get_label('tournament games'), 'rating' => get_label('rating games'));
	$switches = array();
	foreach ($kinds as $kind)
	{
		$switches[] = $labels[$kind];
	}
	echo '<div class="toolbar">';
	if (!is_null($ccc_filter))
	{
		$ccc_filter->show(get_label('Filter [0] by club/city/country.', get_label('games')));
	}
	echo '<div class="tb-dates">';
	show_date_filter();
	echo '</div>';
	echo $extra;
	echo '<div class="tb-line' . ($line == '' ? ' tb-start' : '') . '">';
	echo $line;
	show_checkbox_filter($switches, $filter, $on_change);
	echo '</div>';
	echo '</div>';
}

// The condition of the kinds of games and of the dates, on the games as g.
function stats_filter_condition($kinds, $filter)
{
	$conditions = array(
		'tournament' => array(' AND g.tournament_id IS NOT NULL', ' AND g.tournament_id IS NULL'),
		'rating' => array(' AND (g.flags & ' . GAME_FLAG_RATING . ') <> 0', ' AND (g.flags & ' . GAME_FLAG_RATING . ') = 0'));
	$condition = new SQL();
	foreach ($kinds as $i => $kind)
	{
		$bits = ((int)$filter >> ($i * 2)) & 3;
		if ($bits == 1)
		{
			$condition->add($conditions[$kind][0]);
		}
		else if ($bits == 2)
		{
			$condition->add($conditions[$kind][1]);
		}
	}
	if (isset($_REQUEST['from']) && !empty($_REQUEST['from']))
	{
		$condition->add(' AND g.start_time >= ?', get_datetime($_REQUEST['from'])->getTimestamp());
	}
	if (isset($_REQUEST['to']) && !empty($_REQUEST['to']))
	{
		$condition->add(' AND g.start_time < ?', get_datetime($_REQUEST['to'])->getTimestamp() + 86200);
	}
	return $condition;
}

// The condition of the club/city/country filter: where the games were played, on the games as g.
function stats_ccc_condition($ccc_filter)
{
	global $_profile;

	$condition = new SQL();
	$ccc_id = $ccc_filter->get_id();
	switch ($ccc_filter->get_type())
	{
	case CCCF_CLUB:
		if ($ccc_id > 0)
		{
			$condition->add(' AND g.club_id = ?', $ccc_id);
		}
		else if ($ccc_id == 0 && $_profile != NULL)
		{
			$condition->add(' AND g.club_id IN (SELECT club_id FROM club_regs WHERE user_id = ?)', $_profile->user_id);
		}
		break;
	case CCCF_CITY:
		$condition->add(' AND g.event_id IN (SELECT e.id FROM events e JOIN addresses a ON a.id = e.address_id JOIN cities c ON c.id = a.city_id WHERE c.id = ? OR c.area_id = ?)', $ccc_id, $ccc_id);
		break;
	case CCCF_COUNTRY:
		$condition->add(' AND g.event_id IN (SELECT e.id FROM events e JOIN addresses a ON a.id = e.address_id JOIN cities c ON c.id = a.city_id WHERE c.country_id = ?)', $ccc_id);
		break;
	}
	return $condition;
}

// The stats of a set of games drawn: stats.php, and the stats tab of a club, an address, an event, a tournament,
// a series and a league. $condition says which games, on the games as g. As for a player (player_stats_view.php),
// every number is counted only in the games where it was entered, and a card for what was never entered is not shown.
function show_general_stats($condition, $games_url)
{
	$finished = ' FROM games g WHERE (g.flags & ' . GAME_FLAG_CANCELED . ') = 0 AND g.result > 0';
	$players = ' FROM players p JOIN games g ON g.id = p.game_id WHERE (g.flags & ' . GAME_FLAG_CANCELED . ') = 0 AND g.result > 0';

	$death = stats_feature_sql(STATS_DEATH_FLAGS);
	$all_deaths = stats_all_deaths_sql();
	$don_checks = stats_feature_sql(GAME_FEATURE_FLAG_DON_CHECKS);
	$warnings = stats_feature_sql(GAME_FEATURE_FLAG_WARNINGS);
	$tech_fouls = stats_feature_sql(GAME_FEATURE_FLAG_TECH_FOULS);
	$voting = stats_feature_sql(GAME_FEATURE_FLAG_VOTING);
	$first_night = $death . ' AND (p.flags & ' . SCORING_FLAG_KILLED_FIRST_NIGHT . ') <> 0';
	$legacy = $first_night . ' AND ' . stats_legacy_sql();

	// the games
	$town = $mafia = $tie = 0;
	$query = new DbQuery('SELECT g.result, count(*)' . $finished, $condition);
	$query->add(' GROUP BY g.result');
	while ($row = $query->next())
	{
		switch ($row[0])
		{
			case GAME_RESULT_TOWN:
				$town = (int)$row[1];
				break;
			case GAME_RESULT_MAFIA:
				$mafia = (int)$row[1];
				break;
			case GAME_RESULT_TIE:
				$tie = (int)$row[1];
				break;
		}
	}
	$games = $town + $mafia + $tie;
	if ($games <= 0)
	{
		echo '<p class="empty">' . get_label('No games played.') . '</p>';
		return;
	}

	list($referees, $death_games, $surviving_games, $don_check_games, $warning_games, $tech_foul_games) = Db::record(get_label('game'),
		'SELECT COUNT(DISTINCT g.moderator_id), SUM(IF(' . $death . ', 1, 0)), SUM(IF(' . $all_deaths . ', 1, 0)), SUM(IF(' . $don_checks . ', 1, 0)), SUM(IF(' . $warnings . ', 1, 0)), SUM(IF(' . $tech_fouls . ', 1, 0))' . $finished,
		$condition);

	// the players
	list($people, $warns, $fouls, $kill_all_0, $kill_all_yes_0, $kill_all, $kill_all_yes, $kill_all_4, $kill_all_yes_4, $legacy_count, $guess3, $guess2, $guess1, $sheriff_found_first_night) = Db::record(get_label('player'),
		'SELECT COUNT(DISTINCT p.user_id), SUM(IF(' . $warnings . ', p.warns, 0)), SUM(IF(' . $tech_fouls . ', p.tech_fouls, 0)), ' .
			'SUM(IF(' . $voting . ', p.kill_all_votes_0, 0)), SUM(IF(' . $voting . ', p.kill_all_yes_0, 0)), SUM(IF(' . $voting . ', p.kill_all_votes, 0)), SUM(IF(' . $voting . ', p.kill_all_yes, 0)), ' .
			'SUM(IF(' . $voting . ', p.kill_all_votes_4, 0)), SUM(IF(' . $voting . ', p.kill_all_yes_4, 0)), ' .
			'SUM(IF(' . $legacy . ', 1, 0)), ' .
			'SUM(IF(' . $legacy . ' AND (p.flags & ' . SCORING_FLAG_FIRST_LEGACY_3 . ') <> 0, 1, 0)), ' .
			'SUM(IF(' . $legacy . ' AND (p.flags & ' . SCORING_FLAG_FIRST_LEGACY_2 . ') <> 0, 1, 0)), ' .
			'SUM(IF(' . $legacy . ' AND (p.flags & ' . SCORING_FLAG_FIRST_LEGACY_1 . ') <> 0, 1, 0)), ' .
			'SUM(IF(' . $don_checks . ' AND p.role = ' . ROLE_SHERIFF . ' AND p.checked_by_don = 1, 1, 0))' . $players,
		$condition);

	// who was killed the first night, in the games with the deaths entered (the imported ones have that much)
	$first_killed = array(ROLE_CIVILIAN => 0, ROLE_SHERIFF => 0, ROLE_MAFIA => 0, ROLE_DON => 0);
	if ($death_games > 0)
	{
		$query = new DbQuery('SELECT p.role, count(*)' . $players . ' AND ' . $first_night, $condition);
		$query->add(' GROUP BY p.role');
		while ($row = $query->next())
		{
			$first_killed[(int)$row[0]] = (int)$row[1];
		}
	}

	// how the game ended for each role, and when they left it, in the games with all the deaths entered
	$by_role = array(ROLE_CIVILIAN => array(0, 0, 0, 0), ROLE_SHERIFF => array(0, 0, 0, 0), ROLE_MAFIA => array(0, 0, 0, 0), ROLE_DON => array(0, 0, 0, 0));
	$rounds = array();
	if ($surviving_games > 0)
	{
		$query = new DbQuery('SELECT p.role, p.kill_type, p.kill_round, count(*)' . $players . ' AND ' . $all_deaths, $condition);
		$query->add(' GROUP BY p.role, p.kill_type, p.kill_round');
		while ($row = $query->next())
		{
			list($role, $type, $round, $count) = $row;
			$kind = ps_rounds_add($rounds, $type, $round, (int)$count);
			if (isset($by_role[$role]))
			{
				$by_role[$role][$kind + 1] += $count;
			}
		}
		ksort($rounds);
	}

	// round 0, in the games with all the deaths entered: the games where one was voted out in its day - the
	// table was broken - and where two or more were, which only killing all does; and the blacks among them
	$broken = $broken_blacks = $killed_all = $killed_all_players = $killed_all_blacks = 0;
	if ($surviving_games > 0)
	{
		$query = new DbQuery(
			'SELECT IFNULL(SUM(t.k = 1), 0), IFNULL(SUM(IF(t.k = 1, t.b, 0)), 0), IFNULL(SUM(t.k > 1), 0), IFNULL(SUM(IF(t.k > 1, t.k, 0)), 0), IFNULL(SUM(IF(t.k > 1, t.b, 0)), 0)' .
			' FROM (SELECT COUNT(*) AS k, SUM(p.role >= ' . ROLE_MAFIA . ') AS b' . $players . ' AND ' . $all_deaths . ' AND p.kill_type = ' . KILL_TYPE_DAY . ' AND p.kill_round = 0',
			$condition);
		$query->add(' GROUP BY g.id) t');
		list($broken, $broken_blacks, $killed_all, $killed_all_players, $killed_all_blacks) = $query->record(get_label('game'));
	}

	// how long the games were: the ones under 15 minutes or over five and a half hours were not timed right,
	// and the imported ones were not timed at all
	$timed = ' AND ' . stats_time_sql() . ' AND g.end_time > g.start_time + 900 AND g.end_time < g.start_time + 20000';
	$durations = array();
	list($average, $shortest, $longest) = Db::record(get_label('game'),
		'SELECT AVG(g.end_time - g.start_time), MIN(g.end_time - g.start_time), MAX(g.end_time - g.start_time)' . $finished . $timed,
		$condition);
	if (!is_null($average))
	{
		$query = new DbQuery('SELECT LEAST(FLOOR((g.end_time - g.start_time) / 600), 15), count(*)' . $finished . $timed, $condition);
		$query->add(' GROUP BY 1');
		while ($row = $query->next())
		{
			$durations[(int)$row[0]] = (int)$row[1];
		}
	}

	echo '<div class="ps">';

	echo '<section class="ps-hero">';
	echo '<div class="ps-total"><b><a href="' . $games_url . '">' . number_format($games) . '</a></b><span>' . get_label('Games played') . '</span></div>';
	echo '<div class="ps-win">';
	ps_ring(ps_percent($town, $games), ps_format_percent(ps_percent($town, $games)), get_label('Town wins') . ': ' . number_format($town));
	echo '</div>';
	echo '<div class="ps-tiles">';
	ps_tile(number_format($mafia), get_label('Mafia wins'), ps_format_percent(ps_percent($mafia, $games)));
	if ($tie > 0)
	{
		ps_tile(number_format($tie), get_label('Ties'), ps_format_percent(ps_percent($tie, $games)));
	}
	ps_tile(number_format($people), get_label('People played'));
	ps_tile(number_format($referees), get_label('Referees'));
	if ($warning_games > 0)
	{
		// per game, and all of them in so many games: in the words of the cards, which say it the same way
		ps_tile(number_format($warns / $warning_games, 2), get_label('Warnings'), ps_per_game_sub($warns, $warning_games, $games));
	}
	if ($tech_foul_games > 0)
	{
		ps_tile(number_format($fouls / $tech_foul_games, 2), get_label('Technical fouls'), ps_per_game_sub($fouls, $tech_foul_games, $games));
	}
	echo '</div>';
	echo '</section>';

	// the first night and how long the games were first, then the survival and when the players left the game
	echo '<div class="ps-grid">';

	if ($death_games > 0)
	{
		ps_card_begin(get_label('First night'), $death_games, $games);
		$killed = array_sum($first_killed);
		ps_stack(get_label('Who was killed the first night'), array(
			array('ps-c-civ', $first_killed[ROLE_CIVILIAN], get_label('Civilians')),
			array('ps-c-sher', $first_killed[ROLE_SHERIFF], get_label('Sheriff')),
			array('ps-c-maf', $first_killed[ROLE_MAFIA] + $first_killed[ROLE_DON], get_label('Mafiosies')),
			array('ps-c-out', max(0, $death_games - $killed), get_label('Nobody'))));
		// The mafia in the legacy and the sheriff's first night on one list of meters.
		if ($legacy_count > 0)
		{
			ps_legacy($guess3, $guess2, $guess1, $legacy_count, false);
		}
		else
		{
			echo '<div class="ps-block">';
		}
		ps_share(get_label('Sheriff found first night'), $sheriff_found_first_night, $don_check_games);
		ps_share(get_label('Sheriff killed first night'), $first_killed[ROLE_SHERIFF], $death_games);
		echo '</div>';
		ps_card_end();
	}

	if (count($durations) > 0)
	{
		ps_card_begin(get_label('Game duration'));
		$columns = array();
		for ($i = min(array_keys($durations)); $i <= max(array_keys($durations)); ++$i)
		{
			$count = isset($durations[$i]) ? $durations[$i] : 0;
			$label = $i < 15 ? (string)($i * 10) : ($i * 10) . '+';
			$title = ($i < 15 ? get_label('[0]-[1] minutes', $i * 10, $i * 10 + 9) : get_label('[0] minutes and more', $i * 10)) . ': ' . number_format($count);
			$columns[] = array($label, array(array('ps-c-night', $count, $title)));
		}
		ps_columns(get_label('How long the games were, minutes'), $columns);
		echo '<div class="ps-block ps-tiles">';
		ps_tile(format_time($average), get_label('Average game duration'));
		ps_tile(format_time($shortest), get_label('Shortest game'));
		ps_tile(format_time($longest), get_label('Longest game'));
		echo '</div>';
		ps_card_end();
	}

	if ($surviving_games > 0)
	{
		// all the players of these games, and the ones of them who left the game before its end
		$all_players = $survivors = 0;
		foreach ($by_role as $counts)
		{
			$all_players += array_sum($counts);
			$survivors += $counts[0];
		}
		ps_card_begin(get_label('Survival in the game, by role'), $surviving_games, $games, '', ps_counted($all_players, '[0] player', '[0] players'));
		$rows = array(
			array(get_label('Civilians'), $by_role[ROLE_CIVILIAN]),
			array(get_label('Sheriffs'), $by_role[ROLE_SHERIFF]),
			array(get_label('Mafiosies'), $by_role[ROLE_MAFIA]),
			array(get_label('Dons'), $by_role[ROLE_DON]));
		ps_stack_rows(NULL, array(
			array('ps-c-surv', get_label('Survived to the end')),
			array('ps-c-day', get_label('Killed in day')),
			array('ps-c-night', get_label('Killed in night')),
			array('ps-c-out', get_label('Other'))), $rows);
		ps_card_end();

		ps_card_begin(get_label('When players left the game, by rounds'), $surviving_games, $games, '', ps_counted($all_players - $survivors, '[0] player', '[0] players'));
		ps_rounds(NULL, $rounds);
		ps_card_end();
	}

	// how often round 0 killed all, and how often it was broken, and how many of those who left were blacks
	if ($broken + $killed_all > 0)
	{
		ps_card_begin(get_label('Round 0'), $surviving_games, $games);
		echo '<div class="ps-block">';
		ps_share(get_label('Killed all in round 0'), $killed_all, $surviving_games);
		ps_players_share(get_label('Blacks among those killed'), $killed_all_blacks, $killed_all_players);
		echo '</div><div class="ps-block">';
		ps_share(get_label('Broken in round 0'), $broken, $surviving_games);
		ps_players_share(get_label('Blacks among those voted out'), $broken_blacks, $broken);		echo '</div>';
		ps_card_end();
	}

	// of all the votes in the votings for killing all, how many were for it
	ps_kill_all_card($kill_all_0, $kill_all_yes_0, $kill_all, $kill_all_yes, $kill_all_4, $kill_all_yes_4);

	echo '</div></div>';
}

?>
