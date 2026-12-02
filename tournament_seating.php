<?php

require_once 'include/seating.php';
require_once 'include/seating_matrix.php';
require_once 'include/player_stats.php';
require_once 'include/tournament.php';
require_once 'include/pages.php';
require_once 'include/address.php';
require_once 'include/event.php';
require_once 'include/checkbox_filter.php';
require_once 'include/cards.php';

define('PAGE_SIZE', EVENTS_PAGE_SIZE);

define('VIEW_PAIRS', 0);
define('VIEW_SETUP', 1);
define('VIEW_BY_GAME', 2);
define('VIEW_BY_TABLE', 3);
define('VIEW_TABLE_STATS', 4);
define('VIEW_PVP_STATS', 5);
define('VIEW_NUMBERS_STATS', 6);
// Added after the others rather than beside the PvP stats it stands next to: the number of a view
// is in the address of the page, and shifting them would turn everybody's links into views they
// never meant.
define('VIEW_PVP_MATRIX', 7);
define('VIEW_NEIGHBOURS', 8);
define('VIEW_COUNT', 9);

define('HIDE_PLAYED', 1);
define('SHOW_ICONS', 2);
define('ONLY_MY', 4);
define('ONLY_HIGHLIGHTED', 8);

class Page extends TournamentPageBase
{
	protected function prepare()
	{
		global $_profile, $_lang;
		
		parent::prepare();
		
		$this->user_id = 0;
		if ($_profile)
		{
			$this->user_id = $_profile->user_id;
		}
		
		$this->highlight_id = $this->user_id;
		if (isset($_REQUEST['hlt']))
		{
			$this->highlight_id = (int)$_REQUEST['hlt'];
		}
		
		// Whether the filters below are this page's own idea or the reader's. A default filter may
		// be dropped again when it turns out to hide everything; one the reader set by clicking a
		// checkbox is theirs to keep, however little it leaves.
		$now = time();
		$this->options_default = !isset($_REQUEST['ops']);
		if (isset($_REQUEST['ops']))
		{
			$this->options = (int)$_REQUEST['ops'];
		}
		else if ($this->start_time <= $now && $this->start_time + $this->duration >= $now)
		{
			$this->options = HIDE_PLAYED | SHOW_ICONS;
		}
		else
		{
			$this->options = SHOW_ICONS;
		}

		$this->round_id = 0;
		if (isset($_REQUEST['round_id']))
		{
			$this->round_id = (int)$_REQUEST['round_id'];
		}
		
		$this->mwt_players = NULL;
		list ($tournament_misc) = Db::record(get_label('tournament'), 'SELECT misc FROM tournaments WHERE id = ?', $this->id);
		if (!is_null($tournament_misc))
		{
			$tournament_misc = json_decode($tournament_misc);
			if (isset($tournament_misc->mwt_players))
			{
				$this->mwt_players = $tournament_misc->mwt_players;
			}
		}
		
		// The event's own name labels its tab, so it is fetched here along with the date that
		// tells two identically named events apart, and the address the date is read in.
		// Ordering within a round used to be left to the database; a tournament's main round
		// often holds dozens of events, and they belong in the order they were played.
		$query = new DbQuery(
			'SELECT e.id, e.round, e.misc, ne.name, e.start_time, ct.timezone'.
			' FROM events e'.
			' JOIN names ne ON ne.id = e.name_id AND (ne.langs & '.$_lang.') <> 0'.
			' JOIN addresses a ON a.id = e.address_id'.
			' JOIN cities ct ON ct.id = a.city_id'.
			' WHERE e.tournament_id = ? ORDER BY e.round, e.start_time, e.id', $this->id);
		$tmp_rounds = array();
		$this->rounds = array();
		while ($row = $query->next())
		{
			// A round with no seating has nothing for this page to show - clicking its tab only
			// ever reached "Seating is not generated for this round", and a club season can carry
			// dozens of them. The test is the same one show_body() uses to decide whether there
			// is anything to display, so the tabs and the page below them cannot disagree.
			$misc = $row[2] !== null ? json_decode($row[2]) : null;
			if (is_null($misc) || !isset($misc->seating))
			{
				continue;
			}

			if ($row[1] == 0)
			{
				$this->rounds[] = $row;
			}
			else
			{
				$tmp_rounds[] = $row;
			}
		}
		for ($i = count($tmp_rounds) - 1; $i >= 0; --$i)
		{
			$this->rounds[] = $tmp_rounds[$i];
		}
	}
	
	private function initVars()
	{
		global $_lang;

		$this->players_pct = null;
		$this->mixing_pct = null;
		$this->numbers_pct = null;
		$this->tables_pct  = null;
		$this->seating_hash = null;
		$this->seating_runs = -1;
		$this->better_version = null;
		$this->seating_is_manual = false;
		$this->is_seating_manager = false;

		// Changing the seating once the tournament has started would move players who have
		// already played, so neither optimizing nor taking an improved version is offered any
		// more. A finished tournament is obviously past that, and so is one where a single game
		// has been played - the seating it was played under is a record of what happened.
		list ($games_played) = Db::record(get_label('tournament'),
			'SELECT COUNT(*) FROM games WHERE tournament_id = ?', $this->id);
		$this->seating_is_settled = ((int)$games_played > 0) || (($this->flags & TOURNAMENT_FLAG_FINISHED) != 0);

		// Who is allowed to act on the seating at all. Kept separate from can_optimize, which is
		// also false when there is simply nothing to act on: the notes below are about work only
		// a manager can do, and a spectator has no business reading about the state of the
		// optimizer or being told a seating was edited by hand.
		$this->is_seating_manager =
			is_permitted(PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER | PERMISSION_TOURNAMENT_REFEREE, ANY_ID, ANY_ID);

		$this->can_optimize = !$this->seating_is_settled && $this->is_seating_manager;

		if (isset($this->misc->seating->hash) && isset($this->misc->seating->rounds))
		{
			$hash = $this->misc->seating->hash;

			// Rounds in misc are not always a dense 0-based array. Seatings rebuilt from game
			// records before c8716bd7 were keyed by game number, and a canceled or unrated game
			// left a gap, so json_decode hands back an object rather than a list. Normalize once,
			// here, and everything below - including the reference taken into it - works on a
			// real array.
			$this->misc->seating->rounds = reindex_seating(
				json_decode(json_encode($this->misc->seating->rounds), true));

			// Score the seating this page actually shows, not the canonical row it came from.
			// The event keeps a copy taken when the seating was assigned, while the optimizer
			// goes on improving the canonical one - so the two drift apart, and reading the
			// quality from the row would put a number on the page that describes a seating
			// nobody is looking at. Do it before the rounds below are rewritten from player
			// numbers into user ids.
			$def = new SeatingDef($hash);
			$shown = $this->misc->seating->rounds;
			if (!isset($this->misc->seating->mapping))
			{
				// A seating assigned from the seatings table keeps player numbers and a mapping
				// to user ids; one extracted from the event in place holds the user ids directly
				// and has no mapping - the same distinction the rewrite below turns on. Scores
				// are defined on player numbers, so renumber first. This is the renumbering the
				// hash was derived from, so the score describes the seating the hash names.
				$shown = normalize_seating_to_indices($shown);
			}

			// Score only a seating whose shape is the one the hash claims. A damaged seating
			// renumbers into more players than the hash names, and the scorers index by player
			// number - so without this the page reads past the end of its own tables.
			if (is_array($shown) && count($shown) > 0 &&
				seating_is_well_formed($shown, $def->players, $def->tables, $def->games))
			{
				$quality = seating_quality($hash,
					$def->calculatePlayersScore($shown),
					$def->calculateNumbersScore($shown),
					$def->calculateTablesScore($shown));
				$this->players_pct = $quality->players;
				$this->numbers_pct = $quality->numbers;
				$this->tables_pct  = $quality->tables;
				// The mixing is read off the seating itself - see seating_mixing().
				$this->mixing_pct = seating_mixing($shown)->percent;
			}

			// Whether the canonical seating has since been optimized past the copy held here.
			$version = seating_version($hash);
			if (!is_null($version))
			{
				// Only now is the hash worth offering to optimize. An event can name a seating
				// that is no longer in the table - the hash format has changed since some of
				// them were stored - and pointing the optimizer at one of those just fails.
				$this->seating_hash = $hash;
				$this->seating_runs = $version->runs;
				$stored_version = isset($this->misc->seating->version) ? $this->misc->seating->version : null;
				if (!is_null($stored_version) && !seating_version_is_current($stored_version, $version))
				{
					$this->better_version = $version->version;
				}
			}
		}

		// A seating somebody has arranged by hand is not a candidate for either offer. Taking an
		// improved version replaces the whole arrangement, and optimizing puts the result into
		// the event when it finds something better - both would throw the edit away without
		// saying so. The quality is still worth showing; it is only the offers that go.
		if (isset($this->misc->seating->manual) && $this->misc->seating->manual)
		{
			$this->seating_is_manual = true;
			$this->better_version = null;
			$this->can_optimize = false;
		}
		// A seating is kept as the rounds it is made of. A tournament whose misc holds no
		// seating at all, and one whose seating has not been arranged into rounds yet, have
		// nothing of the sort - and taken by reference, as the rounds are here, what is not
		// there is made out of nothing and comes out null. Every loop below asks count() of
		// it: PHP 7 counted the null as nothing and wrote a warning nobody read, PHP 8
		// refuses it and the page stops where it stood. An empty list of rounds says the same
		// thing, and each of those loops over it draws nothing, which is the whole of what a
		// seating with no rounds has to show.
		if (isset($this->misc->seating->rounds))
		{
			$this->tables = &$this->misc->seating->rounds;
		}
		else
		{
			$this->tables = array();
		}
		if (isset($this->misc->seating->mapping))
		{
			$this->mapping = &$this->misc->seating->mapping;
				for ($i = 0; $i < count($this->tables); ++$i)
				{
					$games = &$this->tables[$i];
					for ($j = 0; $j < count($games); ++$j)
					{
						$game = &$games[$j];
						for ($k = 0; $k < count($game); ++$k)
						{
							$index = $game[$k];
							if ($index >= count($this->mapping))
							{
								$game[$k] = -$index - 1;
							}
							else if ($index >= 0)
							{
								$player_id = $this->mapping[$index];
								if (is_object($player_id))
								{
									$player_id = isset($player_id->id) ? (int)$player_id->id : 0;
								}
								$game[$k] = ($player_id > 0) ? $player_id : -$index - 1;
							}
						}
					}
				}
			}

		if ($this->options & SHOW_ICONS)
		{
			$this->user_pic =
				new Picture(USER_TOURNAMENT_PICTURE,
				new Picture(USER_CLUB_PICTURE,
				new Picture(USER_PICTURE)));
		}
		$players_list = '';
		$this->users = array();
		$delim = '';
		for ($i = 0; $i < count($this->tables); ++$i)
		{
			for ($j = 0; $j < count($this->tables[$i]); ++$j)
			{
				if (is_null($this->tables[$i][$j]))
				{
					continue;
				}
				foreach ($this->tables[$i][$j] as $user_id)
				{
					if ($user_id > 0 && !isset($this->users[$user_id]))
					{
						$user = new stdClass();
						$user->id = $user_id;
						$user->name = '';
						$user->flags = 0;
						// Everything the query below fills in, so that a player it does not
						// return - no name in the language of the page, no city - is drawn with
						// nothing rather than read from properties that are not there.
						$user->city_name = '';
						$user->tournament_reg_flags = 0;
						$user->club_reg_flags = 0;
						
						$this->users[$user_id] = $user;
						$players_list .= $delim . $user_id;
						$delim = ',';
					}
				}
			}
		}
			
		if (!empty($players_list))
		{
			$query = new DbQuery(
				'SELECT u.id, nu.name, u.flags, ni.name, tu.flags, cu.flags'.
				' FROM users u'.
				' JOIN names nu ON nu.id = u.name_id AND (nu.langs & '.$_lang.') <> 0'.
				' JOIN cities i ON i.id = u.city_id'.
				' JOIN names ni ON ni.id = i.name_id AND (ni.langs & '.$_lang.') <> 0'.
				' LEFT OUTER JOIN tournament_regs tu ON tu.user_id = u.id AND tu.tournament_id = ?' .
				' LEFT OUTER JOIN club_regs cu ON cu.user_id = u.id AND cu.club_id = ?' .
				' WHERE u.id IN ('.$players_list.')', $this->id, $this->club_id);
			while ($row = $query->next())
			{
				$user = $this->users[$row[0]];
				list($user->id, $user->name, $user->flags, $user->city_name, $user->tournament_reg_flags, $user->club_reg_flags) = $row;
			}
		}
		
		$this->hideGames();
	}
	
	// $about is what there is to say of the measure itself, said when the seating gives nothing
	// more pressing to say.
	private function showOptLevelBar($percent, $task, $about = '')
	{
		// The percentage above describes the copy of the seating this event holds. When the
		// canonical one has been optimized further since, saying "optimize" would be wrong
		// advice - the work is already done, this event just has not picked it up.
		$note = '';
		$has_better_version = false;
		if (!$this->is_seating_manager)
		{
			// Every note below points at something only a manager can do, so to anybody else the
			// bar is just the quality and nothing more.
		}
		else if ($this->seating_is_settled)
		{
			// Nothing here is actionable any more, so say nothing rather than point at
			// improvements that will not be taken.
		}
		else if ($this->seating_is_manual)
		{
			// The buttons are gone on purpose; without a word here that looks like a bug. Not at
			// 100% though - "not optimized" next to a full bar only reads as a contradiction.
			// Same test show_seating_quality_bar() uses to drop the Optimize button.
			//
			// The branch stays ahead of the ones below even when it says nothing, so a
			// hand-edited seating is never offered an improved version or told it is fresh out
			// of the generator.
			if (round($percent) < 100)
			{
				$note = get_label('This seating has been edited by hand, so it is not optimized any more. Clear it and generate it again to go back to an optimized one.');
			}
		}
		else if (!is_null($this->better_version))
		{
			$note = get_label('A better seating is ready (version [0]).', $this->better_version);
			$has_better_version = true;
		}
		else if ($this->seating_runs === 0)
		{
			$note = get_label('This seating has just been created and not optimized yet. It is first in line for the background optimizer, or you can run it now.');
		}
		if ($note == '')
		{
			$note = $about;
		}
		// The event goes along either way: to take an improved seating that is already waiting,
		// or to receive one that optimizing is about to find.
		show_seating_quality_bar($percent, $task, $this->seating_hash, $this->can_optimize, $note,
			$this->round_id, $has_better_version);
	}

	private function showSeatingTop()
	{
		echo '<p><input type="checkbox" class="toggle" id="hide_played"'.(($this->options & HIDE_PLAYED) ? ' checked' : '').' onclick="hidePlayed()"> '.get_label('show only non-played games');
		echo ' <input type="checkbox" class="toggle" id="show_icons"'.(($this->options & SHOW_ICONS) ? ' checked' : '').' onclick="showIcons()"> '.get_label('show user pictures');
		if ($this->user_id > 0)
		{
			echo ' <input type="checkbox" class="toggle" id="my_only"'.(($this->options & ONLY_MY) ? ' checked' : '').' onclick="onlyMy()"> '.get_label('show only my games');
		}
		if ($this->highlight_id > 0 && $this->highlight_id != $this->user_id)
		{
			echo ' <input type="checkbox" class="toggle" id="my_only"'.(($this->options & ONLY_HIGHLIGHTED) ? ' checked' : '').' onclick="onlyHighlighted()"> '.get_label('show only the games with the higlighted player');
		}
		echo '</p>';
	}
	
	// The bare name of a round's tab, before any date is added to disambiguate it. Falls back to
	// the round number for an event with no name of its own.
	private function roundName($row)
	{
		list($event_id, $round_num, $misc, $event_name, $start_time, $timezone) = $row;
		$event_name = trim((string)$event_name);
		return $event_name === '' ? get_round_name($round_num) : $event_name;
	}

	protected function show_body()
	{
		show_seating_optimizer_labels();
		$this->misc = NULL;
		$this->round_num = 0;

		// A tab is named after its event. Most tournaments name their events usefully, but a
		// club season often runs dozens of them through create_tournament_round(), which names
		// an event after its round - so a tournament can hold fourteen events all called "main
		// round". Only those ambiguous names get a date appended; a name that already identifies
		// its event is left to speak for itself.
		$name_counts = array();
		foreach ($this->rounds as $row)
		{
			$name = $this->roundName($row);
			$name_counts[$name] = isset($name_counts[$name]) ? $name_counts[$name] + 1 : 1;
		}

		echo '<div class="tab">';
		foreach ($this->rounds as $row)
		{
			list($event_id, $round_num, $misc, $event_name, $start_time, $timezone) = $row;
			if ($this->round_id <= 0)
			{
				$this->round_id = $event_id;
			}
			
			$disabled = $this->is_manager ? '' : ' disabled';
			if (!is_null($misc))
			{
				$misc = json_decode($misc);
				if (isset($misc->mwt_schema))
				{
					$disabled = '';
				}
			}
			
			$active = '';
			if ($event_id == $this->round_id)
			{
				$this->misc = $misc;
				$this->round_num = $round_num;
				$active = ' class="active"';
			}
			
			$name = $this->roundName($row);
			if ($name_counts[$name] > 1)
			{
				$name .= ' (' . format_date((int)$start_time, $timezone) . ')';
			}

			echo '<button' . $active . ' onclick="goTo({round_id:' . $event_id . '})"' . $disabled . '>';
			echo htmlspecialchars($name);
			echo '</button>';
		}
		echo '</div>';
		
		$view = VIEW_BY_GAME;
		if (isset($_REQUEST['view']))
		{
			$view = (int)$_REQUEST['view'];
			if ($view >= VIEW_COUNT || $view < 0)
			{
				$view = VIEW_BY_GAME;
			}
		}
		
		if (is_null($this->misc) || !isset($this->misc->seating))
		{
			echo '<p>' . get_label('Seating is not generated for this round') . '</p>';
			return;
		}

		if ($view == VIEW_PAIRS || $view == VIEW_SETUP)
		{
			$view = VIEW_BY_GAME;
		}

		echo '<p><div class="tab">';
		echo '<button' . ($view == VIEW_BY_GAME ? ' class="active"' : '') . ' onclick="goTo({view:'.VIEW_BY_GAME.'})">' . get_label('By game~seating') . '</button>';
		echo '<button' . ($view == VIEW_BY_TABLE ? ' class="active"' : '') . ' onclick="goTo({view:'.VIEW_BY_TABLE.'})">' . get_label('By table') . '</button>';
		echo '<button' . ($view == VIEW_TABLE_STATS ? ' class="active"' : '') . ' onclick="goTo({view:'.VIEW_TABLE_STATS.'})">' . get_label('By table stats') . '</button>';
		echo '<button' . ($view == VIEW_PVP_MATRIX ? ' class="active"' : '') . ' onclick="goTo({view:'.VIEW_PVP_MATRIX.'})">' . get_label('PvP matrix') . '</button>';
		echo '<button' . ($view == VIEW_PVP_STATS ? ' class="active"' : '') . ' onclick="goTo({view:'.VIEW_PVP_STATS.'})">' . get_label('PvP stats') . '</button>';
		echo '<button' . ($view == VIEW_NUMBERS_STATS ? ' class="active"' : '') . ' onclick="goTo({view:'.VIEW_NUMBERS_STATS.'})">' . get_label('By numbers stats') . '</button>';
		echo '<button' . ($view == VIEW_NEIGHBOURS ? ' class="active"' : '') . ' onclick="goTo({view:'.VIEW_NEIGHBOURS.'})">' . get_label('Neighbours matrix') . '</button>';
		echo '</div></p>';

		$this->mapping = null;
		switch ($view)
		{
		case VIEW_BY_GAME:
			$this->initVars();
			$this->showSeatingTop();
			$this->showByGame();
			break;
		case VIEW_BY_TABLE:
			$this->initVars();
			$this->showSeatingTop();
			$this->showByTable();
			break;
		case VIEW_TABLE_STATS:
			$this->initVars();
			$this->showTableStats();
			break;
		case VIEW_PVP_MATRIX:
			$this->initVars();
			$this->showPvpMatrix();
			break;
		case VIEW_PVP_STATS:
			$this->initVars();
			$this->showPvpStats();
			break;
		case VIEW_NUMBERS_STATS:
			$this->initVars();
			$this->showNumbersStats();
			break;
		case VIEW_NEIGHBOURS:
			$this->initVars();
			$this->showPvpMatrix(true);
			break;
		}
	}
	
	private function hideGames()
	{
		$normalize = false;
		
		if ($this->options & ONLY_HIGHLIGHTED)
		{
			for ($i = 0; $i < count($this->tables); ++$i)
			{
				$table = &$this->tables[$i];
				for ($j = 0; $j < count($table); ++$j)
				{
					$game = &$table[$j];
					if (is_null($game))
					{
						continue;
					}
					
					$found = false;
					for ($k = 0; $k < count($game); ++$k)
					{
						if ($game[$k] == $this->highlight_id)
						{
							$found = true;
							break;
						}
					}
					if (!$found)
					{
						$table[$j] = NULL;
						$normalize = true;
					}
				}
			}
		}
		
		if ($this->options & ONLY_MY)
		{
			for ($i = 0; $i < count($this->tables); ++$i)
			{
				$table = &$this->tables[$i];
				for ($j = 0; $j < count($table); ++$j)
				{
					$game = &$table[$j];
					if (is_null($game))
					{
						continue;
					}
					
					$found = false;
					for ($k = 0; $k < count($game); ++$k)
					{
						if ($game[$k] == $this->user_id)
						{
							$found = true;
							break;
						}
					}
					if (!$found)
					{
						$table[$j] = NULL;
						$normalize = true;
					}
				}
			}
		}
		
		if ($this->options & HIDE_PLAYED)
		{
			$played = array();
			$query = new DbQuery('SELECT table_num, game_num FROM games WHERE event_id = ?', $this->round_id);
			while ($row = $query->next())
			{
				list($t, $g) = $row;
				if (
					!is_null($g) && $g > 0 && $g <= count($this->tables) &&
					$this->tables[$g-1] != NULL &&
					!is_null($t) && $t > 0 && $t <= count($this->tables[$g-1]))
				{
					$played[($g-1) . '_' . ($t-1)] = true;
				}
			}

			// Hiding the played games helps right up to the moment the last game of the round is
			// over; from then on it empties the page, and the seating looks like it is simply not
			// there. A round that is done with shows itself instead - the checkbox above goes back
			// to unchecked, so the page and the filter still say the same thing.
			$anything_left = false;
			for ($i = 0; $i < count($this->tables) && !$anything_left; ++$i)
			{
				$table = $this->tables[$i];
				if (is_null($table))
				{
					continue;
				}
				for ($j = 0; $j < count($table); ++$j)
				{
					if (!is_null($table[$j]) && !isset($played[$i . '_' . $j]))
					{
						$anything_left = true;
						break;
					}
				}
			}

			if (!$anything_left && $this->options_default)
			{
				$this->options &= ~HIDE_PLAYED;
			}
			else
			{
				foreach ($played as $key => $dummy)
				{
					list($g, $t) = explode('_', $key);
					$this->tables[(int)$g][(int)$t] = NULL;
					$normalize = true;
				}
			}
		}
		
		if ($normalize)
		{
			for ($i = 0; $i < count($this->tables); ++$i)
			{
				$table = &$this->tables[$i];
				$found = false;
				for ($j = 0; $j < count($table); ++$j)
				{
					if (!is_null($table[$j]))
					{
						$found = true;
					}
				}
				if (!$found)
				{
					$this->tables[$i] = NULL;
				}
			}
		}
	}
	
	private function getPlayerName($user_id)
	{
		if ($user_id > 0)
		{
			return $this->users[$user_id]->name;
		}
		
		if (!is_null($this->mwt_players))
		{
			foreach ($this->mwt_players as $p)
			{
				if ($p->id == $user_id)
				{
					return $p->name;
				}
			}
		}
		
		if ($user_id < 0)
		{
			$user_id = -$user_id - 1;
			if (!is_null($this->mapping) && $user_id < count($this->mapping) && isset($this->mapping[$user_id]->name))
			{
				return $this->mapping[$user_id]->name;
			}
		}
		return '#' . ($user_id + 1);
	}
	
	private function showPlayer($user_id, $cell_attributes = '')
	{
		$js = '';
		if ($this->highlight_id == $user_id)
		{
			if ($this->user_id != $user_id)
			{
				$js = 'highlight()';
			}
		}
		else
		{
			$js = 'highlight(' . $user_id . ')';
		}
		if ($js == '')
		{
			$ref_beg = '';
			$ref_end = '';
		}
		else
		{
			$ref_beg = '<a href="javascript:' . $js . '">';
			$ref_end = '</a>';
		}

		if (empty($cell_attributes))
		{
			$cell_attributes = $this->highlight_id == $user_id ? ' class="darker hlt"' : '';
		}
		// The whole cell marks the player, not only the picture and the name in it; a click on those
		// is left to their own links.
		if ($js != '')
		{
			$cell_attributes .= ' data-pick="1" onclick="if (!event.target.closest(\'a\')) ' . $js . '"';
		}
		echo '<td align="center"' . $cell_attributes . '>';
		if ($user_id > 0)
		{
			$user = $this->users[$user_id];
			echo '<table class="transp" width="100%">';
			if ($this->options & SHOW_ICONS)
			{
				echo '<tr><td align="center">' . $ref_beg;
				$this->user_pic->
					set($user->id, $user->name, $user->tournament_reg_flags, 't' . $this->id)->
					set($user->id, $user->name, $user->club_reg_flags, 'c' . $this->club_id)->
					set($user->id, $user->name, $user->flags);
				// A round picture, as in the standings; a player without one gets their initials.
				echo card_avatar_of($this->user_pic, $user->id, $user->name, 'lg');
				echo $ref_end.'</td></tr>';
			}
			echo '<tr><td align="center" style="height:30px">' . $ref_beg . $user->name;
			echo $ref_end . '</td></tr></table>';
		}
		else if (!is_null($this->mwt_players))
		{
			foreach ($this->mwt_players as $p)
			{
				if ($p->id == $user_id)
				{
					echo $ref_beg . $p->name . $ref_end;
					break;
				}
			}
		}
		else if ($user_id < 0)
		{
			$index = -$user_id - 1;
			echo $ref_beg;
			if (!is_null($this->mapping) && $index < count($this->mapping) && isset($this->mapping[$index]->name))
			{
				echo $this->mapping[$index]->name;
			}
			else
			{
				echo '#' . ($index + 1);
			}
			echo $ref_end;
		}
		echo '</td>';
	}
	
	// Every game of the round filtered out. Without a word here the page is the checkboxes and an
	// empty space below them, which reads as a seating that was never generated.
	private function showAllHidden()
	{
		echo '<p>' . get_label('Every game of this round is hidden by the options above.') . '</p>';
	}

	private function showByTable()
	{
		$num_rounds = count($this->tables);
		$num_tables = $num_rounds > 0 ? count($this->tables[0]) : 0;
		$shown = 0;
		for ($i = 0; $i < $num_tables; ++$i)
		{
			$has_data = false;
			for ($j = 0; $j < $num_rounds; ++$j)
			{
				if (!is_null($this->tables[$j]) && !is_null($this->tables[$j][$i]))
				{
					$has_data = true;
					break;
				}
			}
			if (!$has_data)
			{
				continue;
			}
			++$shown;
			echo '<p><center><h2>' . get_label('Table [0]', $i + 1) . '</h2></center></p>';
			echo '<table class="bordered light seat-grid" width="100%">';
			echo '<tr class="dark"><td width="8%"></td>';
			for ($k = 0; $k < 10; ++$k)
			{
				echo '<td width="9.2%" align="center"><b>'.($k+1).'</b></td>';
			}
			echo '</tr>';
			for ($j = 0; $j < $num_rounds; ++$j)
			{
				if (is_null($this->tables[$j]))
				{
					continue;
				}
				$game = $this->tables[$j][$i];
				if (is_null($game) || count($game) < 10)
				{
					continue;
				}
				echo '<tr><td align="center" class="dark"><b>' . get_label('Game [0]~seating', $j+1) . '</b></td>';
				for ($k = 0; $k < count($game) && $k < 10; ++$k)
				{
					$this->showPlayer($game[$k]);
				}
				echo '</tr>';
			}
			echo '</table>';
		}
		if ($shown == 0)
		{
			$this->showAllHidden();
		}
	}
	
	private function showTableStats()
	{
		if (!is_null($this->tables_pct)) $this->showOptLevelBar($this->tables_pct, 'tables');
		$num_rounds = count($this->tables);
		$num_tables = $num_rounds > 0 ? count($this->tables[0]) : 0;
		$pl = array();
		for ($i = 0; $i < $num_rounds; ++$i)
		{
			$round = &$this->tables[$i];
			if (is_null($round)) { continue; }
			for ($j = 0; $j < count($round); ++$j)
			{
				if (is_null($round[$j])) { continue; }
				for ($k = 0; $k < count($round[$j]) && $k < 10; ++$k)
				{
					$user_id = $round[$j][$k];
					if (!array_key_exists($user_id, $pl))
					{
						$player = new stdClass();
						$player->id = $user_id;
						$player->name = $this->getPlayerName($user_id);
						$player->tables = array_fill(0, $num_tables, 0);
						$pl[$user_id] = $player;
					}
					++$pl[$user_id]->tables[$j];
				}
			}
		}

		$players = array();
		foreach ($pl as $user_id => $player)
		{
			$players[] = $player;
		}
		usort($players, function($p1, $p2) { return strcmp($p1->name, $p2->name); });

		// Painted the way the PvP matrix is: a table a player sits at about as often as the
		// seating owes it to him is white, more often is green, less often is red. His games are
		// shared between the tables, so what is owed is his games divided by them - and the
		// average of the table below says it without any arithmetic here.
		$values = array();
		foreach ($players as $player)
		{
			foreach ($player->tables as $count)
			{
				$values[] = $count;
			}
		}
		$heat = new SeatingHeat($values);

		echo '<table class="bordered light">';
		echo '<tr class="darker"><td width="120"></td>';
		for ($i = 0; $i < $num_tables; ++$i)
		{
			echo '<td width="80" align="center"><b>'.get_label('Table [0]', $i + 1).'</b></td>';
		}
		echo '</tr>';

		foreach ($players as $player)
		{
			if ($player->id == $this->highlight_id)
			{
				echo '<tr class="dark hlt">';
				$cell_attributes = ' class="darker hlt"';
			}
			else
			{
				echo '<tr>';
				$cell_attributes = ' class="dark"';
			}
			$this->showPlayer($player->id, $cell_attributes);
			foreach ($player->tables as $count)
			{
				// The colour goes on the cell itself: the rules of the bordered table are more
				// particular than a class of ours would be, and would win over it.
				echo '<td align="center" style="' . $heat->style($count) . '">' . $count . '</td>';
			}
			echo '</tr>';
		}
		echo '</table>';
	}
	
	// The matrix of this round: who sits with whom and how often, drawn by SeatingMatrix - the
	// same one seating_matrix.php shows the whole width of the window. The seats hold user ids
	// here, and a place nobody is registered for holds a negative number, which the matrix reads
	// as nobody. A game hidden by the filters above is not in it either: this view shows what the
	// page is showing, as the other stats do.
	//
	// Asked for the neighbours it is the other matrix, of who sits next to whom, under the bar of
	// the mixing.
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

		$rounds = array();
		$names = array();
		for ($i = 0; $i < count($this->tables); ++$i)
		{
			$round = array();
			for ($j = 0; $j < count($this->tables[$i]); ++$j)
			{
				if (is_null($this->tables[$i][$j]))
				{
					continue;
				}
				$seats = array();
				foreach ($this->tables[$i][$j] as $user_id)
				{
					$user_id = (int)$user_id;
					$seats[] = $user_id > 0 ? $user_id : 0;
					if ($user_id > 0 && !isset($names[$user_id]))
					{
						$names[$user_id] = $this->getPlayerName($user_id);
					}
				}
				$round[] = $seats;
			}
			$rounds[] = $round;
		}

		$matrix = new SeatingMatrix($rounds, $names, false, $neighbours);
		$matrix->show();
	}

	private function showPvpStats()
	{
		if (!is_null($this->players_pct)) $this->showOptLevelBar($this->players_pct, 'players');
		$highlight_id = -1;
		$pl = array();
		for ($i = 0; $i < count($this->tables); ++$i)
		{
			$table = &$this->tables[$i];
			for ($j = 0; $j < count($table); ++$j)
			{
				for ($k = 0; $k < count($table[$j]) && $k < 10; ++$k)
				{
					$user_id = $table[$j][$k];
					if ($user_id == 0) { continue; }
					if (!array_key_exists($user_id, $pl))
					{
						$player = new stdClass();
						$player->id = $user_id;
						$player->name = $this->getPlayerName($user_id);
						$player->players = array();
						$pl[$user_id] = $player;
					}
				}
			}
		}
		
		foreach ($pl as $user1_id => $player1)
		{
			foreach ($pl as $user2_id => $player2)
			{
				if ($user1_id != $user2_id)
				{
					$player1->players[$user2_id] = 0;
				}
			}
		}
		
		
		for ($i = 0; $i < count($this->tables); ++$i)
		{
			$table = &$this->tables[$i];
			for ($j = 0; $j < count($table); ++$j)
			{
				for ($k = 0; $k < count($table[$j]) && $k < 10; ++$k)
				{
					$user1_id = $table[$j][$k];
					if ($user1_id == 0) { continue; }
					if ($this->highlight_id == $user1_id)
					{
						$highlight_id = $this->highlight_id;
					}
					for ($l = 0; $l < count($table[$j]) && $l < 10; ++$l)
					{
						if ($k != $l)
						{
							$user2_id = $table[$j][$l];
							if ($user2_id == 0) { continue; }
							++$pl[$user2_id]->players[$user1_id];
							++$pl[$user1_id]->players[$user2_id];
						}
					}
				}
			}
		}
		
		$players = array();
		foreach ($pl as $user_id => $player)
		{
			$players[] = $player;
		}
		usort($players, function($p1, $p2) { return strcmp($p1->name, $p2->name); });

		echo '<p><select id="player" onchange="highlight($(\'#player\').val())">';
		show_option(0, $highlight_id, '');
		foreach ($players as $player)
		{
			show_option($player->id, $highlight_id, $player->name);
		}
		echo '</select></p>';
		
		if ($highlight_id > 0)
		{
			$player = $pl[$highlight_id];
			$playing_with = array();
			foreach ($player->players as $pid => $p)
			{
				$index = $p / 2;
				for ($i = count($playing_with); $i <= $index; ++$i)
				{
					$playing_with[] = array();
				}
				$playing_with[$index][] = $pid;
			}
			
			echo '<table class="bordered light" width="100%">';
			echo '<tr class="darker"><th width="80">'.get_label('Games together').'</th><th></th></tr>';
			for ($i = count($playing_with) - 1; $i >= 0; --$i)
			{
				if (count($playing_with[$i]) == 0)
				{
					continue;
				}
				echo '<tr><td align="center" class="dark"><b>'.$i.'</b></td><td>';
				$count = 0;
				foreach ($playing_with[$i] as $user_id)
				{
					if ($count == 0)
					{
						echo '<table class="transp seat-cards"><tr>';
					}
					else if ($count % 10 == 0)
					{
						echo '</tr><tr>';
					}
					$this->showPlayer($user_id);
					++$count;
				}
				if ($count > 0)
				{
					$cols = 10 - $count % 10;
					if ($cols < 10)
					{
						echo '<td colspan="'.$cols.'"></td>';
					}
					echo '</tr></table>';
				}
				echo '</td></tr>';
			}
			echo '</table>';
		}
		else
		{
			$pairs = array();
			$max = 1;
			$sum = 0;
			$min_index = 10000;
			foreach ($players as $player1)
			{
				foreach ($players as $player2)
				{
					if ($player1->id > $player2->id)
					{
						$index = $player1->players[$player2->id] / 2;
						for ($i = count($pairs); $i <= $index; ++$i)
						{
							$pairs[] = 0;
						}
						$max = max(++$pairs[$index], $max);
						$min_index = min($index, $min_index);
						++$sum;
					}
				}
			}
			echo '<table class="bordered light" width="100%">';
			echo '<tr class="darker"><th width="80">'.get_label('Games together').'</th><th width="80">'.get_label('Pairs').'</th><th></th></tr>';
			for ($i = count($pairs) - 1; $i >= $min_index; --$i)
			{
				echo '<tr align="center"><td class="dark"><b>' . $i . '</b></td><td>' . $pairs[$i] . '</td>';
				echo '<td align="left"><img src="images/black_dot.png" width="' . round((760 * $pairs[$i]) / $max) . '" height="12" title="' . $pairs[$i] . ' ('.format_float(100 * $pairs[$i] / $sum, 1).'%)" style="opacity: 0.3;"></td>';
				echo '</tr>';
			}
			echo '</table>';
		}
	}
	
	private function showNumbersStats()
	{
		if (!is_null($this->numbers_pct)) $this->showOptLevelBar($this->numbers_pct, 'numbers');
		$pl = array();
		for ($i = 0; $i < count($this->tables); ++$i)
		{
			$table = &$this->tables[$i];
			for ($j = 0; $j < count($table); ++$j)
			{
				for ($k = 0; $k < count($table[$j]) && $k < 10; ++$k)
				{
					$user_id = $table[$j][$k];
					if (!array_key_exists($user_id, $pl))
					{
						$player = new stdClass();
						$player->id = $user_id;
						$player->name = $this->getPlayerName($user_id);
						$player->numbers = array_fill(0, 10, 0);
						$pl[$user_id] = $player;
					}
					++$pl[$user_id]->numbers[$k];
				}
			}
		}
		
		$players = array();
		foreach ($pl as $user_id => $player)
		{
			$players[] = $player;
		}
		usort($players, function($p1, $p2) { return strcmp($p1->name, $p2->name); });

		// Painted the way the PvP matrix is: a number a player gets about as often as the seating
		// owes it to him is white, more often is green, less often is red. Ten numbers to share
		// between the games he plays, so what is owed is a tenth of them - and the average of the
		// table says it without any arithmetic here.
		$values = array();
		foreach ($players as $player)
		{
			foreach ($player->numbers as $n)
			{
				$values[] = $n;
			}
		}
		$heat = new SeatingHeat($values);

		echo '<table class="bordered light" width="100%">';
		echo '<tr class="darker"><td width="120"></td>';
		for ($i = 0; $i < 10; ++$i)
		{
			echo '<td width="80" align="center"><b>'.($i + 1).'</b></td>';
		}
		echo '</tr>';

		foreach ($players as $player)
		{
			if ($player->id == $this->highlight_id)
			{
				echo '<tr class="dark">';
				$cell_attributes = ' class="darker"';
			}
			else
			{
				echo '<tr>';
				$cell_attributes = ' class="dark"';
			}
			$this->showPlayer($player->id, $cell_attributes);
			for ($i = 0; $i < 10; ++$i)
			{
				// The colour goes on the cell itself: the rules of the bordered table are more
				// particular than a class of ours would be, and would win over it.
				echo '<td align="center" style="' . $heat->style($player->numbers[$i]) . '">' . $player->numbers[$i] . '</td>';
			}
			echo '</tr>';
		}
		echo '</table>';
	}
	
	private function showByGame()
	{
		$by_game = array();
		for ($i = 0; $i < count($this->tables); ++$i)
		{
			$round = &$this->tables[$i];
			if (is_null($round))
			{
				continue;
			}
			for ($j = 0; $j < count($round); ++$j)
			{
				while ($i >= count($by_game))
				{
					$by_game[] = array();
				}
				while ($j >= count($by_game[$i]))
				{
					$by_game[$i][] = NULL;
				}
				$game = $round[$j];
				if (!is_null($game) && count($game) >= 10)
				{
					$by_game[$i][$j] = $round[$j];
				}
			}
		}
		
		$shown = 0;
		for ($i = 0; $i < count($by_game); ++$i)
		{
			$game = $by_game[$i];
			$found = false;
			for ($j = 0; $j < count($game); ++$j)
			{
				if (!is_null($game[$j]))
				{
					$found = true;
					break;
				}
			}
			if (!$found)
			{
				continue;
			}
			
			++$shown;
			echo '<p><center><h2>' . get_label('Game [0]~seating', $i + 1) . '</h2></center></p>';
			echo '<table class="bordered light seat-grid" width="100%">';
			echo '<tr class="dark"><td width="8%"></td>';
			for ($k = 0; $k < 10; ++$k)
			{
				echo '<td width="9.2%" align="center"><b>'.($k+1).'</b></td>';
			}
			echo '</tr>';
			$all_games = true;
			for ($j = 0; $j < count($game); ++$j)
			{
				$table = $game[$j];
				if (is_null($table))
				{
					$all_games = false;
					continue;
				}
				echo '<tr><td align="center" class="dark"><b>' . get_label('Table [0]', $j + 1) . '</b></td>';
				for ($k = 0; $k < count($table) && $k < 10; ++$k)
				{
					$this->showPlayer($table[$k]);
				}
				echo '</tr>';
			}
			if ($all_games)
			{
				foreach ($this->users as $user_id => $user)
				{
					$user->skipping = true;
				}
				foreach ($game as $table)
				{
					foreach ($table as $user_id)
					{
						if ($user_id > 0)
						{
							$user = $this->users[$user_id];
							$user->skipping = false;
						}
					}
				}
				
				$skipping_count = 0;
				foreach ($this->users as $user_id => $user)
				{
					if ($user->skipping)
					{
						++$skipping_count;
					}
				}
				
				if ($skipping_count > 0)
				{
					$rows = 1 + ($skipping_count - 1) / 10;
					echo '<tr class="dark"><td align="center" class="dark"';
					if ($rows > 1)
					{
						echo ' rowspan="' . $rows . '"';
					}
					echo '><b>' . get_label('Skipping') . '</b></td>';
					$col_count = 0;
					foreach ($this->users as $user_id => $user)
					{
						if (!$user->skipping)
						{
							continue;
						}
						
						if ($col_count == 10)
						{
							$col_count = 0;
							echo '</tr><tr class="dark">';
						}
						
						$this->showPlayer($user_id);
						++$col_count;
					}
					echo '</tr>';
				}
			}
			echo '</table>';
		}
		if ($shown == 0)
		{
			$this->showAllHidden();
		}
	}
	
	function changeOp($op)
	{
		if ($this->options & $op)
		{
			return $this->options & ~$op;
		}
		return $this->options | $op;
	}
	
	protected function js()
	{
?>
		function hidePlayed()
		{
			goTo({ops: <?php echo $this->changeOp(HIDE_PLAYED); ?>});
		}
		
		function showIcons()
		{
			goTo({ops: <?php echo $this->changeOp(SHOW_ICONS); ?>});
		}
		
		function onlyMy()
		{
			goTo({ops: <?php echo $this->changeOp(ONLY_MY); ?>});
		}
		
		function onlyHighlighted()
		{
			goTo({ops: <?php echo $this->changeOp(ONLY_HIGHLIGHTED); ?>});
		}
		
		// Marking a player reloads the page: it comes back where it was, not at its top.
		function highlight(userId)
		{
			try { sessionStorage.setItem('seatingScroll', window.scrollY); } catch (e) {}
			goTo({hlt: userId});
		}

		(function()
		{
			var y = null;
			try
			{
				y = sessionStorage.getItem('seatingScroll');
				sessionStorage.removeItem('seatingScroll');
			}
			catch (e) {}
			if (y !== null)
			{
				var restore = function() { window.scrollTo(0, parseInt(y)); };
				$(restore);
				$(window).on('load', restore);
			}
		})();
<?php
		echo SeatingMatrix::script();
	}
}

$page = new Page();
$page->run(get_label('Seating'));

?>