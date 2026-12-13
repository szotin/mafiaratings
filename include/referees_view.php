<?php

require_once __DIR__ . '/player_stats.php';
require_once __DIR__ . '/pages.php';
require_once __DIR__ . '/cards.php';
require_once __DIR__ . '/user.php';
require_once __DIR__ . '/checkbox_filter.php';
require_once __DIR__ . '/datetime.php';

define('PAGE_SIZE', USERS_PAGE_SIZE);

// The referees of a set of games: referees.php, and the referees tab of a club, an address, an event,
// a tournament, a series and a league. The ones who refereed the most first; for each how the games
// ended and what they did to the players. As on the stats pages, each of these is counted only in the
// games where it was entered: the warnings where the warnings were, the removals where all the deaths
// were (the imported games have only the first night).
//
// The page uses the trait: prepare_referees() in its prepare(), show_referees() in its show_body().
trait RefereesPage
{
	private $filter;
	// The referee the page was asked to find (the page of the list where they are): id, name, and where
	// they are from, to tell them they are not from the place filtered by. NULL if none.
	private $referee = NULL;

	protected function prepare_referees($default_filter)
	{
		global $_page, $_lang;

		$this->filter = $default_filter;
		if (isset($_REQUEST['filter']))
		{
			$this->filter = (int)$_REQUEST['filter'];
		}

		if ($_page < 0)
		{
			$id = -$_page;
			$_page = 0;
			$query = new DbQuery(
				'SELECT nu.name, u.club_id, u.city_id, c.country_id'.
				' FROM users u'.
				' JOIN names nu ON nu.id = u.name_id AND (nu.langs & '.$_lang.') <> 0'.
				' JOIN cities c ON c.id = u.city_id'.
				' WHERE u.id = ?', $id);
			if ($row = $query->next())
			{
				$this->referee = new stdClass();
				$this->referee->id = $id;
				list($this->referee->name, $this->referee->club_id, $this->referee->city_id, $this->referee->country_id) = $row;
				$this->_title .= ' ' . get_label('Following [0].', $this->referee->name);
			}
			else
			{
				$this->errorMessage(get_label('Player not found.'));
			}
		}
	}

	// The condition of the kinds of games: $labels are the switches the page shows, of
	// 'tournament', 'rating' and 'canceled', two bits each in this order.
	protected function referees_filter_condition($kinds)
	{
		$conditions = array(
			'tournament' => array(' AND g.tournament_id IS NOT NULL', ' AND g.tournament_id IS NULL'),
			'rating' => array(' AND (g.flags & ' . GAME_FLAG_RATING . ') <> 0', ' AND (g.flags & ' . GAME_FLAG_RATING . ') = 0'),
			'canceled' => array(' AND (g.flags & ' . GAME_FLAG_CANCELED . ') <> 0', ' AND (g.flags & ' . GAME_FLAG_CANCELED . ') = 0'));
		$condition = new SQL();
		foreach ($kinds as $i => $kind)
		{
			$bits = ($this->filter >> ($i * 2)) & 3;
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

	// The condition of the club/city/country filter: where the referees are from.
	protected function referees_ccc_condition($ccc_filter)
	{
		global $_profile;

		$condition = new SQL();
		$ccc_id = $ccc_filter->get_id();
		switch ($ccc_filter->get_type())
		{
		case CCCF_CLUB:
			if ($ccc_id > 0)
			{
				$condition->add(' AND u.club_id = ?', $ccc_id);
			}
			else if ($ccc_id == 0 && $_profile != NULL)
			{
				$condition->add(' AND u.club_id IN (SELECT club_id FROM club_regs WHERE user_id = ?)', $_profile->user_id);
			}
			break;
		case CCCF_CITY:
			$condition->add(' AND u.city_id IN (SELECT id FROM cities WHERE id = ? OR area_id = ?)', $ccc_id, $ccc_id);
			break;
		case CCCF_COUNTRY:
			$condition->add(' AND u.city_id IN (SELECT id FROM cities WHERE country_id = ?)', $ccc_id);
			break;
		}
		return $condition;
	}

	// $condition - which games and which referees, on the games as g and the referees as u.
	// $ccc_filter - the filter of where the referees are from, or NULL; $kinds - the switches of the kinds of games.
	// $tournaments - whether to show how many tournaments each refereed.
	// $player - how the page draws a referee: array(columns, joins, function($row, $extra) returning the picture),
	//   or NULL for their own picture.
	protected function show_referees($condition, $ccc_filter, $kinds, $tournaments, $player = NULL)
	{
		global $_page, $_lang;

		$from = ' FROM games g JOIN users u ON u.id = g.moderator_id';

		// What they did to the players, by the referee - each counted in the games where it was entered.
		$warnings = stats_feature_sql(GAME_FEATURE_FLAG_WARNINGS);
		$tech_fouls = stats_feature_sql(GAME_FEATURE_FLAG_TECH_FOULS);
		$deaths = stats_all_deaths_sql();
		$kick_off = SCORING_FLAG_WARNINGS_4 | SCORING_FLAG_TECH_FOULS | SCORING_FLAG_KICK_OUT | SCORING_FLAG_SURRENDERED | SCORING_FLAG_TEAM_KICK_OUT;
		$stats_columns =
			'SUM(IF(' . $warnings . ', p.warns, 0)) AS warnings, COUNT(DISTINCT IF(' . $warnings . ', g.id, NULL)) AS warning_games,' .
			' SUM(IF(' . $tech_fouls . ', p.tech_fouls, 0)) AS tech_fouls, COUNT(DISTINCT IF(' . $tech_fouls . ', g.id, NULL)) AS tech_foul_games,' .
			' SUM(IF(' . $deaths . ' AND (p.flags & ' . $kick_off . ') <> 0, 1, 0)) AS kick_offs,' .
			' SUM(IF(' . $deaths . ' AND (p.flags & ' . SCORING_FLAG_TEAM_KICK_OUT . ') <> 0, 1, 0)) AS team_kick_offs,' .
			' COUNT(DISTINCT IF(' . $deaths . ', g.id, NULL)) AS death_games,' .
			' SUM(IF((p.flags & ' . SCORING_FLAG_WORST_MOVE . ') <> 0, 1, 0)) AS worst_moves, SUM(p.extra_points) AS bonus,' .
			' COUNT(DISTINCT g.id) AS games';

		// What the referee decided, each counted in the games where it was entered: the label, the field of
		// it and of the games it is counted in, and the decimals of all of it.
		$metrics = array(
			array(get_label('Warnings'), 'warnings', 'warning_games', 0),
			array(get_label('Mod kills'), 'kick_offs', 'death_games', 0),
			array(get_label('Mod team kills'), 'team_kick_offs', 'death_games', 0),
			array(get_label('Removed auto-bonus'), 'worst_moves', 'games', 0),
			array(get_label('Bonus points'), 'bonus', 'games', 1),
			array(get_label('Technical fouls'), 'tech_fouls', 'tech_foul_games', 0));

		// The tabs: how the games went, then what the referee decided in them a tab for each kind - the label
		// and which of $metrics it shows. The games are in all of them, to see how much each is about.
		$tabs = array(
			array(get_label('Games'), array()),
			array(get_label('Warnings'), array(0, 5)),
			array(get_label('Mod kills'), array(1, 2)),
			array(get_label('Bonus points'), array(4, 3)));
		$tab = isset($_REQUEST['tab']) ? (int)$_REQUEST['tab'] : 0;
		if ($tab < 0 || $tab >= count($tabs))
		{
			$tab = 0;
		}
		$tab_metrics = $tabs[$tab][1];

		// The order: sort is the column times two, plus one going up; by the games down unless asked.
		// The columns: 0 games, 1 tournaments, 2 the share of the town wins, then two for each of $metrics -
		// all of it and per game, then the town wins, the mafia wins and the ties. The ones a metric was not
		// entered for go last both ways.
		$orders = array(
			'COUNT(*)',
			'COUNT(DISTINCT g.tournament_id)',
			'SUM(IF(g.result = ' . GAME_RESULT_TOWN . ', 1, 0)) / NULLIF(SUM(IF(g.result IN (' . GAME_RESULT_TOWN . ', ' . GAME_RESULT_MAFIA . ', ' . GAME_RESULT_TIE . '), 1, 0)), 0)');
		foreach ($metrics as $metric)
		{
			list($label, $value, $games) = $metric;
			$orders[] = 'IF(MAX(s.' . $games . ') > 0, MAX(s.' . $value . '), NULL)';
			$orders[] = 'MAX(s.' . $value . ') / NULLIF(MAX(s.' . $games . '), 0)';
		}
		// and after them how many games the town won, the mafia won, ended in a tie
		$results_column = count($orders);
		foreach (array(GAME_RESULT_TOWN, GAME_RESULT_MAFIA, GAME_RESULT_TIE) as $result)
		{
			$orders[] = 'SUM(IF(g.result = ' . $result . ', 1, 0))';
		}
		$tab_columns = ($tab == 0) ?
			array_merge($tournaments ? array(0, 1, 2) : array(0, 2), array($results_column, $results_column + 1, $results_column + 2)) :
			array(0);
		foreach ($tab_metrics as $i)
		{
			$tab_columns[] = 3 + $i * 2;
			$tab_columns[] = 4 + $i * 2;
		}
		$sort = isset($_REQUEST['sort']) ? (int)$_REQUEST['sort'] : 0;
		$by = $sort >> 1;
		if ($sort < 0 || !in_array($by, $tab_columns))
		{
			$sort = $by = 0;
		}
		$order = ' ORDER BY ' . ($by > 0 ? $orders[$by] . ' IS NULL, ' . $orders[$by] . (($sort & 1) ? '' : ' DESC') . ', ' : '') .
			'COUNT(*)' . ($sort == 1 ? '' : ' DESC') . ', u.id DESC';

		// The referees in this order: $select - the columns, $joins_sql and $joins - what they need joined.
		// What they did to the players is joined only to be ordered by.
		$by_stats = ($by >= 3 && $by < $results_column);
		$list_query = function($select, $joins_sql, $joins, $limit) use ($from, $condition, $by_stats, $stats_columns, $order)
		{
			$query = new DbQuery($select . $from . $joins_sql, $joins);
			if ($by_stats)
			{
				$query->add(' LEFT OUTER JOIN (SELECT g.moderator_id, ' . $stats_columns . $from . ' JOIN players p ON p.game_id = g.id WHERE TRUE', $condition);
				$query->add(' GROUP BY g.moderator_id) s ON s.moderator_id = u.id');
			}
			$query->add(' WHERE TRUE', $condition);
			$query->add(' GROUP BY u.id' . $order . $limit);
			return $query;
		};

		// the page where the referee asked for is
		if (!is_null($this->referee))
		{
			list($games) = Db::record(get_label('user'), 'SELECT COUNT(*)' . $from . ' WHERE u.id = ?', $this->referee->id, $condition);
			if ($games > 0)
			{
				$position = 0;
				$query = $list_query('SELECT u.id', '', new SQL(), '');
				while (($row = $query->next()) && $row[0] != $this->referee->id)
				{
					++$position;
				}
				$_page = floor($position / PAGE_SIZE);
			}
			else
			{
				$this->no_referee_error($ccc_filter);
			}
		}

		list ($count) = Db::record(get_label('user'), 'SELECT COUNT(DISTINCT g.moderator_id)' . $from . ' WHERE TRUE', $condition);

		// The filters, the search and the count in a toolbar, as on ratings.php; the three-way filters
		// go on a line of their own under them.
		$labels = array('tournament' => get_label('tournament games'), 'rating' => get_label('rating games'), 'canceled' => get_label('canceled games'));
		$switches = array();
		foreach ($kinds as $kind)
		{
			$switches[] = $labels[$kind];
		}
		echo '<div class="toolbar">';
		if (!is_null($ccc_filter))
		{
			$ccc_filter->show(get_label('Filter [0] by club/city/country.', get_label('referees')));
		}
		echo '<div class="tb-dates">';
		show_date_filter();
		echo '</div><div class="field grow">' . PageBase::icon('search');
		show_user_input('page', is_null($this->referee) ? '' : $this->referee->name, '', get_label('Go to the page where a specific player is located.'));
		echo '</div><span class="count">' . get_label('[0] referees', number_format($count)) . '</span>';
		show_checkbox_filter($switches, $this->filter, 'filterChanged');
		echo '</div>';
		if ($count <= 0)
		{
			echo '<p class="empty">' . get_label('No games played.') . '</p>';
			return;
		}

		// the tabs: the filters stay, the order and the page start over - unless it was the referee looked for
		echo '<nav class="nm-tabs" aria-label="' . get_label('Referees') . '">';
		foreach ($tabs as $t => $tab_def)
		{
			$label = $tab_def[0];
			$params = $_GET;
			unset($params['sort'], $params['tab']);
			if (isset($params['page']) && (int)$params['page'] >= 0)
			{
				unset($params['page']);
			}
			if ($t > 0)
			{
				$params['tab'] = $t;
			}
			echo '<a href="?' . htmlspecialchars(http_build_query($params)) . '"' . ($t == $tab ? ' aria-current="page"' : '') . '>' . $label . '</a>';
		}
		echo '</nav>';
		show_pages_navigation(PAGE_SIZE, $count);

		if (is_null($player))
		{
			$user_pic = $this->user_pic;
			$player = array('', new SQL(), function($row, $extra) use ($user_pic)
			{
				list($id, $name, $icon) = $row;
				return card_avatar($user_pic, $id, $name, $icon, '');
			});
		}
		list($columns, $joins, $draw) = $player;

		// the referees of the page
		$referees = array();
		$query = $list_query(
			'SELECT u.id, nu.name, u.icon, COUNT(*), COUNT(DISTINCT g.tournament_id),' .
				' SUM(IF(g.result = ' . GAME_RESULT_TOWN . ', 1, 0)), SUM(IF(g.result = ' . GAME_RESULT_MAFIA . ', 1, 0)), SUM(IF(g.result = ' . GAME_RESULT_TIE . ', 1, 0)),' .
				' c.id, nc.name, c.icon' . $columns,
			' JOIN names nu ON nu.id = u.name_id AND (nu.langs & ' . $_lang . ') <> 0' .
				' LEFT OUTER JOIN clubs c ON c.id = u.club_id' .
				' LEFT OUTER JOIN names nc ON nc.id = c.name_id AND (nc.langs & ' . $_lang . ') <> 0',
			$joins, ' LIMIT ' . ($_page * PAGE_SIZE) . ',' . PAGE_SIZE);
		while ($row = $query->next())
		{
			$r = new stdClass();
			$r->row = $row;
			list($r->id, $r->name, $r->icon, $r->games, $r->tournaments, $r->town, $r->mafia, $r->ties, $r->club_id, $r->club_name, $r->club_icon) = $row;
			$r->extra = array_slice($row, 11);
			$r->warnings = $r->warning_games = $r->tech_fouls = $r->tech_foul_games = $r->kick_offs = $r->team_kick_offs = $r->death_games = $r->worst_moves = $r->bonus = 0;
			$referees[$r->id] = $r;
		}

		// what they did to the players
		if ($tab > 0 && count($referees) > 0)
		{
			$query = new DbQuery(
				'SELECT g.moderator_id, ' . $stats_columns .
				$from . ' JOIN players p ON p.game_id = g.id' .
				' WHERE g.moderator_id IN (' . implode(',', array_keys($referees)) . ')', $condition);
			$query->add(' GROUP BY g.moderator_id');
			while ($row = $query->next())
			{
				$r = $referees[$row[0]];
				list($id, $r->warnings, $r->warning_games, $r->tech_fouls, $r->tech_foul_games, $r->kick_offs, $r->team_kick_offs, $r->death_games, $r->worst_moves, $r->bonus) = $row;
			}
		}

		// The table of the v3 design, after ratings.php: the place, the referee with a round picture, the club,
		// and the columns of the tab - how the games ended as one bar, or the counts, each with the rate per
		// game it comes to next to it.
		echo '<div class="sheet"><table class="tbl mid th-wrap rf-tbl' . ($tab > 0 ? ' rf-dec' : '') . '">';
		echo '<thead><tr><th class="rk" scope="col">#</th>';
		echo '<th scope="col">' . get_label('Referee') . '</th>';
		echo '<th class="p2" scope="col">' . get_label('Club') . '</th>';
		if ($tab == 0)
		{
			if ($tournaments)
			{
				echo sort_header($sort, 1, 'num p3', get_label('Tournaments refereed'));
			}
			echo sort_header($sort, 0, 'num', get_label('Games refereed'));
			echo sort_header($sort, 2, 'rf-res-h', get_label('Who wins'));
			echo sort_header($sort, $results_column, 'num p3', get_label('Town wins'));
			echo sort_header($sort, $results_column + 1, 'num p3', get_label('Mafia wins'));
			echo sort_header($sort, $results_column + 2, 'num p3', get_label('Ties'));
		}
		else
		{
			echo sort_header($sort, 0, 'num p3', get_label('Games refereed'));
			foreach ($tab_metrics as $i)
			{
				echo sort_header($sort, 3 + $i * 2, 'num rf-total', $metrics[$i][0]);
				echo sort_header($sort, 4 + $i * 2, 'num rf-rate p3', get_label('per game'));
			}
		}
		echo '</tr></thead><tbody>';

		// All of one of $metrics and what it comes to per game where it was entered: nothing when it was not
		// entered, a dim zero when it was and there is none - so that the order by it reads. On a phone the column
		// per game is left out and what it says goes under all of it.
		$cells = function($r, $metric)
		{
			list($label, $value, $games, $decimals) = $metric;
			$value = $r->$value;
			$games = $r->$games;
			if ($games <= 0)
			{
				return '<td class="num rf-total"></td><td class="num rf-rate p3"></td>';
			}
			$title = ' title="' . get_label('Counted in [0] games.', number_format($games)) . '"';
			if ($value == 0)
			{
				return '<td class="num rf-total dim"' . $title . '>0</td><td class="num rf-rate dim p3"' . $title . '>0</td>';
			}
			$rate = $value / $games;
			$rate = abs($rate) < 0.005 ? ($rate < 0 ? '&gt;-0.01' : '&lt;0.01') : number_format($rate, 2);
			return
				'<td class="num rf-total"' . $title . '>' . number_format($value, $decimals) . '<small class="rf-pg">' . $rate . ' ' . get_label('per game') . '</small></td>' .
				'<td class="num rf-rate p3"' . $title . '>' . $rate . '</td>';
		};

		$club_pic = new Picture(CLUB_PICTURE);
		$number = $_page * PAGE_SIZE;
		$referee_id = is_null($this->referee) ? 0 : $this->referee->id;
		foreach ($referees as $r)
		{
			++$number;
			echo '<tr' . ($r->id == $referee_id ? ' class="me"' : '') . '>';
			// the medals are for the most games; in another order the place is only a place
			echo '<td class="rk"><span class="medal' . ($sort == 0 && $number <= 3 ? ' m' . $number : '') . '">' . $number . '</span></td>';
			echo '<td><a class="who" href="user_games.php?id=' . $r->id . '&moder=1&bck=1">' . $draw($r->row, $r->extra) . '<span class="who-txt"><span class="who-name">' . $r->name . '</span></span></a></td>';
			echo '<td class="p2">' . card_club($club_pic, $r->club_id, $r->club_name, $r->club_icon) . '</td>';
			if ($tab > 0)
			{
				echo '<td class="num strong p3">' . number_format($r->games) . '</td>';
				foreach ($tab_metrics as $i)
				{
					echo $cells($r, $metrics[$i]);
				}
				echo '</tr>';
				continue;
			}

			if ($tournaments)
			{
				echo '<td class="num p3">' . ($r->tournaments > 0 ? $r->tournaments : '') . '</td>';
			}
			echo '<td class="num strong">' . number_format($r->games) . '</td>';

			// how the games ended: the town red, the mafia black, the ties grey
			$ended = $r->town + $r->mafia + $r->ties;
			echo '<td class="rf-res-c">';
			if ($ended > 0)
			{
				$parts = array(array('rf-town', $r->town, get_label('Town wins')), array('rf-maf', $r->mafia, get_label('Mafia wins')), array('rf-tie', $r->ties, get_label('Ties')));
				$title = array();
				echo '<span class="rf-res">';
				foreach ($parts as $part)
				{
					list($class, $n, $label) = $part;
					if ($n > 0)
					{
						echo '<i class="' . $class . '" style="flex:' . $n . '"></i>';
						$title[] = $label . ': ' . $n . ' (' . number_format($n * 100.0 / $ended, 1) . '%)';
					}
				}
				echo '</span><small class="rf-res-n" title="' . implode('; ', $title) . '"><b>' . number_format($r->town * 100.0 / $ended, 0) . '%</b> · <span class="rf-maf-n">' . number_format($r->mafia * 100.0 / $ended, 0) . '%</span>';
				if ($r->ties > 0)
				{
					// a tie or two in a thousand games is still a piece of the bar: it says so rather than 0%
					$ties = $r->ties * 100.0 / $ended;
					echo ' · <span class="rf-tie-n">' . ($ties < 0.5 ? '&lt;1' : number_format($ties, 0)) . '%</span>';
				}
				echo '</small>';
			}
			echo '</td>';

			// and the same in numbers - on a phone the bar is enough
			foreach (array($r->town, $r->mafia, $r->ties) as $n)
			{
				echo '<td class="num p3' . ($n == 0 ? ' dim' : '') . '">' . number_format($n) . '</td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table></div>';
		show_pages_navigation(PAGE_SIZE, $count);
	}

	private function no_referee_error($ccc_filter)
	{
		global $_profile;

		$member = true;
		$ccc_value = is_null($ccc_filter) ? NULL : $ccc_filter->get_value();
		if ($ccc_value != NULL)
		{
			$id = $ccc_filter->get_id();
			switch ($ccc_filter->get_type())
			{
			case CCCF_CLUB:
				if ($id == 0)
				{
					$member = ($_profile != NULL && isset($_profile->clubs[$this->referee->club_id]));
				}
				else
				{
					$member = ($id == $this->referee->club_id);
				}
				break;
			case CCCF_CITY:
				$member = ($id == $this->referee->city_id);
				break;
			case CCCF_COUNTRY:
				$member = ($id == $this->referee->country_id);
				break;
			}
		}

		if (!$member)
		{
			$this->errorMessage(get_label('[0] is not from [1].', $this->referee->name, $ccc_value));
		}
		else
		{
			$this->errorMessage(get_label('[0] refereed no games.', $this->referee->name));
		}
	}
}

?>
