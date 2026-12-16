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
		$stars = (float)$_REQUEST['stars'];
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

	// The results the players brought from the competition - [place, result] each, see
	// form/gaining_show.php - when the table is of a real one. A formula that reads the result
	// gives every player of it their own points, and it is these the table shows then. Without them
	// such a formula has no table by place to show: the first place and the last one do not share a
	// result.
	$results = NULL;
	if (isset($_REQUEST['scores']))
	{
		$results = json_decode($_REQUEST['scores']);
		if (!is_array($results) || count($results) == 0)
		{
			$results = NULL;
		}
	}
	$params = gaining_params($gaining, $series);
	$score = 0;

	// The field the table is for. A caller that knows a competition sends its numbers - see
	// form/gaining_show.php; for one that does not, the field is a typical one of the series
	// counting with this system, sized to the players asked for, rather than a made-up one.
	if (!isset($_REQUEST['rating_sum']) || !isset($_REQUEST['rating_sum20']) || !isset($_REQUEST['trav_dist']) || !isset($_REQUEST['guest_coef']))
	{
		$field = gaining_typical_field(isset($gaining_id) ? $gaining_id : 0);
	}
	$rating_sum = isset($_REQUEST['rating_sum']) ? (float)$_REQUEST['rating_sum'] : $field->rating * $players;
	$rating_sum20 = isset($_REQUEST['rating_sum20']) ? (float)$_REQUEST['rating_sum20'] : $field->rating20 * min($players, 20);
	$trav_dist = isset($_REQUEST['trav_dist']) ? (float)$_REQUEST['trav_dist'] : $field->distance * $players;
	$guest_coef = isset($_REQUEST['guest_coef']) ? (float)$_REQUEST['guest_coef'] : $field->guest * $players;
	
	// Says in one readable sentence what is wrong with the formula before the table below tries to
	// evaluate it thirty times over.
	check_gaining($gaining);

	if (isset($params['score']))
	{
		// The plainest and the most common system of this kind is said in words, and a competition
		// shows what it gave everybody; any other formula is shown only by what it gave.
		$formula = ($series && isset($gaining->seriesPoints)) ? $gaining->seriesPoints : $gaining->points;
		if (trim($formula) == 'score')
		{
			echo '<p>' . get_label('Every player gets as many points as they scored in the competition.') . '</p>';
		}
		else if (is_null($results))
		{
			echo '<p>' . get_label('The points depend on the result each player brought from the competition, so there is no table of them by place.') . '</p>';
		}
		
		if (is_null($results))
		{
			if (isset($_REQUEST['in_series']))
			{
				echo '<p>' . get_label('Choose a competition of the series to see what every player got in it.') . '</p>';
			}
			return;
		}
		
		usort($results, function($a, $b) { return $a[0] - $b[0]; });
		echo '<p>';
		echo '<table class="bordered gaining-view" width="100%">';
		echo '<tr class="th"><td width="100">' . get_label('Place') . '</td><td>' . get_label('Result') . '</td><td>' . get_label('Points') . '</td></tr>';
		foreach ($results as $result)
		{
			$p = (int)$result[0];
			$gp = get_gaining_points(0, $gaining, $stars, $p, (float)$result[1], $players, $rating_sum, $rating_sum20, $trav_dist, $guest_coef, $series);
			echo '<tr' . ($p == $place ? ' class="me"' : '') . '><td>' . $p . '</td><td>' . format_gain($result[1]) . '</td><td>' . format_gain($gp) . '</td></tr>';
		}
		echo '</table>';
		echo '</p>';
		return;
	}
	$points = array();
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