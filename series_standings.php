<?php

require_once 'include/series.php';
require_once 'include/club.php';
require_once 'include/pages.php';
require_once 'include/user.php';
require_once 'include/gaining.php';
require_once 'include/datetime.php';
require_once 'include/cards.php';

define('PAGE_SIZE', USERS_PAGE_SIZE);

class Page extends SeriesPageBase
{
	protected function prepare()
	{
		global $_page, $_lang;
		
		parent::prepare();
		
		$this->user_id = 0;
		$this->user_name = '';
		if ($_page < 0)
		{
			$this->user_id = -$_page;
			$_page = 0;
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
		global $_page, $_lang;

		list ($count) = Db::record(get_label('series'), 'SELECT count(*) FROM series_places WHERE series_id = ? AND cut_stages = 0', $this->id);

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

		// What the table is made of goes on the left, the player search on the right, and the empty
		// cell between them is what holds the two groups apart. The page navigation is a block of
		// its own and gets its own line below.
		$this->show_toolbar('<a href="javascript:showGaining()">' . get_label('Scoring system') . '</a>', $count);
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

		$query = new DbQuery(
			'SELECT u.id, nu.name, u.icon, p.place, p.score, c.id, nc.name, c.flags, c.icon' .
			' FROM series_places p' .
			' JOIN users u ON u.id = p.user_id' .
			' JOIN names nu ON nu.id = u.name_id AND (nu.langs & ' . $_lang . ') <> 0' .
			' LEFT OUTER JOIN clubs c ON c.id = u.club_id' .
			' LEFT OUTER JOIN names nc ON nc.id = c.name_id AND (nc.langs & ' . $_lang . ') <> 0' .
			' WHERE p.series_id = ? AND p.cut_stages = 0' .
			' ORDER BY p.place' .
			' LIMIT ' . ($_page * PAGE_SIZE) . ',' . PAGE_SIZE,
			$this->id);
		$player_pic = new Picture(USER_PICTURE);
		$club_pic = new Picture(CLUB_PICTURE);
		while ($row = $query->next())
		{
			list ($player_id, $player_name, $player_icon, $place, $points, $club_id, $club_name, $club_flags, $club_icon) = $row;
			$player_id = (int)$player_id;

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

	// The pieces of the tables of the v3 design shared by both views, after ratings.php.

	// Above a table: what it is made of on the left, the search for a player and the count.
	private function show_toolbar($left, $count)
	{
		echo '<div class="toolbar">' . $left . '<div class="field grow">' . PageBase::icon('search');
		show_user_input('page', $this->user_name, 'series=' . $this->id, get_label('Go to the page where a specific player is located.'));
		echo '</div><span class="count">' . get_label('[0] players', number_format($count)) . '</span></div>';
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

		// A series with a ladder has one ranking per stage - see cut_stages in series_places -
		// and which of them is on screen is a choice. A series with no ladder has nothing to
		// choose and never shows the switch.
		$cut_stages = isset($_REQUEST['cut']) ? (int)$_REQUEST['cut'] : 0;
		if ($cut_stages < 0 || $cut_stages >= $this->stages)
		{
			$cut_stages = 0;
		}
		
		list ($count) = Db::record(get_label('series'), 'SELECT count(*) FROM series_places WHERE series_id = ? AND cut_stages = ?', $this->id, $cut_stages);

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
			list ($full_count) = Db::record(get_label('series'), 'SELECT count(*) FROM series_places WHERE series_id = ? AND cut_stages = 0', $this->id);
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
		$parent_series_pic = new SeriesPicture();
		
		// What the table is made of goes on the left: the system the points come from, and which of
		// the per-stage rankings is on screen. The player search keeps the right, and the empty cell
		// between them is what holds the two groups apart. The page navigation is a block of its own
		// and gets its own line below.
		$left = '<a href="javascript:showGaining()">' . get_label('Scoring system') . '</a>';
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
		$this->show_toolbar($left, $count);
		show_pages_navigation(PAGE_SIZE, $count);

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

		$query = new DbQuery(
			'SELECT u.id, nu.name, u.icon, p.place, p.score, p.tournaments, p.games, p.wins, p.total_cut_off, p.cut_off, p.stage, c.id, nc.name, c.flags, c.icon'.
			' FROM series_places p'.
			' JOIN users u ON u.id = p.user_id'.
			' JOIN names nu ON nu.id = u.name_id AND (nu.langs & '.$_lang.') <> 0'.
			' LEFT OUTER JOIN clubs c ON c.id = u.club_id'.
			' LEFT OUTER JOIN names nc ON nc.id = c.name_id AND (nc.langs & '.$_lang.') <> 0'.
			' WHERE p.series_id = ? AND p.cut_stages = ?'.
			' ORDER BY p.place'.
			' LIMIT ' . ($_page * PAGE_SIZE) . ',' . PAGE_SIZE,
			$this->id, $cut_stages);
		$player_pic = new Picture(USER_PICTURE);
		$club_pic = new Picture(CLUB_PICTURE);
		while ($row = $query->next())
		{
			list ($player_id, $player_name, $player_icon, $place, $points, $tournaments, $games, $wins, $total_cut_off, $cut_off, $stage, $club_id, $club_name, $club_flags, $club_icon) = $row;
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
					// The competition being scored here is this series, so it is measured by its
					// own strength of field - the same four numbers the recount gave the series
					// above to count it with. Passing zeros made every subseries look like a
					// field of thousand-rated players and paid accordingly.
					echo '<td class="num p4 dim">' . format_gain(get_gaining_points($s->id, $s->gaining, $s->stars, $place, $points, $full_count,
						$this->rating_sum, $this->rating_sum_20, $this->traveling_distance, $this->guest_coeff, true)) . '</td>';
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
			dlg.infoForm('form/gaining_show.php?id=<?php echo $this->gaining_id; ?>&version=<?php echo $this->gaining_version; ?>');
		}
<?php
	}
}

$page = new Page();
$page->run(get_label('Standings'));

?>
