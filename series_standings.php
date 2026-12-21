<?php

require_once 'include/series.php';
require_once 'include/club.php';
require_once 'include/pages.php';
require_once 'include/user.php';
require_once 'include/gaining.php';
require_once 'include/series_ranking.php';
require_once 'include/datetime.php';
require_once 'include/cards.php';
require_once 'include/csv.php';

define('PAGE_SIZE', USERS_PAGE_SIZE);

class Page extends SeriesPageBase
{
	protected function prepare()
	{
		global $_lang;
		
		parent::prepare();
		
		$this->user_id = 0;
		$this->user_name = '';
		if (page_user_id() > 0)
		{
			$this->user_id = page_user_id();
			$query = new DbQuery(
				'SELECT nu.name, u.club_id, u.city_id, c.country_id'.
				' FROM users u'.
				' JOIN names nu ON nu.id = u.name_id AND (nu.langs & '.$_lang.') <> 0'.
				' JOIN cities c ON c.id = u.city_id'.
				' WHERE u.id = ?', $this->user_id);
			if ($row = $query->next())
			{
				list($this->user_name, $this->user_club_id, $this->user_city_id, $this->user_country_id) = $row;
				$this->_title .= ' ' . get_label('Following [0].', $this->user_name);
			}
			else
			{
				$this->errorMessage(get_label('Player not found.'));
			}
		}
	}
	
	// The standings of a series with no dates: the same tournament happening again and again, so
	// what tells its story is not one table of points but who was there each time and how they
	// did. Rows are the players in ranking order, columns are its tournaments oldest first, and a
	// cell is the place that player took that year.
	//
	// The word "winner" does not appear: nobody wins a tournament that never ends.
	private function show_history()
	{
		global $_page;

		$this->go_to_user_page(0);
		list ($count, $tournaments, $places, $rows) = $this->read_history(false);

		// What the table is made of goes on the left, the player search on the right, and the empty
		// cell between them is what holds the two groups apart. The page navigation is a block of
		// its own and gets its own line below.
		$this->show_toolbar($this->gaining_button(), $count);
		show_pages_navigation(PAGE_SIZE, $count);

		// A column a year: a long history is wider than the page, and the sheet scrolls sideways
		// rather than cutting the latest years off.
		echo '<div class="sheet scroll"><table class="tbl mid all-cols">';
		echo '<thead><tr><th class="rk" scope="col">#</th>';
		echo '<th scope="col">' . get_label('Player') . '</th>';
		echo '<th class="p2" scope="col">' . get_label('Club') . '</th>';
		echo '<th class="num" scope="col">' . get_label('Points') . '</th>';
		echo '<th class="num p3" scope="col">' . get_label('Tournaments played') . '</th>';
		echo '<th class="num p3" scope="col">' . get_label('Best place') . '</th>';
		echo '<th class="num p4" scope="col">' . get_label('Average place') . '</th>';
		foreach ($tournaments as $t)
		{
			echo '<th class="num p4" scope="col" title="' . $t->name . '">' . $t->year . '</th>';
		}
		echo '</tr></thead><tbody>';

		$player_pic = new Picture(USER_PICTURE);
		$club_pic = new Picture(CLUB_PICTURE);
		foreach ($rows as $row)
		{
			list ($player_id, $player_name, $player_icon, $place, $points, $club_id, $club_name, $club_flags, $club_icon) = $row;
			$player_id = (int)$player_id;
			list ($played, $best, $sum) = $this->history_places($places, $player_id, $tournaments);

			echo $this->player_cells($player_pic, $club_pic, $place, $player_id, $player_name, $player_icon, $club_id, $club_name, $club_icon);
			echo '<td class="num strong">' . format_gain($points) . '</td>';
			echo '<td class="num p3">' . $played . '</td>';
			echo '<td class="num p3">' . ($best > 0 ? $best : '') . '</td>';
			echo '<td class="num p4 dim">' . ($played > 0 ? format_gain($sum / $played) : '') . '</td>';
			foreach ($tournaments as $t)
			{
				echo '<td class="num p4">';
				if (isset($places[$player_id][$t->id]))
				{
					echo '<a href="tournament.php?bck=1&id=' . $t->id . '">' . $places[$player_id][$t->id] . '</a>';
				}
				echo '</td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table></div>';
		show_pages_navigation(PAGE_SIZE, $count);
	}

	// What the history is made of: how many players it has, the tournaments, the place of every
	// player in each of them, and the rows of the ranking - the page of it, or with $all all of it.
	private function read_history($all)
	{
		global $_page, $_lang;

		list ($count) = Db::record(get_label('series~singular'), 'SELECT count(*) FROM series_places WHERE series_id = ? AND cut_stages = 0', $this->id);

		// A column per tournament rather than per year: nothing stops the same tournament from
		// happening twice in one year, and two of them sharing a column would have to hide one.
		$tournaments = array();
		$query = new DbQuery(
			'SELECT t.id, nt.name, t.flags, t.start_time FROM series_tournaments st' .
			' JOIN tournaments t ON t.id = st.tournament_id' .
			' JOIN names nt ON nt.id = t.name_id AND (nt.langs & '.$_lang.') <> 0' .
			' WHERE st.series_id = ? ORDER BY t.start_time, t.id', $this->id);
		while ($row = $query->next())
		{
			$t = new stdClass();
			list($t->id, $t->name, $t->flags, $t->start_time) = $row;
			$t->id = (int)$t->id;
			$t->year = get_datetime($t->start_time, $this->timezone)->format('Y');
			$tournaments[$t->id] = $t;
		}

		// The place of every player in every one of those tournaments, as the tournament itself
		// counted it. An exhibition player of the series is left out of the history as well.
		$places = array();
		$query = new DbQuery(
			'SELECT tp.tournament_id, tp.user_id, tp.place FROM tournament_places tp' .
			' JOIN series_tournaments st ON st.tournament_id = tp.tournament_id AND st.series_id = ?' .
			' LEFT OUTER JOIN series_regs sr ON sr.series_id = st.series_id AND sr.user_id = tp.user_id' .
			' WHERE (sr.flags IS NULL OR (sr.flags & ' . USER_FLAG_EXHIBITION_PLAYER . ') = 0)', $this->id);
		while ($row = $query->next())
		{
			list($tournament_id, $user_id, $place) = $row;
			$places[(int)$user_id][(int)$tournament_id] = (int)$place;
		}

		$rows = array();
		$query = new DbQuery(
			'SELECT u.id, nu.name, u.icon, p.place, p.score, c.id, nc.name, c.flags, c.icon' .
			' FROM series_places p' .
			' JOIN users u ON u.id = p.user_id' .
			' JOIN names nu ON nu.id = u.name_id AND (nu.langs & ' . $_lang . ') <> 0' .
			' LEFT OUTER JOIN clubs c ON c.id = u.club_id' .
			' LEFT OUTER JOIN names nc ON nc.id = c.name_id AND (nc.langs & ' . $_lang . ') <> 0' .
			' WHERE p.series_id = ? AND p.cut_stages = 0' .
			' ORDER BY p.place' .
			($all ? '' : ' LIMIT ' . ($_page * PAGE_SIZE) . ',' . PAGE_SIZE),
			$this->id);
		while ($row = $query->next())
		{
			$rows[] = $row;
		}
		return array($count, $tournaments, $places, $rows);
	}

	// How many of the tournaments a player played, their best place and the sum of their places.
	private function history_places($places, $player_id, $tournaments)
	{
		$played = 0;
		$best = 0;
		$sum = 0;
		foreach ($tournaments as $t)
		{
			if (isset($places[$player_id][$t->id]))
			{
				$p = $places[$player_id][$t->id];
				++$played;
				$sum += $p;
				if ($best == 0 || $p < $best)
				{
					$best = $p;
				}
			}
		}
		return array($played, $best, $sum);
	}

	// The pieces of the tables of the v3 design shared by both views, after ratings.php.

	// Above a table: what it is made of on the left, the search for a player and the count.
	private function show_toolbar($left, $count)
	{
		echo '<div class="toolbar">' . $left . '<div class="field grow">' . PageBase::icon('search');
		show_user_input('page', $this->user_name, 'series=' . $this->id, get_label('Go to the page where a specific player is located.'));
		echo '</div><span class="count">' . get_label('[0] players', number_format($count)) . '</span>' . csv_button() . '</div>';
	}

	// What opens the description of the scoring system of the series: a button, so that it does not
	// read as a caption of the toolbar.
	private function gaining_button()
	{
		return '<button type="button" class="tb-btn" onclick="showGaining()" title="' . get_label('Show scoring rules.') . '">' . PageBase::icon('table') . '<span>' . get_label('Scoring system') . '</span></button>';
	}

	// The start of a row: the place (the first three in red), the player, the club.
	private function player_cells($player_pic, $club_pic, $place, $player_id, $player_name, $player_icon, $club_id, $club_name, $club_icon)
	{
		$html = '<tr' . ($player_id == $this->user_id ? ' class="me"' : '') . '>';
		$html .= '<td class="rk"><span class="medal' . ($place <= 3 ? ' m' . $place : ($place == 10 ? ' t10' : '')) . '">' . ($place) . '</span></td>';
		$html .= '<td><a class="who" href="series_player.php?id=' . $this->id . '&user_id=' . $player_id . '&bck=1">' . card_avatar($player_pic, $player_id, $player_name, $player_icon, '') .
			'<span class="who-txt"><span class="who-name">' . $player_name . '</span></span></a></td>';
		$html .= '<td class="p2">' . card_club($club_pic, $club_id, $club_name, $club_icon) . '</td>';
		return $html;
	}

	protected function show_body()
	{
		global $_page, $_lang;

		// The recount runs on a schedule, so a series that has been touched - a tournament of it
		// scored, a membership changed, its gaining system rewritten - keeps showing what it showed
		// before until the job gets to it. Better to say so than to let somebody read the old places
		// as the current ones.
		if ($this->flags & SERIES_FLAG_DIRTY)
		{
			echo '<p><table class="transp" width="100%"><tr><td>';
			echo '<b>' . get_label('The results of this series are not recounted yet. They will be updated within an hour.') . '</b>';
			echo '</td>';
			if (is_series_manager($this->owner, $this->id))
			{
				echo '<td width="1" align="right" nowrap><button onclick="recount()">' . get_label('Recount the series') . '</button></td>';
			}
			echo '</tr></table></p>';
		}

		// A series with no dates and no ladder is the same tournament happening again, and its
		// standings read as a history rather than as a table of points. Give such a series a
		// ladder and it goes back to the ordinary table, stage column and cut-off switch and all:
		// the three properties of a series are independent, and having no dates says nothing
		// about having stages.
		if (series_is_infinite($this->start_time) && $this->stages <= 1)
		{
			$this->show_history();
			return;
		}

		list ($cut_stages, $competitions, $before, $count, $full_count, $rows, $rating_sum, $rating_sum_20, $traveling_distance, $guest_coeff, $parent_series) = $this->read_standings(false);
		$parent_series_pic = new SeriesPicture();
		
		// What the table is made of goes on the left: the system the points come from, and which of
		// the per-stage rankings is on screen; the player search keeps the right. The moment the
		// standings are shown at - now, or before one of the competitions - goes to the right end of
		// the line of the pages below.
		$left = $this->gaining_button();
		if ($this->stages > 1)
		{
			$left .= '<span>' . get_label('Standings') . ': <select onchange="goTo({cut: this.value, page: undefined})">';
			$left .= PageBase::capture(function() use ($cut_stages)
			{
				for ($c = 0; $c < $this->stages; ++$c)
				{
					show_option($c, $cut_stages, get_series_cut_name($this->stages, $c));
				}
			});
			$left .= '</select></span>';
		}

		// Nothing to choose until a second competition has been counted.
		$right = '';
		if (count($competitions) > 1)
		{
			$right = '<select onchange="goTo({before: this.value || undefined, page: undefined})" title="' . get_label('Show the standings as they were before a competition of the series.') . '">';
			$right .= PageBase::capture(function() use ($competitions, $before)
			{
				$current = is_null($before) ? '' : $before->code;
				show_option('', $current, ($this->flags & SERIES_FLAG_FINISHED) ? get_label('Final standings') : get_label('Current standings'));
				// The latest first, each with the day it started.
				for ($i = count($competitions) - 1; $i > 0; --$i)
				{
					$c = $competitions[$i];
					show_option($c->code, $current, get_label('Standings before [0]', $c->name) . ' (' . format_date($c->time, $this->timezone) . ')');
				}
			});
			$right .= '</select>';
		}
		$this->show_toolbar($left, $count);
		show_pages_navigation(PAGE_SIZE, $count, NULL, $right);

		echo '<div class="sheet scroll-narrow"><table class="tbl mid all-cols">';
		echo '<thead><tr><th class="rk" scope="col">#</th>';
		echo '<th scope="col">' . get_label('Player') . '</th>';
		echo '<th class="p2" scope="col">' . get_label('Club') . '</th>';
		if ($this->stages > 1)
		{
			echo '<th class="num" scope="col">' . get_label('Stage') . '</th>';
		}
		echo '<th class="num" scope="col">' . get_label('Points') . '</th>';
		echo '<th class="num p4" scope="col">' . get_label('Cut off') . '</th>';
		echo '<th class="num p4" scope="col">' . get_label('Total cut off') . '</th>';
		echo '<th class="num p3" scope="col">' . get_label('Tournaments played') . '</th>';
		echo '<th class="num p4" scope="col">' . get_label('Points per tournament') . '</th>';
		// echo '<td width="80">'.get_label('Games played (won)').'</td>';
		// echo '<td width="80">'.get_label('Win rate').'</td>';
		foreach ($parent_series as $s)
		{
			echo '<th class="num p4 th-pic" scope="col" title="' . strip_tags($s->name) . '">';
			$parent_series_pic->set($s->id, $s->name, $s->flags, $s->icon, $s->owner)->show(ICONS_DIR, true, 24);
			echo '</th>';
		}
		echo '</tr></thead><tbody>';

		$player_pic = new Picture(USER_PICTURE);
		$club_pic = new Picture(CLUB_PICTURE);
		foreach ($rows as $row)
		{
			list ($player_id, $player_name, $player_icon, $place, $points, $tournaments, $total_cut_off, $cut_off, $stage, $club_id, $club_name, $club_icon) = $row;
			echo $this->player_cells($player_pic, $club_pic, $place, $player_id, $player_name, $player_icon, $club_id, $club_name, $club_icon);

			if ($this->stages > 1)
			{
				// The base stage is left blank. Everybody starts there, so naming it says nothing -
				// what the column is for is the players who went further than that. Strong like the
				// points next to it: the two of them together are the place.
				echo '<td class="num strong">';
				if ($stage != SERIES_STAGE_BASE)
				{
					echo get_series_stage_name($this->type, $this->stages, $stage);
				}
				echo '</td>';
			}
			echo '<td class="num strong">' . format_gain($points) . '</td>';
			echo '<td class="num p4 dim">' . format_gain($cut_off) . '</td>';
			echo '<td class="num p4 dim">' . format_gain($total_cut_off) . '</td>';
			echo '<td class="num p3">' . $tournaments . '</td>';
			echo '<td class="num p4 dim">' . ($tournaments > 0 ? format_gain($points / $tournaments) : '') . '</td>';
			// echo '<td>' . $games . ' (' . $wins . ')</td>';
			// echo '<td>' . ($games > 0 ? format_gain($wins / $games) : '') . '</td>';
			foreach ($parent_series as $s)
			{
				if ($s->stars > 0)
				{
					echo '<td class="num p4 dim">' . format_gain($this->parent_gain($s, $place, $points, $full_count, $rating_sum, $rating_sum_20, $traveling_distance, $guest_coeff)) . '</td>';
				}
				else
				{
					echo '<td class="num p4"></td>';
				}
			}
			echo '</tr>';
		}
		echo '</tbody></table></div>';
		show_pages_navigation(PAGE_SIZE, $count);
	}

	// The points of the rating of a series above this one a place here brings - when the series gives
	// this one stars at all.
	//
	// The competition being scored here is this series, so it is measured by its own strength of
	// field - the same four numbers the recount gave the series above to count it with. Passing zeros
	// made every subseries look like a field of thousand-rated players and paid accordingly.
	private function parent_gain($s, $place, $points, $full_count, $rating_sum, $rating_sum_20, $traveling_distance, $guest_coeff)
	{
		return get_gaining_points($s->id, $s->gaining, $s->stars, $place, $points, $full_count, $rating_sum, $rating_sum_20, $traveling_distance, $guest_coeff, true);
	}

	// The table on screen as a CSV, all of it rather than its page - see include/csv.php. The same
	// ranking, the same moment and the same columns as the page has.
	protected function send_file()
	{
		if (!csv_requested())
		{
			return false;
		}

		$csv = new CsvTable();
		if (series_is_infinite($this->start_time) && $this->stages <= 1)
		{
			list ($count, $tournaments, $places, $rows) = $this->read_history(true);
			$heading = array('#', get_label('Player'), get_label('Club'), get_label('Points'), get_label('Tournaments played'), get_label('Best place'), get_label('Average place'));
			foreach ($tournaments as $t)
			{
				$heading[] = $t->name;
			}
			$csv->add($heading);
			foreach ($rows as $row)
			{
				list ($player_id, $player_name, $player_icon, $place, $points, $club_id, $club_name, $club_flags, $club_icon) = $row;
				$player_id = (int)$player_id;
				list ($played, $best, $sum) = $this->history_places($places, $player_id, $tournaments);
				$line = array($place, $player_name, $club_name, csv_number($points, 2), $played, $best > 0 ? $best : '', $played > 0 ? csv_number($sum / $played, 2) : '');
				foreach ($tournaments as $t)
				{
					$line[] = isset($places[$player_id][$t->id]) ? $places[$player_id][$t->id] : '';
				}
				$csv->add($line);
			}
		}
		else
		{
			list ($cut_stages, $competitions, $before, $count, $full_count, $rows, $rating_sum, $rating_sum_20, $traveling_distance, $guest_coeff, $parent_series) = $this->read_standings(true);
			$heading = array('#', get_label('Player'), get_label('Club'));
			if ($this->stages > 1)
			{
				$heading[] = get_label('Stage');
			}
			array_push($heading, get_label('Points'), get_label('Cut off'), get_label('Total cut off'), get_label('Tournaments played'), get_label('Points per tournament'));
			foreach ($parent_series as $s)
			{
				$heading[] = $s->name;
			}
			$csv->add($heading);
			foreach ($rows as $row)
			{
				list ($player_id, $player_name, $player_icon, $place, $points, $tournaments, $total_cut_off, $cut_off, $stage, $club_id, $club_name, $club_icon) = $row;
				$line = array($place, $player_name, $club_name);
				if ($this->stages > 1)
				{
					$line[] = $stage != SERIES_STAGE_BASE ? get_series_stage_name($this->type, $this->stages, $stage) : '';
				}
				array_push($line, csv_number($points, 2), csv_number($cut_off, 2), csv_number($total_cut_off, 2), $tournaments, $tournaments > 0 ? csv_number($points / $tournaments, 2) : '');
				foreach ($parent_series as $s)
				{
					$line[] = $s->stars > 0 ? csv_number($this->parent_gain($s, $place, $points, $full_count, $rating_sum, $rating_sum_20, $traveling_distance, $guest_coeff), 2) : '';
				}
				$csv->add($line);
			}
		}
		$csv->send(array($this->name, get_label('Standings')), 'standings-' . $this->id);
		return true;
	}
	
	// What the standings on screen are made of: which of the per-stage rankings and which moment
	// were asked for, the competitions of the series, how many players the ranking and the whole
	// series have, the rows of the ranking - the page of it, or with $all all of it - the strength of
	// the field, and the series above this one.
	private function read_standings($all)
	{
		global $_lang;

		// A series with a ladder has one ranking per stage - see cut_stages in series_places -
		// and which of them is on screen is a choice. A series with no ladder has nothing to
		// choose and never shows the switch.
		$cut_stages = isset($_REQUEST['cut']) ? (int)$_REQUEST['cut'] : 0;
		if ($cut_stages < 0 || $cut_stages >= $this->stages)
		{
			$cut_stages = 0;
		}
		
		// The standings before one of the competitions of the series, if asked for.
		$competitions = $this->read_competitions();
		$before = NULL;
		if (isset($_REQUEST['before']))
		{
			for ($i = 1; $i < count($competitions); ++$i)
			{
				if ($competitions[$i]->code == $_REQUEST['before'])
				{
					$before = $competitions[$i];
					break;
				}
			}
		}

		// The strength of the field of the series, for the columns of the series above it.
		$rating_sum = $this->rating_sum;
		$rating_sum_20 = $this->rating_sum_20;
		$traveling_distance = $this->traveling_distance;
		$guest_coeff = $this->guest_coeff;
		if (is_null($before))
		{
			list ($count) = Db::record(get_label('series~singular'), 'SELECT count(*) FROM series_places WHERE series_id = ? AND cut_stages = ?', $this->id, $cut_stages);

			// How big a field this series is as a competition of the series above: everybody in its
			// full ranking, which is what enters a parent and what its rating sums are measured over.
			// It is the count of the whole series rather than of the ranking on screen, so the column
			// below says the same thing whichever stage is being looked at.
			if ($cut_stages == 0)
			{
				$full_count = $count;
			}
			else
			{
				list ($full_count) = Db::record(get_label('series~singular'), 'SELECT count(*) FROM series_places WHERE series_id = ? AND cut_stages = 0', $this->id);
			}
			if (!$all)
			{
				$this->go_to_user_page($cut_stages);
			}
			$rows = $this->read_places($cut_stages, $all);
		}
		else
		{
			list ($rows, $count, $full_count, $rating_sum, $rating_sum_20, $traveling_distance, $guest_coeff) = $this->rank_before($competitions, $before, $cut_stages, $all);
		}

		$parent_series = array();
		$query = new DbQuery(
			'SELECT s.id, ns.name, s.flags, s.icon, ' . series_owner_fields() . ', ss.stars, g.gaining, s.start_time, s.max_stars'.
			' FROM series_series ss'.
			' JOIN series s ON s.id = ss.parent_id'.
			' JOIN names ns ON ns.id = s.name_id AND (ns.langs & '.$_lang.') <> 0'.
			series_owner_join().
			' JOIN gaining_versions g ON g.gaining_id = s.gaining_id AND g.version = s.gaining_version'.
			' WHERE ss.child_id = ?', $this->id);
		while ($row = $query->next())
		{
			$s = new stdClass();
			list($s->id, $s->name, $s->flags, $s->icon, $league_id, $league_name, $league_flags, $league_icon, $club_id, $club_name, $club_flags, $club_icon, $s->stars, $gaining, $start_time, $max_stars) = $row;
			$s->owner = SeriesOwner::from_row($league_id, $league_name, $league_flags, $league_icon, $club_id, $club_name, $club_flags, $club_icon);
			$s->gaining = set_gaining_series_type(json_decode($gaining), series_type($start_time, $max_stars));
			$parent_series[] = $s;
		}
		return array($cut_stages, $competitions, $before, $count, $full_count, $rows, $rating_sum, $rating_sum_20, $traveling_distance, $guest_coeff, $parent_series);
	}

	// The competitions the series has counted, in the order they were played: its tournaments that
	// are scored and its subseries that are over - the ones SeriesRanking::readSeriesSources() reads,
	// under the same keys. Two that start together go tournaments first, then by id.
	private function read_competitions()
	{
		global $_lang;

		$competitions = array();
		$query = new DbQuery(
			'SELECT t.id, nt.name, t.start_time FROM series_tournaments st' .
			' JOIN tournaments t ON t.id = st.tournament_id' .
			' JOIN names nt ON nt.id = t.name_id AND (nt.langs & ' . $_lang . ') <> 0' .
			' WHERE st.series_id = ? AND (st.flags & ' . SERIES_TOURNAMENT_FLAG_NOT_PAYED . ') = 0' .
			' AND EXISTS (SELECT 1 FROM tournament_places p WHERE p.tournament_id = t.id)', $this->id);
		while ($row = $query->next())
		{
			$competitions[] = $this->competition('t', $row);
		}
		$query = new DbQuery(
			'SELECT s.id, ns.name, s.start_time FROM series_series ss' .
			' JOIN series s ON s.id = ss.child_id' .
			' JOIN names ns ON ns.id = s.name_id AND (ns.langs & ' . $_lang . ') <> 0' .
			' WHERE ss.parent_id = ? AND (ss.flags & ' . SERIES_SERIES_FLAG_NOT_PAYED . ') = 0 AND (s.flags & ' . SERIES_FLAG_FINISHED . ') <> 0' .
			' AND EXISTS (SELECT 1 FROM series_places p WHERE p.series_id = s.id AND p.cut_stages = 0)', $this->id);
		while ($row = $query->next())
		{
			$competitions[] = $this->competition('s', $row);
		}
		usort($competitions, function($a, $b)
		{
			if ($a->time != $b->time)
			{
				return $a->time < $b->time ? -1 : 1;
			}
			if ($a->kind != $b->kind)
			{
				return $a->kind == 't' ? -1 : 1;
			}
			return $a->id - $b->id;
		});
		return $competitions;
	}

	private function competition($kind, $row)
	{
		$c = new stdClass();
		list($c->id, $c->name, $c->time) = $row;
		$c->id = (int)$c->id;
		$c->time = (int)$c->time;
		$c->kind = $kind;
		$c->code = $kind . $c->id;
		return $c;
	}

	// The page of the standings as the recount wrote them, or with $all all of them.
	private function read_places($cut_stages, $all)
	{
		global $_page, $_lang;

		$rows = array();
		$query = new DbQuery(
			'SELECT u.id, nu.name, u.icon, p.place, p.score, p.tournaments, p.total_cut_off, p.cut_off, p.stage, c.id, nc.name, c.icon'.
			' FROM series_places p'.
			' JOIN users u ON u.id = p.user_id'.
			' JOIN names nu ON nu.id = u.name_id AND (nu.langs & '.$_lang.') <> 0'.
			' LEFT OUTER JOIN clubs c ON c.id = u.club_id'.
			' LEFT OUTER JOIN names nc ON nc.id = c.name_id AND (nc.langs & '.$_lang.') <> 0'.
			' WHERE p.series_id = ? AND p.cut_stages = ?'.
			' ORDER BY p.place'.
			($all ? '' : ' LIMIT ' . ($_page * PAGE_SIZE) . ',' . PAGE_SIZE),
			$this->id, $cut_stages);
		while ($row = $query->next())
		{
			$rows[] = $row;
		}
		return $rows;
	}

	// The standings as they stood before a competition: worked out the way the recount works them
	// out - see calculate_series_task() in complete_competitions.php - over the competitions played
	// earlier and the extra points given before it started. Returns the page of them - all of them
	// with $all - how many players the ranking has and the whole series has, and the strength of the
	// field by then.
	private function rank_before($competitions, $before, $cut_stages, $all)
	{
		global $_page, $_lang;

		list($gaining) = Db::record(get_label('gaining'), 'SELECT gaining FROM gaining_versions WHERE gaining_id = ? AND version = ?', $this->gaining_id, $this->gaining_version);
		$gaining = set_gaining_series_type(json_decode($gaining), $this->type);
		$max_tournaments = isset($gaining->maxTournaments) ? $gaining->maxTournaments : 0;

		$earlier = array();
		foreach ($competitions as $c)
		{
			if ($c === $before)
			{
				break;
			}
			$earlier[$c->code] = true;
		}

		// Kept in the order they are read, which is the order the recount adds them up in - it
		// matters to which points a best-of keeps.
		$ranking = new SeriesRanking();
		$sources = array();
		foreach ($ranking->readSeriesSources($this->id, $this->stages) as $key => $source)
		{
			if (isset($earlier[$key]))
			{
				$sources[$key] = $source;
			}
		}
		$extra_points = array();
		foreach ($ranking->readSeriesExtraPoints($this->id) as $entry)
		{
			if ($entry->time < $before->time)
			{
				$extra_points[] = $entry;
			}
		}
		$ranking->scoreSources($sources, $gaining, $this->stages);

		list ($rating_sum, $rating_sum_20) = $ranking->seriesRatingSums($ranking->seriesPlayerRatings($sources));
		list ($traveling_distance, $guest_coeff) = $ranking->seriesTravelingSums($sources);

		$players = $ranking->rankSeries($sources, $extra_points, $this->stages, $cut_stages, $max_tournaments);
		$full_count = $cut_stages == 0 ? count($players) : count($ranking->rankSeries($sources, $extra_points, $this->stages, 0, $max_tournaments));

		$rows = array();
		if ($all)
		{
			$first = 0;
			$page = $players;
		}
		else
		{
			// The page of the player asked for, if one was.
			if ($this->user_id > 0)
			{
				$_page = get_user_page($players, $this->user_id, PAGE_SIZE);
				if ($_page < 0)
				{
					$_page = 0;
					$this->no_user_error();
				}
			}
			$first = $_page * PAGE_SIZE;
			$page = array_slice($players, $first, PAGE_SIZE);
		}
		if (count($page) > 0)
		{
			$ids = array();
			foreach ($page as $player)
			{
				$ids[] = (int)$player->id;
			}
			$users = array();
			$query = new DbQuery(
				'SELECT u.id, nu.name, u.icon, c.id, nc.name, c.icon FROM users u' .
				' JOIN names nu ON nu.id = u.name_id AND (nu.langs & ' . $_lang . ') <> 0' .
				' LEFT OUTER JOIN clubs c ON c.id = u.club_id' .
				' LEFT OUTER JOIN names nc ON nc.id = c.name_id AND (nc.langs & ' . $_lang . ') <> 0' .
				' WHERE u.id IN (' . implode(',', $ids) . ')');
			while ($row = $query->next())
			{
				$users[(int)$row[0]] = $row;
			}

			$place = $first;
			foreach ($page as $player)
			{
				++$place;
				if (!isset($users[$player->id]))
				{
					continue;
				}
				list ($user_id, $user_name, $user_icon, $club_id, $club_name, $club_icon) = $users[$player->id];
				$rows[] = array($user_id, $user_name, $user_icon, $place, $player->points, $player->tournaments, $player->total_cut_off, $player->cut_off, $player->stage, $club_id, $club_name, $club_icon);
			}
		}
		return array($rows, count($players), $full_count, $rating_sum, $rating_sum_20, $traveling_distance, $guest_coeff);
	}

	// The page the player asked for stands on in the ranking cut at $cut_stages as the recount wrote
	// it - or the first page and a word that they are not there.
	private function go_to_user_page($cut_stages)
	{
		global $_page;

		if ($this->user_id <= 0)
		{
			return;
		}
		$query = new DbQuery('SELECT place FROM series_places WHERE series_id = ? AND cut_stages = ? AND user_id = ?', $this->id, $cut_stages, $this->user_id);
		if ($row = $query->next())
		{
			$_page = (int)floor(((int)$row[0] - 1) / PAGE_SIZE);
		}
		else
		{
			$_page = 0;
			$this->no_user_error();
		}
	}

	private function no_user_error()
	{
		$this->errorMessage(get_label('[0] did not play in [1].', $this->user_name, $this->name));
	}
	
	protected function js()
	{
?>		
		// The whole job, not only this series. A series waiting for the recount may be waiting on a
		// tournament of its own that has not been scored yet, and scoring tournaments is an earlier
		// task of the same run. It is quick, and the page comes back with the new table.
		function recount()
		{
			http.get("complete_competitions.php?time=60", function()
			{
				refr();
			});
		}
		
		function showGaining()
		{
			dlg.infoForm('form/gaining_show.php?id=<?php echo $this->gaining_id; ?>&version=<?php echo $this->gaining_version; ?>&series_id=<?php echo $this->id; ?>');
		}
<?php
	}
}

$page = new Page();
$page->run(get_label('Standings'));

?>
