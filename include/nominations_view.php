<?php

require_once __DIR__ . '/player_stats.php';
require_once __DIR__ . '/cards.php';

// The nomination winners: nominations.php, and the nominations tab of a club, an address, an event,
// a tournament, a series and a league. The ten players who did something the most, or the least.
// As on the stats pages, a nomination is counted only in the games where what it is about was entered:
// the checks in the games with the checks, the deaths in the games with all the deaths (the imported
// games have only the first night), the rating in the rating games.

define('NOM_PERCENT', 0);
define('NOM_PER_GAME', 1);

// array(label, what a player gets in a game, what it is out of, kind, the games where it was entered - empty for all)
// The order is the "nom" of the address: a nomination is never taken out of the middle of it.
function nominations()
{
	// the votes as the stats count them (include/votings.php): not in round 0, not where the votes split
	$voted = 'p.votes_civil + p.votes_mafia + p.votes_sheriff';
	$voted_by = 'p.votes_by_civil + p.votes_by_mafia + p.votes_by_sheriff';
	$voted_out = 'p.out_votes_civil + p.out_votes_mafia + p.out_votes_sheriff';
	$voted_crit = 'p.crit_votes_civil + p.crit_votes_mafia + p.crit_votes_sheriff';
	$nominated = 'p.nominated_civil + p.nominated_mafia + p.nominated_sheriff';
	$nominated_by = 'p.nominated_by_civil + p.nominated_by_mafia + p.nominated_by_sheriff';
	$voting = stats_feature_sql(GAME_FEATURE_FLAG_VOTING);
	$nominating = stats_feature_sql(GAME_FEATURE_FLAG_NOMINATING);
	$all_deaths = stats_all_deaths_sql();
	$deaths = stats_feature_sql(STATS_DEATH_FLAGS);
	$arrangement = stats_feature_sql(GAME_FEATURE_FLAG_ARRANGEMENT);
	return array(
		array(get_label('Rating'), 'p.rating_earned', '1', NOM_PER_GAME, '(g.flags & ' . GAME_FLAG_RATING . ') <> 0'),
		array(get_label('Number of wins'), 'p.won', '1', NOM_PERCENT, ''),
		array(get_label('Voted against civilians'), 'p.votes_civil', $voted, NOM_PERCENT, $voting),
		array(get_label('Voted against mafia'), 'p.votes_mafia', $voted, NOM_PERCENT, $voting),
		array(get_label('Voted against sheriff'), 'p.votes_sheriff', $voted, NOM_PERCENT, $voting),
		array(get_label('Voted by civilians'), 'p.votes_by_civil', $voted_by, NOM_PERCENT, $voting),
		array(get_label('Voted by mafia'), 'p.votes_by_mafia', $voted_by, NOM_PERCENT, $voting),
		array(get_label('Voted by sheriff'), 'p.votes_by_sheriff', $voted_by, NOM_PERCENT, $voting),
		array(get_label('Nominated civilians'), 'p.nominated_civil', $nominated, NOM_PERCENT, $nominating),
		array(get_label('Nominated mafia'), 'p.nominated_mafia', $nominated, NOM_PERCENT, $nominating),
		array(get_label('Nominated sheriff'), 'p.nominated_sheriff', $nominated, NOM_PERCENT, $nominating),
		array(get_label('Nominated by civilians'), 'p.nominated_by_civil', $nominated_by, NOM_PERCENT, $nominating),
		array(get_label('Nominated by mafia'), 'p.nominated_by_mafia', $nominated_by, NOM_PERCENT, $nominating),
		array(get_label('Nominated by sheriff'), 'p.nominated_by_sheriff', $nominated_by, NOM_PERCENT, $nominating),
		array(get_label('Survived'), 'IF(p.kill_type = ' . KILL_TYPE_SURVIVED . ', 1, 0)', '1', NOM_PERCENT, $all_deaths),
		array(get_label('Killed in day'), 'IF(p.kill_type = ' . KILL_TYPE_DAY . ', 1, 0)', '1', NOM_PERCENT, $all_deaths),
		array(get_label('Killed in night'), 'IF(p.kill_type = ' . KILL_TYPE_NIGHT . ', 1, 0)', '1', NOM_PERCENT, $all_deaths),
		array(get_label('Killed first night'), 'IF(p.kill_type = ' . KILL_TYPE_NIGHT . ' AND p.kill_round = 1, 1, 0)', '1', NOM_PERCENT, $deaths),
		array(get_label('Warnings'), 'p.warns', '1', NOM_PER_GAME, stats_feature_sql(GAME_FEATURE_FLAG_WARNINGS)),
		array(get_label('Arranged'), 'IF(p.was_arranged >= 0, 1, 0)', '1', NOM_PERCENT, $arrangement),
		array(get_label('Arranged first night'), 'IF(p.was_arranged = 0, 1, 0)', '1', NOM_PERCENT, $arrangement),
		array(get_label('Checked by don'), 'IF(p.checked_by_don >= 0, 1, 0)', '1', NOM_PERCENT, stats_feature_sql(GAME_FEATURE_FLAG_DON_CHECKS)),
		array(get_label('Checked by sheriff'), 'IF(p.checked_by_sheriff >= 0, 1, 0)', '1', NOM_PERCENT, stats_feature_sql(GAME_FEATURE_FLAG_SHERIFF_CHECKS)),
		// at the end, so that the addresses of the ones above keep meaning what they did
		array(get_label('Technical fouls'), 'p.tech_fouls', '1', NOM_PER_GAME, stats_feature_sql(GAME_FEATURE_FLAG_TECH_FOULS)),
		array(get_label('Deciding votes'), $voted_out, $voted, NOM_PERCENT, $voting),
		array(get_label('Deciding votes against blacks'), 'p.out_votes_mafia', $voted_out, NOM_PERCENT, $voting),
		array(get_label('Votes against blacks in critical rounds'), 'p.crit_votes_mafia', $voted_crit, NOM_PERCENT, $voting));
}

// The nomination asked for, by the address.
function nomination_index()
{
	$nom = 0;
	if (isset($_REQUEST['nom']))
	{
		$nom = (int)$_REQUEST['nom'];
	}
	if ($nom < 0 || $nom >= count(nominations()))
	{
		$nom = 0;
	}
	return $nom;
}

// The nominations by what they are about: a tab for each group, a button for each nomination in it.
// array(label, array(the indexes of its nominations in nominations()))
function nomination_groups()
{
	return array(
		array(get_label('Result'), array(0, 1)),
		array(get_label('Voting'), array(2, 3, 4, 5, 6, 7, 24, 25, 26)),
		array(get_label('Nominating'), array(8, 9, 10, 11, 12, 13)),
		array(get_label('Surviving'), array(14, 15, 16, 17)),
		array(get_label('Night'), array(19, 20, 21, 22)),
		array(get_label('Warnings'), array(18, 23)));
}

// The address of the page with some of what it asks for changed; NULL takes it out.
function nom_url($changes)
{
	return '?' . htmlspecialchars(http_build_query(array_merge($_GET, $changes)));
}

// The tabs of the groups, the buttons of the nominations of the current one, and the roles. Only what was
// entered in these games is offered: $available says it for each nomination.
function show_nominations_nav($nom, $available, $roles)
{
	$noms = nominations();
	$current_group = NULL;
	echo '<nav class="nm-tabs" aria-label="' . get_label('Nominations') . '">';
	foreach (nomination_groups() as $group)
	{
		list($label, $list) = $group;
		$first = -1;
		foreach ($list as $i)
		{
			if ($available[$i] && $first < 0)
			{
				$first = $i;
			}
		}
		if ($first < 0)
		{
			continue; // nothing of it was entered
		}
		$current = in_array($nom, $list);
		if ($current)
		{
			$current_group = $list;
		}
		echo '<a href="' . nom_url(array('nom' => $first)) . '"' . ($current ? ' aria-current="page"' : '') . '>' . $label . '</a>';
	}
	echo '</nav>';

	echo '<div class="nm-controls">';
	$buttons = array();
	if (!is_null($current_group))
	{
		foreach ($current_group as $i)
		{
			if ($available[$i])
			{
				$buttons[] = $i;
			}
		}
	}
	echo '<nav class="nm-noms">';
	if (count($buttons) > 1)
	{
		foreach ($buttons as $i)
		{
			echo '<a href="' . nom_url(array('nom' => $i)) . '"' . ($i == $nom ? ' aria-current="page"' : '') . '>' . $noms[$i][0] . '</a>';
		}
	}
	echo '</nav>';

	$items = array();
	foreach (array(POINTS_ALL, POINTS_RED, POINTS_BLACK, POINTS_CIVIL, POINTS_SHERIFF, POINTS_MAFIA, POINTS_DON) as $r)
	{
		$items[] = array(nom_url(array('roles' => $r == POINTS_ALL ? NULL : $r)), get_role_name($r), $r == $roles);
	}
	echo '<div class="nm-roles">' . card_seg($items, get_label('Use only the stats of a specific role.')) . '</div>';
	echo '</div>';
}

function nom_sum($expr, $entered)
{
	if ($entered == '')
	{
		return 'SUM(' . $expr . ')';
	}
	return 'SUM(IF(' . $entered . ', ' . $expr . ', 0))';
}

function nom_format($value, $kind)
{
	if ($kind == NOM_PERCENT)
	{
		return number_format($value * 100, 1) . '%';
	}
	return number_format($value, 2);
}

// How many: a count is whole, a rating has its decimals.
function nom_absolute($abs)
{
	if (abs($abs - round($abs)) < 0.0001)
	{
		return number_format($abs);
	}
	return format_rating($abs);
}

// A column to sort by, each either way: a click on the one it is sorted by turns the order over.
// The rest of the address stays as it is.
function nom_sort_header($sort, $by, $text)
{
	$params = $_GET;
	$attr = '';
	if (($sort & 2) == $by)
	{
		$params['sort'] = $by + 1 - ($sort & 1);
		$attr = ' aria-sort="' . (($sort & 1) ? 'ascending' : 'descending') . '"';
	}
	else
	{
		$params['sort'] = $by;
	}
	return '<th class="num" scope="col"' . $attr . '><a class="th-sort" href="?' . htmlspecialchars(http_build_query($params)) . '">' . $text . '</a></th>';
}

// $condition - which games, on the games as g only; $roles - whose stats, POINTS_ALL for all.
// The nomination is the one the address asks for, if it was entered in these games.
// $min_games - how many games a player needs to be in the list: all their games, whatever role they had there,
//   so that choosing a role does not leave out the players of the list without it.
// $player - how a page draws a player: array(columns, joins, function($row, $extra) returning the link to them).
//   columns - what else it selects, after the club of the player; joins - an SQL with what it joins for that;
//   the function gets the row and those columns of it.
function show_nominations($condition, $roles, $min_games, $player)
{
	global $_lang;

	list($columns, $joins, $draw) = $player;
	$noms = nominations();

	$sort = 0;
	if (isset($_REQUEST['sort']))
	{
		$sort = (int)$_REQUEST['sort'] & 3;
	}

	$where = ' WHERE (g.flags & ' . GAME_FLAG_CANCELED . ') = 0 AND g.result > 0';
	$role_condition = get_roles_condition($roles);

	// what was entered in these games: a nomination of what was not is not offered
	$conditions = array();
	foreach ($noms as $n)
	{
		if ($n[4] != '')
		{
			$conditions[$n[4]] = 0;
		}
	}
	$sql = 'SELECT COUNT(*)';
	foreach ($conditions as $c => $count)
	{
		$sql .= ', SUM(IF(' . $c . ', 1, 0))';
	}
	$row = Db::record(get_label('game'), $sql . ' FROM games g' . $where, $condition);
	if ($row[0] <= 0)
	{
		echo '<p class="empty">' . get_label('No games played.') . '</p>';
		return;
	}
	$i = 1;
	foreach ($conditions as $c => $count)
	{
		$conditions[$c] = (int)$row[$i++];
	}
	$available = array();
	foreach ($noms as $i => $n)
	{
		$available[$i] = ($n[4] == '' || $conditions[$n[4]] > 0);
	}

	// the one asked for, or the first entered of its group, or the first entered of all
	$nom = nomination_index();
	if (!$available[$nom])
	{
		$candidates = array();
		foreach (nomination_groups() as $group)
		{
			if (in_array($nom, $group[1]))
			{
				$candidates = $group[1];
			}
		}
		$candidates = array_merge($candidates, array_keys($noms));
		foreach ($candidates as $i)
		{
			if ($available[$i])
			{
				$nom = $i;
				break;
			}
		}
	}
	list($label, $expr, $of_expr, $kind, $entered) = $noms[$nom];
	$value = nom_sum($expr, $entered);
	$of = nom_sum($of_expr, $entered);

	show_nominations_nav($nom, $available, $roles);

	// all the players together: the average to measure the winners by, and in how many games it was entered
	list($all_value, $all_of, $entered_games, $all_games) = Db::record(get_label('game'),
		'SELECT ' . $value . ', ' . $of . ', COUNT(DISTINCT ' . ($entered == '' ? 'g.id' : 'IF(' . $entered . ', g.id, NULL)') . '), COUNT(DISTINCT g.id)' .
		' FROM players p JOIN games g ON g.id = p.game_id' . $where, $condition, $role_condition);
	if ($all_games <= 0)
	{
		echo '<p class="empty">' . get_label('No games played.') . '</p>';
		return;
	}
	if ($entered_games <= 0 || $all_of <= 0)
	{
		echo '<p class="empty">' . get_label('This was not entered in any of these games.') . '</p>';
		return;
	}
	$average = $all_value / $all_of;

	$query = new DbQuery(
		'SELECT p.user_id, nu.name, u.icon, COUNT(*) AS cnt, ' . $value . ' AS abs, ' . $of . ' AS den, ' . $value . ' / ' . $of . ' AS val, c.id, nc.name, c.icon' . $columns .
		' FROM players p' .
		' JOIN games g ON g.id = p.game_id' .
		' JOIN users u ON u.id = p.user_id' .
		' JOIN names nu ON nu.id = u.name_id AND (nu.langs & ' . $_lang . ') <> 0' .
		' LEFT OUTER JOIN clubs c ON c.id = u.club_id' .
		' LEFT OUTER JOIN names nc ON nc.id = c.name_id AND (nc.langs & ' . $_lang . ') <> 0', $joins);
	if ($roles != POINTS_ALL && $min_games > 0)
	{
		// the players with that many games in all, before the role leaves only some of them
		$query->add(' JOIN (SELECT p.user_id FROM players p JOIN games g ON g.id = p.game_id' . $where, $condition);
		$query->add(' GROUP BY p.user_id HAVING COUNT(*) >= ?) m ON m.user_id = p.user_id', $min_games);
		$min_games = 0;
	}
	$query->add($where, $condition, $role_condition);
	// a player who never had it entered is not the one who had it the least
	$query->add(' GROUP BY p.user_id HAVING cnt >= ? AND den > 0', $min_games);
	if ($sort & 2)
	{
		$query->add(($sort & 1) ? ' ORDER BY abs, val, cnt DESC' : ' ORDER BY abs DESC, val DESC, cnt DESC');
	}
	else
	{
		$query->add(($sort & 1) ? ' ORDER BY val, abs, cnt DESC' : ' ORDER BY val DESC, abs DESC, cnt DESC');
	}
	$query->add(' LIMIT 10');
	$rows = array();
	while ($row = $query->next())
	{
		$rows[] = $row;
	}

	// the bars under the values: from zero to the biggest of them or the average, with a mark where the average is
	$scale = $average;
	$negative = $average < 0;
	foreach ($rows as $row)
	{
		$scale = max($scale, $row[6]);
		$negative = $negative || $row[6] < 0;
	}

	echo '<div class="sheet nm">';
	echo '<div class="nm-head"><h3>' . $label . '</h3><span class="bn-chips">';
	echo '<span class="bn-avg" title="' . get_label('All the players together.') . '">' . get_label('average [0]', nom_format($average, $kind)) . '</span>';
	if ($entered_games < $all_games)
	{
		echo '<span class="ps-of" title="' . get_label('Only the games where this was entered are counted.') . '">' . get_label('[0] of [1] games', number_format($entered_games), number_format($all_games)) . '</span>';
	}
	echo '</span></div>';

	if (count($rows) == 0)
	{
		echo '<p class="empty">' . get_label('No players with that many games.') . '</p></div>';
		return;
	}

	echo '<table class="tbl">';
	echo '<thead><tr><th class="rk" scope="col">#</th>';
	echo '<th scope="col">' . get_label('Player') . '</th>';
	echo '<th class="p2" scope="col">' . get_label('Club') . '</th>';
	echo '<th class="num p3" scope="col">' . get_label('Games played') . '</th>';
	echo nom_sort_header($sort, 2, get_label('Absolute'));
	echo nom_sort_header($sort, 0, $kind == NOM_PERCENT ? '%' : get_label('Per game'));
	echo '</tr></thead><tbody>';

	$club_pic = new Picture(CLUB_PICTURE);
	$number = 0;
	foreach ($rows as $row)
	{
		++$number;
		list ($id, $name, $icon, $games_played, $abs, $den, $val, $club_id, $club_name, $club_icon) = $row;
		echo '<tr><td class="rk"><span class="medal' . ($number <= 3 ? ' m' . $number : '') . '">' . $number . '</span></td>';
		echo '<td>' . $draw($row, array_slice($row, 10)) . '</td>';
		echo '<td class="p2">' . card_club($club_pic, $club_id, $club_name, $club_icon) . '</td>';
		echo '<td class="num p3 dim">' . number_format($games_played) . '</td>';
		echo '<td class="num' . (($sort & 2) ? ' strong' : '') . '">' . nom_absolute($abs) . '</td>';
		echo '<td class="num nm-val' . (($sort & 2) == 0 ? ' strong' : '') . '" title="' . nom_absolute($abs) . ' / ' . number_format($den) . '">' . nom_format($val, $kind);
		if (!$negative && $scale > 0)
		{
			echo '<span class="nm-bar"><i style="width:' . round($val * 100 / $scale, 1) . '%"></i><s style="left:' . round($average * 100 / $scale, 1) . '%"></s></span>';
		}
		echo '</td></tr>';
	}
	echo '</tbody></table></div>';
}

?>
