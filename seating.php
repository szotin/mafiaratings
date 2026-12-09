<?php

require_once 'include/general_page_base.php';
require_once 'include/seating.php';
require_once 'include/seating_matrix.php';
require_once 'include/tournament.php';

define('VIEW_BY_GAME',       0);
define('VIEW_BY_TABLE',      1);
define('VIEW_TABLE_STATS',   2);
define('VIEW_PVP_STATS',     3);
define('VIEW_NUMBERS_STATS', 4);
define('VIEW_TOURNAMENTS',   5);
// Added after the others rather than beside the PvP stats it stands next to: the number of a view
// is in the address of the page, and shifting them would turn everybody's links into views they
// never meant.
define('VIEW_PVP_MATRIX',    6);
define('VIEW_NEIGHBOURS',    7);
define('VIEW_COUNT',         8);

class Page extends GeneralPageBase
{
	protected function prepare()
	{
		parent::prepare();

		$this->hash = '';
		if (isset($_REQUEST['hash']))
		{
			$this->hash = $_REQUEST['hash'];
		}

		$this->highlight = -1;
		if (isset($_REQUEST['hlt']))
		{
			$this->highlight = (int)$_REQUEST['hlt'];
		}

		$this->can_optimize = is_permitted(PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER | PERMISSION_TOURNAMENT_REFEREE, ANY_ID, ANY_ID);
	}

	private function getPlayerName($player_index)
	{
		return 'player_' . $player_index;
	}

	private function showPlayer($player_index, $cell_attributes = '')
	{
		$highlighted = ($player_index == $this->highlight);
		if (empty($cell_attributes))
		{
			$cell_attributes = $highlighted ? ' class="darker"' : '';
		}
		else if ($highlighted)
		{
			// Merge highlight into existing attributes.
			$cell_attributes = str_replace('class="', 'class="darker ', $cell_attributes);
			if (strpos($cell_attributes, 'class=') === false)
			{
				$cell_attributes .= ' class="darker"';
			}
		}
		$name = $this->getPlayerName($player_index);
		if ($highlighted)
		{
			$link = $name;
		}
		else
		{
			$link = '<a href="javascript:highlight(' . $player_index . ')">' . $name . '</a>';
		}
		echo '<td align="center"' . $cell_attributes . '>' . $link . '</td>';
	}

	private function showByGame()
	{
		// $this->tables[table][game][seat] = player_index
		for ($j = 0; $j < $this->num_games; $j++)
		{
			// Collect which tables participate in this game.
			$tables_in_game = array();
			for ($i = 0; $i < $this->num_tables; $i++)
			{
				if (isset($this->tables[$i][$j]))
				{
					$tables_in_game[] = $i;
				}
			}

			echo '<p><center><h2>' . get_label('Game [0]~seating', $j + 1) . '</h2></center></p>';
			echo '<table class="bordered light" width="100%">';
			echo '<tr class="dark"><td width="8%"></td>';
			for ($k = 0; $k < 10; $k++)
			{
				echo '<td width="9.2%" align="center"><b>' . ($k + 1) . '</b></td>';
			}
			echo '</tr>';

			// Collect all playing players in this game.
			$playing = array();
			foreach ($tables_in_game as $i)
			{
				echo '<tr><td align="center" class="dark"><b>' . get_label('Table [0]', $i + 1) . '</b></td>';
				$game = $this->tables[$i][$j];
				for ($k = 0; $k < 10; $k++)
				{
					$this->showPlayer($game[$k]);
					$playing[$game[$k]] = true;
				}
				echo '</tr>';
			}

			// Skipping row: only when this is a full round (all tables present).
			if (count($tables_in_game) == $this->num_tables)
			{
				$skipping = array();
				foreach ($this->all_players as $pidx => $v)
				{
					if (!isset($playing[$pidx]))
					{
						$skipping[] = $pidx;
					}
				}

				if (count($skipping) > 0)
				{
					$rows = 1 + (int)((count($skipping) - 1) / 10);
					echo '<tr class="dark"><td align="center" class="dark"';
					if ($rows > 1)
					{
						echo ' rowspan="' . $rows . '"';
					}
					echo '><b>' . get_label('Skipping') . '</b></td>';
					$col_count = 0;
					foreach ($skipping as $pidx)
					{
						if ($col_count == 10)
						{
							$col_count = 0;
							echo '</tr><tr class="dark">';
						}
						$this->showPlayer($pidx);
						$col_count++;
					}
					echo '</tr>';
				}
			}

			echo '</table>';
		}
	}

	private function showByTable()
	{
		for ($i = 0; $i < $this->num_tables; $i++)
		{
			echo '<p><center><h2>' . get_label('Table [0]', $i + 1) . '</h2></center></p>';
			echo '<table class="bordered light" width="100%">';
			echo '<tr class="dark"><td width="8%"></td>';
			for ($k = 0; $k < 10; $k++)
			{
				echo '<td width="9.2%" align="center"><b>' . ($k + 1) . '</b></td>';
			}
			echo '</tr>';
			for ($j = 0; $j < $this->num_games; $j++)
			{
				if (!isset($this->tables[$i][$j]))
				{
					continue;
				}
				echo '<tr><td align="center" class="dark"><b>' . get_label('Game [0]~seating', $j + 1) . '</b></td>';
				$game = $this->tables[$i][$j];
				for ($k = 0; $k < 10; $k++)
				{
					$this->showPlayer($game[$k]);
				}
				echo '</tr>';
			}
			echo '</table>';
		}
	}

	private function showOptLevelBar($percent, $task, $note = '')
	{
		show_seating_quality_bar($percent, $task, $this->hash, $this->can_optimize, $note);
	}

	// Which tournaments this seating is in use by - a rough measure of how much it is wanted.
	//
	// The link lives in events.misc, a JSON column, so this is a scan rather than an indexed
	// lookup. The LIKE comes first to keep it cheap: it throws out almost every row without
	// parsing anything, leaving JSON_EXTRACT to confirm the handful that remain - matching the
	// hash as text alone would be wrong, since "10_1_1_1" is a substring of "10_1_1_10". On
	// 6666 events that is around 13ms, against 63ms for JSON_EXTRACT on its own.
	//
	// Only current use shows here. An event names one seating at a time, so one that was
	// given this seating and later given another is not recorded anywhere - neither here nor
	// in a column, if the link were ever moved into one.
	private function showTournaments()
	{
		global $_lang;

		// Everything here is the event's own: its date, its address for the timezone that date is
		// read in, and its club. A tournament's rounds run on different days, and a round can be
		// held somewhere other than where the tournament is registered - the tournament's date
		// would be the same for every row and wrong for most of them.
		$query = new DbQuery(
			'SELECT t.id, nt.name, t.flags, t.icon, c.id, nc.name, c.flags, c.icon, e.id, e.round, e.start_time, ct.timezone'.
			' FROM events e'.
			' JOIN tournaments t ON t.id = e.tournament_id'.
			' JOIN names nt ON nt.id = t.name_id AND (nt.langs & '.$_lang.') <> 0'.
			' JOIN clubs c ON c.id = e.club_id'.
			' JOIN names nc ON nc.id = c.name_id AND (nc.langs & '.$_lang.') <> 0'.
			' JOIN addresses a ON a.id = e.address_id'.
			' JOIN cities ct ON ct.id = a.city_id'.
			' WHERE e.misc LIKE ? AND JSON_UNQUOTE(JSON_EXTRACT(e.misc, \'$.seating.hash\')) = ?'.
			' ORDER BY e.start_time DESC, t.id, e.round, e.id',
			'%"' . $this->hash . '"%', $this->hash);

		$rows = array();
		while ($row = $query->next())
		{
			$rows[] = $row;
		}

		if (empty($rows))
		{
			echo '<p>' . get_label('This seating is not used by any tournament.') . '</p>';
			return;
		}

		$club_pic = new Picture(CLUB_PICTURE);
		$tournament_pic = new Picture(TOURNAMENT_PICTURE);

		echo '<p></p>'; // Keeps the table off the tab bar.
		echo '<table class="bordered light" width="100%">';
		echo '<tr class="darker">';
		echo '<td width="120"><b>' . get_label('Date') . '</b></td>';
		echo '<td colspan="2"><b>' . get_label('Tournament') . '</b></td>';
		echo '<td width="50" align="center"><b>' . get_label('Club') . '</b></td>';
		echo '<td width="120" align="center"><b>' . get_label('Round') . '</b></td>';
		echo '</tr>';
		foreach ($rows as $row)
		{
			list($tournament_id, $tournament_name, $tournament_flags, $tournament_icon,
				$club_id, $club_name, $club_flags, $club_icon,
				$event_id, $round, $start_time, $timezone) = $row;
			$url = 'tournament_seating.php?bck=1&id=' . $tournament_id . '&round_id=' . $event_id;
			echo '<tr>';
			echo '<td>' . format_date((int)$start_time, $timezone) . '</td>';
			echo '<td width="50" align="center" valign="center">';
			$tournament_pic->set($tournament_id, $tournament_name, $tournament_flags, $tournament_icon);
			echo '<a href="' . $url . '">';
			$tournament_pic->show(ICONS_DIR, false, 40);
			echo '</a></td>';
			echo '<td><a href="' . $url . '">' . htmlspecialchars($tournament_name) . '</a></td>';
			echo '<td align="center" valign="center">';
			$club_pic->set($club_id, $club_name, $club_flags, $club_icon);
			echo '<a href="club_main.php?bck=1&id=' . $club_id . '">';
			$club_pic->show(ICONS_DIR, false, 40);
			echo '</a></td>';
			echo '<td align="center">' . get_round_name((int)$round) . '</td>';
			echo '</tr>';
		}
		echo '</table>';
	}

	private function showTableStats()
	{
		if (!is_null($this->tables_pct)) $this->showOptLevelBar($this->tables_pct, 'tables');
		// Count how many games each player plays at each table.
		$pl = array();
		for ($i = 0; $i < $this->num_tables; $i++)
		{
			for ($j = 0; $j < $this->num_games; $j++)
			{
				if (!isset($this->tables[$i][$j]))
				{
					continue;
				}
				foreach ($this->tables[$i][$j] as $player_index)
				{
					if (!array_key_exists($player_index, $pl))
					{
						$pl[$player_index] = array_fill(0, $this->num_tables, 0);
					}
					$pl[$player_index][$i]++;
				}
			}
		}

		ksort($pl);

		// Painted the way the PvP matrix is: a table a player sits at about as often as the
		// seating owes it to him is white, more often is green, less often is red. His games are
		// shared between the tables, so what is owed is his games divided by them - and the
		// average of the table below says it without any arithmetic here.
		$values = array();
		foreach ($pl as $tables)
		{
			foreach ($tables as $count)
			{
				$values[] = $count;
			}
		}
		$heat = new SeatingHeat($values);

		echo '<table class="bordered light">';
		echo '<tr class="darker"><td width="120"></td>';
		for ($i = 0; $i < $this->num_tables; $i++)
		{
			echo '<td width="80" align="center"><b>' . get_label('Table [0]', $i + 1) . '</b></td>';
		}
		echo '</tr>';

		foreach ($pl as $player_index => $tables)
		{
			echo '<tr>';
			$this->showPlayer($player_index, ' class="dark"');
			foreach ($tables as $count)
			{
				// The colour goes on the cell itself: the rules of the bordered table are more
				// particular than a class of ours would be, and would win over it.
				echo '<td align="center" style="' . $heat->style($count) . '">' . $count . '</td>';
			}
			echo '</tr>';
		}
		echo '</table>';
	}

	// The matrix of this seating: who sits with whom and how often, drawn by SeatingMatrix - the
	// same one seating_matrix.php shows the whole width of the window. This seating knows no
	// people, so the axes carry the place numbers, the very ones this page writes as player_N.
	//
	// Asked for the neighbours it is the other matrix, of who sits next to whom, under the bar of
	// the mixing: the same players down the left and across the top, and in every square the games
	// the pair sits side by side.
	private function showPvpMatrix($neighbours = false)
	{
		if ($neighbours)
		{
			if (!is_null($this->mixing_pct))
			{
				$this->showOptLevelBar($this->mixing_pct, 'mixing');
			}
		}
		else if (!is_null($this->players_pct))
		{
			$this->showOptLevelBar($this->players_pct, 'players');
		}

		// The tables here are held the other way round - [table][game] - and the matrix reads a
		// seating as its games. Place 0 is a player like any other, and 0 means nobody to the
		// counting, so the places are handed over counted from one and written out as they are.
		$rounds = array();
		$names = array();
		for ($j = 0; $j < $this->num_games; ++$j)
		{
			$round = array();
			for ($i = 0; $i < $this->num_tables; ++$i)
			{
				if (!isset($this->tables[$i][$j]))
				{
					continue;
				}
				$seats = array();
				foreach ($this->tables[$i][$j] as $place)
				{
					$place = (int)$place;
					$seats[] = $place + 1;
					$names[$place + 1] = (string)$place;
				}
				$round[] = $seats;
			}
			$rounds[] = $round;
		}

		$matrix = new SeatingMatrix($rounds, $names, true, $neighbours);
		$matrix->show();
	}

	private function showPvpStats()
	{
		if (!is_null($this->players_pct)) $this->showOptLevelBar($this->players_pct, 'players');
		// Build player list and count shared games.
		$pl = array();
		for ($i = 0; $i < $this->num_tables; $i++)
		{
			for ($j = 0; $j < $this->num_games; $j++)
			{
				if (!isset($this->tables[$i][$j]))
				{
					continue;
				}
				foreach ($this->tables[$i][$j] as $player_index)
				{
					if (!array_key_exists($player_index, $pl))
					{
						$pl[$player_index] = array();
					}
				}
			}
		}

		foreach ($pl as $p1 => $v)
		{
			foreach ($pl as $p2 => $v2)
			{
				if ($p1 != $p2)
				{
					$pl[$p1][$p2] = 0;
				}
			}
		}

		for ($i = 0; $i < $this->num_tables; $i++)
		{
			for ($j = 0; $j < $this->num_games; $j++)
			{
				if (!isset($this->tables[$i][$j]))
				{
					continue;
				}
				$game = $this->tables[$i][$j];
				for ($k = 0; $k < 10; $k++)
				{
					for ($l = 0; $l < 10; $l++)
					{
						if ($k != $l)
						{
							$pl[$game[$k]][$game[$l]]++;
						}
					}
				}
			}
		}

		ksort($pl);

		$highlight = $this->highlight;

		if ($highlight >= 0 && array_key_exists($highlight, $pl))
		{
			// Show who this player plays with grouped by count.
			$playing_with = array();
			foreach ($pl[$highlight] as $pid => $count)
			{
				$index = $count;
				for ($i = count($playing_with); $i <= $index; $i++)
				{
					$playing_with[] = array();
				}
				$playing_with[$index][] = $pid;
			}

			foreach ($playing_with as &$group)
			{
				sort($group);
			}
			unset($group);

			echo '<table class="bordered light" width="100%">';
			echo '<tr class="darker"><th width="80">' . get_label('Games together') . '</th><th></th></tr>';
			for ($i = count($playing_with) - 1; $i >= 0; $i--)
			{
				if (count($playing_with[$i]) == 0)
				{
					continue;
				}
				echo '<tr><td align="center" class="dark"><b>' . $i . '</b></td><td><div style="display:flex;flex-wrap:wrap;">';
				foreach ($playing_with[$i] as $pid)
				{
					$highlighted = ($pid == $this->highlight);
					$name = $this->getPlayerName($pid);
					$link = $highlighted ? $name : '<a href="javascript:highlight(' . $pid . ')">' . $name . '</a>';
					$bg = $highlighted ? 'background:#ddd;' : '';
					echo '<div style="width:90px;text-align:center;padding:2px;' . $bg . '">' . $link . '</div>';
				}
				echo '</div></td></tr>';
			}
			echo '</table>';
		}
		else
		{
			// Aggregate stats: pairs[count] = number_of_pairs.
			$pairs = array();
			$sum = 0;
			$max = 1;
			$min_index = 10000;
			$player_keys = array_keys($pl);
			for ($a = 0; $a < count($player_keys); $a++)
			{
				for ($b = $a + 1; $b < count($player_keys); $b++)
				{
					$p1 = $player_keys[$a];
					$p2 = $player_keys[$b];
					$index = $pl[$p1][$p2];
					for ($i = count($pairs); $i <= $index; $i++)
					{
						$pairs[] = 0;
					}
					$max = max(++$pairs[$index], $max);
					$min_index = min($index, $min_index);
					$sum++;
				}
			}

			echo '<table class="bordered light" width="100%">';
			echo '<tr class="darker"><th width="80">' . get_label('Games together') . '</th><th width="80">' . get_label('Pairs') . '</th><th></th></tr>';
			for ($i = count($pairs) - 1; $i >= $min_index; $i--)
			{
				echo '<tr align="center"><td class="dark"><b>' . $i . '</b></td><td>' . $pairs[$i] . '</td>';
				$bar_width = $sum > 0 ? round((760 * $pairs[$i]) / $max) : 0;
				echo '<td align="left"><img src="images/black_dot.png" width="' . $bar_width . '" height="12" title="' . $pairs[$i] . ' (' . format_float(100 * $pairs[$i] / $sum, 1) . '%)" style="opacity: 0.3;"></td>';
				echo '</tr>';
			}
			echo '</table>';
		}
	}

	private function showNumbersStats()
	{
		if (!is_null($this->numbers_pct)) $this->showOptLevelBar($this->numbers_pct, 'numbers');
		// Count how many times each player sat at each seat number.
		$pl = array();
		for ($i = 0; $i < $this->num_tables; $i++)
		{
			for ($j = 0; $j < $this->num_games; $j++)
			{
				if (!isset($this->tables[$i][$j]))
				{
					continue;
				}
				$game = $this->tables[$i][$j];
				for ($k = 0; $k < 10; $k++)
				{
					$player_index = $game[$k];
					if (!array_key_exists($player_index, $pl))
					{
						$pl[$player_index] = array_fill(0, 10, 0);
					}
					$pl[$player_index][$k]++;
				}
			}
		}

		ksort($pl);

		// Painted the way the PvP matrix is: a number a player gets about as often as the seating
		// owes it to him is white, more often is green, less often is red. Ten numbers to share
		// between the games he plays, so what is owed is a tenth of them - and the average of the
		// table says it without any arithmetic here.
		$values = array();
		foreach ($pl as $numbers)
		{
			foreach ($numbers as $n)
			{
				$values[] = $n;
			}
		}
		$heat = new SeatingHeat($values);

		echo '<table class="bordered light" width="100%">';
		echo '<tr class="darker"><td width="120"></td>';
		for ($i = 0; $i < 10; $i++)
		{
			echo '<td width="80" align="center"><b>' . ($i + 1) . '</b></td>';
		}
		echo '</tr>';

		foreach ($pl as $player_index => $numbers)
		{
			echo '<tr>';
			$this->showPlayer($player_index, ' class="dark"');
			for ($i = 0; $i < 10; $i++)
			{
				// The colour goes on the cell itself: the rules of the bordered table are more
				// particular than a class of ours would be, and would win over it.
				echo '<td align="center" style="' . $heat->style($numbers[$i]) . '">' . $numbers[$i] . '</td>';
			}
			echo '</tr>';
		}
		echo '</table>';
	}

	protected function show_body()
	{
		show_seating_optimizer_labels();
		if (empty($this->hash))
		{
			echo '<p>' . get_label('No seating hash specified.') . '</p>';
			return;
		}

		$query = new DbQuery(
			'SELECT seating, players_score, numbers_score, tables_score,' .
			' players_runs, players_void_runs, tables_runs, tables_void_runs, numbers_runs, numbers_void_runs' .
			' FROM seatings WHERE hash = ?', $this->hash);
		$row = $query->next();
		if (!$row)
		{
			echo '<p>' . get_label('Seating not found.') . '</p>';
			return;
		}

		list ($seating_json, $players_score, $numbers_score, $tables_score,
			$pr, $pvr, $tr, $tvr, $nr, $nvr) = $row;
		$seating_data = json_decode($seating_json, true);
		if (!is_array($seating_data) || count($seating_data) === 0)
		{
			echo '<p>' . get_label('Seating data is empty.') . '</p>';
			return;
		}

		// seating_data[round][table][seat] = player_index
		// Reorganize into $this->tables[table][game] = [seat0..seat9]
		$this->num_tables = count($seating_data[0]);
		$this->num_games  = count($seating_data);

		$this->tables = array();
		for ($i = 0; $i < $this->num_tables; $i++)
		{
			$this->tables[$i] = array();
		}
		foreach ($seating_data as $round_idx => $round)
		{
			foreach ($round as $table_idx => $game)
			{
				$this->tables[$table_idx][$round_idx] = $game;
			}
		}

		$view = VIEW_BY_GAME;
		if (isset($_REQUEST['view']))
		{
			$view = (int)$_REQUEST['view'];
			if ($view < 0 || $view >= VIEW_COUNT)
			{
				$view = VIEW_BY_GAME;
			}
		}

		// Collect all player indices.
		$all_players = array();
		for ($i = 0; $i < $this->num_tables; $i++)
		{
			for ($j = 0; $j < $this->num_games; $j++)
			{
				if (!isset($this->tables[$i][$j]))
				{
					continue;
				}
				foreach ($this->tables[$i][$j] as $pidx)
				{
					$all_players[$pidx] = true;
				}
			}
		}
		ksort($all_players);
		$this->all_players = $all_players;

		// Parse hash for display info.
		$hash_parts = seating_hash_parts($this->hash);
		$players   = $hash_parts->players;
		$tables    = $hash_parts->tables;
		$games     = $hash_parts->games;
		$team_size = $hash_parts->team_size;
		$restrictions_html = format_seating_restrictions($hash_parts->restrictions);
		if ($team_size > 1)
		{
			$teams_note = get_label('Teams of [0]', $team_size);
			$restrictions_html = ($restrictions_html === '' || is_null($restrictions_html))
				? $teams_note : $teams_note . ', ' . $restrictions_html;
		}
		$version = seating_version_string($pr, $pvr, $nr, $nvr);
		echo '<p style="display:flex;justify-content:space-between;align-items:center;">';
		echo '<span>' . get_label('Players') . ': <b>' . $players . '</b> &nbsp; ';
		echo get_label('Tables') . ': <b>' . $tables . '</b> &nbsp; ';
		echo get_label('Games per player') . ': <b>' . $games . '</b></span>';
		echo '<small style="color:gray">' . htmlspecialchars($this->hash) . ' &nbsp; v' . htmlspecialchars($version) . '</small>';
		echo '</p>';
		if (!empty($restrictions_html))
		{
			echo '<p>' . get_label('Restrictions') . ': ' . $restrictions_html . '</p>';
			// See SeatingDef::forcedMeetings(): with one table the restricted players can be
			// unavoidably seated together, which pins the players optimization level at 0%.
			$forced_meetings = (new SeatingDef($this->hash))->forcedMeetings();
			if ($forced_meetings > 0)
			{
				echo '<p style="color:#c00;">' . get_label('Impossible with one table: these players are forced to share at least [0] games. That is why the optimization level stays at 0%.', $forced_meetings) . '</p>';
			}
		}

		// One place computes these - seating_quality() in include/seating.php - so the pages
		// cannot drift apart on which measures are shown. This page had its own copy of the
		// formula, and when two-table seatings started being scored it kept hiding them.
		$quality = seating_quality($this->hash, $players_score, $numbers_score, $tables_score);
		$this->players_pct = $quality->players;
		$this->numbers_pct = $quality->numbers;
		$this->tables_pct  = $quality->tables;
		// The mixing is read off the seating itself: what it is measured against - what chance
		// would give this very arrangement of tables - is not a number that can be kept beside it.
		$this->mixing_pct = seating_mixing(reindex_seating($seating_data))->percent;

		// Highlight selector.
		$hlt = $this->highlight;
		echo '<p><select id="player-select" onchange="highlight($(\'#player-select\').val())">';
		show_option(-1, $hlt, '');
		foreach ($all_players as $pidx => $v)
		{
			show_option($pidx, $hlt, $this->getPlayerName($pidx));
		}
		echo '</select></p>';

		$hlt_param = $hlt >= 0 ? ', hlt:' . $hlt : '';

		echo '<div class="tab">';
		echo '<button' . ($view == VIEW_BY_GAME       ? ' class="active"' : '') . ' onclick="goTo({view:' . VIEW_BY_GAME       . $hlt_param . '})">' . get_label('By game~seating')          . '</button>';
		echo '<button' . ($view == VIEW_BY_TABLE      ? ' class="active"' : '') . ' onclick="goTo({view:' . VIEW_BY_TABLE      . $hlt_param . '})">' . get_label('By table')         . '</button>';
		echo '<button' . ($view == VIEW_TABLE_STATS   ? ' class="active"' : '') . ' onclick="goTo({view:' . VIEW_TABLE_STATS   . $hlt_param . '})">' . get_label('By table stats')   . '</button>';
		echo '<button' . ($view == VIEW_PVP_MATRIX   ? ' class="active"' : '') . ' onclick="goTo({view:' . VIEW_PVP_MATRIX   . $hlt_param . '})">' . get_label('PvP matrix')       . '</button>';
		echo '<button' . ($view == VIEW_PVP_STATS    ? ' class="active"' : '') . ' onclick="goTo({view:' . VIEW_PVP_STATS    . $hlt_param . '})">' . get_label('PvP stats')        . '</button>';
		echo '<button' . ($view == VIEW_NUMBERS_STATS ? ' class="active"' : '') . ' onclick="goTo({view:' . VIEW_NUMBERS_STATS . $hlt_param . '})">' . get_label('By numbers stats') . '</button>';
		echo '<button' . ($view == VIEW_NEIGHBOURS    ? ' class="active"' : '') . ' onclick="goTo({view:' . VIEW_NEIGHBOURS    . $hlt_param . '})">' . get_label('Neighbours matrix') . '</button>';
		echo '<button' . ($view == VIEW_TOURNAMENTS   ? ' class="active"' : '') . ' onclick="goTo({view:' . VIEW_TOURNAMENTS   . $hlt_param . '})">' . get_label('Tournaments')      . '</button>';
		echo '</div>';

		switch ($view)
		{
		case VIEW_BY_GAME:
			$this->showByGame();
			break;
		case VIEW_BY_TABLE:
			$this->showByTable();
			break;
		case VIEW_TABLE_STATS:
			$this->showTableStats();
			break;
		case VIEW_PVP_MATRIX:
			$this->showPvpMatrix();
			break;
		case VIEW_PVP_STATS:
			$this->showPvpStats();
			break;
		case VIEW_NUMBERS_STATS:
			$this->showNumbersStats();
			break;
		case VIEW_NEIGHBOURS:
			$this->showPvpMatrix(true);
			break;
		case VIEW_TOURNAMENTS:
			$this->showTournaments();
			break;
		}

	}

	protected function js()
	{
?>
		function highlight(playerIndex)
		{
			goTo({hlt: playerIndex});
		}
<?php
		echo SeatingMatrix::script();
	}
}

$page = new Page();
$page->run(get_label('Seating'));

?>
