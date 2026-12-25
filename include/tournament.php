<?php

require_once __DIR__ . '/page_base.php';
require_once __DIR__ . '/constants.php';
require_once __DIR__ . '/email.php';
require_once __DIR__ . '/languages.php';
require_once __DIR__ . '/image.php';
require_once __DIR__ . '/names.php';
require_once __DIR__ . '/address.php';
require_once __DIR__ . '/club.php';
require_once __DIR__ . '/series.php';
require_once __DIR__ . '/stream.php';
require_once __DIR__ . '/cards.php';
require_once __DIR__ . '/city.php';
require_once __DIR__ . '/country.php';
require_once __DIR__ . '/user.php';
require_once __DIR__ . '/currency.php';
require_once __DIR__ . '/geo.php';
require_once __DIR__ . '/rounds.php'; // get_round_name()
require_once __DIR__ . '/table_hiding.php';

function show_tournament_buttons($id, $start_time, $duration, $flags, $club_id, $club_flags, $tournament_page = false)
{
	global $_profile;
	
	$now = time();
	if (($club_flags & CLUB_FLAG_CLOSED) == 0)
	{
		if (is_permitted(PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER, $club_id, $id))
		{
			if ($tournament_page)
			{
				$back_url = get_back_page();
				if (empty($back_url))
				{
					$back_url = 'tournaments.php';
				}
				$back_url = '\''.$back_url.'\'';
			}
			else
			{
				$back_url = 'undefined';
			}
			
			echo '<button class="icon" onclick="mr.editTournament(' . $id . ')" title="' . get_label('Edit the tournament') . '">' . PageBase::icon('edit') . '</button>';
			if (($flags & TOURNAMENT_FLAG_CANCELED) != 0)
			{
				echo '<button class="icon" onclick="mr.restoreTournament(' . $id . ')" title="' . get_label('Restore the tournament') . '">' . PageBase::icon('restore') . '</button>';
			} 
			echo '<button class="icon" onclick="mr.deleteTournament(' . $id . ', ' . $back_url . ')" title="' . get_label('Delete the tournament') . '">' . PageBase::icon('trash') . '</button>';
			
			if (($flags & TOURNAMENT_FLAG_FINISHED) == 0 && $now < $start_time + $duration)
			{
				echo '<button class="icon" onclick="mr.finishTournament(' . $id . ', \'' . get_label('Are you sure you want to finish the tournament?') . '\', \'' . get_label('The tournament is finished. Results will be applyed to series within one hour') . '\')" title="' . get_label('Finish the tournament') . '">' . PageBase::icon('status') . '</button>';
			}
		}
		if (($flags & TOURNAMENT_FLAG_FINISHED) == 0 && 
			$now < $start_time + $duration && $now >= $start_time && 
			is_permitted(PERMISSION_CLUB_REFEREE | PERMISSION_TOURNAMENT_REFEREE, $club_id, $id))
		{
			echo '<button class="icon" onclick="goTo(\'game.php\', {tournament_id: ' . $id . ',bck:0})" title="' . get_label('Play the game') . '">' . PageBase::icon('play') . '</button>';
		}
	}
	echo '<button class="icon" onclick="window.open(\'tournament_screen.php?id=' . $id . '\' ,\'_blank\')" title="' . get_label('Open interactive standings page') . '">' . PageBase::icon('screen') . '</button>';
}

// What is under "Management" in the menu "≡" of a tournament: on its own page and on its card in the lists
// (see card_menu() in include/cards.php). For whoever manages it.
//
// The table typed in by hand and the three integrations - Mafia World Tour, iMafia and
// Emotion.games - used to be here, each a page of its own that a manager had to know to go to.
// They are tabs of the preparation now: a tournament says how it is entered, and the tabs it gets
// are the ones that go with that. See include/tournament_source.php.
function tournament_manage_items($id, $name)
{
	// The extra points and the broadcast together, without a line: two entries, each alone between
	// lines, would be more lines than entries.
	return array
	(
		new MenuItem('tournament_extra_points.php?id=' . $id, get_label('Extra points'), get_label('Add/remove extra points for players of [0]', $name), NULL, false, 'star'),
		// Called by what it is about rather than by what it does: the menu is a list of things, and
		// 'Stream settings' as an entry in it says the word Management twice over - it already stands
		// under Management. It is not only settings any more either; the first tab of it is the pult.
		new MenuItem('streams.php?tournament_id=' . $id, get_label('Broadcasts'), get_label('Set up everything a stream needs at each table: the addresses to point OBS Studio at, which scene goes with which phase of the game, and what is shown between games.'), NULL, false, 'broadcast'),
	);
}

class TournamentPageBase extends PageBase
{
	protected $id;
	protected $name;
	protected $club_id;
	protected $club_name;
	protected $club_flags;
	protected $club_icon;
	protected $address_id;
	protected $address_name;
	protected $address;
	protected $address_url;
	protected $address_flags;
	protected $address_icon;
	protected $city_id;
	protected $city_name;
	protected $country_id;
	protected $country_name;
	protected $timezone;
	protected $start_time;
	protected $duration;
	protected $langs;
	protected $notes;
	protected $fee;
	protected $currency_id;
	protected $currency_pattern;
	protected $scoring_id;
	protected $scoring_version;
	protected $scoring_options;
	protected $normalizer_id;
	protected $normalizer_version;
	protected $rules_code;
	protected $flags;
	protected $icon;
	protected $team_size;
	protected $mwt_id;
	protected $imafia_id;
	protected $emo_id;
	protected $series;
	protected $num_players;
	protected $lat;
	protected $lon;
	protected $num_regs;
	protected $rating_sum;
	protected $rating_sum_20;
	protected $traveling_distance;
	protected $guest_coeff;
	
	protected function prepare()
	{
		global $_lang, $_profile;
		
		if (!isset($_REQUEST['id']))
		{
			throw new FatalExc(get_label('Unknown [0]', get_label('tournament')));
		}
		$this->id = (int)$_REQUEST['id'];
		list(
			$this->name, $this->club_id, $this->club_name, $this->club_flags, $this->club_icon, 
			$this->address_id, $this->address_name, $this->address, $this->address_url, $this->address_flags, $this->address_icon,
			$this->city_id, $this->city_name, $this->country_id, $this->country_name, $this->timezone,
			$this->start_time, $this->duration, $this->langs, $this->notes, $this->fee, $this->currency_id, $this->currency_pattern,
			$this->scoring_id, $this->scoring_version, $this->normalizer_id, $this->normalizer_version, $this->scoring_options, 
			$this->rules_code, $this->flags, $this->icon, $this->mwt_id, $this->imafia_id, $this->emo_id, $this->num_players, $this->lat, $this->lon, $this->num_regs, $this->rating_sum, $this->rating_sum_20, $this->traveling_distance, $this->guest_coeff, $this->team_size) =
		Db::record(
			get_label('tournament'),
			'SELECT nt.name, c.id, nc.name, c.flags, c.icon,' .
				' a.id, na.name, a.address, a.map_url, a.flags, a.icon,' . 
				' ct.id, nct.name, cr.id, ncr.name, ct.timezone,' . 
				' t.start_time, t.duration, t.langs, t.notes, t.fee, t.currency_id, cu.pattern,'.
				' t.scoring_id, t.scoring_version, t.normalizer_id, t.normalizer_version, t.scoring_options,'.
				' t.rules, t.flags, t.icon, t.mwt_id, t.imafia_id, t.emo_id, t.num_players, a.lat, a.lon, t.num_regs, t.rating_sum, t.rating_sum_20, t.traveling_distance, t.guest_coeff, t.team_size' .
				' FROM tournaments t' .
				' JOIN names nt ON nt.id = t.name_id AND (nt.langs & '.$_lang.') <> 0' .
				' JOIN clubs c ON c.id = t.club_id' .
				' JOIN names nc ON nc.id = c.name_id AND (nc.langs & '.$_lang.') <> 0' .
				' JOIN addresses a ON a.id = t.address_id' .
				' JOIN names na ON na.id = a.name_id AND (na.langs & '.$_lang.') <> 0' .
				' JOIN cities ct ON ct.id = a.city_id' .
				' JOIN countries cr ON cr.id = ct.country_id' .
				' JOIN names nct ON nct.id = ct.name_id AND (nct.langs & '.$_lang.') <> 0' .
				' JOIN names ncr ON ncr.id = cr.name_id AND (ncr.langs & '.$_lang.') <> 0' .
				' LEFT OUTER JOIN currencies cu ON cu.id = t.currency_id' .
				' WHERE t.id = ?',
			$this->id);
			
		list ($this->broadcasts) = Db::record(get_label('tournament'), 'SELECT count(*) FROM event_broadcasts es JOIN events e ON e.id = es.event_id WHERE e.tournament_id = ?', $this->id);

		// A tournament that is on can be followed in words at every table, whether or not it
		// is being streamed - see text_broadcast.php. That is what opens the broadcasts page
		// for a tournament that has no video of itself at all.
		$this->text_broadcasts = stream_is_live($this->start_time,
			($this->flags & TOURNAMENT_FLAG_FINISHED) != 0, ($this->flags & TOURNAMENT_FLAG_CANCELED) != 0);
			
		$this->series = array();
		$query = new DbQuery(
			'SELECT s.id, ns.name, s.flags, s.icon, st.stars, ' . series_owner_fields() .
			' FROM series_tournaments st JOIN series s ON s.id = st.series_id' .
			' JOIN names ns ON ns.id = s.name_id AND (ns.langs & '.$_lang.') <> 0' . series_owner_join() .
			' WHERE st.tournament_id = ?', $this->id);
		while ($row = $query->next())
		{
			$s = new stdClass();
			list($s->series_id, $s->series_name, $s->series_flags, $s->series_icon, $s->stars, $league_id, $league_name, $league_flags, $league_icon, $club_id, $club_name, $club_flags, $club_icon) = $row;
			$s->owner = SeriesOwner::from_row($league_id, $league_name, $league_flags, $league_icon, $club_id, $club_name, $club_flags, $club_icon);
			$this->series[] = $s;
		}
		
		$this->is_manager = is_permitted(PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER | PERMISSION_CLUB_REFEREE | PERMISSION_TOURNAMENT_REFEREE, $this->club_id, $this->id);
		if ($this->is_manager && isset($_REQUEST['show_all']))
		{
			$this->show_all = '&show_all';
			$this->flags &= ~(TOURNAMENT_HIDE_TABLE_MASK | TOURNAMENT_HIDE_BONUS_MASK);
		}
		else
		{
			$this->show_all = '';
		}
	}
	
	protected function show_title()
	{
		global $_profile;
		

		$menu = array
		(
			new MenuItem('tournament_info.php?id=' . $this->id, get_label('Tournament'), get_label('General tournament information')),
			new MenuItem('tournament_rounds.php?id=' . $this->id, get_label('Rounds'), get_label('Tournament rounds')),
			new MenuItem('tournament_standings.php?id=' . $this->id, get_label('Standings'), get_label('Tournament standings')),
			new MenuItem('tournament_seating.php?id=' . $this->id, get_label('Seating'), get_label('Tournament seating.')),
			new MenuItem('tournament_games.php?id=' . $this->id, get_label('Games'), get_label('Games list of the tournament')),
			new MenuItem('#stats', get_label('Stats'), NULL, array
			(
				new MenuItem('tournament_stats.php?id=' . $this->id, get_label('General~stats'), get_label('General statistics. How many games played, mafia winning percentage, how many players, etc.', PRODUCT_NAME)),
				new MenuItem('tournament_town_wins.php?id=' . $this->id, get_label('Town wins'), get_label('How often the town wins after a broken round 0, a miss, a self-shot, a sheriff shot the first night and more, against how often it wins at all.')),
				new MenuItem('tournament_by_numbers.php?id=' . $this->id, get_label('By numbers'), get_label('Statistics by table numbers. What is the most winning number, or what number is shot more often.')),
				new MenuItem('player_compare.php?tournament_id=' . $this->id, get_label('Compare players'), get_label('Compare two players in these games: how each of them plays, and how they play together.')),
				new MenuItem('tournament_nominations.php?id=' . $this->id, get_label('Nomination winners'), get_label('Custom nomination winners. For example who had most warnings, or who was checked by sheriff most often.')),
				new MenuItem('tournament_referees.php?id=' . $this->id, get_label('Referees'), get_label('Statistics of the tournament referees')),
				new MenuItem('tournament_competition.php?id=' . $this->id, get_label('Competition chart'), get_label('How players were competing on this tournament.')),
			)),
			new MenuItem('#resources', get_label('Resources'), NULL, array
			(
				new MenuItem('tournament_rules.php?id=' . $this->id, get_label('Rulebook'), get_label('Rules of the game in [0]', $this->name)),
				new MenuItem('tournament_albums.php?id=' . $this->id, get_label('Photos'), get_label('Tournament photo albums')),
				new MenuItem('tournament_videos.php?id=' . $this->id, get_label('Videos'), get_label('Videos from the tournament.')),
				// new MenuItem('tournament_tasks.php?id=' . $this->id, get_label('Tasks'), get_label('Learning tasks and puzzles.')),
				// new MenuItem('tournament_articles.php?id=' . $this->id, get_label('Articles'), get_label('Books and articles.')),
				// new MenuItem('tournament_links.php?id=' . $this->id, get_label('Links'), get_label('Links to custom mafia web sites.')),
			)),
		);
		// What there is to watch belongs with the rest of what there is to watch: between the
		// seating and the games, rather than away under Resources where it was.
		if ($this->broadcasts > 0 || $this->text_broadcasts)
		{
			array_splice($menu, 4, 0, array(new MenuItem('tournament_broadcasts.php?id=' . $this->id, get_label('Broadcasts'), get_label('Tournament broadcasts.'))));
		}
		if ($this->is_manager)
		{
			$menu[] = new MenuItem('#management', get_label('Management'), NULL, tournament_manage_items($this->id, $this->name));
		}

		$h = new EntityHeader($this->name, get_label('Tournaments'), 'tournaments.php');
		$h->off = ($this->flags & TOURNAMENT_FLAG_CANCELED) != 0;
		if ($this->is_manager)
		{
			// First in its menu "≡" rather than one of the pages under it.
			$h->prep = new MenuItem('tournament_preparation.php?id=' . $this->id, get_label('Preparation'), get_label('Tournament preparation.'));
		}

		// The picture of a tournament as on the cards of the main page: its logo whole, over a blurred
		// copy of itself; or its initials with the logo of the club.
		$tournament_pic = new Picture(TOURNAMENT_PICTURE);
		$tournament_pic->set($this->id, $this->name, $this->flags, $this->icon);
		$this->club_pic->set($this->club_id, $this->club_name, $this->club_flags, $this->club_icon);
		$h->art = card_cover($tournament_pic, $this->club_pic, $this->name);
		$h->cover = true;
		if ($this->address_url != '')
		{
			$h->art = '<a href="address_info.php?bck=1&id=' . $this->address_id . '">' . $h->art . '</a>';
		}

		$h->actions = PageBase::capture(function()
		{
			show_tournament_buttons($this->id, $this->start_time, $this->duration, $this->flags, $this->club_id, $this->club_flags, true);
		});

		$h->sub = $this->status_html();
		if (!is_null($this->mwt_id))
		{
			$h->sub .= ' <a class="eh-ext" href="https://mafiaworldtour.com/tournaments/' . $this->mwt_id . '" target="_blank"><img src="images/fiim.png" width="20" title="' . get_label('[0] link', 'MWT') . '"></a>';
		}
		else if (!is_null($this->imafia_id))
		{
			$h->sub .= ' <a class="eh-ext" href="https://imafia.org/tournament/' . $this->imafia_id . '" target="_blank"><img src="images/imafia.png" width="20" title="' . get_label('[0] link', 'iMafia') . '"></a>';
		}
		else if (!is_null($this->emo_id))
		{
			$h->sub .= ' <a class="eh-ext" href="https://tournament.emotion.games/results/' . $this->emo_id . '" target="_blank"><img src="images/emo.png" width="20" title="' . get_label('[0] link', 'Emotion.games') . '"></a>';
		}

		$h->fact('cal', format_date_period($this->start_time, $this->duration, $this->timezone));
		$h->fact('pin', '<span><a href="address_info.php?bck=1&id=' . $this->address_id . '">' . trim($this->address_name) . '</a>' . (trim($this->address_name) == $this->city_name ? '' : ', ' . $this->city_name) . '</span>');
		$this->club_pic->set($this->club_id, $this->club_name, $this->club_flags, $this->club_icon);
		$h->fact('users', PageBase::entity_link($this->club_pic, $this->club_name));
		if (count($this->series) > 0)
		{
			$series_pic = new SeriesPicture();
			$series = '';
			foreach ($this->series as $s)
			{
				$series .= PageBase::entity_link($series_pic->set($s->series_id, $s->series_name, $s->series_flags, $s->series_icon, $s->owner), $s->series_name);
				if ($s->stars > 0)
				{
					$series .= '<span class="stars">' . tournament_stars_str($s->stars, false) . '</span>';
				}
			}
			$h->fact('layers', $series);
		}
		if (!is_null($this->currency_pattern) && !is_null($this->fee) && $this->fee > 0)
		{
			$h->fact('coin', format_currency($this->fee, $this->currency_pattern));
		}

		$h->side = $this->participation_html();
		$this->show_entity_header($h, $menu);
	}

	// Where the tournament is up to, for the line under its name.
	private function status_html()
	{
		if (($this->flags & TOURNAMENT_FLAG_CANCELED) != 0)
		{
			return '<span class="chip off">' . get_label('Canceled') . '</span>';
		}
		if (($this->flags & TOURNAMENT_FLAG_FINISHED) != 0)
		{
			return '<span class="chip done">' . get_label('finished') . '</span>';
		}
		if ($this->start_time < time())
		{
			return '<span class="chip live">' . get_label('playing now') . '</span>';
		}
		if ($this->flags & TOURNAMENT_FLAG_REGISTRATION_CLOSED)
		{
			return '<span class="chip">' . get_label('registration is closed') . '</span>';
		}
		return '';
	}

	// The button to apply for the tournament, or to take the application back, while it has not
	// started and is taking players.
	private function participation_html()
	{
		global $_profile;

		if (($this->flags & (TOURNAMENT_FLAG_FINISHED | TOURNAMENT_FLAG_CANCELED | TOURNAMENT_FLAG_REGISTRATION_CLOSED)) != 0 || $this->start_time < time())
		{
			return '';
		}
		if ($_profile != NULL)
		{
			$query = new DbQuery('SELECT flags FROM tournament_regs WHERE tournament_id = ? AND user_id = ?', $this->id, $_profile->user_id);
			if ($row = $query->next())
			{
				list($tu_flags) = $row;
				return '<button class="eh-cta ghost" onclick="mr.unattendTournament(' . $this->id . ', \'' . get_label('Are you sure you want to cancel your tournament participation?') . '\')">' .
					(($tu_flags & USER_TOURNAMENT_FLAG_NOT_ACCEPTED) ? get_label('Cancel my application') : get_label('Cancel my participation')) .
					'</button>';
			}
		}
		return '<button class="eh-cta" onclick="mr.attendTournament(' . $this->id . ', ' . ($this->team_size > 1 ? 'true' : 'false') . ($_profile == NULL ? ', true' : '') . ')">' . get_label('Apply for participation') . '</button>';
	}
	
	// $before is the moment the standings on the page are shown at - see hiding_before() - or NULL.
	protected function show_hidden_table_message($condition = NULL, $before = NULL)
	{
		$result = true;
		$text = NULL;
		// Said only once something has been played that is being kept out of the table - until
		// then the table is the actual one. See include/table_hiding.php.
		$table_hiding = table_hiding($this->id, $this->flags);
		$bonus_hiding = bonus_hiding($this->id, $this->flags);
		$notes = array();
		$standings_before = false;
		if (!is_null($table_hiding) && $table_hiding->mode == TOURNAMENT_HIDE_ALL)
		{
			$notes[] = get_label('Tournament tables are hidden for this tournament until it ends.');
			$bonus_hiding = NULL;
			$result = false;
		}
		else if (!is_null($before))
		{
			// Earlier than the moment the table is closed from - the page makes sure of it - so what
			// is shown is that moment and not the closed table.
			$notes[] = get_label('These are the standings [0].', hiding_before_name($before));
			$standings_before = true;
		}
		else if (is_hiding_in_effect($table_hiding, $condition))
		{
			$notes[] = hidden_table_message($table_hiding);
		}
		if (!is_null($bonus_hiding) && ($bonus_hiding->mode == TOURNAMENT_HIDE_ALL || is_hiding_in_effect($bonus_hiding, $condition)))
		{
			$notes[] = hidden_bonus_message($bonus_hiding);
		}
		if (!empty($notes))
		{
			$text = implode('<br>', $notes);
		}
		
		if (!is_null($text) && $standings_before && count($notes) == 1)
		{
			// Only the moment the standings are shown at: nothing to be warned of.
			echo '<p><h3>' . $text . '</h3></p>';
		}
		else if (!is_null($text))
		{
			echo '<p><table class="transp" width="100%"><tr><td width="32">';
			if ($this->is_manager)
			{
				echo '<button onclick="goTo({show_all: null})" title="' . get_label('Show the actual scoring tables.') . '">' . PageBase::icon('alert') . '</button>';
			}
			else
			{
				echo PageBase::icon('alert');
			}
			echo '</td><td><h3>' . $text . '</h3></td></tr></table></p>';
		}
		return $result;
	}
}

// The set of names of round number $round_num: its name in every language - see get_round_name().
// The rounds with the same number share it.
function get_round_name_id($round_num)
{
	$by_lang = array();
	$lang = LANG_NO;
	while (($lang = get_next_lang($lang)) != LANG_NO)
	{
		$by_lang[$lang] = get_round_name($round_num, $lang);
	}
	$names = Names::from_languages($by_lang, get_label('round'));
	return $names->get_id();
}

function create_tournament_round($address_id, $club_id, $start, $end, $notes, $langs, $fee, $currency_id, $scoring_id, $scoring_version, $scoring_options, $tournament_id, $rules_code, $round_num, $tournament_flags, $players = null, $tables = null, $games = null)
{
	$event_name = get_round_name($round_num);
	$flags = EVENT_MASK_HIDDEN | EVENT_FLAG_ALL_CAN_REFEREE;
	if ($tournament_flags & TOURNAMENT_FLAG_HIDE_ROLES)
	{
		$flags |= EVENT_FLAG_HIDE_ROLES;
	}
	Db::exec(
		get_label('round'),
		'INSERT INTO events (name_id, address_id, club_id, start_time, duration, notes, flags, languages, fee, currency_id, scoring_id, scoring_version, scoring_options, tournament_id, rules, round, players, tables, games) values (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
		get_round_name_id($round_num), $address_id, $club_id, $start, $end - $start, $notes, $flags, $langs, $fee, $currency_id, $scoring_id, $scoring_version, $scoring_options, $tournament_id, $rules_code, $round_num, $players, $tables, $games);
	list ($round_id) = Db::record(get_label('round'), 'SELECT LAST_INSERT_ID()');
	
		
	$log_details = new stdClass();
	$log_details->name = $event_name;
	$log_details->tournament_id = $tournament_id;
	$log_details->club_id = $club_id; 
	$log_details->address_id = $address_id; 
	$log_details->start = $start;
	$log_details->duration = $end - $start;
	$log_details->langs = $langs;
	$log_details->notes = $notes;
	$log_details->fee = $fee;
	$log_details->currency_id = $currency_id;
	$log_details->scoring_id = $scoring_id;
	$log_details->scoring_version = $scoring_version;
	$log_details->scoring_options = $scoring_options;
	$log_details->rules_code = $rules_code;
	$log_details->flags = $flags;
	$log_details->round_num = $round_num;
	db_log(LOG_OBJECT_EVENT, 'round created', $log_details, $tournament_id, $club_id);
	
	return $round_id;
}

// Deletes a round nothing has been played in yet, with what was set up for it: who was seated in
// it, its broadcasts, its comments. A round that has games, photos or videos is not deleted - the
// tournament is under way, and those are not to be lost with it.
function delete_tournament_round($event_id)
{
	global $_lang;
	list($round_name, $club_id, $tournament_id) = Db::record(get_label('round'), 'SELECT n.name, e.club_id, e.tournament_id FROM events e JOIN names n ON n.id = e.name_id AND (n.langs & '.$_lang.') <> 0 WHERE e.id = ?', $event_id);
	foreach (array('games', 'photo_albums', 'videos', 'bug_reports') as $table)
	{
		list($count) = Db::record(get_label('round'), 'SELECT count(*) FROM ' . $table . ' WHERE event_id = ?', $event_id);
		if ($count > 0)
		{
			throw new Exc(get_label('Unable to delete [0] because it has already started.', $round_name));
		}
	}
	foreach (array('event_regs', 'event_incomers', 'event_comments', 'event_extra_points', 'event_mailings', 'event_places', 'event_broadcasts', 'current_games', 'event_scores_cache') as $table)
	{
		Db::exec(get_label('round'), 'DELETE FROM ' . $table . ' WHERE event_id = ?', $event_id);
	}
	Db::exec(get_label('round'), 'DELETE FROM events WHERE id = ?', $event_id);

	$log_details = new stdClass();
	$log_details->name = $round_name;
	$log_details->tournament_id = $tournament_id;
	db_log(LOG_OBJECT_EVENT, 'round deleted', $log_details, $event_id, $club_id);
}

function update_tournament_stats($tournament_id, $lat = NULL, $lon = NULL, $flags = NULL)
{
	if (is_null($flags) || is_null($lat) || is_null($lon))
	{
		list ($_flags, $_lat, $_lon) = Db::record(get_label('tournament'), 'SELECT t.flags, a.lat, a.lon FROM tournaments t JOIN addresses a ON a.id = t.address_id WHERE t.id = ?', $tournament_id);
		if (is_null($flags))
		{
			$flags = $_flags;
		}
		if (is_null($lat))
		{
			$lat = $_lat;
		}
		if (is_null($lon))
		{
			$lon = $_lon;
		}
	}
	
	if ($flags & TOURNAMENT_FLAG_FINISHED)
	{
		// just mark is as no-finished and let complete_competitions.php do the job.
		Db::exec(get_label('tournament'), 
			'UPDATE tournaments SET flags = flags & ~'.TOURNAMENT_FLAG_FINISHED.' WHERE id = ?', $tournament_id);
	}
	else
	{
		$counter = 0;
		$rating_sum = 0;
		$rating_sum_20 = 0;
		$traveling_distance = 0;
		$guest_coeff = 0;
		$query = new DbQuery(
			'SELECT c.lon, c.lat, tu.rating'.
			' FROM tournament_regs tu'.
			' JOIN cities c ON c.id = tu.city_id'.
			' WHERE tu.tournament_id = ? AND (tu.flags & '.(USER_TOURNAMENT_FLAG_NOT_ACCEPTED | USER_PERM_PLAYER).') = '.USER_PERM_PLAYER.
			' ORDER BY tu.rating DESC', $tournament_id);
		while ($row = $query->next())
		{
			list ($user_lon, $user_lat, $rating) = $row;
			$td = get_distance($user_lat, $user_lon, $lat, $lon, GEO_MILES);
			$rating_sum += $rating;
			if ($counter < 20)
			{
				$rating_sum_20 += $rating;
			}
			$traveling_distance += $td;
			$guest_coeff += log(1 + $td / 600, 2);
			++$counter;
		}
		Db::exec(get_label('tournament'),
			'UPDATE tournaments SET num_regs = ?, rating_sum = ?, rating_sum_20 = ?, traveling_distance = ?, guest_coeff = ?'.
			' WHERE id = ?', $counter, $rating_sum, $rating_sum_20, $traveling_distance, $guest_coeff, $tournament_id);
	}
}

// The traveling distance and the guest coefficient of a tournament are counted from where it is
// played and where its players come from, so they are counted again when the coordinates of its
// address, or of the city one of its players came from, are changed.
//
// A tournament that is not finished is counted by update_tournament_stats(), from its registrations.
// A finished one is not handed back to complete_competitions.php the way update_tournament_stats()
// does - that would write its standings again, which nothing here changes - but counted from its
// places the same way complete_competitions.php counted it: every player who has a place, from the
// city of their registration, which complete_competitions.php made for everyone it placed. Only
// the two sums are written, and the series the tournament belongs to are counted again, since their
// own sums are made of the tournaments'.
function update_tournament_travel($tournament_id)
{
	list ($flags, $lat, $lon) = Db::record(get_label('tournament'), 'SELECT t.flags, a.lat, a.lon FROM tournaments t JOIN addresses a ON a.id = t.address_id WHERE t.id = ?', $tournament_id);
	if (($flags & TOURNAMENT_FLAG_FINISHED) == 0)
	{
		update_tournament_stats($tournament_id, $lat, $lon, $flags);
		return;
	}

	$traveling_distance = 0;
	$guest_coeff = 0;
	$query = new DbQuery(
		'SELECT c.lat, c.lon'.
		' FROM tournament_places tp'.
		' JOIN tournament_regs tr ON tr.tournament_id = tp.tournament_id AND tr.user_id = tp.user_id'.
		' JOIN cities c ON c.id = tr.city_id'.
		' WHERE tp.tournament_id = ?', $tournament_id);
	while ($row = $query->next())
	{
		list ($user_lat, $user_lon) = $row;
		$td = get_distance($user_lat, $user_lon, $lat, $lon, GEO_MILES);
		$traveling_distance += $td;
		$guest_coeff += log(1 + $td / 600, 2);
	}
	Db::exec(get_label('tournament'), 'UPDATE tournaments SET traveling_distance = ?, guest_coeff = ? WHERE id = ?', $traveling_distance, $guest_coeff, $tournament_id);
	if (Db::affected_rows() > 0)
	{
		Db::exec(get_label('series~singular'), 'UPDATE series s JOIN series_tournaments st ON st.series_id = s.id SET s.flags = s.flags | ' . SERIES_FLAG_DIRTY .  ' WHERE st.tournament_id = ?', $tournament_id);
	}
}

// The tournaments whose travel is counted again when an address is moved: the ones played at it.
// Returns how many there were.
function update_address_travel($address_id)
{
	$ids = array();
	$query = new DbQuery('SELECT id FROM tournaments WHERE address_id = ?', $address_id);
	while ($row = $query->next())
	{
		$ids[] = (int)$row[0];
	}
	foreach ($ids as $id)
	{
		update_tournament_travel($id);
	}
	return count($ids);
}

// The tournaments whose travel is counted again when a city is moved: the ones played at its
// addresses, and the ones somebody came to from it. Returns how many there were.
function update_city_travel($city_id)
{
	$ids = array();
	$query = new DbQuery(
		'SELECT t.id FROM tournaments t JOIN addresses a ON a.id = t.address_id WHERE a.city_id = ?'.
		' UNION SELECT DISTINCT tournament_id FROM tournament_regs WHERE city_id = ?', $city_id, $city_id);
	while ($row = $query->next())
	{
		$ids[] = (int)$row[0];
	}
	foreach ($ids as $id)
	{
		update_tournament_travel($id);
	}
	return count($ids);
}

// Puts an address on the map again (load_map_info() in include/address.php), and counts the
// travel of the tournaments played at it again when that moves it. Returns what load_map_info()
// returns: a warning, or NULL.
function update_address_map_info($address_id, $picture_dir = NULL)
{
	list ($old_lat, $old_lon) = Db::record(get_label('address'), 'SELECT lat, lon FROM addresses WHERE id = ?', $address_id);
	$warning = load_map_info($address_id, $picture_dir);
	list ($lat, $lon) = Db::record(get_label('address'), 'SELECT lat, lon FROM addresses WHERE id = ?', $address_id);
	if ($lat != $old_lat || $lon != $old_lon)
	{
		update_address_travel($address_id);
	}
	return $warning;
}

// The places of a tournament's players or of its referees: the numbered rows of their tables on
// the preparation (tournament_preparation.php), which a manager fills one by one.
//
// A registration can hold a place of its own - tournament_regs.player_slot or referee_slot,
// counted from 1 - and stays in it: a person added on an empty row of the scheme is put on that
// row, and the rows around it stay empty. A registration without one takes the first place nobody
// holds, in the order of registration; that is how every registration was placed before places
// were remembered, and how a player who registers themselves, or whose application is accepted, is
// placed still. So is one whose place somebody else took first.
//
// $slots are the places the registrations hold - NULL for none - in the order of registration.
// Returns place => index into $slots, places counted from 0 and sorted, with gaps where nobody is.
function tournament_reg_places($slots)
{
	$places = array();
	$free = array();
	foreach ($slots as $i => $slot)
	{
		if (!is_null($slot) && (int)$slot > 0 && !isset($places[(int)$slot - 1]))
		{
			$places[(int)$slot - 1] = $i;
		}
		else
		{
			$free[] = $i;
		}
	}
	$place = 0;
	foreach ($free as $i)
	{
		while (isset($places[$place]))
		{
			++$place;
		}
		$places[$place++] = $i;
	}
	ksort($places);
	return $places;
}

// The chief referee and the video referees of a tournament - see USER_TOURNAMENT_FLAG_CHIEF_REFEREE. $flags of a
// registration, with what the request says of them: chief_referee and video_referee, 1 or 0; one not given
// leaves its flag as it is. Only a manager of the tournament or of its club gives them, and only to a referee:
// one who is not a referee any more is neither. Write the flags, then call set_tournament_chief_referee().
function tournament_referee_roles($flags, $club_id, $tournament_id)
{
	if (is_permitted(PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER, $club_id, $tournament_id))
	{
		foreach (array('chief_referee' => USER_TOURNAMENT_FLAG_CHIEF_REFEREE, 'video_referee' => USER_TOURNAMENT_FLAG_VIDEO_REFEREE) as $param => $flag)
		{
			if (isset($_REQUEST[$param]))
			{
				if ((int)$_REQUEST[$param])
				{
					$flags |= $flag;
				}
				else
				{
					$flags &= ~$flag;
				}
			}
		}
	}
	if (($flags & USER_PERM_REFEREE) == 0)
	{
		$flags &= ~USER_TOURNAMENT_FLAG_APPEAL_REFEREES;
	}
	return $flags;
}

// A tournament has one chief referee: the one given it takes it from whoever had it. $flags - what is written
// in the registration of the user now.
function set_tournament_chief_referee($tournament_id, $user_id, $flags)
{
	if ($flags & USER_TOURNAMENT_FLAG_CHIEF_REFEREE)
	{
		Db::exec(get_label('registration'),
			'UPDATE tournament_regs SET flags = flags & ~' . USER_TOURNAMENT_FLAG_CHIEF_REFEREE . ' WHERE tournament_id = ? AND user_id <> ? AND (flags & ' . USER_TOURNAMENT_FLAG_CHIEF_REFEREE . ') <> 0',
			$tournament_id, $user_id);
	}
}

// The boxes of the chief referee and of the video referee in the forms of a registration, under the box of the
// referee (#form-referee): ticking one of them ticks it, and taking it away takes them. Only for a manager - see
// tournament_referee_roles(). The form sends what they say with tournament_referee_roles_params().
function show_tournament_referee_roles_input($flags)
{
	echo '<br><span style="margin-left:20px"><label><input type="checkbox" id="form-chief-referee"' . (($flags & USER_TOURNAMENT_FLAG_CHIEF_REFEREE) ? ' checked' : '') . '> ' . get_label('Chief referee') . '</label></span>';
	echo '<br><span style="margin-left:20px"><label><input type="checkbox" id="form-video-referee"' . (($flags & USER_TOURNAMENT_FLAG_VIDEO_REFEREE) ? ' checked' : '') . '> ' . get_label('Video referee') . '</label></span>';
?>
	<script>
	$("#form-chief-referee, #form-video-referee").on("change", function()
	{
		if (this.checked)
		{
			$("#form-referee").prop("checked", true);
		}
	});
	$("#form-referee").on("change", function()
	{
		if (!this.checked)
		{
			$("#form-chief-referee, #form-video-referee").prop("checked", false);
		}
	});
	</script>
<?php
}

// The parameters of the boxes of show_tournament_referee_roles_input() for json.post(), as a piece of JavaScript
// to go into the object of the parameters: ", chief_referee: ..., video_referee: ...". Nothing when the form does
// not have them.
function tournament_referee_roles_params($shown)
{
	if (!$shown)
	{
		return '';
	}
	return ', chief_referee: ($("#form-chief-referee").prop("checked") ? 1 : 0), video_referee: ($("#form-video-referee").prop("checked") ? 1 : 0)';
}

// The column a role keeps its places in. The managers have none - they are not in the scheme -, and
// neither do the players of a team tournament, whose table goes by teams.
function tournament_reg_slot_column($role)
{
	switch ($role)
	{
		case USER_PERM_PLAYER:
			return 'player_slot';
		case USER_PERM_REFEREE:
			return 'referee_slot';
	}
	return NULL;
}

// Where the accepted registrations of a role are now: user id => place, counted from 1. The order
// of registration is the one the preparation shows - by reg_order and then by name, in the
// language of whoever is asking -, so that places written down from here are the rows they see.
function tournament_reg_current_places($tournament_id, $role)
{
	global $_lang;
	$column = tournament_reg_slot_column($role);
	$users = array();
	$slots = array();
	$query = new DbQuery(
		'SELECT tr.user_id, tr.' . $column . ' FROM tournament_regs tr' .
		' JOIN users u ON u.id = tr.user_id' .
		' JOIN names nu ON nu.id = u.name_id AND (nu.langs & ' . $_lang . ') <> 0' .
		' WHERE tr.tournament_id = ? AND (tr.flags & ?) <> 0 AND (tr.flags & ?) = 0' .
		' ORDER BY tr.reg_order ASC, nu.name',
		$tournament_id, $role, USER_TOURNAMENT_FLAG_NOT_ACCEPTED);
	while ($row = $query->next())
	{
		$users[] = (int)$row[0];
		$slots[] = is_null($row[1]) ? NULL : (int)$row[1];
	}
	$result = array();
	foreach (tournament_reg_places($slots) as $place => $i)
	{
		$result[$users[$i]] = $place + 1;
	}
	return $result;
}

// Writes down the place every registration of the role is in now. Done before somebody is put on a
// place of their own, or moved: the rest then stay where they are instead of moving into a gap
// that opens or closes.
function pin_tournament_reg_places($tournament_id, $role)
{
	$column = tournament_reg_slot_column($role);
	foreach (tournament_reg_current_places($tournament_id, $role) as $user_id => $place)
	{
		Db::exec(get_label('registration'), 'UPDATE tournament_regs SET ' . $column . ' = ? WHERE tournament_id = ? AND user_id = ?', $place, $tournament_id, $user_id);
	}
}

?>