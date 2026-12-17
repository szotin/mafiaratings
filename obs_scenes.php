<?php

require_once 'include/session.php';
require_once 'include/security.php';   // check_permissions()
require_once 'include/stream.php';

initiate_session();

// The three scenes of one table as a file for OBS Studio: Day, Night and Break, with our two
// addresses already in them and the page permissions already given. What it holds and why is in
// stream_obs_scene_collection() in include/stream.php; this page only decides which table is
// being asked about, whether the person may ask, and what the file is called.
//
// A page of its own rather than an api call, because what comes out is the file itself - the
// browser is sent to this address and saves what it is given. seating_export.php hands out the
// seating the same way.

try
{
	global $_lang;

	$tournament_id = isset($_REQUEST['tournament_id']) ? (int)$_REQUEST['tournament_id'] : 0;
	$event_id = isset($_REQUEST['event_id']) ? (int)$_REQUEST['event_id'] : 0;
	$table_num = isset($_REQUEST['table_num']) ? (int)$_REQUEST['table_num'] : 0;
	if ($table_num <= 0)
	{
		$table_num = 1;
	}

	// Which camera and which microphone the file names - they are not the same on every system,
	// and a source of a kind the OBS does not know comes up empty. Anything unknown is read as
	// Windows, which is what nearly every club runs OBS on.
	$system = isset($_REQUEST['os']) ? strtolower(trim($_REQUEST['os'])) : 'win';
	if (!isset(stream_obs_systems()[$system]))
	{
		$system = 'win';
	}

	// The name of the thing the tables belong to, for the name of the collection and of the
	// file: a folder of these says which tournament each one is without opening any of them.
	// Its name in the language the page is read in where there is one, and in whichever other
	// language it was given where there is not - a name of some kind beats no file at all.
	if ($event_id > 0)
	{
		list ($owner_name) = Db::record(get_label('event'),
			'SELECT n.name FROM events e JOIN names n ON n.id = e.name_id WHERE e.id = ?' .
			' ORDER BY (n.langs & ' . $_lang . ') <> 0 DESC LIMIT 1',
			$event_id);
		$scope = 'event_id=' . $event_id;
	}
	else if ($tournament_id > 0)
	{
		list ($owner_name) = Db::record(get_label('tournament'),
			'SELECT n.name FROM tournaments t JOIN names n ON n.id = t.name_id WHERE t.id = ?' .
			' ORDER BY (n.langs & ' . $_lang . ') <> 0 DESC LIMIT 1',
			$tournament_id);
		$scope = 'tournament_id=' . $tournament_id;
	}
	else
	{
		throw new Exc(get_label('Unknown [0]', get_label('tournament')));
	}
	$scope .= '&table_num=' . $table_num;

	// Whoever may set this table's stream up may take its scenes out: the file says no more than
	// the page it is offered on already shows.
	$owner = stream_owner($tournament_id, $event_id);
	if (is_null($owner))
	{
		throw new Exc(get_label('Unknown [0]', get_label('tournament')));
	}
	stream_check_owner_permissions($owner);

	// The same two addresses the table's tab shows, built the same way - see show_url() in
	// streams.php. The source is pointed at a table and reads everything else from the site, so
	// nothing of what is set up on that page has to go into the file.
	$site = get_server_url();
	$collection = $owner_name . ' - ' . get_label('Table [0]', $table_num);
	$scenes = stream_obs_scene_collection($collection,
		$site . '/plugins/obs/overlay.php?' . $scope,
		$site . '/plugins/obs/between.php?' . $scope,
		$system);
	$text = json_encode($scenes, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

	// A tournament may be called anything at all, and a name is about to be put in a header and
	// then saved as a file: only letters, digits and the quietest punctuation get through. The
	// plain name is for a browser that reads only that one, and what is not ASCII is dropped
	// from it rather than turned into underscores - a Russian tournament would otherwise come
	// out as a row of them. See RFC 5987, and seating_export.php, which does this too.
	$base = trim(preg_replace('/\s+/u', ' ', preg_replace('/[^\p{L}\p{N} ._-]/u', '', $collection)));
	$name = 'OBS ' . $base . '.json';
	$plain = trim(trim(preg_replace('/ +/', ' ', preg_replace('/[^A-Za-z0-9._ -]/', ' ', $base))), ' ._-');
	// A name in another alphabet leaves the table's number behind and nothing else, and "1" is
	// no name for a file: where nothing readable is left, the table is named in full instead.
	if (!preg_match('/[A-Za-z]/', $plain))
	{
		$plain = 'table ' . $table_num;
	}
	$plain = 'OBS scenes ' . $plain . '.json';

	header('Content-Type: application/json; charset=utf-8');
	header('Content-Disposition: attachment; filename="' . $plain . '"; filename*=UTF-8\'\'' . rawurlencode($name));
	header('Content-Length: ' . strlen($text));
	header('Cache-Control: no-store');
	echo $text;
}
catch (Throwable $e)
{
	// Nothing has been sent yet when this is reached - the file is built whole before a single
	// header goes out - so there is still a page to say it on.
	Exc::log($e);
	echo '<html><body><p>' . htmlspecialchars($e->getMessage()) . '</p></body></html>';
}

?>
