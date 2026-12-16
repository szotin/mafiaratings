<?php

require_once 'include/series.php';
require_once 'include/club.php';
require_once 'include/user.php';
require_once 'include/scoring.php';
require_once 'include/tournament.php';
require_once 'include/gaining.php';
require_once 'include/checkbox_filter.php';
require_once 'include/pages.php';
require_once 'include/player_stats_view.php';

define('PAGE_SIZE', GAMES_PAGE_SIZE);

define('VIEW_TOURNAMENTS', 0);
define('VIEW_GAMES', 1);
define('VIEW_STATS', 2);
define('VIEW_COUNT', 3);

define('FLAG_FILTER_VIDEO', 0x0001);
define('FLAG_FILTER_NO_VIDEO', 0x0002);
define('FLAG_FILTER_RATING', 0x0004);
define('FLAG_FILTER_NO_RATING', 0x0008);
define('FLAG_FILTER_CANCELED', 0x0010);
define('FLAG_FILTER_NO_CANCELED', 0x0020);

define('FLAG_FILTER_DEFAULT', FLAG_FILTER_RATING | FLAG_FILTER_NO_CANCELED);

define('TYPE_TOURNAMENT', 0);
define('TYPE_SERIES', 1);
define('TYPE_EXTRA_POINTS', 2);

function compare_tournaments($tournament1, $tournament2)
{
	$ends1 = $tournament1->time + $tournament1->duration;
	$ends2 = $tournament2->time + $tournament2->duration;
	if ($ends1 != $ends2)
	{
		return $ends2 - $ends1;
	}
	if ($tournament1->time != $tournament2->time)
	{
		return $tournament2->time - $tournament1->time;
	}
	if ($tournament1->type != $tournament2->type)
	{
		return $tournament2->type - $tournament1->type;
	}
	return $tournament2->id - $tournament1->id;
}

class Page extends SeriesPageBase
{
	protected function prepare()
	{
		global $_page, $_lang;
		
		parent::prepare();
		
		$this->view = VIEW_TOURNAMENTS;
		if (isset($_REQUEST['view']))
		{
			$this->view = (int)$_REQUEST['view'];
			if ($this->view < 0 || $this->view >= VIEW_COUNT)
			{
				$this->view = VIEW_TOURNAMENTS;
			}
		}
		
		if (isset($_REQUEST['gaining_id']))
		{
			$this->gaining_id = (int)$_REQUEST['gaining_id'];
			if (isset($_REQUEST['gaining_version']))
			{
				$this->gaining_version = (int)$_REQUEST['gaining_version'];
				list($this->gaining) =  Db::record(get_label('gaining system'), 'SELECT gaining FROM gaining_versions WHERE gaining_id = ? AND version = ?', $this->gaining_id, $this->gaining_version);
			}
			else
			{
				list($this->gaining, $this->gaining_version) = Db::record(get_label('gaining'), 'SELECT gaining, version FROM gaining_versions WHERE gaining_id = ? ORDER BY version DESC LIMIT 1', $this->gaining_id);
			}
		}
		else
		{
			list($this->gaining) =  Db::record(get_label('gaining'), 'SELECT gaining FROM gaining_versions WHERE gaining_id = ? AND version = ?', $this->gaining_id, $this->gaining_version);
		}
		// A system picked to look at counts here for this series all the same.
		$this->gaining = set_gaining_series_type(json_decode($this->gaining), $this->type);
		
		$this->user_id = 0;
		if (!isset($_REQUEST['user_id']))
		{
			throw new Exc(get_label('Unknown [0]', get_label('user')));
		}
		$this->user_id = (int)$_REQUEST['user_id'];
		list($this->user_name, $this->user_icon) = Db::record(get_label('user'), 'SELECT nu.name, u.icon FROM users u JOIN names nu ON nu.id = u.name_id AND (nu.langs & '.$_lang.') <> 0 WHERE u.id = ?', $this->user_id);
		
		$this->player_pic = new Picture(USER_PICTURE);
		$this->player_pic->set($this->user_id, $this->user_name, 0, $this->user_icon);
		
		// Which stage of the series this breakdown is of. Inside a stage the points add up and
		// between stages they do not, so one stage at a time is the only breakdown that adds up
		// to a number the series actually uses. It opens on the stage that decided this player's
		// place - see series_places.stage.
		$this->player_stage = SERIES_STAGE_BASE;
		$query = new DbQuery('SELECT stage FROM series_places WHERE series_id = ? AND user_id = ? AND cut_stages = 0', $this->id, $this->user_id);
		if ($row = $query->next())
		{
			list($this->player_stage) = $row;
			$this->player_stage = series_stage($this->stages, $this->player_stage);
		}
		$this->stage = isset($_REQUEST['stage']) ? series_stage($this->stages, $_REQUEST['stage']) : $this->player_stage;
	}
	
	protected function show_body()
	{
		echo '<p><table class="transp" width="100%">';
		echo '<tr><td align="right">';
		echo get_label('Select a player') . ': ';
		show_user_input('user_name', '', 'must&series=' . $this->id, get_label('Select a player'), 'selectPlayer');
		echo '</td></tr></table></p>';
		
		echo '<div class="tab">';
		echo '<button ' . ($this->view == VIEW_TOURNAMENTS ? 'class="active" ' : '') . 'onclick="goTo({view:' . VIEW_TOURNAMENTS . ',page:undefined})">' . get_label('Tournaments') . '</button>';
		echo '<button ' . ($this->view == VIEW_GAMES ? 'class="active" ' : '') . 'onclick="goTo({view:' . VIEW_GAMES . ',page:undefined})">' . get_label('Games') . '</button>';
		echo '<button ' . ($this->view == VIEW_STATS ? 'class="active" ' : '') . 'onclick="goTo({view:' . VIEW_STATS . ',page:undefined})">' . get_label('Stats') . '</button>';
		echo '</div>';

		switch ($this->view)
		{
			case VIEW_TOURNAMENTS:
				$this->show_tournaments();
				break;
			case VIEW_GAMES:
				$this->show_games();
				break;
			case VIEW_STATS:
				$this->show_stats();
				break;
		}
	}
	
	private function show_tournaments()
	{
		global $_lang;
		
		$default_timezone = get_timezone();
		
		if ($this->stages > 1)
		{
			echo '<div class="tab">';
			foreach (get_series_stages($this->type, $this->stages) as $s => $stage_name)
			{
				echo '<button ' . ($this->stage == $s ? 'class="active" ' : '') . 'onclick="goTo({stage:' . $s . ',page:undefined})">' . $stage_name . '</button>';
			}
			echo '</div>';
		}
		
		echo '<p><table class="bordered light" width="100%">';
		echo '<tr class="th darker" align="center"><td colspan="3">';
		echo '<table class="transp" width="100%"><tr><td width="72">';
		echo '<a href="user_info.php?bck=1&id=' . $this->user_id . '">';
		$this->player_pic->show(ICONS_DIR, false, 64);
		echo '</a>';
		echo '</td><td>' . $this->user_name . '</td></tr>';
		echo '</table>';
		echo '</td>';

		echo '<td width="80">' . get_label('Place') . '</td>';
		echo '<td width="80">' . get_label('Points') . '</td>';
		echo '<td width="80">' . get_label('Players participated') . '</td>';
		echo '</tr>';
		
		$tournament_pic = new Picture(TOURNAMENT_PICTURE);
		$club_pic = new Picture(CLUB_PICTURE);
		
		$delim = '';
		$cs_tournaments = '';
		$tournaments = array();
		$query = new DbQuery(
			'SELECT t.id, nt.name, t.flags, t.icon, c.id, nc.name, c.flags, c.icon, s.stars, s.flags, p.place, n.name, t.start_time, t.duration, ct.timezone, COUNT(p1.user_id), p.main_points + p.bonus_points + p.shot_points, t.rating_sum, t.rating_sum_20, t.traveling_distance, t.guest_coeff'.
			' FROM tournament_places p'.
			' JOIN tournaments t ON t.id = p.tournament_id'.
			' JOIN names nt ON nt.id = t.name_id AND (nt.langs & '.$_lang.') <> 0'.
			' JOIN tournament_places p1 ON p1.tournament_id = t.id'.
			' JOIN series_tournaments s ON s.tournament_id = t.id AND s.series_id = ?'.
			' JOIN clubs c ON c.id = t.club_id'.
			' JOIN names nc ON nc.id = c.name_id AND (nc.langs & '.$_lang.') <> 0'.
			' JOIN addresses a ON a.id = t.address_id'.
			' JOIN cities ct ON ct.id = a.city_id'.
			' JOIN names n ON n.id = ct.name_id AND (n.langs & '.$_lang.') <> 0'.
			' WHERE p.user_id = ? AND s.stage = ?'.
			' GROUP BY t.id', $this->id, $this->user_id, $this->stage);
		while ($row = $query->next())
		{
			$tournament = new stdClass();
			list(
				$tournament->id, $tournament->name, $tournament->flags, $tournament->icon, $tournament->club_id, $tournament->club_name, $tournament->club_flags, $tournament->club_icon, 
				$tournament->stars, $tournament->series_tournament_flags, $tournament->place, $tournament->city_name, $tournament->time, $tournament->duration, $tournament->timezone, 
				$tournament->players_count, $tournament->points, $tournament->rating_sum, $tournament->rating_sum20, $tournament->trav_dist, $tournament->guest_coef) = $row;
			$tournament->exclude = (($tournament->series_tournament_flags & SERIES_TOURNAMENT_FLAG_NOT_PAYED) != 0);
			$tournament->score = get_gaining_points($tournament->id, $this->gaining, $tournament->stars, $tournament->place, $tournament->points, $tournament->players_count, $tournament->rating_sum, $tournament->rating_sum20, $tournament->trav_dist, $tournament->guest_coef, false);
			$tournament->type = TYPE_TOURNAMENT;
			$tournaments[] = $tournament;
			$cs_tournaments .= $delim . $tournament->id;
			$delim = ',';
		}

		// A subseries has no stage of its own - series_series says nothing about stages - so it
		// counts in the base stage and is listed only when that is the stage on screen. The list of
		// them is still declared here: the query that looks up what other series they belong to
		// reads it either way.
		$cs_child_series = '';
		if ($this->stage == SERIES_STAGE_BASE)
		{
			$delim = '';
			$query = new DbQuery(
				'SELECT s.id, ns.name, s.flags, s.icon, ' . series_owner_fields() . ', ss.stars, ss.flags, p.place, s.start_time, s.duration, COUNT(p1.user_id), p.score,'.
				' s.rating_sum, s.rating_sum_20, s.traveling_distance, s.guest_coeff'.
				' FROM series_places p'.
				' JOIN series s ON s.id = p.series_id'.
				' JOIN names ns ON ns.id = s.name_id AND (ns.langs & '.$_lang.') <> 0'.
				' JOIN series_places p1 ON p1.series_id = s.id AND p1.cut_stages = 0'.
				' JOIN series_series ss ON ss.child_id = s.id AND ss.parent_id = ?'.
				series_owner_join() .
				' WHERE p.user_id = ? AND p.cut_stages = 0 AND (s.flags & ' . SERIES_FLAG_FINISHED . ') <> 0'.
				' GROUP BY s.id', $this->id, $this->user_id);
			while ($row = $query->next())
			{
				$c_series = new stdClass();
				list(
					$c_series->id, $c_series->name, $c_series->flags, $c_series->icon,
					$league_id, $league_name, $league_flags, $league_icon, $club_id, $club_name, $club_flags, $club_icon,
					$c_series->stars, $c_series->series_series_flags, $c_series->place, $c_series->time, $c_series->duration,
					$c_series->players_count, $c_series->points,
					$c_series->rating_sum, $c_series->rating_sum20, $c_series->trav_dist, $c_series->guest_coef) = $row;
				$c_series->owner = SeriesOwner::from_row($league_id, $league_name, $league_flags, $league_icon, $club_id, $club_name, $club_flags, $club_icon);
				$c_series->exclude = (($c_series->series_series_flags & SERIES_SERIES_FLAG_NOT_PAYED) != 0);
				// Measured by its own strength of field, exactly as the tournament above it is -
				// the four numbers the recount left on the subseries. Passing zeros here made a
				// five-star subseries pay the least a five-star competition can pay.
				$c_series->score = get_gaining_points($c_series->id, $this->gaining, $c_series->stars, $c_series->place, $c_series->points, $c_series->players_count,
					$c_series->rating_sum, $c_series->rating_sum20, $c_series->trav_dist, $c_series->guest_coef, true);
				$c_series->type = TYPE_SERIES;
				$c_series->timezone = $default_timezone;
				$tournaments[] = $c_series;
				$cs_child_series .= $delim . $c_series->id;
				$delim = ',';
			}
			
		}
		
		// Extra points are not a competition of the series, but they do belong to a stage of it -
		// the one whoever gave them said - so they are listed with the rest of that stage.
		$query = new DbQuery(
			'SELECT time, reason, points FROM series_extra_points WHERE series_id = ? AND user_id = ? AND stage = ?', $this->id, $this->user_id, $this->stage);
		while ($row = $query->next())
		{
			$c_points = new stdClass();
			list($c_points->time, $c_points->name, $c_points->score) = $row;
			// Zero rather than empty: extra points happen at a moment rather than over a period,
			// but the duration goes into arithmetic when the list is sorted, and an empty string
			// there is a warning on every page that has any.
			$c_points->duration = 0;
			$c_points->players_count = '';
			$c_points->stars = 0;
			$c_points->place = '';
			$c_points->exclude = false;
			$c_points->type = TYPE_EXTRA_POINTS;
			$c_points->timezone = $default_timezone;
			$tournaments[] = $c_points;
		}
		
		usort($tournaments, 'compare_tournaments');

		if (isset($this->gaining->maxTournaments))
		{
			if ($this->gaining->maxTournaments <= 0)
			{
				foreach ($tournaments as $tournament)
				{
					$tournament->exclude = true;
				}
				foreach ($child_series as $c_series)
				{
					$c_series->exclude = true;
				}
			}
			else if (count($tournaments) > $this->gaining->maxTournaments)
			{
				$counted = array();
				$min_score = $tournaments[0]->score;
				$min_index = 0;
				$counted[] = $tournaments[0];
				for ($i = 1; $i < count($tournaments); ++$i)
				{
					$tournament = $tournaments[$i];
					if ($tournament->exclude)
					{
						continue;
					}
					else if (count($counted) >= $this->gaining->maxTournaments)
					{
						break;
					}
					
					if ($tournament->score < $counted[$min_index]->score)
					{
						$min_score = $tournament->score;
						$min_index = $i;
					}
					$counted[] = $tournament;
				}
				
				for (; $i < count($tournaments); ++$i)
				{
					$tournament = $tournaments[$i];
					if ($tournament->exclude)
					{
						continue;
					}
					
					// $sep = '';
					// foreach ($counted as $c)
					// {
						// echo $sep . $c->score;
						// $sep = ', ';
					// }
					// echo '<br>';
					
					if ($min_index < 0)
					{
						$min_score = $counted[0]->score;
						$min_index = 0;
						for ($j = 1; $j < count($counted); ++$j)
						{
							if ($counted[$j]->score < $min_score)
							{
								$min_score = $counted[$j]->score;
								$min_index = $j;
							}
						}
					}
					
					if ($tournament->score > $min_score)
					{
						$counted[$min_index]->exclude = true;
						$counted[$min_index] = $tournament;
						$min_index = -1;
						$min_score = 0;
					}
					else
					{
						$tournament->exclude = true;
					}
				}
				// $sep = '';
				// foreach ($counted as $c)
				// {
					// echo $sep . $c->score;
					// $sep = ', ';
				// }
				// echo '<br>';
			}
		}
		
		// Get other series
		if ($cs_tournaments != '')
		{
			$query = new DbQuery(
				'SELECT st.tournament_id, st.stars, s.id, ns.name, s.flags, s.icon, ' . series_owner_fields() .
				' FROM series_tournaments st' .
				' JOIN series s ON s.id = st.series_id' .
				' JOIN names ns ON ns.id = s.name_id AND (ns.langs & '.$_lang.') <> 0' .
				' JOIN tournaments t ON t.id = st.tournament_id' .
				series_owner_join() .
				' WHERE st.tournament_id IN (' . $cs_tournaments . ') ORDER BY t.start_time + t.duration DESC, t.start_time DESC, t.id DESC');
			$current_tournament = 0;
			while ($row = $query->next())
			{
				list ($tournament_id, $stars, $series_id, $series_name, $series_flags, $series_icon, $league_id, $league_name, $league_flags, $league_icon, $club_id, $club_name, $club_flags, $club_icon) = $row;
				for (; $current_tournament < count($tournaments); ++$current_tournament)
				{
					$t = $tournaments[$current_tournament];
					if ($t->type == TYPE_TOURNAMENT && $t->id == $tournament_id)
					{
						break;
					}
				}
				if ($current_tournament < count($tournaments))
				{
					if ($series_id != $this->id)
					{
						$series = new stdClass();
						$series->stars = $stars;
						$series->id = $series_id;
						$series->name = $series_name;
						$series->flags = $series_flags;
						$series->icon = $series_icon;
						$series->owner = SeriesOwner::from_row($league_id, $league_name, $league_flags, $league_icon, $club_id, $club_name, $club_flags, $club_icon);
						$tournaments[$current_tournament]->series[] = $series;
					}
				}
			}
		}
		
		if ($cs_child_series != '')
		{
			$query = new DbQuery(
				'SELECT ss.child_id, ss.stars, s.id, ns.name, s.flags, s.icon, ' . series_owner_fields() .
				' FROM series_series ss' .
				' JOIN series s ON s.id = ss.parent_id' .
				' JOIN names ns ON ns.id = s.name_id AND (ns.langs & '.$_lang.') <> 0' .
				' JOIN series c ON c.id = ss.child_id' .
				series_owner_join() .
				' WHERE ss.child_id IN (' . $cs_child_series . ') ORDER BY c.start_time + c.duration DESC, c.start_time DESC, c.id DESC');
			$current_tournament = 0;
			while ($row = $query->next())
			{
				list ($tournament_id, $stars, $series_id, $series_name, $series_flags, $series_icon, $league_id, $league_name, $league_flags, $league_icon, $club_id, $club_name, $club_flags, $club_icon) = $row;
				for (; $current_tournament < count($tournaments); ++$current_tournament)
				{
					$t = $tournaments[$current_tournament];
					if ($t->type == TYPE_SERIES && $t->id == $tournament_id)
					{
						break;
					}
				}
				if ($current_tournament < count($tournaments))
				{
					if ($series_id != $this->id)
					{
						$series = new stdClass();
						$series->stars = $stars;
						$series->id = $series_id;
						$series->name = $series_name;
						$series->flags = $series_flags;
						$series->icon = $series_icon;
						$series->owner = SeriesOwner::from_row($league_id, $league_name, $league_flags, $league_icon, $club_id, $club_name, $club_flags, $club_icon);
						$tournaments[$current_tournament]->series[] = $series;
					}
				}
			}
		}
		
		$series_pic = new SeriesPicture();
		$sum = 0;
		$num = 0;
		foreach ($tournaments as $tournament)
		{
			echo '<tr align="center">';
			echo '<td width="30"><b>'.++$num.'</b></td>';
			echo '<td><table width="100%" class="transp"><tr><td width="58">';
			switch ($tournament->type)
			{
				case TYPE_TOURNAMENT:
					$link_beg = '<a href="tournament_player.php?user_id=' . $this->user_id . '&id=' . $tournament->id . '&bck=1">';
					$link_end = '</a>';
					echo $link_beg;
					$tournament_pic->set($tournament->id, $tournament->name, $tournament->flags, $tournament->icon);
					$tournament_pic->show(ICONS_DIR, true, 50, 50, NULL, ($tournament->series_tournament_flags & SERIES_TOURNAMENT_FLAG_NOT_PAYED) ? 'not_payed.png' : NULL);
					echo $link_end;
					break;
				case TYPE_SERIES:
					$link_beg = '<a href="series_player.php?user_id=' . $this->user_id . '&id=' . $tournament->id . '&bck=1">';
					$link_end = '</a>';
					echo $link_beg;
					$series_pic->set($tournament->id, $tournament->name, $tournament->flags, $tournament->icon, $tournament->owner)
						->show(ICONS_DIR, true, 50, 50, NULL, ($tournament->series_series_flags & SERIES_SERIES_FLAG_NOT_PAYED) ? 'not_payed.png' : NULL);
					echo $link_end;
					break;
				case TYPE_EXTRA_POINTS:
					$link_beg = '';
					$link_end = '';
					echo '<img src="images/transp.png" width="50">';
					break;
			}
			echo '</td><td>' . $link_beg . $tournament->name . $link_end;
			echo '<br><font style="color:#B8860B; font-size:20px;">' . tournament_stars_str($tournament->stars) . '</font></td>';
			if (isset($tournament->series))
			{
				foreach ($tournament->series as $series)
				{
					echo '<td width="36" align="center" valign="center">';
					echo '<font style="color:#B8860B; font-size:14px;">' . tournament_stars_str($series->stars) . '</font>';
					echo '<br><a href="series_standings.php?bck=1&id=' . $series->id . '">';
					$series_pic->set($series->id, $series->name, $series->flags, $series->icon, $series->owner)->show(ICONS_DIR, false, 32);
					echo '</a></td>';
				}
			}
			echo '</tr></table></td>';
			
			echo '<td width="160" valign="center" class="dark">';
			echo '<table width="100%" class="transp"><tr>';
			echo '<td width="60" align="center" valign="center">';
			switch ($tournament->type)
			{
				case TYPE_TOURNAMENT:
					$club_pic->set($tournament->club_id, $tournament->club_name, $tournament->club_flags, $tournament->club_icon);
					$club_pic->show(ICONS_DIR, false, 40);
					break;
				case TYPE_SERIES:
					$tournament->owner->picture()->show(ICONS_DIR, false, 40);
					break;
				case TYPE_EXTRA_POINTS:
					break;
			}
			echo '</td>';
			echo '<td>';
			if ($tournament->type == TYPE_TOURNAMENT)
			{
				echo '<b>' . $tournament->city_name  . '</b><br>';
			}
			echo format_date_period($tournament->time, $tournament->duration, $tournament->timezone) . '</td>';
			echo '</tr></table></td>';
			
			// The table of the points of this very competition, this player's place in it marked - see
			// form/gaining_show.php. Extra points are no competition and open it on the latest one.
			switch ($tournament->type)
			{
				case TYPE_TOURNAMENT:
					$code = 't' . $tournament->id;
					break;
				case TYPE_SERIES:
					$code = 's' . $tournament->id;
					break;
				default:
					$code = '';
					break;
			}
			echo '<td><a href="javascript:showGaining(\'' . $code . '\', ' . (int)$tournament->players_count . ', ' . (float)$tournament->stars . ', ' . (int)$tournament->place . ')">';
			if ($tournament->place > 0 && $tournament->place < 4)
			{
				echo '<img src="images/' . $tournament->place . '-place.png" width="48" title="' . get_label('[0] place', $tournament->place) . '">';
			}
			else if ($tournament->place < 11)
			{
				if ($tournament->exclude)
				{
					echo '<b><font color="#808080">' . $tournament->place . '</font></b>';
				}
				else
				{
					echo '<b>' . $tournament->place . '</b>';
				}
			}
			else if ($tournament->exclude)
			{
				echo '<font color="#808080">' . $tournament->place . '</font>';
			}
			else
			{
				echo $tournament->place;
			}
			echo '</a></td>';
			if ($tournament->exclude)
			{
				echo '<td class="dark"><font color="#808080">' . format_score($tournament->score) . '</font></td>';
				echo '<td><font color="#808080">' . $tournament->players_count . '</font></td>';
			}
			else
			{
				echo '<td class="dark"><b>' . format_score($tournament->score) . '<b></td>';
				echo '<td>' . $tournament->players_count . '</td>';
				$sum += $tournament->score;
			}
			echo '</tr>';
		}
		echo '<tr class="darker" style="height:50px;"><td colspan="4"><b>' . get_label('Total') . ':</b></td><td align="center"><b>' . format_score($sum) . '</b></td><td></td></tr>';
		echo '</table></p>';
	}
	
	private function show_games()
	{
		global $_page, $_lang;
		
		$roles = 0;
		if (isset($_REQUEST['roles']))
		{
			$roles = (int)$_REQUEST['roles'];
		}

		$filter = FLAG_FILTER_DEFAULT;
		if (isset($_REQUEST['filter']))
		{
			$filter = (int)$_REQUEST['filter'];
		}
		
		$result_filter = 0;
		if (isset($_REQUEST['result']))
		{
			$result_filter = (int)$_REQUEST['result'];
			if ($result_filter < 0 || $result_filter > 5)
			{
				$result_filter = 0;
			}
		}
		
		$club_pic = new Picture(CLUB_PICTURE);
		$tournament_pic = new Picture(TOURNAMENT_PICTURE);
		
		echo '<p><select id="result" onChange="filterChanged()">';
		show_option(0, $result_filter, get_label('All games'));
		show_option(1, $result_filter, get_label('Town wins'));
		show_option(2, $result_filter, get_label('Mafia wins'));
		show_option(3, $result_filter, get_label('Ties'));
		show_option(4, $result_filter, get_label('[0] wins', $this->user_name));
		show_option(5, $result_filter, get_label('[0] losses', $this->user_name));
		echo '</select> ';
		show_roles_select($roles, 'rolesChanged()', get_label('Games where [0] was in a specific role.', $this->user_name), ROLE_NAME_FLAG_SINGLE);
		show_checkbox_filter(array(get_label('with video'), get_label('rating games'), get_label('canceled games')), $filter, 'filterChanged');
		echo '</p>';
		
		$condition = new SQL();
		if ($filter & FLAG_FILTER_VIDEO)
		{
			$condition->add(' AND g.video_id IS NOT NULL');
		}
		if ($filter & FLAG_FILTER_NO_VIDEO)
		{
			$condition->add(' AND g.video_id IS NULL');
		}
		if ($filter & FLAG_FILTER_RATING)
		{
			$condition->add(' AND (g.flags & '.GAME_FLAG_RATING.') <> 0');
		}
		if ($filter & FLAG_FILTER_NO_RATING)
		{
			$condition->add(' AND (g.flags & '.GAME_FLAG_RATING.') = 0');
		}
		if ($filter & FLAG_FILTER_CANCELED)
		{
			$condition->add(' AND (g.flags & '.GAME_FLAG_CANCELED.') <> 0');
		}
		if ($filter & FLAG_FILTER_NO_CANCELED)
		{
			$condition->add(' AND (g.flags & '.GAME_FLAG_CANCELED.') = 0');
		}
		
		$condition->add(get_roles_condition($roles));
		switch ($result_filter)
		{
			case 1:
				$condition->add(' AND g.result = '.GAME_RESULT_TOWN);
				break;
			case 2:
				$condition->add(' AND g.result = '.GAME_RESULT_MAFIA);
				break;
			case 3:
				$condition->add(' AND g.result = '.GAME_RESULT_TIE);
				break;
			case 4:
				$condition->add(' AND p.won > 0');
				break;
			case 5:
				$condition->add(' AND p.won = 0');
				break;
		}
		
		$subseries_csv = get_subseries_csv($this->id);
		
		list ($count) = Db::record(get_label('player'), 
			'SELECT count(*) FROM players p'.
			' JOIN games g ON g.id = p.game_id'.
			' JOIN series_tournaments s ON s.tournament_id = g.tournament_id'.
			' WHERE p.user_id = ? AND s.series_id IN (' . $subseries_csv . ')', $this->user_id, $condition);
		show_pages_navigation(PAGE_SIZE, $count);
		echo '<table class="bordered light" width="100%">';
		echo '<tr class="th darker" align="center"><td>';
		echo '<table class="transp" width="100%"><tr><td width="72">';
		echo '<a href="user_info.php?bck=1&id=' . $this->user_id . '">';
		$this->player_pic->show(ICONS_DIR, false, 64);
		echo '</a>';
		echo '</td><td>' . $this->user_name . '</td></tr>';
		echo '</table>';
		echo '</td><td width="48">'.get_label('Club').'</td><td width="240">'.get_label('Tournament').'</td><td width="48">'.get_label('Role').'</td><td width="48">'.get_label('Result').'</td><td width="100">'.get_label('Rating').'</td></tr>';
		
		$query = new DbQuery(
			'SELECT g.id, c.id, nc.name, c.flags, c.icon, ct.timezone, m.id, nm.name, m.flags, g.start_time, g.end_time - g.start_time, g.result, g.flags, p.role, p.rating_before, p.rating_earned, g.video_id, e.id, ne.name, e.flags, t.id, nt.name, t.flags, t.icon, a.id, na.name, a.flags, g.table_num, g.game_num FROM players p' .
			' JOIN games g ON g.id = p.game_id' .
			' JOIN clubs c ON c.id = g.club_id' .
			' JOIN names nc ON nc.id = c.name_id AND (nc.langs & '.$_lang.') <> 0' .
			' JOIN events e ON e.id = g.event_id' .
			' JOIN names ne ON ne.id = e.name_id AND (ne.langs & '.$_lang.') <> 0' .
			' JOIN tournaments t ON t.id = g.tournament_id' .
			' JOIN names nt ON nt.id = t.name_id AND (nt.langs & '.$_lang.') <> 0' .
			' JOIN series_tournaments s ON s.tournament_id = g.tournament_id' .
			' JOIN addresses a ON a.id = e.address_id' .
			' JOIN names na ON na.id = a.name_id AND (na.langs & '.$_lang.') <> 0' .
			' LEFT OUTER JOIN users m ON m.id = g.moderator_id' .
			' LEFT OUTER JOIN names nm ON nm.id = m.name_id AND (nm.langs & '.$_lang.') <> 0'.
			' JOIN cities ct ON ct.id = a.city_id' .
			' WHERE p.user_id = ? AND s.series_id IN (' . $subseries_csv . ')', 
			$this->user_id, $condition);
		$query->add(' ORDER BY g.end_time DESC, g.id DESC LIMIT ' . ($_page * PAGE_SIZE) . ',' . PAGE_SIZE);
		while ($row = $query->next())
		{
			list (
				$game_id, $club_id, $club_name, $club_flags, $club_icon, $timezone, $moder_id, $moder_name, $moder_flags, $start, $duration,
				$game_result, $flags, $role, $rating_before, $rating_earned, $video_id, $event_id, $event_name, $event_flags, $tournament_id, $tournament_name, $tournament_flags, $tournament_icon, $address_id, $address_name, $address_flags, $table_num, $game_num) = $row;
		
			echo '<tr align="center"';
			if (($flags & (GAME_FLAG_COUNTED | GAME_FLAG_CANCELED)) != GAME_FLAG_COUNTED)
			{
				echo ' class="dark"';
			}
			echo '>';
		
			echo '<td align="left" style="padding-left:12px;">';
			if ($video_id != NULL)
			{
				echo '<table class="transp" width="100%"><tr><td>';
			}
			echo '<a href="view_game.php?id=' . $game_id . '&user_id=' . $this->user_id . '&bck=1"><b>';
			if (is_null($game_num))
			{
				echo get_label('Game #[0]', $game_id);
			}
			else if (is_null($table_num))
			{
				echo get_label('Game [0]', $game_num);
			}
			else
			{
				echo get_label('Table [0], Game [1]', $table_num, $game_num);
			}
			echo '</b><br>' . $event_name;
			echo '<br>' . format_date($start, $timezone, true) . '</a>';
			if ($video_id != NULL)
			{
				echo '</td><td align="right"><a href="javascript:mr.watchGameVideo(' . $game_id . ')" title="' . get_label('Watch game [0] video', $game_id) . '"><img src="images/video.png" width="40" height="40"></a>';
				echo '</td></tr></table>';
			}
			echo '</td>';
			
			echo '<td>';
			$club_pic->
				set($club_id, $club_name, $club_flags, $club_icon);
			$club_pic->show(ICONS_DIR, true, 48);
			echo '</td>';
			
			echo '<td class="dark">';
			$tournament_pic->
				set($tournament_id, $tournament_name, $tournament_flags, $tournament_icon);
			echo '<table class="transp" width="100%"><tr><td width="56">';
			$tournament_pic->show(ICONS_DIR, true, 48);
			echo '</td><td>' . $tournament_name . ': ' . $event_name . '</td></tr></table>';
			echo '</td>';

			$win = 0;
			echo '<td>';
			switch ($role)
			{
				case 0: // civil;
					echo '<img src="images/civ.png" title="' . get_label('civil') . '" style="opacity: 0.5;">';
					$win = $game_result == GAME_RESULT_TOWN ? 1 : 2;
					break;
				case 1: // sherif;
					echo '<img src="images/sheriff.png" title="' . get_label('sheriff') . '" style="opacity: 0.5;">';
					$win = $game_result == GAME_RESULT_TOWN ? 1 : 2;
					break;
				case 2: // mafia;
					echo '<img src="images/maf.png" title="' . get_label('mafia') . '" style="opacity: 0.5;">';
					$win = $game_result == GAME_RESULT_MAFIA ? 1 : 2;
					break;
				case 3: // don
					echo '<img src="images/don.png" title="' . get_label('don') . '" style="opacity: 0.5;">';
					$win = $game_result == GAME_RESULT_MAFIA ? 1 : 2;
					break;
			}
			echo '</td>';
			echo '<td>';
			switch ($win)
			{
				case 1:
					echo '<img src="images/won.png" title="' . get_label('win') . '" style="opacity: 0.8;">';
					break;
				case 2:
					echo '<img src="images/lost.png" title="' . get_label('loss') . '" style="opacity: 0.8;">';
					break;
			}
			echo '</td>';
			if ($flags & GAME_FLAG_CANCELED)
			{
				echo '<td class="darker">' . get_label('Canceled');
				if (($flags & GAME_FLAG_RATING) == 0)
				{
					echo '<br>' . get_label('Non-rating');
				}
				echo '';
			}
			else if (($flags & GAME_FLAG_RATING) == 0)
			{
				echo '<td class="darker">' . get_label('Non-rating') . '';
			}
			else
			{
				echo '<td>';
				echo format_rating(USER_INITIAL_RATING + $rating_before);
				if ($rating_earned >= 0)
				{
					echo ' + ' . format_rating($rating_earned);
				}
				else
				{
					echo ' - ' . format_rating(-$rating_earned);
				}
				echo ' = ' . format_rating(USER_INITIAL_RATING + $rating_before + $rating_earned);
			}
			// echo '<td>' . format_rating($rating_earned);
			echo '</td></tr>';
		}
		echo '</table>';
		show_pages_navigation(PAGE_SIZE, $count);
	}
	
	private function show_stats()
	{
		if (LOCK_DATE != NULL && !is_permitted(PERMISSION_ADMIN))
		{
			$dt = new DateTime(LOCK_DATE, new DateTimeZone(get_timezone()));
			if (time() < $dt->getTimestamp())
			{
				throw new Exc(get_label('Page is temporarily inavalable until [0].', LOCK_DATE));
			}
		}
			
		$roles = POINTS_ALL;
		if (isset($_REQUEST['roles']))
		{
			$roles = (int)$_REQUEST['roles'];
		}
		
		echo '<p><table class="transp" width="100%"><tr><td>';
		show_roles_select($roles, 'rolesChanged()', get_label('Use stats of a specific role.'), ROLE_NAME_FLAG_SINGLE);
		echo '</td></tr></table></p>';
		
		$subseries_csv = get_subseries_csv($this->id);
		
		$condition = new SQL(' AND (g.flags & '.GAME_FLAG_COUNTED.') <> 0 AND (g.flags & '.GAME_FLAG_CANCELED.') = 0 AND g.tournament_id IN (SELECT tournament_id FROM series_tournaments WHERE series_id IN ('.$subseries_csv.'))');
		if ($this->user_id <= 0)
		{
			return; // no player is chosen yet
		}
		
		// the player over the cards, as over the games on the other tab
		echo '<div class="pg-player"><a href="user_info.php?bck=1&id=' . $this->user_id . '">';
		$this->player_pic->show(ICONS_DIR, false, 48);
		echo '</a><b>' . $this->user_name . '</b></div>';
		
		show_player_stats($this->user_id, $roles, $condition);
	}
	
	protected function js()
	{
		parent::js();
?>
	
		// A competition the series does not pay for is not among the ones the dialog knows, so its own
		// numbers come along to be shown instead.
		function showGaining(code, players, stars, place)
		{
			var url = 'form/gaining_show.php?id=<?php echo $this->gaining_id; ?>&version=<?php echo $this->gaining_version; ?>&series_id=<?php echo $this->id; ?>&user_id=<?php echo $this->user_id; ?>';
			if (code)
			{
				url += '&competition=' + code + '&players=' + players + '&stars=' + stars + '&place=' + place;
			}
			dlg.infoForm(url);
		}
		
		function selectPlayer(data)
		{
			goTo({ 'user_id': data.id });
		}
		
		function submitScoring(s)
		{
			goTo({ sid: s.sId, sver: s.sVer, nid: s.nId, nver: s.nVer, sops: s.ops });
		}
		
		function changeTournamentPlayer(tournamentId, userId, nickname)
		{
			dlg.form("form/tournament_change_player.php?tournament_id=" + tournamentId + "&user_id=" + userId + "&nick=" + nickname, function(r)
			{
				goTo({ 'user_id': r.user_id });
			});
		}
		
		function filterChanged()
		{
			goTo({result: $('#result').val(), filter: checkboxFilterFlags(), page: undefined});
		}
		
		function rolesChanged()
		{
			goTo({roles: $('#roles').val(), page: undefined});
		}
<?php	
	}
}

$page = new Page();
$page->run(get_label('player details'));

?>
