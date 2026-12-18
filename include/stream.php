<?php

require_once 'db.php';
require_once 'constants.php';
require_once 'languages.php';
require_once 'localization.php'; // get_label
require_once __DIR__ . '/rounds.php'; // seating_tables()
// By full path on purpose: a bare 'game.php' is resolved against the working directory first,
// and the working directory is the site root, where game.php is the page the game is played on.
require_once __DIR__ . '/game.php'; // the phases of a game and the order they come in

// How the between-games screens are set up at one table. The browser source in OBS is pointed
// at a table and nothing else; everything else is read from here, which is what lets a club
// manager change it from the site while the source is running.
//
// A table belongs to one of two things, and the settings follow it there. A tournament keeps
// its tables from round to round, so the settings are the tournament's and every round reads
// the same ones. An event played on its own has tables of its own and nothing above it. The
// two are told apart by a stream owner, which is what the rest of this file is written in
// terms of: the pair of tables holds the same columns and differs only in what it is keyed by.
//
// A table with no row of its own runs on the defaults. That is the usual case rather than an
// odd one: a row is written the first time somebody sets something for that table.

define('STREAM_DEFAULT_DELAY', 15); // seconds a screen stays up
define('STREAM_MIN_DELAY', 1);
define('STREAM_MAX_DELAY', 600);

// How long ago a game may have ended and still count as "this table has been playing" - see
// stream_played_keys(). Half a day: long enough to cover an evening that runs past midnight,
// short enough that yesterday says nothing about tonight.
define('STREAM_PLAYED_SINCE', 12 * 60 * 60);

// When an unfinished game was last known to be alive. Not a time of last touch - nothing writes
// one down - so it is when the game began, which for a game that takes an hour against the half
// day it is measured by is near enough the same thing.
//
// Two clocks stamp it. current_games.start_time is the site's own, written on the first save that
// says the roles are being handed out; the startTime inside the game is stamped by the browser of
// whoever is refereeing, and is the older arrangement, so most of what is in that table carries
// only that one. The later of the two is taken: a clock that is out should not cut short a game
// that is genuinely being played.
//
// A screen that was opened and never played on carries neither, nothing having started. The round
// it stands in is then what is left to go by, which is the right thing anyway - such a screen is
// worth showing while its own evening is on and not a day later.
function stream_game_time($g, $game_start_time, $event_start_time)
{
	$time = (int)$game_start_time;
	if (is_object($g) && isset($g->startTime) && is_numeric($g->startTime) && (int)$g->startTime > $time)
	{
		$time = (int)$g->startTime;
	}
	if ($time <= 0)
	{
		$time = (int)$event_start_time;
	}
	return $time;
}

// And whether it is still the game of its table. An unfinished game is kept for months - a game
// left open on a laptop and never written down sits in current_games until the garbage collector
// takes it - so without asking this, an idle table went on showing a game from September over the
// picture and in its text broadcast, and its light went on saying a game was under way there.
// Thirty four of the thirty nine tables holding an unfinished game were in that state. "Current"
// has to mean current.
function stream_game_is_current($g, $game_start_time, $event_start_time)
{
	return stream_game_time($g, $game_start_time, $event_start_time) > time() - STREAM_PLAYED_SINCE;
}

// Whether this thing can be followed in words right now: it has begun, and nobody has marked
// it over or called it off. A text broadcast of a tournament that is finished would show the
// standings and nothing else, which the tournament's own pages say better, and one of a
// tournament that has not begun would show an empty table.
//
// The two answers are asked of the caller rather than read here, because a tournament and an
// event keep them under different bits.
function stream_is_live($start_time, $finished, $canceled)
{
	return $start_time <= time() && !$finished && !$canceled;
}

// The tables a text broadcast is offered for, by number.
//
// The seating says both how many tables there are and how many games each of them plays, so
// for the tables it lays out it settles the question twice over: a table that has played all
// the games it was laid out for is left out, because there is nothing more to read there.
// Tables do not finish together - the numbers rarely divide evenly, and one table always runs
// late - so this is a table at a time rather than the whole thing at once. It settles nothing
// about a table it does not lay out, and there are such tables: a seating is made beforehand
// and an evening can open one more.
//
// Where there is no seating nothing says how many games a table has coming, so what has been
// played is all there is to go by: a table somebody has played at is a table, and the first
// table is offered whatever happens, since a round that has begun is being played somewhere.
//
// All of it asked of the rounds being played and not of the whole competition that owns them -
// see the top of the function.
//
// This is not stream_table_count(). That one counts the tables a stream can be set up for,
// which takes in tables nobody has reached yet, because the setting up is done beforehand.
// Reading is done while it happens, so here only what is being played at counts.
function stream_text_tables($owner)
{
	// Which rounds to ask. The tables belong to the tournament - they keep their numbers from
	// round to round, which is why the streams are the tournament's - but a seating and the
	// games played are a round's own. A club season is one tournament with thirty rounds under
	// it, so asking all of them at once weighed tonight's games against half a year of seatings
	// and answered about the tournament rather than about the evening somebody wants to read.
	// A round that is over is over however long the tournament it belongs to runs, which is the
	// same answer broadcast_live_competitions() gives for a round asked about on its own.
	$events = array();
	$query = $owner->is_tournament
		? new DbQuery('SELECT id, misc, start_time, flags FROM events WHERE tournament_id = ?', $owner->id)
		: new DbQuery('SELECT id, misc, start_time, flags FROM events WHERE id = ?', $owner->id);
	while ($row = $query->next())
	{
		list ($id, $misc, $start_time, $flags) = $row;
		if (!stream_is_live($start_time, ($flags & EVENT_FLAG_FINISHED) != 0, ($flags & EVENT_FLAG_CANCELED) != 0))
		{
			continue;
		}
		$events[(int)$id] = $misc;
	}
	if (empty($events))
	{
		// The competition is on but no round of it is being played: a season between its
		// evenings has nothing to read, and saying table 1 anyway offered an empty page.
		return array();
	}
	// Built from the ids just read, each of them cast to an integer, so it carries nothing but
	// numbers of our own making.
	$ids = implode(', ', array_keys($events));

	// How many games the seating lays out at each table. It is kept game by game -
	// rounds[game][table][seat] - so a table is in it once for every game it plays.
	$seated = array();
	foreach ($events as $misc)
	{
		$misc = is_null($misc) ? NULL : json_decode($misc);
		if (is_null($misc) || !isset($misc->seating->rounds) || !is_array($misc->seating->rounds))
		{
			continue;
		}
		foreach ($misc->seating->rounds as $round)
		{
			if (!is_array($round))
			{
				continue;
			}
			for ($table_num = 1; $table_num <= count($round); ++$table_num)
			{
				$seated[$table_num] = isset($seated[$table_num]) ? $seated[$table_num] + 1 : 1;
			}
		}
	}

	// A game nobody said the table of is at no table anybody is watching, and it must not be
	// counted as table 0 either - the list below is built from these numbers, so a null that
	// got this far would be offered as a table of its own. stream_played_keys() guards the
	// same way.
	$played = array();
	$query = new DbQuery('SELECT table_num, COUNT(*) FROM games WHERE table_num IS NOT NULL AND event_id IN (' . $ids . ') GROUP BY table_num');
	while ($row = $query->next())
	{
		list ($table_num, $count) = $row;
		$played[(int)$table_num] = (int)$count;
	}

	// A game being played right now is not in games yet, and it is the very game somebody
	// would be reading - so a table playing one is offered whatever the counting says.
	//
	// Being played right now, that is, and not merely left unfinished: a round can stand open
	// for months with a game somebody walked away from halfway through still in it, and that
	// table has nothing to read. Same clock as the lights and the overlay go by - see
	// stream_game_is_current(). A game that has just been played out and is being written down
	// is still counted, because its log is what a reader is there for.
	$playing = array();
	$query = new DbQuery(
		'SELECT g.table_num, g.game, g.start_time, e.start_time FROM current_games g' .
		' JOIN events e ON e.id = g.event_id WHERE g.event_id IN (' . $ids . ') AND ' . current_game_alive_sql());
	while ($row = $query->next())
	{
		list ($table_num, $game, $game_start_time, $event_start_time) = $row;
		if (is_null($table_num))
		{
			continue;
		}
		if (!stream_game_is_current(json_decode($game), $game_start_time, $event_start_time))
		{
			continue;
		}
		$playing[(int)$table_num] = true;
	}

	$tables = array();
	if (!empty($seated))
	{
		// Every table anything knows of, and not only the ones the seating lays out. A table
		// put up for the evening on top of the seating is in no seating at all, so the loop
		// never reached it and neither test below was ever applied to it: a club seating one
		// table and opening a second had the second missing from the broadcasts while a game
		// was being played at it.
		$all = $seated + $played + $playing;
		ksort($all);
		foreach (array_keys($all) as $table_num)
		{
			// What the seating lays out is what a table has to get through. A table it does
			// not lay out has nothing to get through, so for that one what is being played -
			// or has been played - is all there is to go by, exactly as it is below for a
			// competition with no seating at all.
			$done = isset($played[$table_num]) ? $played[$table_num] : 0;
			$games = isset($seated[$table_num]) ? $seated[$table_num] : 0;
			if (isset($playing[$table_num]) || !isset($seated[$table_num]) || $done < $games)
			{
				$tables[] = $table_num;
			}
		}
		return $tables;
	}

	$count = 1;
	foreach (array_keys($played) as $table_num)
	{
		$count = max($count, $table_num);
	}
	foreach (array_keys($playing) as $table_num)
	{
		$count = max($count, $table_num);
	}
	for ($table_num = 1; $table_num <= $count; ++$table_num)
	{
		$tables[] = $table_num;
	}
	return $tables;
}

// What a table being played at is called, where more than one competition's tables are on the
// same page.
//
// A table number on its own means nothing outside the thing it belongs to: table 1 of the
// tournament at one club this evening and table 1 of another are different tables, and a page
// that lists the broadcasts of a club, of a league, of a series, of an address or of the whole
// site has both of them on it. So a table is named by what owns it as well as by its number -
// "t636-1" is table 1 of tournament 636, "e15359-2" table 2 of an event played on its own. That
// is the same pairing stream_owner() makes: a round of a tournament is the tournament's, because
// the tables are kept from round to round.
function stream_live_key($tournament_id, $event_id, $table_num)
{
	$tournament_id = (int)$tournament_id;
	return (($tournament_id > 0) ? ('t' . $tournament_id) : ('e' . (int)$event_id)) . '-' . (int)$table_num;
}

// The tables a game is actually being played at this very moment, as a set of those names.
//
// This is not stream_text_tables(). That one says which tables can be read at all, and a table
// between games can be: the reader sits down in front of it and waits for the next one. Here the
// question is whether there is a game going on right now, which is what the light beside a
// broadcast says - see show_broadcast_tile().
//
// The line is drawn where the text broadcast draws it. A screen that has been opened and nothing
// done on it yet carries no time of its own, and a game on its last screen, where the referee is
// entering the bonus points, carries the end: neither is a game anybody can follow. Between those
// two the table is playing - see api/get/current_game.php.
//
// What is asked about is the page's own scope, handed in as a condition on the events table under
// the alias e - see broadcast_scope() in broadcast.php. That is on purpose: the lights are asked
// about exactly the squares the page is showing, and no more. The page of one round asks about
// that round, so a game at the same table in another round of the same tournament does not light
// it up; the page of a club asks about the club, so any of its rounds does.
//
// A moderator can leave more than one unfinished game behind at one table, so one row under way
// is enough to say the table is.
function stream_live_keys($condition)
{
	$playing = array();
	$query = new DbQuery(
		'SELECT e.tournament_id, g.event_id, g.table_num, g.game, g.start_time, e.start_time FROM current_games g' .
		' JOIN events e ON e.id = g.event_id WHERE ' . current_game_alive_sql() . ' AND (', $condition);
	$query->add(')');
	while ($row = $query->next())
	{
		list ($tournament_id, $event_id, $table_num, $game, $game_start_time, $event_start_time) = $row;
		if (is_null($table_num))
		{
			continue; // a game nobody said the table of is at no table anybody is watching
		}
		$g = json_decode($game);
		if (is_null($g) || !isset($g->time) || !isset($g->time->time) || $g->time->time == GAMETIME_END)
		{
			continue;
		}
		// And a game that was left halfway through months ago is not being played now, however
		// unfinished it still is. The light here and the game api/get/current_game.php hands out
		// have to agree, or a green table leads to a broadcast with nothing in it.
		if (!stream_game_is_current($g, $game_start_time, $event_start_time))
		{
			continue;
		}
		$playing[stream_live_key($tournament_id, $event_id, $table_num)] = true;
	}
	return $playing;
}

// And the tables that have been playing this evening. Between the two of them a light can say
// three things rather than two: a game is on, the table is between games, or nothing has
// happened there yet. The middle one is what somebody wants to know - a table that has been
// playing all evening and is changing over is worth waiting at, and one that has not begun is
// not.
//
// A game in games is a finished game: a game being played is in current_games until it is
// written down. The table is asked about what it has played in this round or this tournament -
// whichever the page is about, which is what the condition carries - because that is what the
// light beside it is of.
//
// What settles it is when the game ended, and nothing else. A game of the last half-day says
// this table has been playing; one from yesterday says nothing about this evening, however the
// round it belongs to stands. Anything taken from the round instead would get both ends of it
// wrong: a tournament whose first round has been marked over would go dark between rounds,
// the second day of one would come up already lit, and an online league entered as a single
// round running for a month would never light at all.
//
// That is what keeps the question cheap enough to ask every few seconds, too. Games are
// indexed by the time they ended, and the games of the last half-day are a handful across the
// whole site however many have ever been played; the rounds they belong to are then looked up
// one by one by their keys.
function stream_played_keys($condition, $now)
{
	$played = array();
	$query = new DbQuery(
		'SELECT DISTINCT e.tournament_id, g.event_id, g.table_num FROM games g' .
		' JOIN events e ON e.id = g.event_id' .
		' WHERE g.table_num IS NOT NULL AND g.end_time >= ' . ((int)$now - STREAM_PLAYED_SINCE) .
		' AND (e.flags & ' . EVENT_FLAG_CANCELED . ') = 0 AND ', $condition);
	while ($row = $query->next())
	{
		list ($tournament_id, $event_id, $table_num) = $row;
		$played[stream_live_key($tournament_id, $event_id, $table_num)] = true;
	}
	return $played;
}

// The parts of the cards source that can be turned off one at a time: the name they are asked
// about by, the flag they are kept in, and what they are called in the answer the sources read.
//
// One list, because three places walk it - the page that sets them, and both ends of the api -
// and a part missing from one of them would be a switch that saves nothing or a setting nothing
// obeys. The names are the way round a person thinks: show_phase yes is a phase that is drawn.
// The flags are the other way round, so that a table nobody has ever set up shows everything.
function stream_glyph_parts()
{
	return array(
		'top' => array('flag' => STREAM_FLAG_HIDE_TOP, 'js' => 'top'),
		'phase' => array('flag' => STREAM_FLAG_HIDE_PHASE, 'js' => 'phase'),
		'game' => array('flag' => STREAM_FLAG_HIDE_GAME, 'js' => 'game'),
		'judge' => array('flag' => STREAM_FLAG_HIDE_JUDGE, 'js' => 'judge'),
		'don_checks' => array('flag' => STREAM_FLAG_HIDE_DON_CHECKS, 'js' => 'donChecks'),
		'sheriff_checks' => array('flag' => STREAM_FLAG_HIDE_SHERIFF_CHECKS, 'js' => 'sheriffChecks'),
		'nominees' => array('flag' => STREAM_FLAG_HIDE_NOMINEES, 'js' => 'nominees'),
		'cards' => array('flag' => STREAM_FLAG_HIDE_CARDS, 'js' => 'cards'),
		'votes' => array('flag' => STREAM_FLAG_HIDE_VOTES, 'js' => 'votes'),
		'warnings' => array('flag' => STREAM_FLAG_HIDE_WARNINGS, 'js' => 'warnings'),
		'best_move' => array('flag' => STREAM_FLAG_HIDE_BEST_MOVE, 'js' => 'bestMove'),
		'speaker' => array('flag' => STREAM_FLAG_HIDE_SPEAKER, 'js' => 'speaker'));
}

// The language a page standing at a table is to be shown in, worked out from the address it
// was opened by: the address names the table, and what the table is set to show is on the
// site - see stream_settings(). That is the whole point of it being there. A source set up in
// OBS months ago follows a language changed on the site this morning, and nobody has to go
// round the hall retyping addresses.
//
// Where the address names no table there is nothing to read, and the locale it carries is
// used instead; failing that, whatever the visitor's browser asks for.
//
// Called before the session is started, which is safe: nothing here wants a language of its
// own, and get_label answers in English until one is chosen.
function stream_request_lang()
{
	$tournament_id = isset($_REQUEST['tournament_id']) ? (int)$_REQUEST['tournament_id'] : 0;
	$event_id = isset($_REQUEST['event_id']) ? (int)$_REQUEST['event_id'] : 0;
	$owner = stream_owner($tournament_id, $event_id);
	if (is_null($owner))
	{
		return 0;
	}

	$table_num = isset($_REQUEST['table_num']) ? max((int)$_REQUEST['table_num'], 1) : 1;
	// A tournament that is not there has no settings to read. The page that asked will find
	// that out for itself and say so; the language is no reason to stop it before it can.
	try
	{
		$settings = stream_settings($owner, $table_num);
	}
	catch (Exception $e)
	{
		return 0;
	}
	return (int)$settings->lang_resolved;
}

// The same, as the code a session is started with, or NULL where the address settles it
// instead - see stream_request_lang().
function stream_request_lang_code()
{
	$lang = stream_request_lang();
	if ($lang > 0)
	{
		return get_lang_code($lang);
	}
	return isset($_REQUEST['locale']) ? correct_lang($_REQUEST['locale']) : NULL;
}

// Which of the two a table hangs under. A round of a tournament is the tournament's: pass the
// tournament, not the round.
function stream_tournament($tournament_id)
{
	$owner = new stdClass();
	$owner->is_tournament = true;
	$owner->id = (int)$tournament_id;
	$owner->table = 'tournament_streams';
	$owner->column = 'tournament_id';
	return $owner;
}

function stream_event($event_id)
{
	$owner = new stdClass();
	$owner->is_tournament = false;
	$owner->id = (int)$event_id;
	$owner->table = 'event_streams';
	$owner->column = 'event_id';
	return $owner;
}

// What the request named, as an owner. A round of a tournament resolves to its tournament, an
// event of its own to itself, and anything we cannot make sense of to NULL.
function stream_owner($tournament_id, $event_id)
{
	$tournament_id = (int)$tournament_id;
	$event_id = (int)$event_id;
	if ($tournament_id > 0)
	{
		return stream_tournament($tournament_id);
	}
	if ($event_id > 0)
	{
		// An event that is not there - deleted, or a mistyped address an OBS source has kept - is
		// one of the things we cannot make sense of, not a reason to stop the page.
		$query = new DbQuery('SELECT tournament_id FROM events WHERE id = ?', $event_id);
		if (!($row = $query->next()))
		{
			return NULL;
		}
		list ($tournament_id) = $row;
		return ((int)$tournament_id > 0) ? stream_tournament($tournament_id) : stream_event($event_id);
	}
	return NULL;
}

// What the browser sources are made of, named by the newest of them. OBS keeps a source open for
// a whole tournament and holds on to the page it first loaded: obs_file() names each file by the
// time it was changed, which is enough for a source opened after a deploy, but a page already up
// never asks for its own address a second time and would go on running yesterday's script until
// somebody walked over to the machine and refreshed it by hand.
//
// So the pages carry this number, the settings they ask the site for every few seconds carry it
// too, and a page whose number is no longer the site's loads itself again. It is one number for
// the whole folder rather than one per page: a change to any of these is a deploy, deploys are
// rare, and a reload costs a source less than a second of drawing. Both sides read it from here
// on purpose - two lists that drifted apart would never agree again, and the sources would
// reload themselves for ever.
function stream_plugin_build()
{
	static $build = NULL;
	if (is_null($build))
	{
		$build = 0;
		foreach (array('obs.css', 'obs.js', 'between.css', 'between.js', 'scenes.js') as $name)
		{
			$time = @filemtime(__DIR__ . '/../plugins/obs/' . $name);
			if ($time !== false && $time > $build)
			{
				$build = (int)$time;
			}
		}
	}
	return $build;
}

// The screens between.js can be told to show, in the order they are shown when nobody has said
// otherwise. The short name is what is stored and what appears in the settings; the file is
// where between.js fetches the screen from.
function stream_screens()
{
	return array(
		'results' => 'screen_results.php',
		'standings' => 'screen_standings.php',
		'upcoming' => 'screen_upcoming.php',
		'stats' => 'screen_stats.php');
}

// Every screen, in the order they stand in for this table: the ones being shown first, in the
// order they are shown, and then the ones that are switched off, in the order they come in by
// default. A screen that is switched off still has to stand somewhere, and where it stands is
// where it comes back when it is switched on again.
function stream_screen_order($shown)
{
	$order = $shown;
	foreach (array_keys(stream_screens()) as $name)
	{
		if (!in_array($name, $order))
		{
			$order[] = $name;
		}
	}
	return $order;
}

// What a screen is called where somebody is choosing between them. Spelled out one by one
// rather than built from the short name, so that the labels can be found by searching for them
// the way every other label in the site can.
function stream_screen_label($name)
{
	switch ($name)
	{
	case 'results':
		return get_label('Previous game');
	case 'upcoming':
		return get_label('Next game');
	case 'standings':
		return get_label('Standings');
	case 'stats':
		return get_label('Wins');
	}
	return $name;
}

// The language the games are played in, as far as anything says so. langs is a mask of every
// language the thing is run in; the screens need one, so the lowest of them is taken, and
// English when nothing says anything.
function stream_default_lang($owner)
{
	if ($owner->is_tournament)
	{
		list ($langs, $club_langs) = Db::record(get_label('tournament'),
			'SELECT t.langs, c.langs FROM tournaments t JOIN clubs c ON c.id = t.club_id WHERE t.id = ?', $owner->id);
	}
	else
	{
		list ($langs, $club_langs) = Db::record(get_label('event'),
			'SELECT e.languages, c.langs FROM events e JOIN clubs c ON c.id = e.club_id WHERE e.id = ?', $owner->id);
	}

	$langs = (int)$langs;
	if ($langs == 0)
	{
		$langs = (int)$club_langs;
	}
	for ($lang = 1; $lang > 0 && $lang < LANG_ALL; $lang <<= 1)
	{
		if ($langs & $lang)
		{
			return $lang;
		}
	}
	return LANG_DEFAULT;
}

// How many tables the seating is laid for - the widest round of it. Zero when there is no
// seating, which is the only case where nothing says for certain how many tables there are:
// a seating is a statement, while games played and tables already set up are only evidence
// that there are at least that many.
function stream_seated_tables($owner)
{
	$tables = 0;
	$query = $owner->is_tournament
		? new DbQuery('SELECT misc FROM events WHERE tournament_id = ?', $owner->id)
		: new DbQuery('SELECT misc FROM events WHERE id = ?', $owner->id);
	while ($row = $query->next())
	{
		list ($misc) = $row;
		$tables = max($tables, seating_tables($misc));
	}
	return $tables;
}

// How many tables one round is played at, or 0 where nothing says so.
//
// The seating settles it where there is one: that is somebody stating how many tables this
// round has, and a final played at one table has nothing to do with the second. Failing that
// the games are the evidence - they were played somewhere - and failing those the scheme the
// round was prepared with. Where all three are silent the answer is 0, which means "no
// telling" rather than "none", and whoever asked should offer every table rather than hide a
// round nobody has got round to arranging yet.
function stream_event_tables($event_id)
{
	list ($misc, $scheme) = Db::record(get_label('event'), 'SELECT misc, tables FROM events WHERE id = ?', $event_id);
	$tables = seating_tables($misc);
	if ($tables > 0)
	{
		return $tables;
	}

	// Games count their tables from one, as everything but event_broadcasts does, so the
	// highest of them is how many there are. Both the games that are over and the ones being
	// played right now.
	list ($played) = Db::record(get_label('game'), 'SELECT MAX(table_num) FROM games WHERE event_id = ?', $event_id);
	list ($playing) = Db::record(get_label('game'), 'SELECT MAX(table_num) FROM current_games WHERE event_id = ?', $event_id);
	if (!is_null($played) || !is_null($playing))
	{
		return max((int)$played, (int)$playing);
	}
	return (int)$scheme;
}

// How many tables are played at, which is what the settings page has a tab for each of.
//
// The scheme is what says so, where it has been filled in: that is somebody stating how many
// tables there are. A table that is actually seated, or that a game has been written down at,
// counts whatever the scheme says - there is real work behind it and hiding it would hide the
// work - but a table nobody has settled on is not conjured up out of a row of settings.
//
// That last part is why the scheme is asked at all. Settings outlive the scheme that prompted
// them: cut a tournament from three tables to two and the third one's settings stay behind,
// and counting them would keep the third table on the page for ever. They are still counted
// while there is no scheme to go by, so that a table can be set up before anybody has said
// how many there will be. At least one in every case.
function stream_table_count($owner)
{
	$where = $owner->is_tournament ? 'tournament_id' : 'event_id';
	list ($played) = Db::record(get_label('game'), 'SELECT MAX(table_num) FROM games WHERE ' . $where . ' = ?', $owner->id);
	$count = max(1, stream_seated_tables($owner), (int)$played);

	list ($scheme) = Db::record(get_label('event'), $owner->is_tournament
		? 'SELECT MAX(tables) FROM events WHERE tournament_id = ?'
		: 'SELECT MAX(tables) FROM events WHERE id = ?', $owner->id);
	if ((int)$scheme > 0)
	{
		return max($count, (int)$scheme);
	}

	list ($set_up) = Db::record(get_label('event'), 'SELECT MAX(table_num) FROM ' . $owner->table . ' WHERE ' . $owner->column . ' = ?', $owner->id);
	return max($count, (int)$set_up);
}

// What the screens at this table are to do. Returns an object whatever the table is, so that
// the callers never have to tell a table that has been set up from one that has not.
//
// lang is kept as it is stored, where 0 means "whatever the games are played in" rather than a
// language of its own. What that works out to is lang_resolved, which is what the screens are
// actually shown in. Anything writing the settings back has to use the first, or a table left
// on the default would quietly be nailed to one language.
function stream_settings($owner, $table_num)
{
	$all = stream_screens();

	$settings = new stdClass();
	$settings->table_num = (int)$table_num;
	$settings->lang = 0;
	$settings->delay = STREAM_DEFAULT_DELAY;
	$settings->screens = array_keys($all);
	// A table nobody has said anything about follows the round or the tournament it is played
	// at - see STREAM_FLAG_HIDE_ROLES. That one starts at what was decided a level up, because
	// that is what it meant before a table could be asked.
	//
	// The ground starts dark, which is the ground the between-games screens were drawn for and
	// the one the night curtain of the overlay stands on: a club that wants pale screens asks
	// for them, rather than every club that wants the design as it was handed over. Everything
	// else starts at nothing.
	$settings->flags = STREAM_FLAG_DARK;
	if (stream_owner_hides_roles($owner))
	{
		$settings->flags |= STREAM_FLAG_HIDE_ROLES;
	}
	$settings->scene = '';          // the standing order from a person, if there is one
	$settings->scene_time = 0;
	$settings->scenes = array();    // what the source reported about the OBS it runs in
	$settings->control_level = -1;  // and how much it is allowed to do there
	$settings->scene_events = array(); // the scene the game asks for in each of its phases
	$settings->time_shift = 0;      // how long the stream of this table is delayed, once known

	// And what that OBS is actually doing, which is a different thing from what was asked of
	// it: the scene it says it is on, and whether it was streaming when it last reported.
	// How old both are is seen_time - see stream_note_obs().
	$settings->obs_scene = '';
	$settings->obs_live = -1;       // 1 on the air, 0 off it, -1 it has not said
	$settings->seen_time = 0;

	$query = new DbQuery('SELECT lang, delay, screens, flags, scene, scene_time, scenes, scene_events, control_level, time_shift, obs_scene, obs_live, seen_time FROM ' . $owner->table .
		' WHERE ' . $owner->column . ' = ? AND table_num = ?', $owner->id, $table_num);
	if ($row = $query->next())
	{
		list ($lang, $delay, $screens, $flags, $scene, $scene_time, $scene_names, $scene_events, $control_level, $time_shift, $obs_scene, $obs_live, $seen_time) = $row;
		$settings->lang = (int)$lang;
		$settings->delay = (int)$delay;
		$settings->flags = (int)$flags;
		$settings->scene = $scene;
		$settings->scene_time = (int)$scene_time;
		$settings->control_level = (int)$control_level;
		$settings->time_shift = (int)$time_shift;
		$settings->obs_scene = is_null($obs_scene) ? '' : $obs_scene;
		$settings->obs_live = (int)$obs_live;
		$settings->seen_time = (int)$seen_time;

		$scene_names = is_null($scene_names) ? NULL : json_decode($scene_names);
		if (is_array($scene_names))
		{
			$settings->scenes = $scene_names;
		}

		$settings->scene_events = stream_parse_scene_events($scene_events);

		// An empty list is every screen rather than none: a source showing nothing at all would
		// look like one that is broken, and there is no reason anybody would ask for it.
		$wanted = stream_parse_screens($screens);
		if (!empty($wanted))
		{
			$settings->screens = $wanted;
		}
	}

	$settings->lang_resolved = ($settings->lang > 0) ? $settings->lang : stream_default_lang($owner);
	$settings->delay = min(max($settings->delay, STREAM_MIN_DELAY), STREAM_MAX_DELAY);
	return $settings;
}

// What the OBS at a table is doing, as the browser source standing in it reports every few
// seconds along with its heartbeat: the scene OBS says it is on, and whether it is streaming.
//
// The source has always known both - it asks OBS for them every time round, to know whether an
// order of ours was carried out and to keep the account of when the stream was down. It just
// had nowhere to put them, so the settings page could only show what had been asked for. The
// two are written down separately from `scene` on purpose: that one is an order somebody gave,
// and an order and what came of it are not the same thing.
//
// Nothing is written where the source said nothing - an OBS too old to answer, or a source that
// has not had an answer yet. The row itself is made by the heartbeat, which runs first.
function stream_note_obs($owner, $table_num, $scene, $live)
{
	$scene = is_string($scene) ? substr(trim($scene), 0, 128) : NULL;
	$live = (is_string($live) && ($live === '0' || $live === '1')) ? (int)$live : NULL;
	if (is_null($scene) && is_null($live))
	{
		return;
	}

	// A thing the source did not say leaves what it said last time alone: an OBS that answers
	// about its scene but not about its stream must not be read as having gone off the air.
	Db::exec(get_label('event'),
		'UPDATE ' . $owner->table . ' SET obs_scene = COALESCE(?, obs_scene), obs_live = COALESCE(?, obs_live)' .
		' WHERE ' . $owner->column . ' = ? AND table_num = ?',
		$scene, $live, $owner->id, $table_num);
}

// How long after its last word a table is still taken to be there. The sources report every few
// seconds; three times the longest delay a table can be set to is long enough that a slow
// network does not make a table look dead, and short enough to notice one that is.
define('STREAM_SEEN_FRESH', STREAM_MAX_DELAY * 3);

// Whether what the OBS at a table last said is still worth showing.
function stream_obs_is_fresh($settings)
{
	return $settings->seen_time > 0 && time() - $settings->seen_time < STREAM_SEEN_FRESH;
}

// Past this, how long a table has been silent stops being a number and becomes "more than a
// day". A stopwatch is what somebody wants while a stream is on and has just stopped - it says
// whether this began a moment ago or half an hour ago, and whether to run to the machine. A
// table that went quiet when the tournament ended is not being timed by anybody, and counting
// its silence to the second only said things like 193:51:10, which is eight days read aloud
// the hard way.
define('STREAM_SEEN_LONG', 24 * 60 * 60);

// The scene a table is showing, as well as anything here can tell: what its OBS last said,
// while that word is still fresh, and failing that the standing order - which is all there is
// for a table that has gone quiet or runs an OBS too old to say which scene it is on. Empty
// where neither is known, and an empty scene is not something to draw as though it were one.
//
// The order is checked against the scenes the table reported for a reason: a scene can be
// renamed or taken out of OBS after somebody asked for it, and an order naming a scene that is
// no longer there was never carried out and never will be.
function stream_obs_scene_shown($settings)
{
	if (stream_obs_is_fresh($settings) && $settings->obs_scene !== '' && in_array($settings->obs_scene, $settings->scenes))
	{
		return $settings->obs_scene;
	}
	return $settings->scene;
}

// The phases worth asking every table for at once - see the pult in streams.php. A table's scenes
// are its own, and no two tables need agree on what they are called, so the only language the
// tables have in common is the phases each of them has a scene set against. These are the ones
// somebody running a hall presses for all of them together; the rest are for one table at a
// time, where its own scenes can be named.
function stream_common_phases()
{
	return array('start', 'day', 'night', 'paused', 'end');
}

// What the round or the tournament says about the roles, which is the default a table that has
// never been asked follows - see STREAM_FLAG_HIDE_ROLES. Asked once per owner and remembered,
// because stream_settings() is called a table at a time and a hall of eight would otherwise ask
// the same question eight times for one page.
function stream_owner_hides_roles($owner)
{
	static $known = array();

	$key = ($owner->is_tournament ? 't' : 'e') . $owner->id;
	if (!isset($known[$key]))
	{
		if ($owner->is_tournament)
		{
			list ($flags) = Db::record(get_label('tournament'), 'SELECT flags FROM tournaments WHERE id = ?', $owner->id);
			$known[$key] = (((int)$flags & TOURNAMENT_FLAG_HIDE_ROLES) != 0);
		}
		else
		{
			list ($flags) = Db::record(get_label('event'), 'SELECT flags FROM events WHERE id = ?', $owner->id);
			$known[$key] = (((int)$flags & EVENT_FLAG_HIDE_ROLES) != 0);
		}
	}
	return $known[$key];
}

// Whether this table sends the roles out. Read off the table and nothing else: the round and
// the tournament have their say when they are changed, by being written down against every
// table at that moment, and not by being consulted afterwards - see stream_set_table_roles().
function stream_table_hides_roles($owner, $table_num)
{
	$settings = stream_settings($owner, $table_num);
	return ($settings->flags & STREAM_FLAG_HIDE_ROLES) != 0;
}

// The roles turned over for every table at once, which is what changing the round's answer or
// the tournament's means. Called wherever one of those two flags is written, so that the
// default and the tables never come apart - a default that is consulted later rather than
// handed down at the moment it changes is a default nobody can predict.
//
// A table with no row of its own needs none: stream_settings() starts it from the same two
// flags, so it already says what this would have written.
function stream_set_table_roles($owner, $hide)
{
	if (is_null($owner))
	{
		return;
	}
	Db::exec(get_label('event'),
		'UPDATE ' . $owner->table . ' SET flags = flags ' .
		($hide ? ('| ' . STREAM_FLAG_HIDE_ROLES) : ('& ~' . STREAM_FLAG_HIDE_ROLES)) .
		' WHERE ' . $owner->column . ' = ?', $owner->id);
}

// Who may see what a table is doing and tell it what to show: whoever runs the thing the table
// belongs to, and the referees with them. Running a stream is usually the referees' job, so
// every page and every op that touches one is open to them.
function stream_check_owner_permissions($owner)
{
	if ($owner->is_tournament)
	{
		list ($club_id) = Db::record(get_label('tournament'), 'SELECT club_id FROM tournaments WHERE id = ?', $owner->id);
		check_permissions(PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER | PERMISSION_CLUB_REFEREE | PERMISSION_TOURNAMENT_REFEREE, $club_id, $owner->id);
	}
	else
	{
		list ($club_id) = Db::record(get_label('event'), 'SELECT club_id FROM events WHERE id = ?', $owner->id);
		check_permissions(PERMISSION_CLUB_MANAGER | PERMISSION_EVENT_MANAGER | PERMISSION_CLUB_REFEREE | PERMISSION_EVENT_REFEREE, $club_id, $owner->id);
	}
}

// The game being played at each table of a hall, read in one go rather than a query to a
// table: the pult asks about every table at once and keeps asking, and the tables of a
// tournament are one query's worth. Keyed by table number; a table with no game is not in it.
//
// More than one round of a tournament can have a game standing at the same table - a round
// left unfinished and the next one started - so the first one that has got anywhere is the
// one taken, which is the choice stream_played_scene() makes for the scenes as well.
//
// The test game of a table (GAME_NUM_TEST) comes after the games of the table, so that one left
// standing beside a game being played is not what the pult goes by - and once it is over it is
// not looked at at all.
function stream_tables_games($owner)
{
	$where = $owner->is_tournament ? 'e.tournament_id = ?' : 'e.id = ?';
	$query = new DbQuery(
		'SELECT g.table_num, g.game FROM current_games g JOIN events e ON e.id = g.event_id'.
		' WHERE ' . $where . ' AND ' . current_game_alive_sql() .
		' ORDER BY (g.game_num = ' . GAME_NUM_TEST . '), g.event_id, g.table_num, g.game_num', $owner->id);
	$games = array();
	while ($row = $query->next())
	{
		list ($table_num, $game) = $row;
		$table_num = (int)$table_num;
		if (isset($games[$table_num]))
		{
			continue;
		}
		$game = json_decode($game);
		if (is_object($game) && isset($game->time) && isset($game->time->time))
		{
			$games[$table_num] = $game;
		}
	}
	return $games;
}

// How far the game at a table has got, in the two words a pult is read by from the far side of
// a hall: which round it is in and whether it is day or night, and between games that there is
// no game. What is going on inside the phase - whose speech it is, whether the don has checked
// - belongs to the overlay over the picture, where there is a screen to read it off.
//
// Said in the words the overlay already uses for the same thing, so that the pult and the
// screen beside it do not name one game two ways.
//
// $game is the game being played at the table, or NULL between games.
function stream_game_stage($game)
{
	if (is_null($game) || !isset($game->time) || !isset($game->time->time))
	{
		return get_label('Between games');
	}

	$time = $game->time;
	if ($time->time === GAMETIME_END)
	{
		return get_label('Game over');
	}

	$round = isset($time->round) ? (int)$time->round : 0;
	if (!Game::is_night($time))
	{
		return get_label('Day [0]', $round);
	}

	// The night before the first day is not a night of the game but the roles being handed
	// out, and calling it the nought-th night would name a round that is never played.
	return $round > 0 ? get_label('Night [0]', $round) : get_label('Dealing roles');
}

// What every table of a tournament is doing, as the control page draws it - see
// the pult in streams.php and api/get/stream_tables.php. One shape, built in one place, so that the
// page it is first drawn from and the answers that refresh it cannot say different things.
function stream_tables_state($owner, $count)
{
	$now = time();
	$games = stream_tables_games($owner);
	$tables = array();
	for ($table_num = 1; $table_num <= $count; ++$table_num)
	{
		$settings = stream_settings($owner, $table_num);
		$fresh = stream_obs_is_fresh($settings);

		$table = new stdClass();
		$table->num = $table_num;
		$table->scenes = $settings->scenes;
		$table->current = stream_obs_scene_shown($settings);
		// Whether that scene is a fact or only the last thing anybody asked for. A table that
		// has gone quiet still has an order standing against it, and that order is worth
		// showing - but showing it as though OBS had confirmed it would be saying something
		// nobody has been told. The page draws the two differently.
		$table->sure = ($fresh && $settings->obs_scene !== '' && $settings->obs_scene === $table->current) ? 1 : 0;
		// Whether this table touches OBS at all. With it off the sources go on drawing and
		// leave the program alone, so there is nothing here to press - see STREAM_FLAG_NO_OBS.
		$table->obs = (($settings->flags & STREAM_FLAG_NO_OBS) == 0) ? 1 : 0;
		// Whether what this table sends out names the roles. A table's own answer, so it is
		// here with the rest of them rather than beside the list - see STREAM_FLAG_HIDE_ROLES.
		$table->roles = (($settings->flags & STREAM_FLAG_HIDE_ROLES) == 0) ? 1 : 0;
		// 1 on the air, 0 off it, -1 nothing said. Only worth anything while the word is
		// fresh: what a table was doing an hour ago is not what it is doing.
		$table->live = $fresh ? $settings->obs_live : -1;
		// How long since the table last said anything: -1 where it never has, which is a table
		// nobody streams rather than one that has fallen over.
		$table->silent = ($settings->seen_time > 0) ? max(0, $now - $settings->seen_time) : -1;
		// What the game at this table is asking for by itself, where it is switching: pressing
		// a button over the top of that is allowed, and the game takes it back at the next
		// phase, but it is worth saying which is going on.
		$table->switching = ($table->obs && ($settings->flags & STREAM_FLAG_NO_AUTO_SCENE) == 0) ? 1 : 0;

		// The scene each of the common phases comes to at this table, so that one press can
		// ask every table for the same phase in its own words.
		// The stored rows are a list of scene-and-phase pairs rather than a map, and one phase
		// is kept once - see stream_parse_scene_events().
		$common = stream_common_phases();
		$table->phases = new stdClass();
		foreach ($settings->scene_events as $pair)
		{
			if ($pair->scene !== '' && in_array($pair->event, $common))
			{
				$key = $pair->event;
				$table->phases->$key = $pair->scene;
			}
		}

		// Where the game at this table has got to. The scenes above are what the hall is
		// showing; this is what the hall is playing, and it is the first thing anybody at a
		// pult wants to know before pressing anything.
		$table->stage = stream_game_stage(isset($games[$table_num]) ? $games[$table_num] : NULL);

		$tables[] = $table;
	}
	return $tables;
}

// Whether anything at all is set up against the phases of a game at this table. A table can
// have its scenes and still have nothing to switch between them, and then the switching is on
// in name only - nothing would ever come of it. The two are asked apart because they are two
// different things to tell somebody: one is "your OBS has not said what it has", the other is
// "you have not said what to show when".
function stream_scene_events_set($settings)
{
	foreach ($settings->scene_events as $pair)
	{
		if ($pair->scene !== '')
		{
			return true;
		}
	}
	return false;
}

// Whether the game at this table really is switching the scenes: the table is on OBS, it has
// not been told to leave the scenes alone, and something is set up against the phases.
//
// This is also what says that a table is on a stream at all, which is a thing the game screen
// needs to know: a streamed game takes one more step at the end of the night, so that the
// stream can show the night before the moderator says what came of it - see gameIsStreaming()
// in js/src/game.js. There used to be a switch of its own for that, on the round and on the
// tournament; a table that switches its scenes by the phase of the game is on a stream by the
// same token, and one switch is better than two that can disagree.
function stream_table_switches_scenes($owner, $table_num)
{
	$settings = stream_settings($owner, $table_num);
	if (is_null($settings) || ($settings->flags & STREAM_FLAG_NO_OBS) != 0)
	{
		return false;
	}
	return ($settings->flags & STREAM_FLAG_NO_AUTO_SCENE) == 0 && stream_scene_events_set($settings);
}

// Level of control a browser source needs before it may change a scene. The numbers are
// obs-browser's own; 4 is ADVANCED, which is the Page permissions setting of the same name.
define('STREAM_CONTROL_ADVANCED', 4);

// The scene the game being played at this table is asking for. The game says what is happening
// at the table and nothing else - whose speech it is, whether it is night, whether the roles
// are being handed out - and which scene that comes to is worked out here, against what the
// table was set up with. The moderator's screen used to do it and carry the answer in the game;
// doing it here means a change to the switching reaches a game already under way instead of
// waiting for that screen to be reloaded, and that the one place the sources ask is the one
// place that decides.
//
// Empty when the table has been told not to switch by itself, when nothing is set up for it,
// when no game is being played at it, or when nothing is set up for the phase that game is in.
function stream_played_scene($owner, $table_num, $settings)
{
	$scene_events = $settings->scene_events;
	if (($settings->flags & STREAM_FLAG_NO_AUTO_SCENE) != 0 || empty($scene_events))
	{
		return '';
	}

	$where = $owner->is_tournament ? 'e.tournament_id = ?' : 'e.id = ?';
	$query = new DbQuery(
		'SELECT g.game FROM current_games g JOIN events e ON e.id = g.event_id'.
		' WHERE ' . $where . ' AND g.table_num = ? AND ' . current_game_alive_sql() .
		' ORDER BY (g.game_num = ' . GAME_NUM_TEST . '), g.event_id, g.game_num', // the test game last - see stream_tables_games()
		$owner->id, $table_num);
	$data = NULL;
	while ($row = $query->next())
	{
		list ($game) = $row;
		$game = json_decode($game);
		if (is_object($game) && isset($game->time) && isset($game->time->time))
		{
			$data = $game;
			break;
		}
	}
	// And NULL where there is no game at that table, which is a thing the scenes have an
	// answer for rather than a reason to leave the scene where it is - see below.
	return stream_game_scene($scene_events, $data);
}

// Which of the scenes a table should be showing. $game is the game being played at it, or NULL
// between games.
//
// A scene stands against a phase, and it is shown from that phase until the next phase that
// has a scene of its own. It used to be shown during that phase and no longer, which left
// every phase nobody had named showing whatever happened to be up - and worse, left the end of
// a game showing the game. The moderator can be through the last screen and the game saved
// inside the two seconds between one ask and the next, and then the end was never seen at all
// and the break scene never came on. That is what this is.
//
// The phases are put in the order the game runs through them - Game::gametime_to_int(), the
// same order the game itself is kept in - and the scene of the latest one the game has reached
// is the scene to show. The last of them covers both ends of the round: the phases before the
// first scene was asked for, and everything after the last, which is also where a table with
// no game at all sits. So a scene against the end of a game is the scene between games, which
// is what anybody setting one there means by it.
//
// A seat that is speaking still comes first. That is not a point on the timeline but something
// shown while it lasts, and the timeline takes over again when the speech is over.
//
// And a game the referee has paused comes before even that: a pause stands over whatever the game
// was doing when it came, and when it is over the game goes on from there - see gamePause() in
// js/src/game.js. Where nothing is set against the pause the game's own scene stays.
function stream_game_scene($scene_events, $game)
{
	// A seat with no scene of its own carries on with the scene of the seat before it, round
	// the table, so that one scene can cover a run of seats without being named against each.
	$seats = array_fill(0, 10, '');
	$phases = array();
	$paused = '';
	foreach ($scene_events as $pair)
	{
		$seat = (int)$pair->event;
		if ($pair->event == 'paused')
		{
			$paused = $pair->scene;
		}
		else if ((string)$seat === $pair->event && $seat >= 1 && $seat <= 10)
		{
			$seats[$seat - 1] = $pair->scene;
		}
		else
		{
			$order = stream_event_order($pair->event);
			if ($order >= 0)
			{
				$phases[$order] = $pair->scene; // one row to a phase - see stream_parse_scene_events
			}
		}
	}

	$carry = '';
	for ($i = 0; $i < 10; ++$i)
	{
		if ($seats[$i] == '')
		{
			$seats[$i] = $carry;
		}
		else
		{
			$carry = $seats[$i];
		}
	}
	for ($i = 0; $carry != '' && $i < 10 && $seats[$i] == ''; ++$i)
	{
		$seats[$i] = $carry; // the seats before the first one named carry on round from the last
	}

	if (!is_null($game))
	{
		if ($paused != '' && isset($game->pause))
		{
			return $paused;
		}
		$speaker = isset($game->time->speaker) ? (int)$game->time->speaker : 0;
		if ($speaker >= 1 && $speaker <= 10 && $seats[$speaker - 1] != '')
		{
			return $seats[$speaker - 1];
		}
	}

	if (empty($phases))
	{
		return ''; // nothing but seats is set up, and nobody is speaking
	}

	ksort($phases);
	$scene = end($phases); // the one that covers the far end of the round, and so both ends
	if (is_null($game))
	{
		return $scene;
	}

	$now = Game::gametime_to_int($game->time->time);
	foreach ($phases as $order => $named)
	{
		if ($order > $now)
		{
			break;
		}
		$scene = $named;
	}
	return $scene;
}

// Where a phase a scene can be set against stands in the order the game runs through them, or
// -1 for the ones that are not a point on that timeline at all - a seat, or a row nobody has
// chosen a phase for yet.
//
// The two of them that are not phases of the game itself are the plain day and night, and they
// stand where the day and the night begin. The roles being dealt and what goes with it come
// before the first night of all, so they belong to whatever covers the turn of the game -
// unless a scene is set against them by name, which is what that row is for.
//
// Voting stands at the moment the table is sent to the vote rather than at the counting of
// hands, so that the screen the moderator is looking at while the hands go up is already the
// one the viewers are.
function stream_event_order($event)
{
	switch ($event)
	{
		case 'start':
			return Game::gametime_to_int(GAMETIME_START);
		case 'arrangement':
			return Game::gametime_to_int(GAMETIME_ARRANGEMENT);
		case 'relaxed sitting':
			return Game::gametime_to_int(GAMETIME_RELAXED_SITTING);
		case 'night':
			return Game::gametime_to_int(GAMETIME_NIGHT_START);
		case 'shooting':
			return Game::gametime_to_int(GAMETIME_SHOOTING);
		case 'don':
			return Game::gametime_to_int(GAMETIME_DON);
		case 'sheriff':
			return Game::gametime_to_int(GAMETIME_SHERIFF);
		case 'day':
			return Game::gametime_to_int(GAMETIME_DAY_START);
		case 'voting':
			return Game::gametime_to_int(GAMETIME_VOTING_START);
		case 'end':
			return Game::gametime_to_int(GAMETIME_END);
	}
	return -1;
}

// The phases of a game a scene can be asked for in, in the order they are offered, as the keys
// stream_game_scene() matches a game against. The first is "no phase", which is what a scene
// that has not been given one yet stands at. The ten numbers are the seats: a scene against a
// seat is shown while that seat is speaking.
function stream_game_events()
{
	$events = array(
		'' => '',
		'day' => get_label('In the daytime'),
		'night' => get_label('In the nighttime'),
		'start' => get_label('During roles distribution'),
		'end' => get_label('On game end'),
		'arrangement' => get_label('During arrangement'),
		'relaxed sitting' => get_label('During relaxed sitting'));
	for ($i = 1; $i <= 10; ++$i)
	{
		$events[(string)$i] = get_label('On player [0] speach', $i);
	}
	$events['voting'] = get_label('During voting');
	$events['shooting'] = get_label('During shooting');
	$events['don'] = get_label('During don\'s check');
	$events['sheriff'] = get_label('During sheriff\'s check');
	// Not a phase of the game but the referee stopping it - see stream_game_scene().
	$events['paused'] = get_label('During pause');
	return $events;
}

//-------------------------------------------------------------------------------------------------------
// The scenes of a table as a file OBS Studio imports
//-------------------------------------------------------------------------------------------------------

// Day, Night and Break, built the way a table is actually set up, with our two addresses already
// in them and the page permissions already given. Setting a browser source up by hand is where
// everybody stumbles: the address has to be typed at the machine OBS runs on, and "Page
// Permissions" - which nothing on the screen asks for - has to be raised, or the game cannot
// switch the scenes at all. A file the site makes has both from the start.
//
// It is a beginning rather than a finished stream: the camera and the microphone cannot be
// known from here, so those two sources come in empty and the person chooses them once in OBS.
// Everything else is theirs to move about afterwards.

// OBS writes the version it was saved by against every source, and reads it to know which of
// its own old formats it is looking at. Ours are written in the shape of these years, so the
// number says so; a newer OBS then leaves them alone, and an older one ignores what it does
// not know. 0x1f000000 is 31.0.0.
define('STREAM_OBS_PREV_VER', 520093696);
define('STREAM_OBS_WIDTH', 1920);
define('STREAM_OBS_HEIGHT', 1080);

// The three sources that are not ours differ by system - OBS has a camera and a microphone of
// its own on each - and a source whose kind the OBS does not know comes up empty. Which system
// the file is for is asked on the page; the two functions under this turn the answer into kinds.
function stream_obs_systems()
{
	return array('win' => 'Windows', 'mac' => 'macOS', 'linux' => 'Linux');
}

function stream_obs_camera_id($system)
{
	switch ($system)
	{
	case 'mac':
		return 'av_capture_input';
	case 'linux':
		return 'v4l2_input';
	}
	return 'dshow_input';
}

function stream_obs_mic_id($system)
{
	switch ($system)
	{
	case 'mac':
		return 'coreaudio_input_capture';
	case 'linux':
		return 'pulse_input_capture';
	}
	return 'wasapi_input_capture';
}

// A name of its own for every source and scene in the file. OBS tells one from another by this
// and not by the name, so two collections made here never grow into each other when both are
// imported into the same OBS.
function stream_obs_uuid()
{
	$bytes = random_bytes(16);
	$bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
	$bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
	$hex = bin2hex($bytes);
	return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-' . substr($hex, 12, 4) . '-' .
		substr($hex, 16, 4) . '-' . substr($hex, 20);
}

// One source, with everything OBS writes about a source it has just been given: what it is,
// what it is set to, and the sound of it - a camera and a browser make none, and the microphone
// comes in on every track, unmuted and not monitored, which is what a stream wants.
function stream_obs_source($id, $name, $settings)
{
	return array(
		'prev_ver' => STREAM_OBS_PREV_VER,
		'name' => $name,
		'uuid' => stream_obs_uuid(),
		'id' => $id,
		'versioned_id' => $id,
		'settings' => $settings,
		'mixers' => 255,
		'sync' => 0,
		'flags' => 0,
		'volume' => 1.0,
		'balance' => 0.5,
		'enabled' => true,
		'muted' => false,
		'push-to-mute' => false,
		'push-to-mute-delay' => 0,
		'push-to-talk' => false,
		'push-to-talk-delay' => 0,
		'hotkeys' => new stdClass(),
		'deinterlace_mode' => 0,
		'deinterlace_field_order' => 0,
		'monitoring_type' => 0,
		'private_settings' => new stdClass());
}

// One of our pages as a browser source: the whole picture, and "Advanced access to OBS", which
// is what lets the page ask which scene is on and switch it - see scenes.js. Without it the Auto
// switch in the game has nothing to switch, and nothing on the screen says why.
function stream_obs_browser($name, $url)
{
	return stream_obs_source('browser_source', $name, array(
		'url' => $url,
		'width' => STREAM_OBS_WIDTH,
		'height' => STREAM_OBS_HEIGHT,
		'webpage_control_level' => 4));
}

// A scene, and in it the sources given, from the back of the picture to its front: the first
// one stands behind all the others - which is why the glyphs come after the camera.
//
// Each one is stretched over the whole canvas (the bounds of "Fit to screen"), because what
// a camera gives is whatever resolution it was set to - 640x480 on many of them - and left at
// its own size it would sit in a corner of the picture. The bounds keep the proportions, so a
// camera that is not 16:9 is not stretched out of shape, only made as large as it fits.
function stream_obs_scene($name, $sources)
{
	$items = array();
	$num = 0;
	foreach ($sources as $source)
	{
		$items[] = array(
			'name' => $source['name'],
			'source_uuid' => $source['uuid'],
			'visible' => true,
			'locked' => false,
			'rot' => 0.0,
			'align' => 5,
			'bounds_type' => 2,
			'bounds_align' => 0,
			'bounds_crop' => false,
			'crop_left' => 0,
			'crop_top' => 0,
			'crop_right' => 0,
			'crop_bottom' => 0,
			'id' => ++$num,
			'group_item_backup' => false,
			'pos' => array('x' => 0.0, 'y' => 0.0),
			'scale' => array('x' => 1.0, 'y' => 1.0),
			'bounds' => array('x' => (float)STREAM_OBS_WIDTH, 'y' => (float)STREAM_OBS_HEIGHT),
			'scale_filter' => 'disable',
			'blend_method' => 'default',
			'blend_type' => 'normal',
			'show_transition' => array('duration' => 300),
			'hide_transition' => array('duration' => 300),
			'private_settings' => new stdClass());
	}
	return stream_obs_source('scene', $name, array(
		'id_counter' => $num,
		'custom_size' => false,
		'items' => $items));
}

// The whole collection, ready to be written out as the file. The scenes are called Day, Night
// and Break in English whatever the page is read in: they are names OBS shows and we match by -
// what the game asks for in each phase is set up by name - and these three are the ones the
// automatic setup knows (see sceneGuesses in stream_scene_events_js()).
//
// One camera and one microphone, standing in two scenes and in one: a source belongs to the
// collection rather than to a scene, so the camera chosen for the day is the camera of the night
// as well. The night has no microphone on purpose - the table is silent, and what the room says
// over a night is not for the stream.
function stream_obs_scene_collection($name, $overlay_url, $between_url, $system)
{
	$camera = stream_obs_source(stream_obs_camera_id($system), 'Video Capture Device', new stdClass());
	$mic = stream_obs_source(stream_obs_mic_id($system), 'Audio Input Capture', array('device_id' => 'default'));
	$glyphs = stream_obs_browser(get_label('Glyphs'), $overlay_url);
	$between = stream_obs_browser(get_label('Between games'), $between_url);

	$day = stream_obs_scene('Day', array($camera, $glyphs, $mic));
	$night = stream_obs_scene('Night', array($camera, $glyphs));
	$break = stream_obs_scene('Break', array($between));

	return array(
		'name' => $name,
		'version' => 2,
		'resolution' => array('x' => STREAM_OBS_WIDTH, 'y' => STREAM_OBS_HEIGHT),
		'sources' => array($camera, $mic, $glyphs, $between, $day, $night, $break),
		'groups' => array(),
		// The order they stand in in the scenes panel: the way an evening goes, a day and the
		// night after it, and the break between games last.
		'scene_order' => array(array('name' => 'Day'), array('name' => 'Night'), array('name' => 'Break')),
		// And the one the collection opens on - a table stands between games before the first
		// game of the day is dealt.
		'current_scene' => 'Break',
		'current_program_scene' => 'Break',
		'current_transition' => 'Fade',
		'transition_duration' => 300,
		'transitions' => array(),
		'saved_projectors' => array(),
		'preview_locked' => false,
		'scaling_enabled' => false,
		'scaling_level' => 0,
		'scaling_off_x' => 0.0,
		'scaling_off_y' => 0.0);
}

// The editor of which scene the game asks for in each of its phases, printed as JavaScript into
// whichever page offers it: the tab of one table on the stream settings page, where it stands on
// the page, and a dialog in the game, where the moderator sets it up without leaving the table
// they are sitting at.
//
// What it draws is filled in by the page - see the variables below - and so is the saving, since
// the two pages name the table differently: the editor calls sceneEventsSave() whenever the rows
// change. It reads the rows back out of the page rather than keeping them in step one control at
// a time, so that what is sent is what is shown.
function stream_scene_events_js()
{
	$events = array();
	foreach (stream_game_events() as $key => $label)
	{
		$events[] = array($key, $label);
	}
?>
		// What the rows are drawn from, which the page fills in before it calls
		// renderSceneEvents(): the scenes the OBS at this table reported, which of them the game
		// asks for in each of its phases, and the element to draw them into. The phases are read
		// by the sources as they ask, so a change here reaches a game already under way within a
		// second or two.
		var sceneNames = [], sceneEvents = [], sceneEventsBox = '#scene-events';
		// Whether the button that fills the rows in stands in the bar over them. A page with room
		// for it keeps it there, beside the name of the column it fills; a dialog has a row of
		// buttons of its own along the bottom and puts it there instead, where it is not taking
		// the width away from the dropdowns - see sceneSetupShow() in game.php.
		var sceneEventsAutoButton = true;
		var gameEvents = <?php echo json_encode($events); ?>;

		function renderSceneEvents()
		{
			// The name of the column and the button that fills it in, at the two ends of the same
			// cell. Side by side rather than one floated past the other: the button is taller than
			// the word, and floated it left the word riding at the top of the bar while everything
			// else in the bar stood in the middle of it.
			let head = sceneEventsAutoButton
				? '<span class="se-fill"><?php echo get_label('Scene'); ?><button onclick="autoSceneEvents()">' +
					'<?php echo get_label('Assign scenes automatically'); ?></button></span>'
				: '<?php echo get_label('Scene'); ?>';

			// The phase takes a little under half of what is left and the scene the rest, since a
			// scene can be called anything at all. In parts rather than in pixels, and the dropdowns
			// give way with them, so that the table fits a dialog over the game as well as it fits a
			// tab of this page - see table.scene-events in site.css.
			let html = '<table class="bordered light scene-events" width="100%"><tr class="th">' +
				'<td width="32"><button class="se-add" onclick="addSceneEvent()" title="<?php echo get_label('Add'); ?>" aria-label="<?php echo get_label('Add'); ?>"><?php echo PageBase::icon('plus'); ?></button></td>' +
				'<td width="40%"><?php echo get_label('When'); ?></td>' +
				'<td>' + head + '</td></tr>';

			for (let i = 0; i < sceneEvents.length; ++i)
			{
				html += '<tr><td><button class="se-del" onclick="deleteSceneEvent(' + i + ')" title="<?php echo get_label('Remove'); ?>" aria-label="<?php echo get_label('Remove'); ?>"><?php echo PageBase::icon('close'); ?></button></td>' +
					'<td>' + picker('se-event-' + i, gameEvents, sceneEvents[i].event, takenEvents(i)) + '</td>' +
					'<td>' + picker('se-scene-' + i, sceneNames, sceneEvents[i].scene, []) + '</td></tr>';
			}
			$(sceneEventsBox).html(html + '</table>');
		}

		// The phases the other rows have taken. A phase belongs to one row and no more: two
		// rows naming the same one would be two answers to the same question, and nothing
		// could say which of them is meant. Rows that have not been given a phase yet are not
		// in anybody's way.
		function takenEvents(row)
		{
			let taken = [];
			for (let i = 0; i < sceneEvents.length; ++i)
			{
				if (i != row && sceneEvents[i].event != '')
					taken.push(sceneEvents[i].event);
			}
			return taken;
		}

		// One dropdown of the rows above. The list is either plain names - the scenes - or
		// pairs of what is stored and what it is called, which is what the phases are. What
		// another row has taken is left out, except for this row's own answer.
		function picker(id, list, chosen, taken)
		{
			let html = '<select id="' + id + '" onchange="sceneEventsChanged()">';
			let found = false;
			for (const item of list)
			{
				let value = Array.isArray(item) ? item[0] : item;
				let text = Array.isArray(item) ? item[1] : item;
				let selected = (value == chosen);
				if (!selected && taken.indexOf(value) >= 0)
					continue;
				found = found || selected;
				html += '<option value="' + escapeHtml(value) + '"' + (selected ? ' selected' : '') + '>' + escapeHtml(text) + '</option>';
			}

			// A scene that has been renamed or taken out of OBS since this was set up is still
			// shown, so that it is plain what the row says rather than the row quietly
			// standing for something else.
			if (!found && chosen != '')
				html = '<select id="' + id + '" onchange="sceneEventsChanged()"><option value="' + escapeHtml(chosen) + '" selected>' + escapeHtml(chosen) + '</option>' + html.substring(html.indexOf('>') + 1);

			return html + '</select>';
		}

		function escapeHtml(text)
		{
			return String(text).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
		}

		// Turning the switching off hides the rows rather than forgetting them: nothing is sent
		// but the one flag, and what is set up against the phases stays as it is.
		function autoScenesChanged()
		{
			let on = document.getElementById('auto-scenes').checked;
			document.getElementById('scene-events').style.display = on ? '' : 'none';
			json.post("api/ops/stream.php",
			Object.assign({ op: "set", table_num: tableNum, auto_scenes: on ? 1 : 0 }, owner),
			saved);
		}

		function addSceneEvent()
		{
			sceneEvents.push({ scene: sceneNames.length > 0 ? sceneNames[0] : '', event: '' });
			renderSceneEvents();
			sceneEventsChanged();
		}

		// The three scenes nearly every table has, and what people call them. These are names
		// to match against what the OBS reported, not anything shown on the page, so they are
		// in the languages a scene collection is likely to be built in rather than in the
		// language of whoever is reading this page.
		var sceneGuesses = [
			{ what: <?php echo json_encode(get_label('Day')); ?>, events: ['day'],
				names: ['day', 'день', 'дневная', 'денна', 'game', 'игра', 'гра', 'table', 'стол', 'стіл'] },
			// The night scene also covers a pause: it is the scene that shows nothing of the table,
			// and the overlay draws its curtain over the picture for a pause as it does for a night.
			{ what: <?php echo json_encode(get_label('Night')); ?>, events: ['night', 'start', 'paused'],
				names: ['night', 'ночь', 'ночная', 'ніч', 'нічна'] },
			{ what: <?php echo json_encode(get_label('Break')); ?>, events: ['end'],
				names: ['break', 'перерыв', 'перерва', 'pause', 'пауза', 'brb', 'intermission', 'заставка'] }];

		// Fills in what can be guessed and leaves alone what cannot. A whole name counts
		// before a name that is only part of a longer one, and the night and the break are
		// looked for before the day, so that a scene called "Game night" goes to the night
		// rather than to the day for the sake of the word "game" in it.
		//
		// A phase that is already set is left as it is - this adds, it does not overwrite.
		// Except where the scene it names is not among the ones the OBS reported: that row
		// does nothing at all, so it is treated as empty and filled in rather than left to
		// point at a scene that has been renamed or taken away.
		function autoSceneEvents()
		{
			let known = {};
			for (const name of sceneNames)
				known[name] = true;

			let row = {}, busy = {};
			for (let i = 0; i < sceneEvents.length; ++i)
			{
				let pair = sceneEvents[i];
				if (pair.event == '')
					continue;
				row[pair.event] = i;
				if (known[pair.scene])
					busy[pair.event] = true;
			}

			let taken = {}, found = {};
			for (let whole = 1; whole >= 0; --whole)
			{
				for (const g of [1, 2, 0])
				{
					if (found[g])
						continue;
					for (const scene of sceneNames)
					{
						if (taken[scene])
							continue;
						let name = scene.toLowerCase().trim();
						let hit = sceneGuesses[g].names.some(function(n)
							{ return whole ? (name == n) : (name.indexOf(n) >= 0); });
						if (hit)
						{
							found[g] = scene;
							taken[scene] = true;
							break;
						}
					}
				}
			}

			let added = 0;
			for (let g = 0; g < sceneGuesses.length; ++g)
			{
				if (!found[g])
					continue;
				for (const event of sceneGuesses[g].events)
				{
					if (busy[event])
						continue;
					if (event in row)
						sceneEvents[row[event]].scene = found[g]; // the row was pointing at nothing
					else
						sceneEvents.push({ scene: found[g], event: event });
					busy[event] = true;
					++added;
				}
			}

			// What could not be found is worth saying outright, whether or not anything else
			// was filled in: it is the one thing the person has to finish by hand, and naming
			// it saves them going through the list to work out which.
			let missing = [];
			for (let g = 0; g < sceneGuesses.length; ++g)
			{
				if (!found[g])
					missing.push(sceneGuesses[g].what);
			}

			if (added > 0)
			{
				// The rows first, because what is sent is read back out of them.
				renderSceneEvents();
				sceneEventsChanged();
			}

			if (missing.length > 0)
			{
				dlg.info(<?php echo json_encode(get_label('There is nothing among the scenes of this table that looks like [0]. Set it by hand, or rename the scenes in OBS Studio and try again.', '%WHAT%')); ?>
					.replace('%WHAT%', missing.join(', ')));
			}
			else if (added == 0)
			{
				dlg.info(<?php echo json_encode(get_label('Every scene that could be recognised is set up already.')); ?>);
			}
		}

		function deleteSceneEvent(i)
		{
			sceneEvents.splice(i, 1);
			renderSceneEvents();
			sceneEventsChanged();
		}

		// Read back out of the rows rather than kept in step one control at a time, so that
		// what is sent is what the page shows.
		function sceneEventsChanged()
		{
			sceneEvents = [];
			for (let i = 0; ; ++i)
			{
				let scene = document.getElementById('se-scene-' + i);
				if (scene == null)
					break;
				sceneEvents.push({ scene: scene.value, event: document.getElementById('se-event-' + i).value });
			}

			renderSceneEvents();
			sceneEventsSave();
		}
<?php
}

// What is stored against the phases, read back as a list of scene and event pairs. Anything
// that is not a pair of strings, or names a phase we do not know, is dropped rather than
// handed on; a table that was set up when we offered something else should not be able to
// confuse what reads it.
//
// A phase belongs to one row and no more. Two rows naming the same one would be two answers
// to the same question with nothing to say which is meant, so the second is dropped here as
// well as being kept off the page. A row with no phase yet is in nobody's way.
function stream_parse_scene_events($json)
{
	$events = array();
	$stored = is_null($json) ? NULL : json_decode($json);
	if (!is_array($stored))
	{
		return $events;
	}

	$known = stream_game_events();
	$taken = array();
	foreach ($stored as $pair)
	{
		if (!is_object($pair) || !isset($pair->scene) || !isset($pair->event))
		{
			continue;
		}
		if (!is_string($pair->scene) || !is_string($pair->event) || !isset($known[$pair->event]))
		{
			continue;
		}
		if ($pair->event != '')
		{
			if (isset($taken[$pair->event]))
			{
				continue;
			}
			$taken[$pair->event] = true;
		}

		$event = new stdClass();
		$event->scene = $pair->scene;
		$event->event = $pair->event;
		$events[] = $event;
	}
	return $events;
}

// The stored list, as names we know. Anything else in it is dropped rather than taken for a
// screen, and a name repeated is kept once.
function stream_parse_screens($screens)
{
	$all = stream_screens();
	$wanted = array();
	foreach (preg_split('/[\s,;]+/', strtolower(trim($screens))) as $name)
	{
		if (isset($all[$name]) && !in_array($name, $wanted))
		{
			$wanted[] = $name;
		}
	}
	return $wanted;
}

?>
