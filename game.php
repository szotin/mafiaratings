<?php

require_once 'include/page_base.php';
require_once 'include/game.php';
require_once 'include/event.php';
require_once 'include/cards.php';
require_once 'include/stream.php';

class Page extends PageBase
{
	protected function add_headers()
	{
		global $_lang;
		// Through versioned_asset like everything page_base.php loads: these are built files that
		// change under the same name, and without the modification time in the address a browser
		// keeps handing back the copy it already has.
		// Only for the game itself. game.css imports common.css once more, after site.css, and
		// the old rules come back over the band of the screens before the game - the way back
		// turned into an empty pill with its word under it.
		if ($this->is_game_screen())
		{
			echo '<link rel="stylesheet" href="' . versioned_asset('game.css') . '" type="text/css" media="screen" />';
			// The look of the site over it, and the whole window for the game - see game_look.css.
			echo '<link rel="stylesheet" href="' . versioned_asset('game_look.css') . '" type="text/css" media="screen" />';
		}
		echo '<script src="' . versioned_asset('js/game.js') . '"></script>';
		echo '<script src="' . versioned_asset('js/game-ui.js') . '"></script>';
		echo '<script src="' . versioned_asset('js/game_' . get_lang_code($_lang) . '.js') . '"></script>';
		// The voice of the game. Its phrases are in the language of the game, which is not always the
		// language of the page, so all three are loaded; the page's is taken when the game has none.
		echo '<script src="' . versioned_asset('js/game-voice.js') . '"></script>';
		echo '<script src="' . versioned_asset('js/voice_en.js') . '"></script>';
		echo '<script src="' . versioned_asset('js/voice_ru.js') . '"></script>';
		echo '<script src="' . versioned_asset('js/voice_ua.js') . '"></script>';
		echo '<script>var _voicePageLang = "' . get_lang_code($_lang) . '";</script>';
		// The music of the night, if the referee picked a collection in the settings of the game.
		echo '<script src="' . versioned_asset('js/game-music.js') . '"></script>';
	}
	
	// The game itself is drawn by js/game-ui.js and has a look of its own (game.css). The screens
	// before it - the game day, the table, the game, the unfinished games - are pages of the site.
	private function is_game_screen()
	{
		return !$this->unfinished && ($this->demo || $this->has_game());
	}

	// Whether a game of a table is open: one of its games, or the test game, which is number 0 -
	// see GAME_NUM_TEST in include/constants.php.
	private function has_game()
	{
		return $this->event_id > 0 && $this->table_num > 0 && ($this->game_num > 0 || $this->test);
	}

	// The band of the screens before the game: what is being chosen, and where.
	protected function show_title()
	{
		global $_lang, $_profile;

		if ($this->is_game_screen())
		{
			return; // no title to save space for the game
		}

		$sub = '';
		$actions = '';
		$art = '';
		$facts = array();
		if ($this->unfinished)
		{
			$title = get_label('Unfinished games');
		}
		else if ($this->event_id <= 0)
		{
			$title = get_label('The game');
			$sub = get_label('Choose a game day');
			if ($this->tournament_id > 0)
			{
				$create = 'mr.createRound(' . $this->tournament_id . ', true)';
				$create_title = get_label('Create [0]', get_label('tournament round'));
			}
			else
			{
				$create = 'mr.createEvent(' . ($this->club_id > 0 ? $this->club_id : 'undefined') . ', true)';
				$create_title = get_label('Create [0]', get_label('event'));
			}
			$actions =
				'<a class="btn ghost" href="game.php?demo=1">' . PageBase::icon('play') . '<span>' . get_label('Demo game') . '</span></a>' .
				'<a class="btn" href="#" onclick="' . $create . '; return false;">' . PageBase::icon('plus') . '<span>' . $create_title . '</span></a>';
		}
		else
		{
			// The game day and its tournament said in full, every one of them a link: whoever is
			// about to referee wants to look at them now and then.
			list ($event_name, $event_flags, $event_icon, $start_time, $duration, $tournament_id, $tournament_name, $tournament_flags, $tournament_icon, $club_id, $club_name, $club_flags, $club_icon, $address_id, $address_name, $timezone) = Db::record(get_label('event'),
				'SELECT ne.name, e.flags, e.icon, e.start_time, e.duration, t.id, nt.name, t.flags, t.icon, c.id, nc.name, c.flags, c.icon, a.id, na.name, ct.timezone FROM events e' .
				' JOIN names ne ON ne.id = e.name_id AND (ne.langs & '.$_lang.') <> 0' .
				' LEFT OUTER JOIN tournaments t ON t.id = e.tournament_id' .
				' LEFT OUTER JOIN names nt ON nt.id = t.name_id AND (nt.langs & '.$_lang.') <> 0' .
				' JOIN clubs c ON c.id = e.club_id' .
				' JOIN names nc ON nc.id = c.name_id AND (nc.langs & '.$_lang.') <> 0' .
				' JOIN addresses a ON a.id = e.address_id' .
				' JOIN names na ON na.id = a.name_id AND (na.langs & '.$_lang.') <> 0' .
				' JOIN cities ct ON ct.id = a.city_id' .
				' WHERE e.id = ?', $this->event_id);
			$event_url = 'event.php?bck=1&id=' . $this->event_id;
			$where = is_null($tournament_name) ? $event_name : $tournament_name . ': ' . $event_name;
			if ($this->table_num <= 0)
			{
				$title = '<a href="' . $event_url . '">' . $where . '</a>';
				$sub = get_label('Choose a table');
			}
			else
			{
				$title = get_label('Table [0]', $this->table_num);
				$sub = get_label('Choose a game');
			}

			$pic = new Picture(EVENT_PICTURE, new Picture(TOURNAMENT_PICTURE, new Picture(CLUB_PICTURE)));
			$pic->
				set($this->event_id, $event_name, $event_flags, $event_icon)->
				set($tournament_id, $tournament_name, $tournament_flags, $tournament_icon)->
				set($club_id, $club_name, $club_flags, $club_icon);
			$art = '<a class="eh-art" href="' . $event_url . '">' . PageBase::capture(function() use ($pic) { $pic->show(ICONS_DIR, false); }) . '</a>';

			if (!is_null($tournament_id))
			{
				$facts[] = array('trophy', '<a href="tournament.php?bck=1&id=' . $tournament_id . '">' . $tournament_name . '</a>');
			}
			$facts[] = array('cal', '<a href="' . $event_url . '">' . $event_name . '</a>');
			$facts[] = array('status', format_date_period($start_time, $duration, $timezone, true));
			$facts[] = array('users', '<a href="club_main.php?bck=1&id=' . $club_id . '">' . $club_name . '</a>');
			$facts[] = array('pin', '<a href="address_info.php?bck=1&id=' . $address_id . '">' . $address_name . '</a>');
		}

		echo '<div class="page-hd"><div class="game-hd">' . $art . '<div><h1>' . $title . '</h1>';
		if ($sub != '')
		{
			echo '<p class="page-hd-sub">' . $sub . '</p>';
		}
		echo '</div></div><div class="page-hd-side"><div class="page-hd-acts">' . $actions . '</div>';
		show_back_button();
		echo '</div></div>';
		if (count($facts) > 0)
		{
			echo '<dl class="eh-facts game-facts">';
			foreach ($facts as $fact)
			{
				echo '<div><dt>' . PageBase::icon($fact[0]) . '</dt><dd>' . $fact[1] . '</dd></div>';
			}
			echo '</dl>';
		}
	}

	protected function content_class()
	{
		return $this->is_game_screen() ? 'game-page' : 'site-look';
	}

	// The game takes the whole window: no header, no footer, nothing to scroll.
	protected function body_class()
	{
		return $this->is_game_screen() ? 'game-full' : '';
	}

	protected function prepare()
	{
		$this->club_id = 0;
		$this->tournament_id = 0;
		$this->event_id = 0;
		$this->table_num = 0;
		$this->game_num = 0;
		$this->demo = false;
		$this->test = false;
		$this->unfinished = false;
		
		if (isset($_REQUEST['event_id']))
		{
			$this->event_id = (int)$_REQUEST['event_id'];
			list ($this->club_id, $this->tournament_id) = Db::record(get_label('event'), 'SELECT club_id, tournament_id FROM events WHERE id = ?', $this->event_id);
			$this->club_id = (int)$this->club_id;
			$this->tournament_id = is_null($this->tournament_id) ? 0 : (int)$this->tournament_id;
			
			if (isset($_REQUEST['table_num']))
			{
				$this->table_num = (int)$_REQUEST['table_num'];
			}
			if (isset($_REQUEST['game_num']))
			{
				$this->game_num = (int)$_REQUEST['game_num'];
				// Game 0 of a table is its test game, for setting the broadcast up - see
				// GAME_NUM_TEST in include/constants.php.
				$this->test = ($this->game_num == GAME_NUM_TEST && $this->table_num > 0);
			}
		}
		else if (isset($_REQUEST['tournament_id']))
		{
			$this->tournament_id = (int)$_REQUEST['tournament_id'];
			list ($this->club_id) = Db::record(get_label('tournament'), 'SELECT club_id FROM tournaments WHERE id = ?', $this->tournament_id);
			$this->club_id = (int)$this->club_id;
		}
		else if (isset($_REQUEST['club_id']))
		{
			$this->club_id = (int)$_REQUEST['club_id'];
		}
		else if (isset($_REQUEST['bug_id']))
		{
			$bug_id = (int)$_REQUEST['bug_id'];
			list ($event_id, $table_num, $game_num, $game, $log) = Db::record('bug', 'SELECT event_id, table_num, game_num, game, log FROM bug_reports WHERE id = ?', $bug_id);
			
			$langs = array();
			$lang = LANG_NO;
			while (($lang = get_next_lang($lang, LANG_ALL)) != LANG_NO)
			{
				$l = new stdClass();
				$l->code = get_lang_code($lang);
				$l->name = get_lang_str($lang);
				$langs[] = $l;
			}
			
			$data = new stdClass();
			$data->game = json_decode($game);
			$data->log = json_decode($log);
			$data->regs = get_event_reg_array($event_id);
			$data->langs = $langs;
			$_SESSION['demogame'] = $data;
			
			$this->table_num = $table_num;
			$this->game_num = $game_num;
			$this->demo = true;
		}
		else if (isset($_REQUEST['demo']))
		{
			$this->table_num = 1;
			$this->game_num = 1;
			$this->demo = true;
		}
		else if (isset($_REQUEST['unfinished']))
		{
			$this->unfinished = true;
		}
	}
	
	// The game days going on now where the referee may referee, as cards; the unfinished games of the
	// referee said over them. A game day that starts within the hour is there too, marked with how soon it
	// starts: choosing it asks whether to start it right now, and starting it moves its beginning to now
	// (the start_now op of api/ops/event.php). And one that is over stays a while longer, marked as over
	// and after the others: it goes on if a new game is started in it - see EVENT_ALIVE_TIME.
	private function select_event()
	{
		global $_lang, $_profile;

		// Only a referee chooses a game day, and the lists below are theirs. Without the login,
		// game.php with no club and no tournament read the user_id of nobody.
		check_permissions(PERMISSION_USER);

?>
		<script>
		// How soon the game day starts, in whole minutes, said on its card; once it has started the card is an
		// ordinary one. Counted by the clock of the site: the clock of a tablet at the table may be off.
		var serverClockAhead = <?php echo time(); ?> - Date.now() / 1000;
		function soonEvents()
		{
			var now = Date.now() / 1000 + serverClockAhead;
			var left = 0;
			$('a.pick.is-soon').each(function()
			{
				var card = $(this);
				var minutes = Math.ceil((card.data('start') - now) / 60);
				if (minutes > 0)
				{
					card.find('.soon-chip').text("<?php echo get_label('Starts in [0] min'); ?>".replace('[0]', minutes));
					++left;
				}
				else
				{
					card.removeClass('is-soon').removeAttr('onclick').find('.soon-chip').remove();
				}
			});
			if (left > 0)
			{
				setTimeout(soonEvents, 15000);
			}
		}

		function startEvent(card, eventId)
		{
			var eventName = $('<div>').text($(card).find('.pick-title').text()).html(); // the dialog takes html
			dlg.yesNo("<?php echo get_label('Do you want to start [0] right now?'); ?>".replace('[0]', eventName), null, null, function()
			{
				json.post('api/ops/event.php', { op: 'start_now', event_id: eventId }, function()
				{
					goTo('game.php', { bck: 1, event_id: eventId });
				});
			});
			return false;
		}

		$(soonEvents);
		</script>
<?php
		$condition = new SQL('UNIX_TIMESTAMP() + ' . EVENT_SOON_TIME . ' >= e.start_time AND ' . event_open_for_games_sql());
		if ($this->club_id > 0)
		{
			$condition->add(' AND e.club_id = ?', $this->club_id);
			check_permissions(PERMISSION_CLUB_REFEREE, $this->club_id);
		}
		if ($this->tournament_id > 0)
		{
			$condition->add(' AND e.tournament_id = ?', $this->tournament_id);
			check_permissions(PERMISSION_CLUB_REFEREE | PERMISSION_TOURNAMENT_REFEREE, $this->club_id, $this->tournament_id);
		}
		if (!is_permitted(PERMISSION_ADMIN))
		{
			$condition->add(
				' AND ( e.club_id IN (SELECT club_id FROM club_regs WHERE (flags & ' . USER_PERM_REFEREE . ') <> 0 AND user_id = ?)' .
				' OR e.id IN (SELECT event_id FROM event_regs WHERE (flags & ' . USER_PERM_REFEREE . ') <> 0 AND user_id = ?)' .
				' OR e.tournament_id IN (SELECT tournament_id FROM tournament_regs WHERE (flags & ' . USER_PERM_REFEREE . ') <> 0 AND user_id = ?))', $_profile->user_id, $_profile->user_id, $_profile->user_id);
		}

		list ($unfinished_count) = Db::record(get_label('game'), 'SELECT COUNT(*) FROM current_games WHERE user_id = ?', $_profile->user_id);
		if ($unfinished_count > 0)
		{
			echo '<div class="game-note">' . PageBase::icon('status') . '<span>' . get_label('You have unfinished games. Please finish or cancel them.') . '</span>';
			echo '<a class="btn" href="game.php?bck=1&unfinished=1">' . get_label('Unfinished games') . ' (' . $unfinished_count . ')</a></div>';
		}

		$event_pic = new Picture(EVENT_PICTURE, new Picture(TOURNAMENT_PICTURE, new Picture(CLUB_PICTURE)));
		$query = new DbQuery(
			'SELECT c.id, nc.name, c.flags, c.icon, e.id, ne.name, e.start_time, e.duration, e.flags, e.icon, ct.timezone, t.id, nt.name, t.flags, t.icon, na.name' .
			' FROM events e' .
			' JOIN names ne ON ne.id = e.name_id AND (ne.langs & '.$_lang.') <> 0' .
			' JOIN clubs c ON e.club_id = c.id' .
			' JOIN names nc ON nc.id = c.name_id AND (nc.langs & '.$_lang.') <> 0' .
			' JOIN addresses a ON e.address_id = a.id' .
			' JOIN names na ON na.id = a.name_id AND (na.langs & '.$_lang.') <> 0' .
			' LEFT OUTER JOIN tournaments t ON e.tournament_id = t.id' .
			' LEFT OUTER JOIN names nt ON nt.id = t.name_id AND (nt.langs & '.$_lang.') <> 0' .
			' JOIN cities ct ON a.city_id = ct.id WHERE ',
			$condition);
		$query->add(' ORDER BY (e.start_time + e.duration < UNIX_TIMESTAMP()), e.start_time, e.id');
		$count = 0;
		$now = time();
		while ($row = $query->next())
		{
			list ($club_id, $club_name, $club_flags, $club_icon, $event_id, $event_name, $start_time, $duration, $event_flags, $event_icon, $timezone, $tour_id, $tour_name, $tour_flags, $tour_icon, $addr_name) = $row;
			$start_time = (int)$start_time;
			if ($count++ == 0)
			{
				echo '<div class="pick-grid">';
			}
			$event_pic->
				set($event_id, $event_name, $event_flags, $event_icon)->
				set($tour_id, $tour_name, $tour_flags, $tour_icon)->
				set($club_id, $club_name, $club_flags, $club_icon);
			$soon = ($start_time > $now);
			echo '<a class="pick' . ($soon ? ' is-soon' : '') . '" href="game.php?bck=1&event_id=' . $event_id . '"';
			if ($soon)
			{
				echo ' data-start="' . $start_time . '" onclick="return startEvent(this, ' . $event_id . ')"';
			}
			echo '>' . card_logo($event_pic, is_null($tour_name) ? $event_name : $tour_name);
			if (!is_null($tour_name))
			{
				echo '<span class="pick-sub">' . $tour_name . '</span>';
			}
			echo '<span class="pick-title">' . $event_name . '</span>';
			if ($soon)
			{
				echo '<span class="chip soon-chip">' . get_label('Starts in [0] min', (int)ceil(($start_time - $now) / 60)) . '</span>';
			}
			else if ($start_time + (int)$duration < $now)
			{
				echo '<span class="chip">' . get_label('Over~event') . '</span>';
			}
			// The club and the date at the bottom of the card, so the dates of a row are level (see .pick-foot in site.css).
			echo '<span class="pick-sub pick-foot">' . PageBase::icon('users') . $club_name . '</span>';
			echo '<span class="pick-sub">' . PageBase::icon('status') . format_date($start_time, $timezone, true) . '</span>';
			echo '</a>';
		}
		if ($count > 0)
		{
			echo '</div>';
		}
		else
		{
			echo '<p class="empty">' . get_label('No events found.') . '</p>';
		}
	}

	// Over the tables and over the games of a game day that has ended: that it has, and whether it can be
	// gone on with. Its Play button leads straight to the tables, past the cards that say so.
	private function show_event_over($tournament_id, $start_time, $duration)
	{
		if ((int)$start_time + (int)$duration >= time())
		{
			return;
		}
		echo '<div class="game-note">' . PageBase::icon('status') . '<span>';
		if (is_event_open_for_games($tournament_id, $start_time, $duration))
		{
			echo get_label('The event is over. It goes on if you start a new game.');
		}
		else
		{
			echo get_label('The event is over. New games can not be started in it any more.');
		}
		echo '</span></div>';
	}

	// The tables of the game day: as many as its seating has, or one more than have been played at.
	private function select_table()
	{
		global $_lang;

		list ($misc, $event_id, $tournament_id, $club_id, $start_time, $duration) = Db::record(get_label('event'), 'SELECT misc, id, tournament_id, club_id, start_time, duration FROM events WHERE id = ?', $this->event_id);
		check_permissions(PERMISSION_CLUB_REFEREE | PERMISSION_EVENT_REFEREE | PERMISSION_TOURNAMENT_REFEREE, $club_id, $event_id, $tournament_id);
		$this->show_event_over($tournament_id, $start_time, $duration);

		$num_tables = -1;
		if (!is_null($misc))
		{
			$misc = json_decode($misc);
			// The rounds themselves and not just the seating around them: a seating saved
			// without them lays nothing out, and reading them off it handed count() a null,
			// which on PHP 8 is a TypeError and takes the page down instead of warning. Such
			// a seating is no seating, so the count below falls through to what has actually
			// been played. The same guard stream_text_tables() makes.
			if (isset($misc->seating->rounds) && is_array($misc->seating->rounds))
			{
				$t = $misc->seating->rounds;
				$num_tables = (count($t) > 0 && is_array($t[0])) ? count($t[0]) : 0;
			}
		}
		if ($num_tables < 0)
		{
			list ($max_table_num1) = Db::record(get_label('game'), 'SELECT MAX(table_num) FROM games WHERE event_id = ?', $this->event_id);
			$max_table_num1 = is_null($max_table_num1) ? 0 : (int)$max_table_num1;
			list ($max_table_num2) = Db::record(get_label('game'), 'SELECT MAX(table_num) FROM current_games WHERE event_id = ?', $this->event_id);
			$max_table_num2 = is_null($max_table_num2) ? 0 : (int)$max_table_num2;
			$num_tables = max($max_table_num1, $max_table_num2) + 1;
		}

		// How far every table has got: the games finished and the games going on.
		$played = array();
		$query = new DbQuery('SELECT table_num, COUNT(*) FROM games WHERE event_id = ? AND (flags & ' . GAME_FLAG_CANCELED . ') = 0 GROUP BY table_num', $this->event_id);
		while ($row = $query->next())
		{
			$played[(int)$row[0]] = (int)$row[1];
		}
		$playing = array();
		$query = new DbQuery('SELECT table_num, COUNT(*) FROM current_games WHERE event_id = ? AND ' . current_game_alive_sql('') . ' GROUP BY table_num', $this->event_id);
		while ($row = $query->next())
		{
			$playing[(int)$row[0]] = (int)$row[1];
		}

		echo '<div class="pick-grid tables">';
		for ($i = 1; $i <= $num_tables; ++$i)
		{
			echo '<a class="pick" href="game.php?bck=1&event_id=' . $this->event_id . '&table_num=' . $i . '">';
			echo '<span class="pick-label">' . get_label('Table') . '</span><span class="pick-num">' . $i . '</span>';
			if (isset($playing[$i]))
			{
				echo '<span class="chip live">' . get_label('playing now') . '</span>';
			}
			if (isset($played[$i]))
			{
				echo '<span class="pick-sub">' . get_label('Games played') . ': ' . $played[$i] . '</span>';
			}
			echo '</a>';
		}
		echo '</div>';
	}

	// The games of the table: the finished ones lead to their pages, the one going on to the game,
	// one taken by another referee asks whether to take it over, and the next one starts a new game.
	private function select_game()
	{
		global $_lang, $_profile;

		list ($misc, $event_id, $tournament_id, $club_id, $start_time, $duration) = Db::record(get_label('event'), 'SELECT misc, id, tournament_id, club_id, start_time, duration FROM events WHERE id = ?', $this->event_id);
		check_permissions(PERMISSION_CLUB_REFEREE | PERMISSION_EVENT_REFEREE | PERMISSION_TOURNAMENT_REFEREE, $club_id, $event_id, $tournament_id);
		$this->show_event_over($tournament_id, $start_time, $duration);

		$num_games = -1;
		if (!is_null($misc))
		{
			$misc = json_decode($misc);
			if (isset($misc->seating->rounds) && is_array($misc->seating->rounds))
			{
				$rounds = $misc->seating->rounds;
				if (count($rounds) > 0 && is_array($rounds[0]) && $this->table_num <= count($rounds[0]))
				{
					$num_games = count($rounds);
				}
			}
		}
		$games = $num_games > 0 ? array_fill(0, $num_games, NULL) : array();

		$query = new DbQuery(
			'SELECT g.game_num, g.user_id, n.name'.
			' FROM current_games g'.
			' JOIN users u ON u.id = g.user_id'.
			' JOIN names n ON n.id = u.name_id AND (n.langs & '.$_lang.') <> 0'.
			' WHERE event_id = ? AND table_num = ? AND game_num > 0', $this->event_id, $this->table_num); // the test game is none of the games of the table
		while ($row = $query->next())
		{
			list ($game_num, $user_id, $user_name) = $row;
			$index = $game_num - 1;
			while ($index >= count($games))
			{
				$games[] = NULL;
			}
			$games[$index] = new stdClass();
			$games[$index]->user_id = (int)$user_id;
			$games[$index]->user_name = $user_name;
		}

		$query = new DbQuery('SELECT id, game_num, flags, result FROM games WHERE event_id = ? AND table_num = ?', $this->event_id, $this->table_num);
		while ($row = $query->next())
		{
			$r = new stdClass();
			list ($r->game_id, $game_num, $r->flags, $r->result) = $row;
			$index = $game_num - 1;
			while ($index >= count($games))
			{
				$games[] = NULL;
			}
			$games[$index] = $r;
		}
		if ($num_games <= 0)
		{
			$games[] = NULL;
		}

		echo '<div class="pick-grid tables">';
		for ($i = 0; $i < count($games); ++$i)
		{
			$r = $games[$i];
			$game_url = 'game.php?bck=1&event_id=' . $this->event_id . '&table_num=' . $this->table_num . '&game_num=' . ($i + 1);
			$class = 'pick';
			$onclick = '';
			if (is_null($r))
			{
				$class .= ' is-new';
				$url = $game_url;
				$state = '<span class="pick-sub">' . get_label('New game') . '</span>';
			}
			else if (isset($r->game_id))
			{
				$class .= ' is-done';
				$url = 'view_game.php?bck=1&event_id=' . $event_id . '&id=' . $r->game_id;
				if ($r->result <= 0)
				{
					$state = '<span class="pick-sub">' . get_label('Playing using different method') . '</span>';
					$url = NULL;
				}
				else if ($r->flags & GAME_FLAG_CANCELED)
				{
					$state = '<span class="chip off">' . get_label('Canceled~game') . '</span>';
				}
				else
				{
					$state = '<span class="chip">' . get_label('Complete') . '</span>';
				}
			}
			else if ($r->user_id == $_profile->user_id)
			{
				$url = $game_url;
				$state = '<span class="chip live">' . get_label('Playing now') . '</span>';
			}
			else
			{
				$class .= ' is-busy';
				$url = '#';
				$onclick = ' onclick="ownGame(' . $this->event_id . ',' . $this->table_num . ',' . ($i + 1) . ',' . $r->user_id . ',\'' . get_label('[0] is already moderating this game. Do you want to take is over from them?', $r->user_name) . '\'); return false;"';
				$state = '<span class="pick-sub">' . get_label('Moderated by [0] now', $r->user_name) . '</span>';
			}

			$inner = '<span class="pick-label">' . get_label('Game') . '</span><span class="pick-num">' . ($i + 1) . '</span>' . $state;
			if (is_null($url))
			{
				echo '<div class="' . $class . '">' . $inner . '</div>';
			}
			else
			{
				echo '<a class="' . $class . '" href="' . $url . '"' . $onclick . '>' . $inner . '</a>';
			}
		}
		echo '</div>';
	}

	private function game()
	{
		global $_lang, $_profile;
		
		if ($this->event_id > 0)
		{
			list ($event_name, $event_flags, $event_icon, $tournament_id, $tournament_name, $tournament_flags, $tournament_icon, $club_id, $club_name, $club_flags, $club_icon) = 
				Db::record(get_label('event'), 
				'SELECT ne.name, e.flags, e.icon, t.id, nt.name, t.flags, t.icon, c.id, nc.name, c.flags, c.icon'.
				' FROM events e'.
				' JOIN names ne ON ne.id = e.name_id AND (ne.langs & '.$_lang.') <> 0'.
				' LEFT OUTER JOIN tournaments t ON t.id = e.tournament_id'.
				' LEFT OUTER JOIN names nt ON nt.id = t.name_id AND (nt.langs & '.$_lang.') <> 0'.
				' JOIN clubs c ON c.id = e.club_id'.
				' JOIN names nc ON nc.id = c.name_id AND (nc.langs & '.$_lang.') <> 0'.
				' WHERE e.id = ?', $this->event_id);
			check_permissions(PERMISSION_CLUB_REFEREE | PERMISSION_EVENT_REFEREE | PERMISSION_TOURNAMENT_REFEREE, $club_id, $this->event_id, $tournament_id);
		}
		else
		{
			$event_name = get_label('Demo');
		}
		
		if ($this->event_id > 0)
		{
			$pic = new Picture(EVENT_PICTURE, new Picture(TOURNAMENT_PICTURE, new Picture(CLUB_PICTURE)));
			$pic->
				set($this->event_id, $event_name, $event_flags, $event_icon)->
				set($tournament_id, $tournament_name, $tournament_flags, $tournament_icon)->
				set($club_id, $club_name, $club_flags, $club_icon);
		}
		else
		{
			// The demo is open to whoever has not logged in too, and they have no picture of their own.
			$pic = new Picture(USER_PICTURE);
			if ($_profile != NULL)
			{
				$pic->set($_profile->user_id, $_profile->user_name, 0, $_profile->user_icon);
			}
			
			echo '<div id="demo">'.get_label('Demo').'</div>';
		}
		// The word over the table while the referee has the game paused - see _uiShowPause() in js/src/game-ui.js.
		echo '<div id="paused"></div>';

		$back_page = get_back_page();
		echo '<ul id="ops-menu" style="position:absolute;" hidden>';
		// The whole screen for the game: on a phone the address bar and the system bars take a good part of
		// it, so it is the first thing offered. Hidden where the browser cannot do it (an iPhone) - see gameFullScreen().
		echo '<li id="fullscreen" class="ops-item"><a href="#" onclick="gameFullScreen()">'.$this->ops_icon('expand').' '.get_label('Full screen').'</a></li>';
		echo '<li type="separator"></li>';
		if (empty($back_page))
		{
			echo '<li id="back" class="ops-item"><a href="#" onclick="goTo({game_num:undefined, demo:undefined})">'.$this->ops_icon('chev-l').' '.get_label('Back').'</li>';
		}
		else
		{
			echo '<li id="back" class="ops-item"><a href="'.$back_page.'">'.$this->ops_icon('chev-l').' '.get_label('Back').'</li>';
		}
		echo '<li id="cancel" class="ops-item danger"><a href="#" onclick="uiCancelGame(\''.$back_page.'\')">'.$this->ops_icon('ban').' '.get_label('Cancel the game').'</li>';
		echo '<li type="separator"></li>';
		if ($this->event_id > 0)
		{
			echo '<li id="bug" class="ops-item"><a href="#" onclick="uiBugReport()">'.$this->ops_icon('bug').' '.get_label('Report a bug').'</li>';
			echo '<li type="separator"></li>';
			// echo '<li id="voting" class="ops-item"><a href="#" onclick="gameToggleVoting()"><img src="images/vote.png" class="text"> <span id="voting-txt">'.get_label('Cancel voting').'</span></a></li>';
			// echo '<li type="separator"></li>';
			// Everything about the stream is set up on one page now - the addresses of the
			// overlays, what is shown between games, and which scene goes with which phase
			// of the game. A round of a tournament is set up through its tournament, so the
			// question asked here is the one that page will ask - but the page is opened on
			// the round being played, so that the recordings it lists are this round's.
			if (is_null($tournament_id)
				? is_permitted(PERMISSION_CLUB_MANAGER | PERMISSION_EVENT_MANAGER | PERMISSION_CLUB_REFEREE | PERMISSION_EVENT_REFEREE, $club_id, $this->event_id)
				: is_permitted(PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER | PERMISSION_CLUB_REFEREE | PERMISSION_TOURNAMENT_REFEREE, $club_id, $tournament_id))
			{
				echo '<li id="obs" class="ops-item"><a href="#" onclick="goTo(\'streams.php\',{bck:1,';
				echo 'event_id:' . $this->event_id;
				echo '})">'.$this->ops_icon('broadcast').' '.get_label('OBS').'</a></li>';
			}

			// Which scene the game asks for in each of its phases, in a dialog over the table.
			// The buttons under the game open it too, but only while there is nothing set up -
			// once there is, Auto is a switch and this is the way back in. See sceneSetupShow().
			if ($this->may_switch_scenes())
			{
				echo '<li id="scene-setup-item" class="ops-item"><a href="#" onclick="sceneSetupShow()">';
				echo $this->ops_icon('swap').' '.get_label('Automatic switching').'</a></li>';
			}
		}
		echo '<li id="settings" class="ops-item"><a href="#" onclick="uiSetRules()">'.$this->ops_icon('book').' '.get_label('Rules').'</a></li>';
		echo '<li id="settings" class="ops-item"><a href="#" onclick="uiSettings()">'.$this->ops_icon('settings').' '.get_label('Settings').'</a></li>';
		echo '</ul>';
		
		// In a box as tall as the window leaves it, and never taller: the table fills it, and Back and
		// Next under it stay in the window whatever the rows hold - see game_look.css.
		echo '<div class="game-table">';
		echo '<table class="bordered" width="100%" id="players">';
		echo '<tr class="day-empty header-row" align="center"><td id="head" colspan="5">';
		
		echo '<table class="transp" width="100%">';
		echo '<tr>';
		echo '<td width="64">';
		echo '<button id="ops" class="ops">';
		if ($this->event_id <= 0 && $_profile == NULL)
		{
			echo PageBase::icon('user');
		}
		else
		{
			$pic->show(ICONS_DIR, false, 60);
		}
		echo '</button>';
		echo '</td>';
		echo '<td align="center">';
		echo '<table class="transp" id="status-box" width="100%">';
		echo '<tr><td id="status-title"></td></tr>';
		echo '<tr><td id="status"></td></tr>';
		echo '</table>';
		echo '</td>';
		
		echo '<td width="320" id="clock">';
		// echo '<table id="t-area" class="timer timer-0" width="100%"><tr>';
		// echo '<td width="1"><button id="timerBtn" class="timer" onclick="uiToggleTimer()"><img id="timerImg" src="images/resume_big.png" class="timer"></button></td>';
		// echo '<td><div id="timer" class="timer"></div></td>';
		// echo '<td width="1"><button class="timer" onclick="uiIncTimer(-10)"><img src="images/dec_big.png" class="timer"></button></td>';
		// echo '<td width="1"><button class="timer" onclick="uiIncTimer(10)"><img src="images/inc_big.png" class="timer"></button></td>';
		// echo '</tr></table>';
		echo '</td>';
		
		echo '</tr>';
		echo '</table>';
		
		echo '</td></tr>';
		
		for ($i = 0; $i < 10; ++$i)
		{
			echo '<tr class="day-alive player-row" id="r'.$i.'">';
			echo '<td width="20" align="center" id="num'.$i.'">'.($i+1).'</td>';
			echo '<td id="name'.$i.'">';
			
			echo '<table class="invis" width="100%"><tr>';
			// One button to a seat: it opens the players to choose from, and a player who is not
			// among them yet is made from inside that - see form/event_register_player.php. Making
			// one used to have a button of its own in every row, ten of them for something done
			// once in a while, each taking width from the name beside it.
			echo '<td width="24"><button id="reg-'.$i.'" class="icon" onclick="uiRegisterPlayer('.$i.')" title="'.get_label('Register player').'">'.PageBase::icon('user').'</button></td>';
			echo '<td id="pselect'.$i.'"><select id="player'.$i.'" onchange="uiSetPlayer('.$i.')"></select></td>';
			echo '<td id="controlx'.$i.'" width="114" align="right"></td>';
			echo '</tr></table>';
			echo '</td>';
			
			echo '<td id="panel'.$i.'" width="114"></td>';
			echo '<td id="control'.$i.'" width="160"></td>';
			echo '<td id="btns-'.$i.'" width="60" align="center"></td>';
			echo '</tr>';
		}
		echo '<tr class="day-empty footer-row" id="r-1">';
		echo '<td colspan="3">';
		echo '<table class="invis" width="100%"><tr>';
		echo '<td width="36"><img id="saving-img" border="0" src="images/connected.png"></td><td>'.get_label('version').' <span id="version"></span></td>';
		echo '<td id="saving"></td>';
		// Which game this is, and the way into what the referee enters. On a narrow table the name
		// of the round is left out: it took three lines of a button one line tall, and what was left
		// of it was cut off at the edge of the row. Both are printed and the table shows the one that
		// fits - see .g-tight in game_look.css - because which it is only becomes known once the
		// table has been measured in the window.
		if ($this->test)
		{
			$game_id = get_label('[0]: Table [1]. Test game.', $event_name, $this->table_num);
			$game_brief = get_label('Table [0], test game', $this->table_num);
		}
		else
		{
			$game_id = get_label('[0]: Table [1]. Game [2].', $event_name, $this->table_num, $this->game_num);
			$game_brief = get_label('Table [0], Game [1]', $this->table_num, $this->game_num);
		}
		echo '<td align="right"><button id="game-id" class="config-btn" onclick="uiConfig()" title="'.htmlspecialchars($game_id, ENT_QUOTES).'">';
		echo '<b class="g-full">'.$game_id.'</b>';
		echo '<b class="g-brief">'.$game_brief.'</b></button></td>';
		echo '</tr></table>';
		echo '</td>';
		// The button of the foot (no nomination, no check...) and the nominees share the last two columns: the
		// nominees take whatever the button leaves, rather than the narrow column of the warnings alone.
		echo '<td colspan="2"><div class="foot-ctl"><div id="control-1"></div><div id="noms"></div></div></td>';
		echo '</tr>';
		echo '</table>';
		echo '</div>';
		
		echo '<div class="btn-panel"><table class="transp" width="100%"><tr>';
		echo '<td><button class="game-btn" id="game-back" onclick="uiBack()" title="' . get_label('Back') . '">' . PageBase::icon('chev-l') . '</button></td>';
		echo '<td align="center"><span id="music-box"></span><span id="pause-box"></span><div id="scene-btns"></div></td>';
		echo '<td align="right"><button class="game-btn" id="game-next" onclick="uiNext()" title="' . get_label('Next') . '">' . PageBase::icon('chev-r') . '</button></td>';
		echo '</tr></table></div>';
		echo '<span id="sound"></span>';
	}
	
	// The games the referee began and did not finish, as cards: back into one, or delete it.
	private function select_unfinished()
	{
		global $_lang, $_profile;

		check_permissions(PERMISSION_USER);

?>
		<script>
		function deleteGame(eventId, tableNum, gameNum)
		{
			dlg.yesNo("<?php echo get_label('Are you sure you want to delete the game?'); ?>", null, null, function()
			{
				json.post('api/ops/game.php', {op:'cancel_current', event_id:eventId, table_num:tableNum, game_num:gameNum}, refr);
			});
		}
		</script>
<?php
		$pic = new Picture(EVENT_PICTURE, new Picture(TOURNAMENT_PICTURE, new Picture(CLUB_PICTURE)));
		$count = 0;
		$query = new DbQuery(
			'SELECT e.id, ne.name, e.flags, e.icon, t.id, nt.name, t.flags, t.icon, c.id, nc.name, c.flags, c.icon, g.table_num, g.game_num'.
			' FROM current_games g'.
			' JOIN events e ON e.id = g.event_id'.
			' JOIN names ne ON ne.id = e.name_id AND (ne.langs & '.$_lang.') <> 0'.
			' LEFT OUTER JOIN tournaments t ON t.id = e.tournament_id'.
			' LEFT OUTER JOIN names nt ON nt.id = t.name_id AND (nt.langs & '.$_lang.') <> 0'.
			' JOIN clubs c ON c.id = e.club_id'.
			' JOIN names nc ON nc.id = c.name_id AND (nc.langs & '.$_lang.') <> 0'.
			' WHERE g.user_id = ?'.
			' ORDER BY g.event_id, g.table_num, g.game_num',
			$_profile->user_id);
		while ($row = $query->next())
		{
			list ($event_id, $event_name, $event_flags, $event_icon, $tournament_id, $tournament_name, $tournament_flags, $tournament_icon, $club_id, $club_name, $club_flags, $club_icon, $table_num, $game_num) = $row;
			if ($count++ == 0)
			{
				echo '<div class="pick-grid">';
			}
			$pic->
				set($event_id, $event_name, $event_flags, $event_icon)->
				set($tournament_id, $tournament_name, $tournament_flags, $tournament_icon)->
				set($club_id, $club_name, $club_flags, $club_icon);
			echo '<div class="pick-wrap"><a class="pick" href="game.php?bck=1&event_id=' . $event_id . '&table_num=' . $table_num . '&game_num=' . $game_num . '">';
			echo card_logo($pic, is_null($tournament_name) ? $event_name : $tournament_name);
			echo '<span class="pick-sub">' . (is_null($tournament_name) ? $club_name : $tournament_name) . '</span>';
			echo '<span class="pick-title">' . $event_name . '</span>';
			echo '<span class="chip">' . ($game_num == GAME_NUM_TEST ? get_label('Table [0], test game', $table_num) : get_label('Table [0], Game [1]', $table_num, $game_num)) . '</span></a>';
			echo '<button type="button" class="pick-del" onclick="deleteGame(' . $event_id . ', ' . $table_num . ', ' . $game_num . ')" title="' . get_label('Delete the game') . '" aria-label="' . get_label('Delete the game') . '">' . PageBase::icon('close') . '</button></div>';
		}
		if ($count > 0)
		{
			echo '</div>';
		}
		else
		{
			echo '<p class="empty">' . get_label('No unfinished games.') . '</p>';
		}
	}

	protected function show_body()
	{
		if ($this->unfinished)
		{
			$this->select_unfinished();
		}
		else if ($this->demo)
		{
			$this->game();
		}
		else if ($this->event_id <= 0)
		{
			$this->select_event();
		}
		else if ($this->table_num <= 0)
		{
			$this->select_table();
		}
		else if ($this->game_num <= 0 && !$this->test)
		{
			$this->select_game();
		}
		else
		{
			$this->game();
		}
	}
	
	// Whether whoever is reading this may switch the scenes of the OBS standing beside this
	// table, which is the same question the switching itself will ask. A round of a tournament
	// is set up through its tournament, so that is the one asked about. Everything the scenes
	// need - the buttons, the dialog that sets the switching up, the editor inside it - is
	// printed only where the answer is yes, which on a player's screen is nothing at all.
	// An entry of the menu of the referee wears a line icon of the site's set, in a box of its
	// own so that the words line up whatever the icon is - see PageBase::icon().
	private function ops_icon($name)
	{
		return '<span class="ops-ic">' . PageBase::icon($name) . '</span>';
	}
	
	private function may_switch_scenes()
	{
		if (!$this->has_game())
		{
			return false;
		}
		return $this->tournament_id > 0
			? is_permitted(PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER | PERMISSION_CLUB_REFEREE | PERMISSION_TOURNAMENT_REFEREE, $this->club_id, $this->tournament_id)
			: is_permitted(PERMISSION_CLUB_MANAGER | PERMISSION_EVENT_MANAGER | PERMISSION_CLUB_REFEREE | PERMISSION_EVENT_REFEREE, $this->club_id, $this->event_id);
	}

	protected function js()
	{
		parent::js();
?>
		// The line icons the table of the players draws, taken from the one place the site keeps its
		// set - PageBase::icon() - because the table is drawn in JavaScript. See _uiIcon() in
		// js/src/game-ui.js, which is where they are asked for.
		var gameIcons = {
			'user': '<?php echo PageBase::icon('user'); ?>',
			'warn': '<?php echo PageBase::icon('alert'); ?>',
			'tech-foul': '<?php echo PageBase::icon('tech-foul'); ?>',
			'dots': '<?php echo PageBase::icon('dots'); ?>',
			'give-up': '<?php echo PageBase::icon('exit'); ?>',
			'kick-out': '<?php echo PageBase::icon('user-x'); ?>',
			'team-kick-out': '<?php echo PageBase::icon('flag'); ?>',
			'warn-minus': '<?php echo PageBase::icon('warn-minus'); ?>',
			'tech-foul-minus': '<?php echo PageBase::icon('tech-foul-minus'); ?>'
		};
		
		function ownGame(eventId, tableNum, gameNum, userId, promptStr)
		{
			function _own()
			{
				// The game is opened once the site says it has been handed over, and not at the same
				// moment as the asking. goTo() was being called here rather than passed along, so the
				// browser set off for the game while the request to be given it was still in the air,
				// and the two raced: when the page got there first it was told the game still belongs
				// to somebody else and came up empty.
				json.post(
					"api/ops/game.php",
					{op:'own_current', event_id: eventId, "table_num": tableNum, "game_num": gameNum},
					function()
					{
						goTo('game.php?event_id=' + eventId + '&table_num=' + tableNum + '&game_num=' + gameNum);
					});
			}

			if (isString(promptStr))
			{
				dlg.yesNo(promptStr, null, null, _own);
			}
			else
			{
				_own();
			}
		}

		// The height of the game is what is seen of the window right now. A phone's browser counts
		// 100% - and does not always count 100dvh - with its address bar hidden, which left Back and
		// Next under the edge of the screen. The visual viewport says what is really there, and says
		// it again whenever the bar comes or goes. See --g-app-h in game_look.css.
		function gameFitHeight()
		{
			var h = window.visualViewport ? window.visualViewport.height : window.innerHeight;
			document.documentElement.style.setProperty('--g-app-h', Math.round(h) + 'px');
			document.documentElement.classList.add('g-fit');
			window.scrollTo(0, 0);
		}

		function gameFullScreen()
		{
			if (document.fullscreenElement)
			{
				document.exitFullscreen();
			}
			else if (document.documentElement.requestFullscreen)
			{
				document.documentElement.requestFullscreen({ navigationUI: 'hide' }).catch(function() {});
			}
		}

<?php
		if ($this->may_switch_scenes())
		{
?>
		// The scenes of the OBS standing beside this table, offered as buttons between Back and
		// Next while the game is not switching them by itself. Both the list and whether the
		// switching is on are settled elsewhere - the list by that OBS, the switching on the
		// stream settings page - and both can change while a game is being played, so they are
		// asked for again now and then rather than once when the game was opened.
		var _sceneEvent = 0, _sceneTable = 0;
		var _sceneNames = [], _sceneObs = true, _sceneSwitching = true, _sceneTuned = false, _sceneCurrent = '';
		// What is set against the phases, kept to hand so that the dialog setting it up has
		// something to open on. Not drawn as it arrives: the dialog stands open under somebody's
		// hands, and five seconds is long enough to be in the middle of a row that an answer
		// from the site would take away.
		var _sceneEvents = [];
		// What the game last asked for, and what somebody asked for over the top of it. A hand
		// switch stands until the game moves the scene on by itself, which is the same rule the
		// browser sources follow, so the two of them agree about what is showing.
		var _sceneAuto = '', _sceneOverride = '';

		function sceneButtonsStart(eventId, tableNum)
		{
			_sceneEvent = eventId;
			_sceneTable = tableNum;
			sceneButtonsRead();
			setInterval(sceneButtonsRead, 5000);
		}

		// Quietly: nobody is waiting for this, and a moment when the site does not answer is
		// not something to put a dialog up about in the middle of a game.
		function sceneButtonsRead()
		{
			fetch('api/get/stream.php?op=settings&event_id=' + _sceneEvent + '&table_num=' + _sceneTable).
				then(function(response) { return response.ok ? response.json() : Promise.reject(response.status); }).
				then(function(answer)
				{
					if (!answer || !answer.stream || !answer.stream.scene)
						return;
					let scene = answer.stream.scene;
					let names = scene.names ? scene.names : [];
					let switching = !!scene.switching;
					// Whether anything at all is set up against the phases of the game. With
					// nothing set up the switching is on in name only, and there is nothing to
					// offer and nothing for the game to be lengthened for.
					let tuned = !!scene.tuned;
					// Whether this table touches OBS at all. With it off the site changes no scene
					// here, by the game or by hand, so there is nothing to switch and nothing to set
					// up - see STREAM_FLAG_NO_OBS.
					let obs = !!scene.obs;
					_sceneEvents = scene.events ? scene.events : [];
					// A pause is for the stream, and only a game that switches the scenes by itself
					// can bring up the scene set against it. The button is drawn wherever this table
					// is on an OBS that has scenes, and greyed out where the switching is off: taking
					// it away made the whole row jump every time Auto was pressed. See uiAllowPause().
					uiAllowPause(obs && names.length > 0, switching);
					// A table that switches its scenes by the game is a table on a stream, and
					// a streamed game takes one more step at the end of the night - see
					// gameIsStreaming() in js/src/game.js. Said again every time, because the
					// table can be set up and unset while the game is being played.
					gameSetStreaming(switching && tuned);
					let auto = scene.auto ? scene.auto : '';
					if (auto != _sceneAuto)
					{
						_sceneAuto = auto;
						_sceneOverride = ''; // the game has moved on, so a hand switch is over
					}

					// What OBS is showing, as far as the site can tell: what somebody asked for
					// over the top of the game, or else the game's own scene, or else - where the
					// game is not switching at all - what that OBS says it is on.
					//
					// That last one used to be the standing order instead, and switching the game
					// off its own scenes lit whatever was last asked for by hand - a scene nobody
					// had seen for hours, while OBS stood where the game had left it.
					let current = _sceneOverride ? _sceneOverride :
						(switching ? auto : (scene.shown ? scene.shown : ''));
					if (switching == _sceneSwitching && tuned == _sceneTuned && obs == _sceneObs &&
						current == _sceneCurrent &&
						JSON.stringify(names) == JSON.stringify(_sceneNames))
					{
						return; // nothing new to draw
					}
					_sceneNames = names;
					_sceneObs = obs;
					_sceneSwitching = switching;
					_sceneTuned = tuned;
					_sceneCurrent = current;
					sceneButtonsShow();
				}).
				// Nothing on the screen, but a line in the console: this catches a mistake of ours
				// as quietly as it catches a network that is down, and buttons that simply do not
				// appear are not something anybody would think to look into.
				catch(function(error) { console.log('scenes: ' + error); });
		}

		// The music of the night waits for the scene of the night: a scene that has the microphone of the table
		// in it would put the music on the air - see js/src/game-music.js. The site is asked which scene the
		// state of the game on this screen asks for - it may not have been saved yet - and which one OBS last said
		// it was on, and done(true) is called when the two are the same. Nothing is waited for where there is
		// nothing to switch: no scene against this phase, an OBS that has not said anything for a while or has
		// no such scene. done(false) as soon as stillWanted() says no - the night is over or paused meanwhile.
		//
		// viewer=1, because this is asked often while it waits, and the moderator's own poll above is what keeps
		// the broadcasts of the table fresh.
		function sceneWhenReady(stillWanted, done)
		{
			if (!stillWanted())
			{
				done(false);
				return;
			}
			let state = { time: game.time };
			if (isSet(game.pause))
			{
				state.pause = game.pause;
			}
			let again = function() { setTimeout(function() { sceneWhenReady(stillWanted, done); }, 700); };
			fetch('api/get/stream.php?op=settings&viewer=1&event_id=' + _sceneEvent + '&table_num=' + _sceneTable +
				'&game=' + encodeURIComponent(JSON.stringify(state))).
				then(function(response) { return response.ok ? response.json() : Promise.reject(response.status); }).
				then(function(answer)
				{
					let scene = answer && answer.stream && answer.stream.scene ? answer.stream.scene : {};
					let wanted = scene.wanted ? scene.wanted : '';
					let now = scene.now ? scene.now : '';
					let names = scene.names ? scene.names : [];
					if (!stillWanted())
					{
						done(false);
					}
					else if (wanted == '' || now == '' || names.indexOf(wanted) < 0 || now == wanted)
					{
						done(true);
					}
					else
					{
						again();
					}
				}).
				catch(function(error) { console.log('scenes: ' + error); again(); });
		}

		// Offered whether or not the game is switching by itself - a scene put up by hand in a
		// pause is useful, and the game takes it back at the next phase anyway. Nothing at all
		// where the OBS at this table has not said what scenes it has.
		//
		// Whether the game is switching them by itself is a button rather than a word: the
		// moderator is the one who finds out that it is off - the scenes stay where they were
		// put - and the stream settings page is three taps and a login away from the table they
		// are sitting at. It stands at the end of the row and a step away from the rest, because
		// it is not a scene to show but a switch over all of them.
		//
		// It is there whenever this table has scenes to switch between, set up for it or not:
		// with nothing set against the phases it is what opens the setting up, which is the one
		// thing a moderator who finds the switching dead can do from where they are sitting.
		function sceneButtonsShow()
		{
			let html = '';
			if (_sceneNames.length > 0)
			{
				for (let i = 0; i < _sceneNames.length; ++i)
				{
					let current = (_sceneNames[i] == _sceneCurrent) ? ' current' : '';
					html += '<button class="scene-btn' + current + '" onclick="sceneButtonClick(' + i + ')">' +
						_sceneNames[i].replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;') + '</button>';
				}
				if (_sceneObs)
				{
					html += '<button class="scene-btn auto-btn' + ((_sceneSwitching && _sceneTuned) ? ' current' : '') +
						'" onclick="sceneAutoClick()">' + <?php echo json_encode(get_label('Auto')); ?> + '</button>';
				}
			}
			$('#scene-btns').html(html);
		}

		// Turned here as well as on the stream settings page, and the two are the same switch -
		// see STREAM_FLAG_NO_AUTO_SCENE. Marked as done at once, for the same reason the scene
		// buttons are: five seconds of a button looking unpressed is five seconds of doubt.
		//
		// With nothing set against the phases there is nothing to turn on, so the press opens
		// what sets that up instead of a switch that would change nothing and say that it had.
		function sceneAutoClick()
		{
			if (!_sceneTuned)
			{
				sceneSetupShow();
				return;
			}

			_sceneSwitching = !_sceneSwitching;
			gameSetStreaming(_sceneSwitching && _sceneTuned);
			sceneButtonsShow();
			json.post('api/ops/stream.php',
				{ op: 'set', event_id: _sceneEvent, table_num: _sceneTable, auto_scenes: _sceneSwitching ? 1 : 0 });
		}

		// Said out loud if it does not get through: this one somebody did ask for.
		function sceneButtonClick(i)
		{
			// Marked at once rather than when the next answer comes back: the scene is on its
			// way, and ten seconds of the button looking unpressed would be ten seconds of
			// wondering whether it worked.
			_sceneOverride = _sceneCurrent = _sceneNames[i];
			sceneButtonsShow();
			json.post('api/ops/stream.php',
				{ op: 'scene', event_id: _sceneEvent, table_num: _sceneTable, scene: _sceneNames[i] });
		}

		// What the game asks for in each of its phases, in a dialog, opened from the menu of the
		// game as well as by Auto while there is nothing set up: the same editor the stream
		// settings page has, drawn by the same code - see stream_scene_events_js(). It saves as
		// it goes, as that page does, so there is one button and it says Close: the browser
		// sources read the phases afresh every couple of seconds, and a row set here is at work
		// before the dialog is shut.
		function sceneSetupShow()
		{
			// Reached from the menu of the game as well as from the buttons, and the menu stands
			// there whether or not this table has anything to point a phase at.
			if (_sceneNames.length == 0)
			{
				dlg.info(<?php echo json_encode(get_label('The OBS Studio at this table has not said what scenes it has. A browser source of ours says it by itself, once its Page permissions are set to Advanced in its properties in OBS Studio - and a source that was already open when that was set has to be refreshed once. Until then there is nothing here to point a phase of the game at.')); ?>,
					<?php echo json_encode(get_label('Automatic switching')); ?>);
				return;
			}

			sceneNames = _sceneNames;
			sceneEvents = _sceneEvents;
			sceneEventsBox = '#scene-setup';
			sceneEventsAutoButton = false;
			let box = dlg.custom('<p>' + <?php echo json_encode(get_label('Which scene OBS Studio is to show in each phase of the game. Set one scene at the least, and from then on the game switches them by itself.')); ?> +
				'</p><div id="scene-setup"></div>',
				<?php echo json_encode(get_label('Automatic switching')); ?>, 700,
				{
					// Close stands first, which is where the Ok of a dialog of ours stands and what
					// the Enter key presses.
					ok: { text: <?php echo json_encode(get_label('Close')); ?>, click: function() { $(this).dialog('close'); } },
					auto: { text: <?php echo json_encode(get_label('Assign scenes automatically')); ?>, click: function() { autoSceneEvents(); } }
				},
				undefined, 'form');
			// After the dialog, which is what puts the box on the page to draw into - and then
			// the dialog is stood in the middle again, because it was put there while the box was
			// still empty and the rows have since grown out of the bottom of the screen.
			renderSceneEvents();
			box.dialog('option', 'position', { my: 'center', at: 'center', of: window });
		}

		// Called by the editor whenever the rows change. The switching is turned on along with
		// them: pressing Auto is asking for the scenes to be switched, and a table set up with
		// the switching left off would have the dialog filled in and nothing happen. One after
		// the other and not both at once, so that neither answer is written over the other.
		//
		// And the button behind the dialog is lit as soon as a row is set rather than at the next
		// answer from the site, the way the scene buttons are: it should be on by the time the
		// dialog is shut. A row that did not get through puts it back five seconds later.
		function sceneEventsSave()
		{
			_sceneEvents = sceneEvents;
			_sceneTuned = sceneEvents.some(function(pair) { return pair.scene != ''; });
			json.post('api/ops/stream.php',
				{ op: 'scene_events', event_id: _sceneEvent, table_num: _sceneTable, scene_events: JSON.stringify(sceneEvents) },
				function()
				{
					if (!_sceneSwitching)
					{
						_sceneSwitching = true;
						json.post('api/ops/stream.php',
							{ op: 'set', event_id: _sceneEvent, table_num: _sceneTable, auto_scenes: 1 });
					}
					gameSetStreaming(_sceneSwitching && _sceneTuned);
					sceneButtonsShow();
				});
		}

<?php stream_scene_events_js(); ?>
<?php
		}
	}

	protected function js_on_load()
	{
		echo 'gameFitHeight();';
		echo 'window.addEventListener("resize", gameFitHeight);';
		echo 'if (window.visualViewport) { window.visualViewport.addEventListener("resize", gameFitHeight); }';
		echo 'document.addEventListener("fullscreenchange", gameFitHeight);';
		echo 'if (!document.documentElement.requestFullscreen) { $("#fullscreen").next("li[type=separator]").remove(); $("#fullscreen").remove(); }';
		if ($this->has_game())
		{
			echo 'uiStart(' . $this->event_id . ', ' . $this->table_num . ', ' . $this->game_num . ');';
			if ($this->may_switch_scenes())
			{
				echo 'sceneButtonsStart(' . $this->event_id . ', ' . $this->table_num . ');';
			}
		}
		else if ($this->demo)
		{
			echo 'uiStart(0, 0, 0);';
		}
	}
}

$page = new Page();
$page->run(get_label('The game'));

?>
