<?php

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/constants.php';
require_once __DIR__ . '/evaluator.php';
require_once __DIR__ . '/utilities.php';

define('GAINING_FUNCTION_ROUND',              0x0001); //      1
define('GAINING_FUNCTION_FLOOR',              0x0002); //      2
define('GAINING_FUNCTION_CEIL',               0x0004); //      4
define('GAINING_FUNCTION_LOG',                0x0008); //      8
define('GAINING_FUNCTION_MIN',                0x0010); //     16
define('GAINING_FUNCTION_MAX',                0x0020); //     32
define('GAINING_FUNCTION_TABLE',              0x0040); //     64
define('GAINING_FUNCTION_SCORE',              0x0080); //    128
define('GAINING_FUNCTION_NUM_PLAYERS',        0x0100); //    256
define('GAINING_FUNCTION_STARS',              0x0200); //    512
define('GAINING_FUNCTION_RATING_SUM',         0x0400); //   1024
define('GAINING_FUNCTION_RATING_SUM_20',      0x0800); //   2048
define('GAINING_FUNCTION_TRAVELING_DISTANCE', 0x1000); //   4096
define('GAINING_FUNCTION_GUEST_COEF',         0x2000); //   8192

// The points a player got. With an argument - the number of a stage in the order the stages are
// played, zero being the first - the points they got in that stage of the series; without one, the
// points of their deciding stage, which is what score has always meant and what series_places
// stores. So a bare score is the same thing as score(stage).
//
// A competition with no stages to speak of - a tournament, or a series that declares just one -
// answers every argument with that same single number, the way the other values of a gaining
// formula answer an argument they have no use for.
class EvFuncScore extends EvFunction
{
	public function evaluate($evaluator, $args)
	{
		$score = isset($evaluator->vars->score) ? $evaluator->vars->score : 0;
		if (!is_numeric($score))
		{
			$score = 0;
		}
		if (count($args) == 0 || !isset($evaluator->vars->stageScores) || !is_array($evaluator->vars->stageScores))
		{
			return $score;
		}
		$scores = $evaluator->vars->stageScores;
		$stage = (int)floor($args[0]->evaluate());
		if (!isset($scores[$stage]) || !is_numeric($scores[$stage]))
		{
			return 0;
		}
		return $scores[$stage];
	}

	// It reads the variables of the moment, so it must not be folded away when the formula is
	// optimized - same as every EvFuncParam.
	public function is_deterministic()
	{
		return false;
	}

	public function name()
	{
		return 'score';
	}

	public function id()
	{
		return 'score';
	}
}

function get_gaining_functions()
{
	return array(
		new EvFuncRound(),
		new EvFuncFloor(),
		new EvFuncCeil(),
		new EvFuncLog(),
		new EvFuncMin(),
		new EvFuncMax(),
		new EvFuncParam('table'),
		new EvFuncScore(),
		new EvFuncParam('numPlayers'),
		new EvFuncParam('stars'),
		new EvFuncParam('ratingSum'),
		new EvFuncParam('ratingSum20'),
		new EvFuncParam('travelingDistance'),
		new EvFuncParam('guestCoef'),
		new EvFuncParam('place'),
		new EvFuncParam('stage'),
		new EvFuncParam('maxStage'),
		new EvFuncParam('currentStage'),
		new EvFuncParam('maxCurrentStage'),
		new EvFuncParam('seriesType'));
}

// seriesType in a gaining formula: the type of the series the system is counting for - see
// series_type() in series.php. The numbers are those of SERIES_TYPE_SERIES, SERIES_TYPE_SEASON and
// SERIES_TYPE_RECURRING, repeated here because this file does not include series.php.
define('GAINING_SERIES_TYPE_SERIES', 0);
define('GAINING_SERIES_TYPE_SEASON', 1);
define('GAINING_SERIES_TYPE_RECURRING', 2);

// Tells a decoded gaining system which type of series it is counting for, so that seriesType in its
// formulas says so. Whatever reads a gaining system for a series calls this once the json is
// decoded: a system that is not told is taken to be counting for a season, the most common type.
function set_gaining_series_type($gaining, $series_type)
{
	if (is_object($gaining))
	{
		$gaining->__series_type = (int)$series_type;
		unset($gaining->__cache);
	}
	return $gaining;
}

// $competition_vars are the values that are the same for everybody in this competition, so they
// are set once, when the evaluator for it is built; $player_vars change from one player to the
// next and are set on every call, like score and place. Both are plain name => value arrays - see
// readSeriesSources() in complete_competitions.php for what goes into them.
function get_gaining_points($competition_id, $gaining, $stars, $place, $score, $num_players, $rating_sum, $rating_sum20, $trav_dist, $guest_coef, $is_series = false, $competition_vars = NULL, $player_vars = NULL)
{
	if (!isset($gaining->__cache) || $gaining->__cache->competition_id != $competition_id || $gaining->__cache->is_series != $is_series)
	{
		$gaining->__cache = new stdClass();
		$gaining->__cache->competition_id = $competition_id;
		$gaining->__cache->is_series = $is_series;
		
		if ($is_series && isset($gaining->seriesPoints))
		{
			$eq = $gaining->seriesPoints;
		}
		else
		{
			$eq = $gaining->points;
		}
		$evaluator = $gaining->__cache->evaluator = new Evaluator($eq, get_gaining_functions());
		if (isset($gaining->table))
		{
			$evaluator->set_var('table', $gaining->table);
		}
		else
		{
			$evaluator->set_var('table', array());
		}
		$evaluator->set_var('stars', $stars);
		$evaluator->set_var('numPlayers', $num_players);
		$evaluator->set_var('ratingSum', $rating_sum);
		$evaluator->set_var('ratingSum20', $rating_sum20);
		$evaluator->set_var('travelingDistance', $trav_dist);
		$evaluator->set_var('guestCoef', $guest_coef);
		$evaluator->set_var('seriesType', isset($gaining->__series_type) ? $gaining->__series_type : GAINING_SERIES_TYPE_SEASON);
		if (is_array($competition_vars))
		{
			foreach ($competition_vars as $name => $value)
			{
				$evaluator->set_var($name, $value);
			}
		}

		if (isset($gaining->globals))
		{
			$evaluator->set_vars($gaining->globals);
		}
	}
	else
	{
		$evaluator = $gaining->__cache->evaluator;
	}
	$evaluator->set_var('score', $score);
	$evaluator->set_var('place', $place);
	if (is_array($player_vars))
	{
		foreach ($player_vars as $name => $value)
		{
			$evaluator->set_var($name, $value);
		}
	}
	if (isset($gaining->vars))
	{
		$evaluator->set_vars($gaining->vars);
	}
	return $evaluator->evaluate();
}

// Builds an evaluator for one of the gaining formulas, set up the way get_gaining_points() sets
// one up, so that a formula can be tried out without a competition to try it on.
function prepare_gaining_evaluator($gaining, $key, $stars, $num_players, $place, $score)
{
	$evaluator = new Evaluator($gaining->$key, get_gaining_functions());
	$evaluator->set_var('table', isset($gaining->table) ? $gaining->table : array());
	$evaluator->set_var('stars', $stars);
	$evaluator->set_var('numPlayers', $num_players);
	$evaluator->set_var('ratingSum', 500 * $num_players);
	$evaluator->set_var('ratingSum20', 500 * 20);
	$evaluator->set_var('travelingDistance', 100);
	$evaluator->set_var('guestCoef', 1);
	if (isset($gaining->globals))
	{
		$evaluator->set_vars($gaining->globals);
	}
	$evaluator->set_var('score', $score);
	$evaluator->set_var('place', $place);
	// A sample of a competition with two stages whose player reached the second of them, so that a
	// formula reading the stages is tried out on something other than zeros.
	$evaluator->set_var('stage', 1);
	$evaluator->set_var('maxStage', 1);
	$evaluator->set_var('currentStage', 0);
	$evaluator->set_var('maxCurrentStage', 1);
	$evaluator->set_var('seriesType', isset($gaining->__series_type) ? $gaining->__series_type : GAINING_SERIES_TYPE_SEASON);
	$evaluator->set_var('stageScores', array($score, $score));
	if (isset($gaining->vars))
	{
		$evaluator->set_vars($gaining->vars);
	}
	return $evaluator;
}

// Refuses a gaining system whose formulas cannot be evaluated at all.
//
// A malformed expression is not caught when it is parsed - the evaluator builds a tree with a
// hole in it and only trips over the hole when it runs, and it trips over it with an Error
// rather than an Exception. Left unchecked, such a formula saves cleanly and then breaks the
// series standings much later, so it is tried out here instead.
//
// Two places are tried and one of them succeeding is enough: a formula dividing by something
// like place-1 is fine everywhere except at the first place, and that is the author's business,
// not a reason to refuse the system.
function check_gaining($gaining)
{
	// Trying out a formula that may well be broken is what this function is for, so the notices
	// the evaluator emits on its way down are noise here by construction.
	$reporting = error_reporting(error_reporting() & ~E_NOTICE & ~E_WARNING);
	try
	{
		foreach (array('points', 'seriesPoints') as $key)
		{
			if (!isset($gaining->$key))
			{
				continue;
			}

			$error = NULL;
			foreach (array(1, 2) as $place)
			{
				try
				{
					prepare_gaining_evaluator($gaining, $key, 2, 20, $place, 1)->evaluate();
					$error = NULL;
					break;
				}
				catch (Throwable $e)
				{
					if (is_null($error))
					{
						// An Exc from the parser says something useful - "Unexpected lexem" and
						// where. Anything else is the evaluator tripping over a hole in the tree
						// it built itself, and its wording would tell the author nothing.
						$error = ($e instanceof Exc) ? $e->getMessage() : get_label('the formula is malformed.');
					}
				}
			}

			if (!is_null($error))
			{
				throw new Exc(get_label('[0] cannot be calculated: [1]', $key, $error));
			}
		}
	}
	finally
	{
		error_reporting($reporting);
	}
}

function format_gain($gain, $zeroes = true)
{
	return format_float($gain, 2, $zeroes);
}

function show_gaining_info($gaining)
{
	echo 'points: ' . $gaining->points . '<br>';
	if (isset($gaining->globals))
	{
		foreach ($gaining->globals as $name =>$value)
		{
			echo $name . ': ' . $value . '<br>';
		}
	}
	if (isset($gaining->vars))
	{
		foreach ($gaining->vars as $name =>$value)
		{
			echo $name . ': ' . $value . '<br>';
		}
	}
	if (isset($gaining->__cache))
	{
		$gaining->__cache->evaluator->print_vars();
	}
}

function get_gaining_function_flags($gaining)
{
	$functions = array();
	
	if (isset($gaining->seriesPoints))
	{
		$evaluator = new Evaluator($gaining->seriesPoints, get_gaining_functions());
		$evaluator->add_functions($functions);
	}
	if (isset($gaining->points))
	{
		$evaluator = new Evaluator($gaining->points, get_gaining_functions());
		$evaluator->add_functions($functions);
	}
	
	$flags = 0;
	foreach ($functions as $name => $count)
	{
		switch ($name)
		{
		case 'round':
			$flags |= GAINING_FUNCTION_ROUND;
			break;
		case 'floor':
			$flags |= GAINING_FUNCTION_FLOOR;
			break;
		case 'ceil':
			$flags |= GAINING_FUNCTION_CEIL;
			break;
		case 'log':
			$flags |= GAINING_FUNCTION_LOG;
			break;
		case 'min':
			$flags |= GAINING_FUNCTION_MIN;
			break;
		case 'max':
			$flags |= GAINING_FUNCTION_MAX;
			break;
		case 'table':
			$flags |= GAINING_FUNCTION_TABLE;
			break;
		case 'score':
			$flags |= GAINING_FUNCTION_SCORE;
			break;
		case 'numplayers':
			$flags |= GAINING_FUNCTION_NUM_PLAYERS;
			break;
		case 'stars':
			$flags |= GAINING_FUNCTION_STARS;
			break;
		case 'ratingsum':
			$flags |= GAINING_FUNCTION_RATING_SUM;
			break;
		case 'ratingsum20':
			$flags |= GAINING_FUNCTION_RATING_SUM_20;
			break;
		case 'travelingdistance':
			$flags |= GAINING_FUNCTION_TRAVELING_DISTANCE;
			break;
		case 'guestcoef':
			$flags |= GAINING_FUNCTION_GUEST_COEF;
			break;
		}
	}
	return $flags;
}

// Which of the values of a competition a gaining system reads: an array whose keys are the names
// the formulas use - stars, numPlayers, ratingSum, ratingSum20, travelingDistance, guestCoef, score.
// A page showing the system asks only for these. The globals and vars are looked through too,
// because a value can be hidden in them: the system of the AML reads the ratings only through a
// global. Looked for as words in the text of the formulas, so that a formula the evaluator would
// refuse still says what it reads.
//
// With $is_series given, only the formula that counts that kind of competition is looked at - the
// same choice get_gaining_points() makes; without it, both.
function gaining_params($gaining, $is_series = NULL)
{
	if (is_null($is_series))
	{
		$keys = array('points', 'seriesPoints');
	}
	else if ($is_series && isset($gaining->seriesPoints))
	{
		$keys = array('seriesPoints');
	}
	else
	{
		$keys = array('points');
	}
	$text = '';
	foreach ($keys as $key)
	{
		if (isset($gaining->$key) && is_scalar($gaining->$key))
		{
			$text .= ' ' . $gaining->$key;
		}
	}
	foreach (array('globals', 'vars') as $key)
	{
		if (isset($gaining->$key) && (is_object($gaining->$key) || is_array($gaining->$key)))
		{
			foreach ($gaining->$key as $value)
			{
				if (is_scalar($value))
				{
					$text .= ' ' . $value;
				}
			}
		}
	}
	$params = array();
	foreach (array('stars', 'numPlayers', 'ratingSum', 'ratingSum20', 'travelingDistance', 'guestCoef', 'score') as $name)
	{
		if (preg_match('/(^|[^A-Za-z0-9_])' . $name . '([^A-Za-z0-9_]|$)/', $text))
		{
			$params[$name] = true;
		}
	}
	return $params;
}

// The field of a typical competition, per player: the average rating, the average rating of the
// twenty strongest, the average distance travelled to it in miles and the average guest
// coefficient - the medians over the recent tournaments of the series counting with this system,
// or of all series when none of them has been played yet. A table of the points of a system shown
// with nothing to show it for is shown for this, and not for numbers somebody made up.
function gaining_typical_field($gaining_id = 0)
{
	$field = new stdClass();
	$field->rating = 0;
	$field->rating20 = 0;
	$field->distance = 0;
	$field->guest = 0;

	$ratings = array();
	$ratings20 = array();
	$distances = array();
	$guests = array();
	$query = new DbQuery(
		'SELECT DISTINCT t.id, t.num_players, t.rating_sum, t.rating_sum_20, t.traveling_distance, t.guest_coeff, t.start_time FROM tournaments t' .
		' JOIN series_tournaments st ON st.tournament_id = t.id' .
		' JOIN series s ON s.id = st.series_id' .
		' WHERE t.num_players > 0 AND t.rating_sum <> 0' . ($gaining_id > 0 ? ' AND s.gaining_id = ' . (int)$gaining_id : '') .
		' ORDER BY t.start_time DESC LIMIT 200');
	while ($row = $query->next())
	{
		list($id, $num_players, $rating_sum, $rating_sum20, $distance, $guest) = $row;
		$ratings[] = $rating_sum / $num_players;
		$ratings20[] = $rating_sum20 / min($num_players, 20);
		$distances[] = $distance / $num_players;
		$guests[] = $guest / $num_players;
	}
	if (count($ratings) == 0)
	{
		return $gaining_id > 0 ? gaining_typical_field(0) : $field;
	}

	$median = function($values)
	{
		sort($values);
		$count = count($values);
		$middle = (int)floor($count / 2);
		return ($count % 2) ? $values[$middle] : ($values[$middle - 1] + $values[$middle]) / 2;
	};
	$field->rating = $median($ratings);
	$field->rating20 = $median($ratings20);
	$field->distance = $median($distances);
	$field->guest = $median($guests);
	return $field;
}

function api_gaining_help($param)
{
	$functions = array();
	foreach (array('round', 'floor', 'ceil', 'log', 'min', 'max', 'table', 'score') as $function)
	{
		$functions[] = _api_function_link($function);
	}
	$values = array();
	foreach (array('numPlayers', 'stars', 'ratingSum', 'ratingSum20', 'travelingDistance', 'guestCoef', 'place', 'stage', 'maxStage', 'currentStage', 'maxCurrentStage', 'seriesType') as $value)
	{
		$values[] = _api_function_link($value, false);
	}

	$param->add_description(
		'<p>A json object. A gaining system turns the place a player took in a competition of the series - a tournament, or a subseries counted in it - into the points of the series. ' .
		'The points of a player in the series are the sum of the points of their competitions, stage by stage when the series has stages. ' .
		'For example: <code>{"maxTournaments":10,"points":"table(stars-1, place-1)","table":[[10,7,5,3,1],[20,14,10,6,2]]}</code> - ' .
		'a one star tournament gives 10 points for the first place, 7 for the second and so on; a two star one twice as much; only the 10 best tournaments of a player count. ' .
		'Or: <code>{"points":"stars + (p1 - stars)*((numPlayers - place)/(numPlayers - 1))^3","globals":{"avRating20":"ratingSum20 / min(numPlayers, 20)","p1":"10 + avRating20 * stars / 100"}}</code> - ' .
		'the points fall from <code>p1</code> for the winner, which grows with the strength of the field, down to <code>stars</code> for the last place.</p>' .
		'<p>A formula is a string with numbers, the operators <code>+ - * / ^</code>, the comparisons <code>= != &lt; &gt; &lt;= &gt;=</code> (<code>==</code> works too), ' .
		'<code>&amp;&amp; || !</code>, <code>condition ? value : value</code>, brackets, the functions ' . implode(', ', $functions) . ', ' .
		'the values of the competition and the player ' . implode(', ', $values) . ', and the names of the <q>globals</q> and the <q>vars</q>. ' .
		'A value can be written with brackets or without them: <code>stars</code> and <code>stars()</code> are the same. A comparison is 1 when it holds and 0 when not.</p>');

	$param->sub_param('points', 'The formula of the points a player gets for a tournament of the series.', 'the tournaments give no points.');
	$param->sub_param('seriesPoints', 'The formula of the points a player gets for a subseries - a series counted in this series as one of its competitions. Usually <code>score</code> or a table of its own.', 'the formula <q>points</q> is used for the subseries too.');
	$param->sub_param('table', 'The numbers ' . _api_function_link('table') . ' reads: a number, an array of numbers, an array of arrays of numbers, and so on, as deep as needed. For example <code>[[10,7,5,3,1],[20,14,10,6,2]]</code> is read with two indices: <code>table(stars-1, place-1)</code>.', '<code>table()</code> is 0.');
	$param->sub_param('globals', 'Values calculated once for the whole competition: an object where every name is a value the formulas can use, and every value is a number or a formula. ' .
		'They are calculated in the order they are written, so each one may use those above it. The place and the score of the player are not known to them. ' .
		'For example: <code>{"avRating20":"ratingSum20 / min(numPlayers, 20)","p1":"10 + avRating20 * stars / 100"}</code>.', 'there are no such values.');
	$param->sub_param('vars', 'Values calculated for every player, once their place and score are known: an object the same as <q>globals</q>. They may use the globals, and each one those above it. ' .
		'For example: <code>{"l":"table(stars-1, f, place-1)","h":"table(stars-1, c, place-1)"}</code>.', 'there are no such values.');
	$param->sub_param('maxTournaments', 'How many competitions of a player count: only the best ones, by their points, in every stage of the series. 0 - all of them.', 'all of them count.');
}

?>
