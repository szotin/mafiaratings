<?php

require_once '../include/session.php';
require_once '../include/gaining.php';
require_once '../include/security.php';

initiate_session();

try
{
	// The editor sends the rules it is holding, unsaved, so that the table previews what the
	// author is typing. Everybody else names a stored version instead.
	if (isset($_REQUEST['gaining']))
	{
		$gaining = json_decode($_REQUEST['gaining']);
		if (is_null($gaining))
		{
			throw new Exc(get_label('Unknown [0]', get_label('gaining system')));
		}
	}
	else
	{
		if (!isset($_REQUEST['gaining_id']))
		{
			throw new Exc(get_label('Unknown [0]', get_label('gaining system')));
		}
		$gaining_id = (int)$_REQUEST['gaining_id'];

		if (isset($_REQUEST['gaining_version']))
		{
			$gaining_version = (int)$_REQUEST['gaining_version'];
			list($gaining, $name, $league_id) = Db::record(get_label('gaining'), 'SELECT v.gaining, ns.name, s.league_id FROM gaining_versions v JOIN gainings s ON s.id = v.gaining_id JOIN names ns ON ns.id = s.name_id AND (ns.langs & '.$_lang.') <> 0 WHERE v.gaining_id = ? AND v.version = ?', $gaining_id, $gaining_version);
		}
		else
		{
			list($gaining, $name, $gaining_version, $league_id) = Db::record(get_label('gaining'), 'SELECT v.gaining, ns.name, v.version, s.league_id FROM gaining_versions v JOIN gainings s ON s.id = v.gaining_id JOIN names ns ON ns.id = s.name_id AND (ns.langs & '.$_lang.') <> 0 WHERE v.gaining_id = ? ORDER BY version DESC LIMIT 1', $gaining_id);
			$gaining_version = (int)$gaining_version;
		}
		$gaining = json_decode($gaining);
	}
	
	$players = 30;
	if (isset($_REQUEST['players']))
	{
		$players = (int)$_REQUEST['players'];
	}
	
	$stars = 2;
	if (isset($_REQUEST['stars']))
	{
		$stars = (double)$_REQUEST['stars'];
	}
	
	$place = 0;
	if (isset($_REQUEST['place']))
	{
		$place = (int)$_REQUEST['place'];
	}
	
	// Scoring a subseries rather than a tournament, which is when seriesPoints replaces points.
	$series = false;
	if (isset($_REQUEST['series']))
	{
		$series = (bool)$_REQUEST['series'];
	}

	// The type of the series the system would be counting for - what seriesType says in its formulas.
	// A season unless asked otherwise, as for a system that has not been told.
	if (isset($_REQUEST['series_type']))
	{
		set_gaining_series_type($gaining, (int)$_REQUEST['series_type']);
	}

	// One row per place means every row is a different player, so there is no single result to hand
	// them all. It stays at zero, and a formula that reads it is previewed on that footing.
	$score = 0;

	$rating_sum = 500 * $players;
	if (isset($_REQUEST['rating_sum']))
	{
		$rating_sum = (bool)$_REQUEST['rating_sum'];
	}
	
	$rating_sum20 = 500 * 20;
	if (isset($_REQUEST['rating_sum20']))
	{
		$rating_sum20 = (bool)$_REQUEST['rating_sum20'];
	}
	
	$trav_dist = 0;
	if (isset($_REQUEST['trav_dist']))
	{
		$trav_dist = (bool)$_REQUEST['trav_dist'];
	}
	
	// The guest coefficient of a real tournament is a sum over its players (see
	// complete_competitions.php), and this preview has no players - so it is simply a request
	// parameter like the ones above, defaulting to zero when the caller omits it.
	$guest_coef = 0;
	if (isset($_REQUEST['guest_coef']))
	{
		$guest_coef = (bool)$_REQUEST['guest_coef'];
	}
	
	// Says in one readable sentence what is wrong with the formula before the table below tries to
	// evaluate it thirty times over.
	check_gaining($gaining);

	$points = array();
	$message = false;
	$all_the_same = true;
	$points[] = get_gaining_points(0, $gaining, $stars, 1, $score, $players, $rating_sum, $rating_sum20, $trav_dist, $guest_coef, $series);
	for ($p = 2; $p <= $players; ++$p)
	{
		$gp = get_gaining_points(0, $gaining, $stars, $p, $score, $players, $rating_sum, $rating_sum20, $trav_dist, $guest_coef, $series);
		$points[] = $gp;
		if ($all_the_same && abs($points[0] - $gp) > 0.00001)
		{
			$all_the_same = false;
		}
	}
	
	if ($all_the_same)
	{
		echo get_label('Every player gets [0] points regardless of the place.', format_gain($points[0]));
	}
	else
	{
		echo '<p>';
		// Shown in a dialog (form/gaining_show.php) and on the page of the system (gaining.php): the
		// head is the dark bar of the tables of the site in both, and the place asked about is marked
		// as the row of the one looking is - see tr.me in site.css.
		echo '<table class="bordered gaining-view" width="100%">';
		echo '<tr class="th"><td width="100">' . get_label('Place') . '</td><td>' . get_label('Points') . '</td></tr>';
		for ($p = 1; $p <= $players; ++$p)
		{
			echo '<tr';
			echo ($p == $place ? ' class="me"' : '');
			echo '><td>' . $p . '</td><td>' . format_gain($points[$p-1]) . '</td></tr>';
		}
		echo '</table>';
		echo '</p>';
	}
}
// Throwable, not Exception: a half-typed formula makes the evaluator trip over a hole in its own
// tree and raise an Error, and this preview is where formulas are half-typed by definition. A
// message belongs there, not a stack trace.
catch (Throwable $e)
{
	Exc::log($e);
	echo 'Error: <b>' . $e->getMessage() . '</b>';
}

?>