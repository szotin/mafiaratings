<?php

require_once __DIR__ . '/page_base.php';
require_once __DIR__ . '/constants.php';
require_once __DIR__ . '/email.php';
require_once __DIR__ . '/languages.php';
require_once __DIR__ . '/image.php';
require_once __DIR__ . '/names.php';
require_once __DIR__ . '/address.php';
require_once __DIR__ . '/club.php';
require_once __DIR__ . '/stream.php';
require_once __DIR__ . '/city.php';
require_once __DIR__ . '/country.php';
require_once __DIR__ . '/user.php';
require_once __DIR__ . '/rules.php';
require_once __DIR__ . '/currency.php';
require_once __DIR__ . '/table_hiding.php';

define('WEEK_FLAG_SUN', 1);
define('WEEK_FLAG_MON', 2);
define('WEEK_FLAG_TUE', 4);
define('WEEK_FLAG_WED', 8);
define('WEEK_FLAG_THU', 16);
define('WEEK_FLAG_FRI', 32);
define('WEEK_FLAG_SAT', 64);
define('WEEK_FLAG_ALL', 127);

define('BRIEF_ATTENDANCE', true);

// The name of an event given no name of its own: "Games on [date]" - the day it is played - in every
// language the site speaks, the date as format_date() writes it in that language.
function default_event_name_langs($timestamp, $timezone)
{
	$by_lang = array();
	$lang = LANG_NO;
	while (($lang = get_next_lang($lang)) != LANG_NO)
	{
		$by_lang[$lang] = get_label_lang($lang, 'Games on [0]', format_date($timestamp, $timezone, false, $lang));
	}
	return $by_lang;
}

// The set of these names - the one there is, or a new one.
function default_event_name_id($timestamp, $timezone)
{
	$names = Names::from_languages(default_event_name_langs($timestamp, $timezone), get_label('event name'));
	return $names->get_id();
}

// Whether an event named $name_id carries the name it would get by default on $timestamp - in which case
// it goes with the date: moved to another day it is named after that day, split up each piece is named
// after its own.
function is_default_event_name($name_id, $timestamp, $timezone)
{
	$names = new Names($name_id, get_label('event name'));
	foreach (default_event_name_langs($timestamp, $timezone) as $lang => $name)
	{
		if ($names->get_name($lang) != $name)
		{
			return false;
		}
	}
	return true;
}

// What to tell somebody who asked for an event longer than EVENT_MAX_DURATION. An event of its own
// that long is not a sitting but a season, and a season is a long-term tournament. A round has
// nowhere else to go, so it is only told the limit.
function event_too_long_message($is_round)
{
	if ($is_round)
	{
		return get_label('A round can not last longer than [0] days.', EVENT_MAX_DURATION_DAYS);
	}
	return get_label('An event can not last longer than [0] days. Create a long-term tournament for a longer one.', EVENT_MAX_DURATION_DAYS);
}

// Whether an event belonging to this tournament is a round of it. A long-term tournament has no
// rounds: what hangs on it are the events of the club's ordinary days, which are events and are
// spoken of as events. $tournament_id is NULL or 0 for an event of its own.
function is_round_of_tournament($tournament_id)
{
	if (is_null($tournament_id) || (int)$tournament_id <= 0)
	{
		return false;
	}
	list ($tournament_flags) = Db::record(get_label('tournament'), 'SELECT flags FROM tournaments WHERE id = ?', $tournament_id);
	return ($tournament_flags & TOURNAMENT_FLAG_LONG_TERM) == 0;
}

// Whether a duration somebody asked for is allowed. The limit holds for what is being set now, but
// an event that is already longer is not broken by it: it can be kept as it is or shortened, just
// never grown. $old_duration is 0 for an event that does not exist yet.
function is_event_duration_allowed($duration, $old_duration = 0)
{
	return $duration <= EVENT_MAX_DURATION || $duration <= $old_duration;
}

// Whether a new game may be started in an event: until it ends, and for EVENT_ALIVE_TIME after that. An
// event that is over and has been going for EVENT_MAX_DURATION takes no more, unless it is a round of a
// tournament, which may last longer. $slack is for a game whose screen was opened in time and which is
// only beginning now.
//
// event_open_for_games_sql() is the same thing as a condition.
function is_event_open_for_games($tournament_id, $start_time, $duration, $slack = 0)
{
	$now = time();
	$end_time = (int)$start_time + (int)$duration;
	if ($now <= $end_time)
	{
		return true;
	}
	if ($now > $end_time + EVENT_ALIVE_TIME + $slack)
	{
		return false;
	}
	return $now - (int)$start_time <= EVENT_MAX_DURATION || is_round_of_tournament($tournament_id);
}

// For a query that has the events under the alias e and their tournaments, outer joined, under t.
function event_open_for_games_sql()
{
	return
		'(UNIX_TIMESTAMP() <= e.start_time + e.duration OR (UNIX_TIMESTAMP() <= e.start_time + e.duration + ' . EVENT_ALIVE_TIME .
		' AND (UNIX_TIMESTAMP() <= e.start_time + ' . EVENT_MAX_DURATION . ' OR (t.flags & ' . TOURNAMENT_FLAG_LONG_TERM . ') = 0)))';
}

function check_event_open_for_games($tournament_id, $start_time, $duration, $slack = 0)
{
	if (!is_event_open_for_games($tournament_id, $start_time, $duration, $slack))
	{
		throw new Exc(get_label('The event is over. New games can not be started in it any more.'));
	}
}

// Called on every save of a game being played: its event, and the tournament of the event, are not over
// while it is. A little at a time, so that a game that is dropped leaves nothing much behind; whatever is
// left over is cut off when the event is completed, see fitTimesToGames() in complete_competitions.php.
//
// Both are taken back from being finished: a game started after the end had them completed already.
function keep_event_going($event_id, $club_id, $tournament_id, $start_time, $duration)
{
	$now = time();
	$start_time = (int)$start_time;
	$duration = (int)$duration;
	if ($now < $start_time || $now + EVENT_GOING_RESERVE <= $start_time + $duration ||
		!is_event_open_for_games($tournament_id, $start_time, $duration, EVENT_GOING_TIME))
	{
		return;
	}

	$new_duration = $now + EVENT_GOING_TIME - $start_time;
	if ($new_duration > EVENT_MAX_DURATION && !is_round_of_tournament($tournament_id))
	{
		$new_duration = EVENT_MAX_DURATION;
	}
	if ($new_duration <= $duration)
	{
		return;
	}

	Db::exec(get_label('event'), 'UPDATE events SET duration = ?, flags = flags & ~' . EVENT_FLAG_FINISHED . ' WHERE id = ?', $new_duration, $event_id);
	$log_details = new stdClass();
	$log_details->duration = $new_duration;
	$log_details->was = $duration;
	db_log(LOG_OBJECT_EVENT, 'extended', $log_details, $event_id, $club_id);

	if (!is_null($tournament_id) && (int)$tournament_id > 0)
	{
		list ($tournament_start, $tournament_duration) = Db::record(get_label('tournament'), 'SELECT start_time, duration FROM tournaments WHERE id = ?', $tournament_id);
		$new_tournament_duration = $start_time + $new_duration - (int)$tournament_start;
		if ($new_tournament_duration > (int)$tournament_duration)
		{
			Db::exec(get_label('tournament'), 'UPDATE tournaments SET duration = ?, flags = flags & ~' . TOURNAMENT_FLAG_FINISHED . ' WHERE id = ?', $new_tournament_duration, $tournament_id);
			$log_details = new stdClass();
			$log_details->duration = $new_tournament_duration;
			$log_details->was = (int)$tournament_duration;
			$log_details->event_id = (int)$event_id;
			db_log(LOG_OBJECT_TOURNAMENT, 'extended', $log_details, $tournament_id, $club_id);
		}
	}
}

// The buttons of a referee: finishing the event while it goes on, and playing in it for as long as it
// takes new games.
function show_event_referee_buttons($id, $tournament_id, $start_time, $duration)
{
	$now = time();
	if ($start_time >= $now || !is_event_open_for_games($tournament_id, $start_time, $duration))
	{
		return false;
	}
	if ($start_time + $duration > $now)
	{
		echo '<button class="icon" onclick="mr.finishEvent(' . $id . ', \'' . get_label('Do you want to finish the event now? It goes on if a new game is started within [0] hours.', EVENT_ALIVE_TIME / 3600) . '\')" title="' . get_label('Finish the event') . '">' . PageBase::icon('status') . '</button>';
	}
	echo '<button class="icon" onclick="goTo(\'game.php\', {event_id: ' . $id . ',bck:0})" title="' . get_label('Play the game') . '">' . PageBase::icon('play') . '</button>';
	return true;
}

function show_event_buttons($id, $tournament_id, $start_time, $duration, $flags, $club_id, $club_flags, $attending, $is_manager = NULL, $is_referee = NULL, $event_page = false)
{
	global $_profile;

	if ($is_manager === NULL)
	{
		$is_manager = is_permitted(PERMISSION_CLUB_MANAGER | PERMISSION_EVENT_MANAGER | PERMISSION_TOURNAMENT_MANAGER, $club_id, $id, $tournament_id);
	}
	if ($is_referee === NULL)
	{
		$is_referee = is_permitted(PERMISSION_CLUB_REFEREE | PERMISSION_EVENT_REFEREE | PERMISSION_TOURNAMENT_REFEREE, $club_id, $id, $tournament_id);
	}
	
	$no_buttons = true;
	if ($_profile != NULL && $id > 0 && ($club_flags & CLUB_FLAG_CLOSED) == 0)
	{
		$can_manage = false;
		
		// Whether one comes is not one of these: it is the button on the band of the game day - see
		// EventPageBase::registration_html().
		if ($is_manager)
		{
			if ($event_page)
			{
				$back_url = get_back_page();
				if (empty($back_url))
				{
					$back_url = 'events.php';
				}
				$back_url = '\''.$back_url.'\'';
			}
			else
			{
				$back_url = 'undefined';
			}
			
			echo '<button class="icon" onclick="mr.editEvent(' . $id . ')" title="' . get_label('Edit the event') . '">' . PageBase::icon('edit') . '</button>';
			if (($flags & EVENT_FLAG_CANCELED) != 0)
			{
				echo '<button class="icon" onclick="mr.restoreEvent(' . $id . ')" title="' . get_label('Restore the event') . '">' . PageBase::icon('restore') . '</button>';
			} 
			echo '<button class="icon" onclick="mr.deleteEvent(' . $id . ', ' . $back_url . ')" title="' . get_label('Delete the event') . '">' . PageBase::icon('trash') . '</button>';
			$no_buttons = false;
		}
		if ($is_referee && show_event_referee_buttons($id, $tournament_id, $start_time, $duration))
		{
			$no_buttons = false;
		}
	}
	echo '<button class="icon" onclick="window.open(\'event_screen.php?id=' . $id . '\' ,\'_blank\')" title="' . get_label('Open interactive standings page') . '">' . PageBase::icon('screen') . '</button>';
}

function event_late_str($late)
{
	// A negative lateness means "no idea when, but late". It added to a $result that did not exist
	// and was lost, and the line went on to say "late -1 min".
	if ($late < 0)
	{
		return get_label('very late');
	}

	$hour = floor($late / 60);
	$minutes = $late % 60;
	if ($hour == 0)
	{
		return get_label('late [0] min', $minutes);
	}
	else if ($minutes == 0)
	{
		return get_label('late [0] hr', $hour);
	}
	return get_label('late [0] hr [1] min', $hour, $minutes);
}
	
function event_odds_str($odds, $bringing, $late)
{
	if ($odds <= 0)
	{
		return get_label('not coming');
	}
	
	$result = get_label('[0]%', $odds);
	if ($bringing > 1)
	{
		$result .= get_label('; plus [0] friends', $bringing);
	}
	else if ($bringing == 1)
	{
		$result .= get_label('; plus 1 friend');
	}
	if ($late != 0)
	{
		$result .= '; ' . event_late_str($late);
	}
	return $result;
}

function event_tags()
{
	return array(
		array('[accept_btn=' . get_label('Coming') . ']', get_label('Accept button')),
		array('[decline_btn=' . get_label('Not coming') . ']', get_label('Decline button')),
		array('[accept]' . get_label('Coming') . '[/accept]', get_label('Accept link')),
		array('[decline]' . get_label('Not coming') . '[/decline]', get_label('Decline link')),
		array('[event_name]', get_label('Event name')),
		array('[event_id]', get_label('Event id')),
		array('[event_date]', get_label('Event date')),
		array('[event_time]', get_label('Event time')),
		array('[address]', get_label('Event address')),
		array('[address_url]', get_label('Event address URL')),
		array('[address_id]', get_label('Event address id')),
		array('[address_image]', get_label('Event address image')),
		array('[notes]', get_label('Event notes')),
		array('[langs]', get_label('Event languages')),
		array('[user_name]', get_label('User name')),
		array('[user_id]', get_label('User id')),
		array('[email]', get_label('User email')),
		array('[score]', get_label('User score')),
		array('[club_name]', get_label('Club name')),
		array('[club_id]', get_label('Club id')),
		array('[code]', get_label('Email code')));
}

function get_current_event_id($perm_flags)
{
	global $_profile;

	$query = new DbQuery('SELECT id FROM events WHERE UNIX_TIMESTAMP() >= start_time AND UNIX_TIMESTAMP() <= start_time + duration AND club_id IN (' . $_profile->get_comma_sep_clubs($perm_flags) . ') AND (flags & ' . EVENT_FLAG_CANCELED .  ') = 0 LIMIT 1');
	if ($row = $query->next())
	{
		return $row[0];
	}
	foreach ($_profile->clubs as $club)
	{
		if (($club->flags & $perm_flags) != 0)
		{
			return -$club->id;
		}
	}
	return 0;
}

function show_event_selector($event_id, $form_name, $select_name, $perm_flags, $current_only = false)
{
	global $_profile, $_lang;

	$clubs_count = $_profile->get_clubs_count($perm_flags);

	$sql = 'SELECT e.id, ne.name, e.start_time, e.duration, ct.timezone, nc.name FROM events e' .
			' JOIN names ne ON ne.id = e.name_id AND (ne.langs & '.$_lang.') <> 0' .
			' JOIN addresses a ON e.address_id = a.id' .
			' JOIN clubs c ON e.club_id = c.id' .
			' JOIN names nc ON nc.id = c.name_id AND (nc.langs & '.$_lang.') <> 0' .
			' JOIN cities ct ON a.city_id = ct.id' .
			' WHERE UNIX_TIMESTAMP() <= e.start_time + e.duration AND e.club_id IN (' . $_profile->get_comma_sep_clubs($perm_flags) .
			') AND (e.flags & ' . EVENT_FLAG_CANCELED . ') = 0';
			
	if ($current_only)
	{
		$sql .= ' AND UNIX_TIMESTAMP() >= e.start_time';
	}
	else
	{
		$sql .= ' AND UNIX_TIMESTAMP() + 604800 >= e.start_time'; 
	}
	$sql .= ' ORDER BY e.start_time';
	
	$query = new DbQuery($sql);
	
	echo '<select name="' . $select_name . '" onChange="document.' . $form_name . '.submit()">';
	foreach ($_profile->clubs as $club)
	{
		if (($club->flags & $perm_flags) != 0)
		{
			echo '<option value="' . (-$club->id) . '"';
			if (-$club->id == $event_id)
			{
				echo ' selected';
			}
			if ($clubs_count > 1)
			{
				echo '>' . get_label('[No event at [0]]', $club->name) . '</option>';
			}
			else
			{
				echo '>' . get_label('[No event]') . '</option>';
			}
		}
	}
	
	$now = time();
	while ($row = $query->next())
	{
		list($e_id, $event_name, $event_start_time, $event_duration, $event_timezone, $club_name) = $row;
		
		echo '<option value="' . $e_id . '"';
		if ($e_id == $event_id)
		{
			echo ' selected';
		}
		if ($clubs_count > 1)
		{
			echo '>' . get_label('[0]: [1] at [2]', $event_name, format_date($event_start_time, $event_timezone, true), $club_name) . '</option>';
		}
		else
		{
			echo '>' . get_label('[0]: [1]', $event_name, format_date($event_start_time, $event_timezone, true)) . '</option>';
		}
	}
	echo '</select>';
}

	
function get_event_reg_array($event_id)
{
	global $_lang;
	
	$conflict_exists = false;
	$by_name = array();
	$regs = array();
	$query = new DbQuery(
		'SELECT u.id, nu.name, nc.name FROM event_regs eu'.
		' JOIN users u ON u.id = eu.user_id'.
		' JOIN names nu ON nu.id = u.name_id AND (nu.langs & '.$_lang.') <> 0'.
		' JOIN cities c ON c.id = u.city_id'.
		' JOIN names nc ON nc.id = c.name_id AND (nc.langs & '.$_lang.') <> 0'.
		' WHERE eu.event_id = ?'.
		' ORDER BY nu.name', $event_id);
	while ($row = $query->next())
	{
		$reg = new stdClass();
		list ($reg->id, $reg->name, $reg->city) = $row;
		$reg->id = (int)$reg->id;
		$regs[] = $reg;
		if (isset($by_name[$reg->name]))
		{
			$reg->next = $by_name[$reg->name];
			$conflict_exists = true;
		}
		else
		{
			$reg->next = NULL;
		}
		$by_name[$reg->name] = $reg;
	}
	
	if ($conflict_exists)
	{
		foreach ($by_name as $n => $r)
		{
			if ($r->next)
			{
				do
				{
					$r->name .= ', ' . $r->city;
					$r = $r->next;
				} 
				while ($r);
			}
		}
	}
	
	foreach ($regs as $reg)
	{
		unset($reg->next);
		unset($reg->city);
	}
	return $regs;
}

// Registers on the event every player a seating names, skipping anyone already registered.
//
// A seating reaches the event as slots plus a mapping of slot to user, and the games read their
// players straight out of it. The game screen, though, builds each seat's dropdown out of the
// event's registrations and then selects the seated player in it - so a player the seating names
// but the event does not know about has no option to select, and the seat shows up empty. The
// moderator then types in a seating that was already there. It is also why it used to start
// working from the second game on: entering the first one by hand registers those players.
//
// Entries are user ids, or objects carrying an id - both forms occur in misc.
// Returns how many registrations were added.
function register_seating_players($event_id, $mapping)
{
	$event_id = (int)$event_id;
	$added = 0;
	foreach ((array)$mapping as $entry)
	{
		$user_id = is_object($entry) ? (isset($entry->id) ? (int)$entry->id : 0) : (int)$entry;
		if ($user_id <= 0)
		{
			continue;
		}

		// INSERT IGNORE instead of looking first: (event_id, user_id) is the primary key, so the
		// insert is the check, and an existing registration keeps the flags and nickname it has.
		Db::exec(get_label('registration'),
			'INSERT IGNORE INTO event_regs (event_id, user_id, flags) VALUES (?, ?, ?)',
			$event_id, $user_id, USER_PERM_PLAYER | USER_EVENT_NEW_PLAYER_FLAGS);
		$added += Db::affected_rows();
	}
	return $added;
}

// The referees of a tournament, in the order they are registered in. That order is the one the
// preparation page shows and lets a manager change with its "move up" buttons, and it is what
// decides the tables: the first referee takes table 1, the second one table 2, and so on.
function get_tournament_referees($tournament_id)
{
	global $_lang;

	$referees = array();
	$query = new DbQuery(
		'SELECT tr.user_id FROM tournament_regs tr'.
		' JOIN users u ON u.id = tr.user_id'.
		' JOIN names nu ON nu.id = u.name_id AND (nu.langs & '.$_lang.') <> 0'.
		' WHERE tr.tournament_id = ? AND (tr.flags & ?) <> 0 AND (tr.flags & ?) = 0'.
		' ORDER BY tr.reg_order, nu.name',
		$tournament_id, USER_PERM_REFEREE, USER_TOURNAMENT_FLAG_NOT_ACCEPTED);
	while ($row = $query->next())
	{
		list ($user_id) = $row;
		$referees[] = (int)$user_id;
	}
	return $referees;
}

// A tournament keeps its referees on the tournament, not on each of its rounds, but the game
// screen builds its moderator dropdown out of the event registrations - so a referee the event
// does not know about cannot be picked and has to be typed in by hand. This brings them onto
// the event. Returns them in registration order, see get_tournament_referees().
function register_tournament_referees($event_id, $tournament_id)
{
	$event_id = (int)$event_id;
	$referees = get_tournament_referees($tournament_id);
	foreach ($referees as $user_id)
	{
		// INSERT IGNORE instead of looking first: (event_id, user_id) is the primary key, so the
		// insert is the check, and an existing registration keeps the flags and nickname it has.
		Db::exec(get_label('registration'),
			'INSERT IGNORE INTO event_regs (event_id, user_id, flags) VALUES (?, ?, ?)',
			$event_id, $user_id, USER_PERM_REFEREE);
	}
	return $referees;
}

// The other way about: somebody has been put down for a round of a tournament, so the
// tournament is told about them too. A name that appears on one round and nowhere else is a
// name the tournament never agreed to, and it would be missing from the one list anybody
// looks at.
//
// On what terms depends on who did it. Entered by a referee or a manager, they are entered on
// the tournament the same way, with the same roles - those people are already trusted to say
// who plays. Entered by themselves, they are entered as an application instead: it grants
// nothing at all, it only puts them in front of the tournament's management with the button
// to accept them, so that somebody who put their name down is not quietly lost.
//
// Somebody the tournament already knows is left exactly as they are, accepted or not: this is
// not the place to overrule terms that were settled elsewhere. And taking a name off a round
// never takes it off the tournament - a player sitting out one round is still in it.
function register_event_user_in_tournament($tournament_id, $user_id, $club_id, $flags, $accepted)
{
	$tournament_id = (int)$tournament_id;
	$user_id = (int)$user_id;
	if ($tournament_id <= 0 || $user_id <= 0)
	{
		return false;
	}

	list ($count) = Db::record(get_label('registration'),
		'SELECT count(*) FROM tournament_regs WHERE tournament_id = ? AND user_id = ?', $tournament_id, $user_id);
	if ((int)$count > 0)
	{
		return false;
	}

	$flags = (int)$flags & USER_PERM_MASK;
	if ($flags == 0)
	{
		$flags = USER_PERM_PLAYER;
	}
	if (!$accepted)
	{
		$flags |= USER_TOURNAMENT_FLAG_NOT_ACCEPTED;
	}

	list ($city_id, $rating) = Db::record(get_label('user'), 'SELECT city_id, rating FROM users WHERE id = ?', $user_id);
	list ($reg_order) = Db::record(get_label('registration'),
		'SELECT COALESCE(MAX(reg_order), 0) FROM tournament_regs WHERE tournament_id = ?', $tournament_id);
	Db::exec(get_label('registration'),
		'INSERT INTO tournament_regs (tournament_id, user_id, flags, city_id, rating, reg_order) VALUES (?, ?, ?, ?, ?, ?)',
		$tournament_id, $user_id, $flags, $city_id, $rating, (int)$reg_order + 1);

	$log_details = new stdClass();
	$log_details->tournament_id = $tournament_id;
	$log_details->through_round = true;
	$log_details->accepted = $accepted ? 1 : 0;
	db_log(LOG_OBJECT_USER, 'joined tournament', $log_details, $user_id, $club_id);
	return true;
}

// What is under "Management" in the menu "≡" of a game day: on its own page and on its card in the lists
// (see card_menu() in include/cards.php). For whoever manages it.
// For a manager or a referee of it; $is_manager tells the two apart.
function event_manage_items($id, $name, $club_id, $tournament_id, $is_manager)
{
	$items = array();
	$items[] = new MenuItem('event_extra_points.php?id=' . $id, get_label('Extra points'), get_label('Add/remove extra points for players of [0]', $name), NULL, false, 'star');
	// A round of a tournament is set up through its tournament, where one set of settings covers the
	// table for every round of it - so the question asked here is the one that page will ask, and a
	// referee of this round alone is not offered a page that would turn them away.
	if (is_null($tournament_id)
		? is_permitted(PERMISSION_CLUB_MANAGER | PERMISSION_EVENT_MANAGER | PERMISSION_CLUB_REFEREE | PERMISSION_EVENT_REFEREE, $club_id, $id)
		: is_permitted(PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER | PERMISSION_CLUB_REFEREE | PERMISSION_TOURNAMENT_REFEREE, $club_id, $tournament_id))
	{
		// With the extra points, without a line: two entries, each alone between lines, would be
		// more lines than entries.
		//
		// Called by what it is about rather than by what it does - see the same entry in
		// include/tournament.php.
		//
		// Opened on this round and not on the tournament it belongs to, even though the settings
		// themselves belong to the tournament: that page works the owner out for itself, and what it
		// lists at the foot of a tab - the recordings a table is streamed to - is then this round's
		// rather than every round the tournament has ever played.
		$items[] = new MenuItem(
			'streams.php?event_id=' . $id,
			get_label('Broadcasts'),
			get_label('Set up everything a stream needs at each table: the addresses to point OBS Studio at, which scene goes with which phase of the game, and what is shown between games.'),
			NULL, false, 'broadcast');
	}
	if ($is_manager && is_null($tournament_id))
	{
		// Turning an event into a tournament is not one of the things above it: those set this event
		// up, and this one makes it something else. A line says so.
		$items[] = new MenuItem(null, null, null);
		$items[] = new MenuItem('javascript:mr.convertEventToTournament(' . $id . ')', get_label('Convert to tournament'), get_label('Convert [0] to a tournament.', $name), NULL, false, 'trophy');
	}
	return $items;
}

class EventPageBase extends PageBase
{
	protected $event;
	protected $is_manager;
	
	// The button to sign up for the game day, as a tournament has its button to apply: while it is
	// not over and not canceled. Whoever has signed up changes it - or says they are not coming -
	// in the same dialog.
	protected function registration_html()
	{
		global $_profile;

		if ($_profile == NULL || ($this->flags & EVENT_FLAG_CANCELED) != 0 || ($this->club_flags & CLUB_FLAG_CLOSED) != 0 || $this->start_time + $this->duration <= time())
		{
			return '';
		}
		$url = json_encode('event_info.php?id=' . $this->id);
		if (!is_null($this->coming_odds) && $this->coming_odds > 0)
		{
			return '<button class="eh-cta ghost" onclick="mr.attendEvent(' . $this->id . ', ' . htmlspecialchars($url, ENT_QUOTES) . ')">' . get_label('Change registration') . '</button>';
		}
		return '<button class="eh-cta" onclick="mr.attendEvent(' . $this->id . ', ' . htmlspecialchars($url, ENT_QUOTES) . ')">' . get_label('Sign up') . '</button>';
	}

	protected function get_full_name()
	{
		if (!is_null($this->tournament_id))
		{
			return $this->tournament_name . ' : ' . $this->name;
		}
		return $this->name;
	}
	
	protected function prepare()
	{
		global $_profile, $_lang;
		
		if (!isset($_REQUEST['id']))
		{
			throw new FatalExc(get_label('Unknown [0]', get_label('event')));
		}
		$this->id = (int)$_REQUEST['id'];
		
		$user_id = -1;
		if ($_profile != NULL)
		{
			$user_id = $_profile->user_id;
		}
		
		list (
			$this->name, $this->fee, $this->currency_id, $this->currency_pattern, $this->club_id, $this->club_name, $this->club_flags, $this->club_icon, $this->club_url, $this->start_time, $this->duration,
			$this->tournament_id, $this->tournament_name, $this->tournament_flags, $this->tournament_icon,
			$this->address_id, $this->address, $this->address_url, $this->timezone, $this->address_flags, $this->address_icon,
			$this->notes, $this->langs, $this->flags, $this->icon, $this->rules_code, $this->scoring_id, $this->scoring_version, $this->scoring_options, 
			$this->coming_odds, $this->city, $this->country, $this->round_num, $this->misc_json) =
				Db::record(
					get_label('event'), 
					'SELECT ne.name, e.fee, e.currency_id, cu.pattern, c.id, nc.name, c.flags, c.icon, c.web_site, e.start_time, e.duration,'.
							' t.id, nt.name, t.flags, t.icon,'.
							' a.id, a.address, a.map_url, i.timezone, a.flags, a.icon,'.
							' e.notes, e.languages, e.flags, e.icon, e.rules, e.scoring_id, e.scoring_version, e.scoring_options,'.
							' u.coming_odds, ni.name, no.name, e.round, e.misc FROM events e' .
						' JOIN names ne ON ne.id = e.name_id AND (ne.langs & '.$_lang.') <> 0' .
						' JOIN addresses a ON e.address_id = a.id' .
						' JOIN clubs c ON e.club_id = c.id' .
						' JOIN names nc ON nc.id = c.name_id AND (nc.langs & '.$_lang.') <> 0' .
						' JOIN cities i ON a.city_id = i.id' .
						' JOIN countries o ON i.country_id = o.id' .
						' JOIN names ni ON ni.id = i.name_id AND (ni.langs & '.$_lang.') <> 0' .
						' JOIN names no ON no.id = o.name_id AND (no.langs & '.$_lang.') <> 0' .
						' LEFT OUTER JOIN event_regs u ON u.event_id = e.id AND u.user_id = ?' .
						' LEFT OUTER JOIN tournaments t ON e.tournament_id = t.id' .
						' LEFT OUTER JOIN names nt ON nt.id = t.name_id AND (nt.langs & '.$_lang.') <> 0' .
						' LEFT OUTER JOIN currencies cu ON e.currency_id = cu.id' .
						' WHERE e.id = ?',
					$user_id, $this->id);
					
		// An event that has a seating shows it on a page of its own, as a tournament does - see
		// event_seating.php. The test is the one that page and the tournament's make.
		$misc = is_null($this->misc_json) ? NULL : json_decode($this->misc_json);
		$this->has_seating = !is_null($misc) && isset($misc->seating);

		list ($this->broadcasts) = Db::record(get_label('event'), 'SELECT count(*) FROM event_broadcasts WHERE event_id = ?', $this->id);

		// And it can be followed in words whether or not anybody is streaming it - see
		// text_broadcast.php.
		$this->text_broadcasts = stream_is_live($this->start_time,
			($this->flags & EVENT_FLAG_FINISHED) != 0, ($this->flags & EVENT_FLAG_CANCELED) != 0);
		
		date_default_timezone_set($this->timezone);
		$this->day = date('j', $this->start_time);
		$this->month = date('n', $this->start_time);
		$this->year = date('Y', $this->start_time);
		$this->hour = date('G', $this->start_time);
		$this->minute = round(date('i', $this->start_time) / 10) * 10;
		
		$this->is_manager = is_permitted(PERMISSION_CLUB_MANAGER | PERMISSION_EVENT_MANAGER | PERMISSION_TOURNAMENT_MANAGER, $this->club_id, $this->id, $this->tournament_id);
		$this->is_referee = is_permitted(PERMISSION_CLUB_REFEREE | PERMISSION_EVENT_REFEREE | PERMISSION_TOURNAMENT_REFEREE, $this->club_id, $this->id, $this->tournament_id);
		
		if (($this->is_manager || $this->is_referee) && isset($_REQUEST['show_all']))
		{
			$this->show_all = '&show_all';
			$this->tournament_flags &= ~(TOURNAMENT_HIDE_TABLE_MASK | TOURNAMENT_HIDE_BONUS_MASK);
		}
		else
		{
			$this->show_all = '';
		}
	}
	
	protected function show_title()
	{

		$menu = array
		(
			new MenuItem('event_info.php?id=' . $this->id, get_label('Event'), get_label('General event information')),
			new MenuItem('event_standings.php?id=' . $this->id, get_label('Standings'), get_label('Event standings')),
			new MenuItem('event_games.php?id=' . $this->id, get_label('Games'), get_label('Games list of the event')),
			new MenuItem('#stats', get_label('Stats'), NULL, array
			(
				new MenuItem('event_stats.php?id=' . $this->id, get_label('General~stats'), get_label('General statistics. How many games played, mafia winning percentage, how many players, etc.')),
				new MenuItem('event_town_wins.php?id=' . $this->id, get_label('Town wins'), get_label('How often the town wins after a broken round 0, a miss, a self-shot, a sheriff shot the first night and more, against how often it wins at all.')),
				new MenuItem('event_by_numbers.php?id=' . $this->id, get_label('By numbers'), get_label('Statistics by table numbers. What is the most winning number, or what number is shot more often.')),
				new MenuItem('player_compare.php?event_id=' . $this->id, get_label('Compare players'), get_label('Compare two players in these games: how each of them plays, and how they play together.')),
				new MenuItem('event_nominations.php?id=' . $this->id, get_label('Nomination winners'), get_label('Custom nomination winners. For example who had most warnings, or who was checked by sheriff most often.')),
				new MenuItem('event_referees.php?id=' . $this->id, get_label('Referees'), get_label('Referees statistics of [0]', $this->name)),
				new MenuItem('event_competition.php?id=' . $this->id, get_label('Competition chart'), get_label('How players were competing on this event.')),
			)),
			new MenuItem('#resources', get_label('Resources'), NULL, array
			(
				new MenuItem('event_rules.php?id=' . $this->id, get_label('Rulebook'), get_label('Rules of the game in [0]', $this->name)),
				new MenuItem('event_albums.php?id=' . $this->id, get_label('Photos'), get_label('Event photo albums')),
				new MenuItem('event_videos.php?id=' . $this->id, get_label('Videos'), get_label('Videos from the event.')),
				// new MenuItem('event_tasks.php?id=' . $this->id, get_label('Tasks'), get_label('Learning tasks and puzzles.')),
				// new MenuItem('event_articles.php?id=' . $this->id, get_label('Articles'), get_label('Books and articles.')),
				// new MenuItem('event_links.php?id=' . $this->id, get_label('Links'), get_label('Links to custom mafia web sites.')),
			)),
		);
		// What there is to watch belongs with the rest of what there is to watch: between the
		// standings and the games, rather than away under Resources where it was.
		if ($this->broadcasts > 0 || $this->text_broadcasts)
		{
			array_splice($menu, 2, 0, array(new MenuItem('event_broadcasts.php?id=' . $this->id, get_label('Broadcasts'), get_label('Event broadcasts.'))));
		}
		// Where the tournament has it: after the standings, ahead of the broadcasts and the games.
		if ($this->has_seating)
		{
			array_splice($menu, 2, 0, array(new MenuItem('event_seating.php?id=' . $this->id, get_label('Seating'), get_label('Event seating.'))));
		}
		if ($this->is_manager || $this->is_referee)
		{
			$menu[] = new MenuItem('#management', get_label('Management'), NULL, event_manage_items($this->id, $this->name, $this->club_id, $this->tournament_id, $this->is_manager));
		}

		// A round of a tournament is found through its tournament, an event on its own through the
		// list of events.
		if (is_null($this->tournament_id))
		{
			$h = new EntityHeader($this->name, get_label('Events'), 'events.php');
		}
		else
		{
			$h = new EntityHeader($this->name, $this->tournament_name, 'tournament_info.php?bck=1&id=' . $this->tournament_id);
		}
		$h->off = ($this->flags & EVENT_FLAG_CANCELED) != 0;
		if ($this->is_manager || $this->is_referee)
		{
			// First in its menu "≡" rather than one of the pages under it.
			$h->prep = new MenuItem('event_preparation.php?id=' . $this->id, get_label('Preparation'), get_label('Getting [0] ready: how many play, who is coming, where it is streamed from and who sits where.', $this->name));
		}
		if ($h->off)
		{
			$h->sub = '<span class="chip off">' . get_label('Canceled') . '</span>';
		}

		$event_pic = new Picture(EVENT_PICTURE, new Picture(ADDRESS_PICTURE));
		$event_pic->
			set($this->id, $this->name, $this->flags, $this->icon)->
			set($this->address_id, $this->address, $this->address_flags, $this->address_icon);
		$h->art = card_art($event_pic, $this->name);
		if ($this->address_url != '')
		{
			$h->art = '<a href="address_info.php?bck=1&id=' . $this->address_id . '">' . $h->art . '</a>';
		}
		$h->actions = PageBase::capture(function()
		{
			show_event_buttons(
				$this->id,
				$this->tournament_id,
				$this->start_time,
				$this->duration,
				$this->flags,
				$this->club_id,
				$this->club_flags,
				$this->coming_odds != NULL && $this->coming_odds > 0,
				$this->is_manager, $this->is_referee, true);
		});

		$h->side = $this->registration_html();
		$h->fact('cal', format_date($this->start_time, $this->timezone, true));
		$h->fact('pin', '<span><a href="address_info.php?bck=1&id=' . $this->address_id . '">' . trim($this->address) . '</a>' . (trim($this->address) == $this->city ? '' : ', ' . $this->city) . '</span>');
		$this->club_pic->set($this->club_id, $this->club_name, $this->club_flags, $this->club_icon);
		$h->fact('users', PageBase::entity_link($this->club_pic, $this->club_name));
		if (!is_null($this->tournament_id))
		{
			$tournament_pic = new Picture(TOURNAMENT_PICTURE);
			$tournament_pic->set($this->tournament_id, $this->tournament_name, $this->tournament_flags, $this->tournament_icon);
			$h->fact('trophy', PageBase::entity_link($tournament_pic, $this->tournament_name));
		}
		if (!is_null($this->currency_pattern) && !is_null($this->fee) && $this->fee > 0)
		{
			$h->fact('coin', get_label('Admission rate') . ': ' . format_currency($this->fee, $this->currency_pattern));
		}

		$this->show_entity_header($h, $menu);
	}
	
	// What the tournament hides of this round - see include/table_hiding.php. A round hidden as a
	// whole has an empty table. A round hidden from one of its tours shows the tours before it,
	// and says that is what it shows once a tour after them has been played.
	protected function show_hidden_table_message()
	{
		$result = true;
		$text = NULL;
		$table_hiding = table_hiding($this->tournament_id, $this->tournament_flags);
		$bonus_hiding = bonus_hiding($this->tournament_id, $this->tournament_flags);
		if (is_round_hidden($table_hiding, $this->round_num))
		{
			$result = false;
			$text = get_label('Tournament tables are hidden for this round until the tournament ends.');
		}
		else
		{
			$notes = array();
			if (is_event_hiding_in_effect($table_hiding, $this->id))
			{
				$notes[] = hidden_table_message($table_hiding);
			}
			if (is_round_hidden($bonus_hiding, $this->round_num))
			{
				$notes[] = get_label('Bonus points are hidden for this round until the tournament ends.');
			}
			else if (is_event_hiding_in_effect($bonus_hiding, $this->id))
			{
				$notes[] = hidden_bonus_message($bonus_hiding);
			}
			if (!empty($notes))
			{
				$text = implode('<br>', $notes);
			}
		}

		if (!is_null($text))
		{
			echo '<p><table class="transp" width="100%"><tr><td width="32">';
			if ($this->is_manager || $this->is_referee)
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
	
?>
