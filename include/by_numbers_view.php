<?php

require_once __DIR__ . '/player_stats_view.php';

// The stats by numbers drawn: by_numbers.php, and the "by numbers" tab of a club, an address, an event,
// a tournament, a player, a series and a league. $condition says which games and which players in them,
// on the games as g and the players as p (the roles too). As on the other stats pages, every number is
// counted only in the games where it was entered: the checks only where the checks were entered, the
// warnings only where the warnings were, the technical fouls only where they were, and so on.
//
// A chart for each number: how far each seat is from the average of all the seats - the line in the middle
// is the average, a column goes up or down from it. Then the table of them all, sorted by what the reader
// asks for.

define('SORT_TYPE_BY_NUMBERS', 0);
define('SORT_TYPE_BY_GAMES', 1);
define('SORT_TYPE_BY_WIN', 2);
define('SORT_TYPE_BY_RATING', 3);
define('SORT_TYPE_BY_WARNINGS', 4);
define('SORT_TYPE_BY_SHERIFF_CHECK', 5);
define('SORT_TYPE_BY_DON_CHECK', 6);
define('SORT_TYPE_BY_KILLED_NIGHT', 7);
define('SORT_TYPE_BY_KILLED_FIRST_NIGHT', 8);
define('SORT_TYPE_BY_TECH_FOULS', 9);

// The sort is the metric times two, plus one for the biggest first.
define('BN_SORT_DEFAULT', SORT_TYPE_BY_WIN * 2 + 1);

// What a row of the query has, by index.
define('BN_NUMBER', 0);
define('BN_GAMES', 1);
define('BN_WON', 2);
define('BN_RATING_GAMES', 3);
define('BN_RATING', 4);
define('BN_WARNING_GAMES', 5);
define('BN_WARNINGS', 6);
define('BN_SHERIFF_GAMES', 7);
define('BN_SHERIFF_CHECKED', 8);
define('BN_DON_GAMES', 9);
define('BN_DON_CHECKED', 10);
define('BN_DEATH_GAMES', 11);
define('BN_KILLED_NIGHT', 12);
define('BN_FIRST_NIGHT_GAMES', 13);
define('BN_KILLED_FIRST_NIGHT', 14);
define('BN_TECH_FOUL_GAMES', 15);
define('BN_TECH_FOULS', 16);
define('BN_LAST', BN_TECH_FOULS);

// Metric kinds: a share of the games, a value per game, a count.
define('BN_PERCENT', 0);
define('BN_PER_GAME', 1);
define('BN_COUNT', 2);

// sort type => array(label, the index of what is counted, the index of the games it is counted in - or -1 for a count, kind)
// In the order of the charts and of the columns of the table: wins and rating first, then what happens to a seat,
// then the checks, the warnings and the technical fouls.
function bn_metrics()
{
	return array(
		SORT_TYPE_BY_GAMES => array(get_label('Games played'), BN_GAMES, -1, BN_COUNT),
		SORT_TYPE_BY_WIN => array(get_label('Wins'), BN_WON, BN_GAMES, BN_PERCENT),
		SORT_TYPE_BY_RATING => array(get_label('Rating per game'), BN_RATING, BN_RATING_GAMES, BN_PER_GAME),
		SORT_TYPE_BY_KILLED_FIRST_NIGHT => array(get_label('Killed first night'), BN_KILLED_FIRST_NIGHT, BN_FIRST_NIGHT_GAMES, BN_PERCENT),
		SORT_TYPE_BY_KILLED_NIGHT => array(get_label('Killed in night'), BN_KILLED_NIGHT, BN_DEATH_GAMES, BN_PERCENT),
		SORT_TYPE_BY_SHERIFF_CHECK => array(get_label('Checked by sheriff'), BN_SHERIFF_CHECKED, BN_SHERIFF_GAMES, BN_PERCENT),
		SORT_TYPE_BY_DON_CHECK => array(get_label('Checked by don'), BN_DON_CHECKED, BN_DON_GAMES, BN_PERCENT),
		SORT_TYPE_BY_WARNINGS => array(get_label('Warnings per game'), BN_WARNINGS, BN_WARNING_GAMES, BN_PER_GAME),
		SORT_TYPE_BY_TECH_FOULS => array(get_label('Technical fouls per game'), BN_TECH_FOULS, BN_TECH_FOUL_GAMES, BN_PER_GAME));
}

// The value of a metric in a row, or NULL if it was not entered in any of its games.
function bn_value($row, $metric)
{
	list($label, $n, $d, $kind) = $metric;
	if ($d < 0)
	{
		return (float)$row[$n];
	}
	if ($row[$d] <= 0)
	{
		return NULL;
	}
	return $row[$n] * ($kind == BN_PERCENT ? 100.0 : 1.0) / $row[$d];
}

// How many decimals the values of a metric per game are shown with: two significant digits of the biggest
// of them, and no fewer than two decimals. Two decimals were not enough for the technical fouls, about 0.02
// a game: 0.018 and 0.024 were both 0.02, on the two sides of the average. A share always has one.
function bn_decimals($values)
{
	$max = 0;
	foreach ($values as $value)
	{
		if (!is_null($value))
		{
			$max = max($max, abs($value));
		}
	}
	if ($max <= 0)
	{
		return 2;
	}
	return (int)min(4, max(2, 1 - floor(log10($max))));
}

// $short: the decimals of a share are hidden on a narrow screen, where ten of them do not fit in a line.
// $decimals: of a value per game - see bn_decimals().
function bn_format($value, $kind, $short = false, $decimals = 2)
{
	if (is_null($value))
	{
		return '&mdash;';
	}
	switch ($kind)
	{
		case BN_PERCENT:
			$s = number_format($value, 1);
			if ($short)
			{
				$dot = strrpos($s, '.');
				return substr($s, 0, $dot) . '<span class="bn-dec">' . substr($s, $dot) . '</span>%';
			}
			return $s . '%';
		case BN_PER_GAME:
			return number_format($value, $decimals);
	}
	return $short ? ps_short($value) : number_format($value);
}

// What a value is made of: so many of so many games, or the sum over them.
function bn_details($row, $metric)
{
	list($label, $n, $d, $kind) = $metric;
	if ($d < 0)
	{
		return '';
	}
	if ($kind == BN_PERCENT)
	{
		return get_label('[0] of [1] games', number_format($row[$n]), number_format($row[$d]));
	}
	return format_rating($row[$n]) . ' / ' . number_format($row[$d]);
}

// How far a column may go: from the farthest seat, but no less than a tenth of the average, so that the noise
// of a handful of games does not look like a difference.
function bn_scale($values, $average)
{
	$scale = abs($average) / 10;
	foreach ($values as $value)
	{
		if (!is_null($value))
		{
			$scale = max($scale, abs($value - $average));
		}
	}
	return $scale > 0 ? $scale : 1;
}

function bn_chart($metric, $rows, $total, $games, $all_games)
{
	list($label, $n, $d, $kind) = $metric;
	$average = bn_value($total, $metric);
	if ($d < 0)
	{
		$average /= count($rows);
	}

	$values = array();
	foreach ($rows as $row)
	{
		$values[] = bn_value($row, $metric);
	}
	$scale = bn_scale($values, $average);
	$decimals = bn_decimals($values);

	echo '<section class="ps-card bn-card"><header><h3>' . $label . '</h3><span class="bn-chips">';
	echo '<span class="bn-avg">' . get_label('average [0]', bn_format($average, $kind, false, $decimals)) . '</span>';
	if ($games > 0 && $games < $all_games)
	{
		echo '<span class="ps-of" title="' . get_label('Only the games where this was entered are counted.') . '">' . get_label('[0] of [1] games', number_format($games), number_format($all_games)) . '</span>';
	}
	echo '</span></header>';

	echo '<div class="bn-dev">';
	foreach ($rows as $i => $row)
	{
		$value = $values[$i];
		$title = get_label('Number') . ' ' . $row[BN_NUMBER] . ': ' . bn_format($value, $kind, false, $decimals);
		$details = bn_details($row, $metric);
		if ($details != '')
		{
			$title .= ' (' . $details . ')';
		}
		echo '<div class="bn-col" title="' . $title . '"><div class="bn-area">';
		if (!is_null($value))
		{
			// the columns take no more than 38% of the area each way: the rest is for the values over them
			$height = round(abs($value - $average) * 38 / $scale, 1);
			$side = $value >= $average ? 'bottom' : 'top';
			echo '<i class="' . ($value >= $average ? 'bn-up' : 'bn-down') . '" style="' . $side . ':50%;height:' . $height . '%"></i>';
			echo '<b style="' . $side . ':calc(50% + ' . $height . '% + 3px)">' . bn_format($value, $kind, true, $decimals) . '</b>';
		}
		echo '</div><span>' . $row[BN_NUMBER] . '</span></div>';
	}
	echo '</div>';
	echo '</section>';
}

function bn_sort_link($sort, $metric_sort, $text)
{
	$params = $_GET;
	$arrow = '';
	if (($sort >> 1) == $metric_sort)
	{
		$params['sort'] = $sort ^ 1;
		$arrow = ($sort & 1) ? ' ▼' : ' ▲';
	}
	else
	{
		// the numbers go from the first, everything else from the biggest
		$params['sort'] = $metric_sort * 2 + ($metric_sort == SORT_TYPE_BY_NUMBERS ? 0 : 1);
	}
	return '<a href="?' . htmlspecialchars(http_build_query($params)) . '">' . $text . $arrow . '</a>';
}

// A cell of the table, tinted by how far it is from the average: red above, blue below. The total has no
// average to be tinted by, and no details: its games are the players' games, ten in each.
function bn_cell($row, $metric, $average, $scale, $decimals = 2)
{
	list($label, $n, $d, $kind) = $metric;
	$value = bn_value($row, $metric);
	$style = '';
	$details = '';
	if (!is_null($value) && !is_null($average))
	{
		$details = bn_details($row, $metric);
		$alpha = round(min(1, abs($value - $average) / $scale) * 0.22, 3);
		if ($alpha >= 0.01 && $d >= 0)
		{
			$style = ' style="background:' . ($value >= $average ? 'rgba(200,35,44,' : 'rgba(44,90,170,') . $alpha . ')"';
		}
	}
	echo '<td' . $style . ($details == '' ? '' : ' title="' . $details . '"') . '><b>' . bn_format($value, $kind, false, $decimals) . '</b></td>';
}

// Which of what a row has is counted in a game with these features: by the index of the games it is counted in.
// The same as stats_feature_sql() and stats_all_deaths_sql() in player_stats.php say.
function bn_entered($features, $rating)
{
	$deaths = ($features & STATS_DEATH_FLAGS) == STATS_DEATH_FLAGS;
	return array(
		BN_GAMES => true,
		BN_RATING_GAMES => $rating != 0,
		BN_WARNING_GAMES => ($features & GAME_FEATURE_FLAG_WARNINGS) != 0,
		BN_TECH_FOUL_GAMES => ($features & GAME_FEATURE_FLAG_TECH_FOULS) != 0,
		BN_SHERIFF_GAMES => ($features & GAME_FEATURE_FLAG_SHERIFF_CHECKS) != 0,
		BN_DON_GAMES => ($features & GAME_FEATURE_FLAG_DON_CHECKS) != 0,
		BN_DEATH_GAMES => $deaths && ($features & GAME_FEATURE_FLAG_DEATH_FIRST_NIGHT_ONLY) == 0,
		BN_FIRST_NIGHT_GAMES => $deaths);
}

function show_by_numbers($condition, $roles)
{
	$sort = BN_SORT_DEFAULT;
	if (isset($_REQUEST['sort']))
	{
		$sort = (int)$_REQUEST['sort'];
	}

	// The players are grouped by what was entered in their games, and what each of them is counted in is chosen
	// here, by bn_entered(): the same conditions in SQL made the page of the whole site a second slower.
	$mask = STATS_DEATH_FLAGS | GAME_FEATURE_FLAG_DEATH_FIRST_NIGHT_ONLY | GAME_FEATURE_FLAG_SHERIFF_CHECKS | GAME_FEATURE_FLAG_DON_CHECKS | GAME_FEATURE_FLAG_WARNINGS | GAME_FEATURE_FLAG_TECH_FOULS;
	$players = ' FROM players p JOIN games g ON g.id = p.game_id WHERE (g.flags & ' . GAME_FLAG_CANCELED . ') = 0 AND g.result > 0';

	$rows = array();
	$query = new DbQuery(
		'SELECT p.number, g.feature_flags & ' . $mask . ', g.flags & ' . GAME_FLAG_RATING . ', COUNT(*), SUM(p.won), SUM(p.rating_earned), SUM(p.warns), ' .
			'SUM(IF(p.checked_by_sheriff >= 0, 1, 0)), SUM(IF(p.checked_by_don >= 0, 1, 0)), ' .
			'SUM(IF(p.kill_type = ' . KILL_TYPE_NIGHT . ', 1, 0)), SUM(IF(p.kill_round = 1 AND p.kill_type = ' . KILL_TYPE_NIGHT . ', 1, 0)), SUM(IFNULL(p.tech_fouls, 0))' .
			$players, $condition);
	$query->add(' GROUP BY 1, 2, 3');
	while ($r = $query->next())
	{
		list($number, $features, $rating, $count, $won, $earned, $warns, $sheriff_checked, $don_checked, $killed_night, $killed_first_night, $tech_fouls) = $r;
		$number = (int)$number;
		if (!isset($rows[$number]))
		{
			$rows[$number] = array_fill(0, BN_LAST + 1, 0);
			$rows[$number][BN_NUMBER] = $number;
		}
		// what is counted, by the index of the games it is counted in: it is the next one
		$counted = array(
			BN_GAMES => $won,
			BN_RATING_GAMES => $earned,
			BN_WARNING_GAMES => $warns,
			BN_SHERIFF_GAMES => $sheriff_checked,
			BN_DON_GAMES => $don_checked,
			BN_DEATH_GAMES => $killed_night,
			BN_FIRST_NIGHT_GAMES => $killed_first_night,
			BN_TECH_FOUL_GAMES => $tech_fouls);
		foreach (bn_entered($features, $rating) as $i => $entered)
		{
			if ($entered)
			{
				$rows[$number][$i] += $count;
				$rows[$number][$i + 1] += $counted[$i];
			}
		}
	}
	if (count($rows) == 0)
	{
		echo '<p class="empty">' . get_label('No games played.') . '</p>';
		return;
	}
	ksort($rows);
	$rows = array_values($rows);

	$total = array_fill(0, BN_LAST + 1, 0);
	foreach ($rows as $row)
	{
		for ($i = 1; $i <= BN_LAST; ++$i)
		{
			$total[$i] += $row[$i];
		}
	}

	// how many games each number was counted in - the games, not the players, ten of them in a game
	$game_counts = array_fill(0, BN_LAST + 1, 0);
	$query = new DbQuery('SELECT g.feature_flags & ' . $mask . ', g.flags & ' . GAME_FLAG_RATING . ', COUNT(DISTINCT g.id)' . $players, $condition);
	$query->add(' GROUP BY 1, 2');
	while ($r = $query->next())
	{
		list($features, $rating, $count) = $r;
		foreach (bn_entered($features, $rating) as $i => $entered)
		{
			if ($entered)
			{
				$game_counts[$i] += $count;
			}
		}
	}
	$games = $game_counts[BN_GAMES];

	$metrics = bn_metrics();
	echo '<div class="ps bn">';
	echo '<p class="bn-note">' . get_label('The line in the middle is the average of all the numbers; a column shows how far a number is from it.') . '</p>';
	echo '<div class="ps-grid">';
	foreach ($metrics as $s => $metric)
	{
		if ($s == SORT_TYPE_BY_GAMES && $roles == POINTS_ALL)
		{
			continue; // every seat has the same games - it is the seats of a role that do not
		}
		if ($metric[2] >= 0 && $total[$metric[2]] <= 0)
		{
			continue; // not entered in any of the games
		}
		bn_chart($metric, $rows, $total, $game_counts[$metric[2] < 0 ? BN_GAMES : $metric[2]], $games);
	}
	echo '</div>';

	// the table
	$averages = array();
	$scales = array();
	foreach ($metrics as $s => $metric)
	{
		$averages[$s] = bn_value($total, $metric);
		if ($metric[2] < 0)
		{
			$averages[$s] /= count($rows);
		}
		$values = array();
		foreach ($rows as $row)
		{
			$values[] = bn_value($row, $metric);
		}
		$scales[$s] = is_null($averages[$s]) ? 1 : bn_scale($values, $averages[$s]);
		$decimals[$s] = bn_decimals($values);
	}

	$by = $sort >> 1;
	$desc = ($sort & 1) ? -1 : 1;
	usort($rows, function($row1, $row2) use ($by, $desc, $metrics)
	{
		if ($by != SORT_TYPE_BY_NUMBERS && isset($metrics[$by]))
		{
			$value1 = bn_value($row1, $metrics[$by]);
			$value2 = bn_value($row2, $metrics[$by]);
			if (is_null($value1) != is_null($value2))
			{
				return is_null($value1) ? 1 : -1; // not entered: last whichever way
			}
			if (!is_null($value1) && $value1 != $value2)
			{
				return $value1 < $value2 ? -$desc : $desc;
			}
			return $row1[BN_NUMBER] - $row2[BN_NUMBER];
		}
		return $desc * ($row1[BN_NUMBER] - $row2[BN_NUMBER]);
	});

	// the columns of what was entered in any of the games, as the charts: the technical fouls are in few rules
	$columns = array();
	foreach ($metrics as $s => $metric)
	{
		if ($metric[2] < 0 || $total[$metric[2]] > 0)
		{
			$columns[$s] = $metric;
		}
	}

	echo '<section class="ps-card wide"><div class="bn-table-wrap"><table class="bn-table">';
	echo '<thead><tr><th class="bn-num">' . bn_sort_link($sort, SORT_TYPE_BY_NUMBERS, get_label('Number')) . '</th>';
	foreach ($columns as $s => $metric)
	{
		echo '<th>' . bn_sort_link($sort, $s, $metric[0]) . '</th>';
	}
	echo '</tr></thead><tbody>';
	foreach ($rows as $row)
	{
		echo '<tr><td class="bn-num"><span>' . $row[BN_NUMBER] . '</span></td>';
		foreach ($columns as $s => $metric)
		{
			bn_cell($row, $metric, $averages[$s], $scales[$s], $decimals[$s]);
		}
		echo '</tr>';
	}
	echo '</tbody><tfoot><tr><td class="bn-num">' . get_label('Total') . '</td>';
	foreach ($columns as $s => $metric)
	{
		if ($s == SORT_TYPE_BY_GAMES)
		{
			echo '<td title="' . get_label('Games played') . '"><b>' . number_format($games) . '</b></td>';
		}
		else
		{
			bn_cell($total, $metric, NULL, 1, $decimals[$s]);
		}
	}
	echo '</tr></tfoot></table></div></section>';
	echo '</div>';
}

?>
