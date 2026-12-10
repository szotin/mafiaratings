<?php

require_once '../../include/session.php';
require_once '../../include/stream.php';
require_once '../../include/rounds.php'; // get_round_stage_names()

// How often (in milliseconds) the page asks the site for the game state while a game is being
// played at the table. The game screen itself saves what the moderator does once a second, so
// this is the other half of the delay between a click on a role and the card turning over on the
// stream.
define('OBS_RETRY_DELAY', 1000);
// How often it asks while the site says there is no game at the table. Nothing is turning over
// then, and a hall of sources asking every second for nothing was most of what the site was
// asked for in an evening - enough, with the readers of the text broadcast, for the host to start
// turning the whole site away. See nextDelay() in obs.js.
define('OBS_IDLE_DELAY', 5000);
// How far apart the asking is allowed to get while the site is not answering. Each failure
// doubles the wait from OBS_RETRY_DELAY up to this; the first answer brings it straight back. A
// server that has begun turning requests away is not helped by every source in the hall asking
// again at once, and the sooner they let up the sooner it answers again.
define('OBS_OFFLINE_DELAY', 30000);
// How often (in milliseconds) a source asks which OBS scene the table should be showing.
define('OBS_SCENE_DELAY', 2000);
// How often (in milliseconds) a source asks how the table is set up - the language, the
// ground, whether it is to show anything at all. None of it has to follow the game, so it is
// asked for about as often as a between-games screen stays up.
define('OBS_SETTINGS_DELAY', 10000);

// Shows a browser source page for OBS Studio. $view is one of:
//   'overlay'   - the info bar and the players;
//   'gamestats' - the info bar only;
//   'players'   - the players only.
// The pages take the same request params as api/get/current_game.php plus:
//   (whether the roles are shown is decided by the game itself, see EVENT_FLAG_HIDE_ROLES)
//   hide_warnings - do not show warnings and the way the players died;
//   retry_delay   - how often (in milliseconds) the page asks the site for the game state while a
//                   game is being played at the table;
//   bg            - the ground the page is laid on: 'light' where it is a pale one. A browser
//                   source has no ground at all, and everything here is drawn to read against
//                   the dark picture of a hall, so a pale page has to be told - the page cannot
//                   see what is behind it. At present it turns the speaker's glow round; see
//                   bg-light in obs.css.
//
// The language is not among them. It is what the table is set to show, under Management /
// Stream settings, like everything else about the table - see stream_request_lang(). A locale
// in the address is looked at only where the address names no table at all.
function show_obs_page($view)
{
	global $_lang; // the language initiate_session() settled on, for the script to watch

	initiate_session(stream_request_lang_code());

	$options = new stdClass();

	// The game state is taken from our own site, so the pages work the same way on production and on a testing server.
	// A page names a table - event_id or tournament_id together with table_num. user_id is what
	// the overlays were addressed by before and still works, so sources set up back then keep
	// playing without being retyped.
	$options->params = array();
	foreach (array('event_id', 'tournament_id', 'table_num', 'game_num', 'user_id', 'viewer') as $param)
	{
		if (isset($_REQUEST[$param]))
		{
			$options->params[$param] = $_REQUEST[$param];
		}
	}

	// Where to ask how this table is set up. It is kept on the site rather than in the address
	// of the source, so a change made there reaches a source that is already running.
	$options->settingsUrl = '../../api/get/stream.php?op=settings';
	$options->settingsInterval = OBS_SETTINGS_DELAY;

	// What this page is made of, so that the script can tell when the site has been given
	// something newer and load itself again - see stream_plugin_build().
	$options->build = stream_plugin_build();

	// The language this page was drawn in. Its words - the referee, the round, OFFLINE - are
	// written into it here and cannot be changed after the fact, so the script watches the
	// settings for a different language and loads the page again when it finds one. That is
	// what makes a language changed on the site reach a source that is already running.
	$options->locale = get_lang_code($_lang);

	$options->hideWarnings = isset($_REQUEST['hide_warnings']) && $_REQUEST['hide_warnings'] !== 'false';
	$options->retryDelay = OBS_RETRY_DELAY;
	if (isset($_REQUEST['retry_delay']))
	{
		$options->retryDelay = max((int)$_REQUEST['retry_delay'], 100);
	}

	// The slower paces, which retry_delay does not set: neither is ever faster than the live one,
	// whatever the address asks for.
	$options->idleDelay = max(OBS_IDLE_DELAY, $options->retryDelay);
	$options->offlineDelay = max(OBS_OFFLINE_DELAY, $options->retryDelay);

	// The words the script writes into the overlay. They are settled here because the page is
	// drawn in the language the table is set to show, and a script cannot ask get_label().
	$options->labels = new stdClass();
	$options->labels->day = get_label('Day [0]');
	$options->labels->night = get_label('Night [0]');
	$options->labels->table = get_label('Table [0]');
	$options->labels->game = get_label('Game [0]');
	// Which game of how many, for the night cover, where the corner says both. The overlay's
	// own pill says only the number: beside the tournament, the table and the round it is one
	// word among four, and a game out of a count nobody has been told is a count of nothing.
	$options->labels->gameOf = get_label('Game [0] of [1]');
	// What each rung of a knockout is called, keyed by the number the round carries - the
	// final, the semi-final and so on down. The script is handed the whole list because the
	// page is drawn before the game is known and the round can change under it while it runs;
	// and the main round is not in the list at all, which is what makes the overlay say
	// nothing where there is nothing to say. See get_round_stage_names().
	$options->labels->stages = get_round_stage_names();
	$options->labels->nominated = get_label('Nominees');
	$options->labels->noVoting = get_label('No voting this round');
	$options->labels->tieTag = get_label('Tie');
	$options->labels->townWins = get_label('Town win');
	$options->labels->mafiaWins = get_label('Mafia win');
	$options->labels->tie = get_label('Tie');
	$options->labels->gameOver = get_label('Game over');
	$options->labels->offline = get_label('OFFLINE');
	// The curtain of a paused game: its title, and why the game is paused where the referee
	// said - see pauseCover() in obs.js. A pause with no reason given says only that it is one.
	$options->labels->paused = get_label('Game paused');
	$options->labels->pauseReasons = array(
		'video' => get_label('Video review'),
		'tech' => get_label('Technical problems'));
	// What a card says when a player's own side lost the game because of them. Three letters in
	// every language we draw in, which is what a table calls it by - see .elim.td in obs.css.
	$options->labels->teamDefeat = get_label('TD');
	// One for a single vote, one for a few of them and one for many: Russian and Ukrainian need
	// all three, English uses the last two. The script picks by the count - see votesWord().
	$options->labels->votes = explode('|', get_label('vote|votes|votes'));
	// What the game is doing right now. A speech is not among them: the card of whoever is
	// speaking says it better, and the label would be up for most of the game.
	$options->labels->states = array(
		'notStarted' => get_label('Not started'),
		'starting' => get_label('Dealing roles'),
		'arranging' => get_label('Mafia arranging'),
		'sitting' => get_label('Relaxed sitting'),
		'voting' => get_label('Voting'),
		'nomineeSpeaking' => get_label('Tie speeches'),
		'shooting' => get_label('Mafia shooting'),
		'donChecking' => get_label('Don\'s check'),
		'sheriffChecking' => get_label('Sheriff\'s check'),
		'mafiaWon' => get_label('Game over'),
		'townWon' => get_label('Game over'),
		'tie' => get_label('Game over'),
		'end' => get_label('Game over'));

	echo '<!DOCTYPE HTML>';
	// The page says on the html element which of the three it is, so that the stylesheet
	// knows the size this one is meant to be given. The name is not the one the body carries:
	// the body classes are what the parts are styled by, and the root must not pick those up.
	//
	// A page somebody is watching rather than one standing in front of a camera says so too:
	// the scrims the pills and the cards are given to read over a picture have no picture to
	// read over there, and on the light ground of a text broadcast they are a grey haze over
	// the words. See viewer in text_broadcast.php.
	$viewed = (isset($_REQUEST['viewer']) && (int)$_REQUEST['viewer'] != 0);
	// And a page laid on a pale ground says that separately, because the two are not the same
	// question: being watched says there is no camera under it, while this says what colour the
	// thing under it is. A stream could one day be keyed over something pale, and the text
	// broadcast is only the first page to need it - see bg above.
	$light = (isset($_REQUEST['bg']) && $_REQUEST['bg'] == 'light');
	echo '<html class="view-' . $view . ($viewed ? ' no-scrim' : '') . ($light ? ' bg-light' : '') . '"><head>';
	echo '<meta content="text/html; charset=utf-8" http-equiv="Content-Type">';
	echo '<title>' . get_label('OBS Studio integration') . '</title>';
	echo '<link rel="stylesheet" href="' . obs_file('obs.css') . '">';
	echo '<script src="' . obs_file('obs.js') . '"></script>';
	// Changes the OBS scene from inside the source, which is why there is no
	// obs-websocket here. Outside OBS it does nothing at all.
	echo '<script src="' . obs_file('scenes.js') . '"></script>';
	echo '</head><body>';

	// The stage everything is placed against. It is the same drawing in all three views, with
	// the parts the view does not show left out of it - see obs.css, which gives each view the
	// height it is meant to be given in OBS Studio.
	echo '<div class="ov day" id="stage">';
	if ($view != 'players')
	{
		echo '<div class="tl" id="tl"></div>';
		echo '<div class="sheet" id="nom"></div>';
		echo '<div class="tr" id="tr"></div>';
	}
	if ($view != 'gamestats')
	{
		echo '<div class="players" id="players"></div>';
	}
	// The banner that says who won. Only where the whole picture is: it is drawn across the
	// middle of the camera, which the two narrow views do not have.
	if ($view == 'overlay')
	{
		echo '<div class="sheet" id="over"></div>';
	}
	// The curtain drawn over the whole picture through a night played with the roles hidden,
	// last of everything so that it stands over the rest of the stage - see nightCover() in
	// obs.js. Only in the view that is the whole picture: the two narrow ones cover a strip of
	// the camera and could not hide a table if they tried, which is worth knowing when a club
	// is set up - see streams.php.
	if ($view == 'overlay')
	{
		echo '<div class="curtain" id="curtain"></div>';
	}
	echo '</div>';

	echo '<script>obs.start(' . json_encode($options) . ');</script>';
	echo '<script>obsScenes.start("../../api/get/stream.php?op=settings", ' .
		json_encode($options->params) . ', ' . OBS_SCENE_DELAY . ');</script>';
	echo '</body></html>';
}

// OBS Studio keeps a browser source open for a whole tournament and holds on to what it once
// loaded, so a changed script or stylesheet would never reach it. Naming the file by the time it
// was changed makes every change a new address, which no cache can answer with the old file.
function obs_file($name)
{
	$time = filemtime(__DIR__ . '/' . $name);
	return $time ? $name . '?' . $time : $name;
}

?>
