<?php

require_once '../include/session.php';
require_once '../include/gaining.php';
require_once '../include/series_ranking.php';
require_once '../include/security.php';

initiate_session();

// The points of a gaining system by place, for a competition. What a system gives can depend on
// more than the place - on the stars, the number of players, their ratings, how far they travelled -
// and the table is only right for one set of these. So it is shown for a real competition when there
// is one: opened from a series (series_id), the competitions of the series are offered, each with
// its own numbers, and the table of one of them is exactly what was given in it; opened for one of
// them (competition, 't' or 's' and its id), that one is chosen, and the place of user_id in it is
// marked. Only the numbers the system reads are asked for, and with nothing to show it for the
// numbers are those of a typical competition of the series counting with it.
try
{
	if (!isset($_REQUEST['id']))
	{
		throw new Exc(get_label('Unknown [0]', get_label('gaining system')));
	}
	$gaining_id = (int)$_REQUEST['id'];

	if (isset($_REQUEST['version']))
	{
		$gaining_version = (int)$_REQUEST['version'];
		list($gaining, $name, $league_id) = Db::record(get_label('gaining'), 'SELECT v.gaining, ns.name, s.league_id FROM gaining_versions v JOIN gainings s ON s.id = v.gaining_id JOIN names ns ON ns.id = s.name_id AND (ns.langs & '.$_lang.') <> 0 WHERE v.gaining_id = ? AND v.version = ?', $gaining_id, $gaining_version);
	}
	else
	{
		list($gaining, $name, $gaining_version, $league_id) = Db::record(get_label('gaining'), 'SELECT v.gaining, ns.name, v.version, s.league_id FROM gaining_versions v JOIN gainings s ON s.id = v.gaining_id JOIN names ns ON ns.id = s.name_id AND (ns.langs & '.$_lang.') <> 0 WHERE v.gaining_id = ? ORDER BY version DESC LIMIT 1', $gaining_id);
		$gaining_version = (int)$gaining_version;
	}
	$gaining = json_decode($gaining);
	$params = gaining_params($gaining);
	$score_params = array(gaining_params($gaining, false), gaining_params($gaining, true));

	$players = 30;
	if (isset($_REQUEST['players']))
	{
		$players = max((int)$_REQUEST['players'], 2);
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

	$user_id = isset($_REQUEST['user_id']) ? (int)$_REQUEST['user_id'] : 0;
	$current = isset($_REQUEST['competition']) ? $_REQUEST['competition'] : '';

	// The competitions of the series, newest first, with the numbers the recount gives the system
	// for each of them - see readSeriesSources() - so that the table of one is what was given in it.
	$competitions = array();
	$series_type = -1;
	if (isset($_REQUEST['series_id']))
	{
		$series_id = (int)$_REQUEST['series_id'];
		list($series_start, $series_max_stars, $series_stages) = Db::record(get_label('series~singular'), 'SELECT start_time, max_stars, stages FROM series WHERE id = ?', $series_id);
		$series_type = series_type($series_start, $series_max_stars);

		$names = array();
		$query = new DbQuery(
			'SELECT t.id, nt.name FROM series_tournaments st' .
			' JOIN tournaments t ON t.id = st.tournament_id' .
			' JOIN names nt ON nt.id = t.name_id AND (nt.langs & ' . $_lang . ') <> 0' .
			' WHERE st.series_id = ?', $series_id);
		while ($row = $query->next())
		{
			$names['t' . $row[0]] = $row[1];
		}
		$query = new DbQuery(
			'SELECT s.id, ns.name FROM series_series ss' .
			' JOIN series s ON s.id = ss.child_id' .
			' JOIN names ns ON ns.id = s.name_id AND (ns.langs & ' . $_lang . ') <> 0' .
			' WHERE ss.parent_id = ?', $series_id);
		while ($row = $query->next())
		{
			$names['s' . $row[0]] = $row[1];
		}

		$ranking = new SeriesRanking();
		foreach ($ranking->readSeriesSources($series_id, series_stage_count($series_stages)) as $code => $source)
		{
			if (!isset($names[$code]) || $source->num_players <= 0)
			{
				continue;
			}
			$c = new stdClass();
			$c->code = $code;
			$c->name = $names[$code];
			$c->time = $source->time;
			$c->stars = (float)$source->stars;
			$c->players = (int)$source->num_players;
			$c->rating_sum = (float)$source->rating_sum;
			$c->rating_sum20 = (float)$source->rating_sum_20;
			$c->trav_dist = (float)$source->traveling_distance;
			$c->guest_coef = (float)$source->guest_coeff;
			$c->series = $source->is_series;
			$c->place = 0;
			// What everybody brought from it, for a system that counts that - see form/gaining_table.php.
			if (isset($params['score']))
			{
				$c->scores = array();
			}
			foreach ($source->rows as $row)
			{
				if ($row->user_id == $user_id)
				{
					$c->place = (int)$row->place;
				}
				if (isset($params['score']))
				{
					$c->scores[] = array((int)$row->place, (float)$row->score);
				}
			}
			$competitions[] = $c;
		}
		usort($competitions, function($a, $b)
		{
			if ($a->time != $b->time)
			{
				return $a->time > $b->time ? -1 : 1;
			}
			return strcmp($a->code, $b->code);
		});

		// Asked for one the series does not count - one it does not pay for - the numbers that came
		// with the request are shown instead. Asked for none, the latest one.
		$found = ($current == '');
		foreach ($competitions as $c)
		{
			if ($c->code == $current)
			{
				$found = true;
				break;
			}
		}
		if (!$found)
		{
			$current = '';
		}
		else if ($current == '' && count($competitions) > 0 && !isset($_REQUEST['players']))
		{
			$current = $competitions[0]->code;
		}
		if ($series_type >= 0)
		{
			set_gaining_series_type($gaining, $series_type);
		}
	}

	// The field per player, the way the inputs ask for it: the averages, not the sums the formulas
	// read. A typical one until a competition is chosen.
	$field = gaining_typical_field($gaining_id);
	$series = false;
	foreach ($competitions as $c)
	{
		if ($c->code == $current)
		{
			$stars = $c->stars;
			$players = $c->players;
			$place = $c->place;
			$series = $c->series;
			$field->rating = $c->rating_sum / $c->players;
			$field->rating20 = $c->rating_sum20 / min($c->players, 20);
			$field->distance = $c->trav_dist / $c->players;
			$field->guest = $c->guest_coef / $c->players;
			break;
		}
	}

	dialog_title(get_label('Gaining system [0]. Version [1].', $name, $gaining_version));

	$depends_on_rating = isset($params['ratingSum']) || isset($params['ratingSum20']);
	$depends_on_distance = isset($params['travelingDistance']) || isset($params['guestCoef']);
	if (count($competitions) > 0)
	{
		echo '<p><select id="form-competition" onchange="onCompetition()" title="' . get_label('Show the points as they were given in a competition of the series.') . '">';
		show_option('', $current, get_label('Custom values'));
		$timezone = get_timezone();
		foreach ($competitions as $c)
		{
			show_option($c->code, $current, $c->name . ' (' . format_date($c->time, $timezone) . ')');
		}
		echo '</select></p>';
	}

	echo '<table class="transp" width="100%"><tr><td>';
	if (isset($params['stars']))
	{
		echo '<input type="number" style="width: 45px;" step="1" min="0" max="10" id="form-stars" value="' . $stars . '" onChange="onChangeParams()"> <label for="form-stars">' . get_label('stars') . '</label> &nbsp; ';
	}
	else
	{
		echo '<input type="hidden" id="form-stars" value="' . $stars . '">';
	}
	// The number of players is how many places the table has. A system that gives everybody what
	// they brought from the competition, whichever kind it is, has no table by place - and when it
	// does not read the number either, there is nothing to ask it for.
	$by_results = isset($score_params[0]['score']) && isset($score_params[1]['score']) && !isset($params['numPlayers']);
	if ($by_results)
	{
		echo '<input type="hidden" id="form-players" value="' . $players . '">';
	}
	else
	{
		echo '<input type="number" style="width: 55px;" step="1" min="2" id="form-players" value="' . $players . '" onChange="onChangeParams()"> <label for="form-players">' . get_label('players') . '</label>';
	}
	if (isset($params['ratingSum']))
	{
		echo ' &nbsp; <input type="number" style="width: 65px;" step="1" id="form-rating" value="' . round(USER_INITIAL_RATING + $field->rating) . '" onChange="onChangeParams()"> <label for="form-rating">' . get_label('average rating') . '</label>';
	}
	if (isset($params['ratingSum20']))
	{
		echo ' &nbsp; <input type="number" style="width: 65px;" step="1" id="form-rating20" value="' . round(USER_INITIAL_RATING + $field->rating20) . '" onChange="onChangeParams()"> <label for="form-rating20">' . get_label('average rating of the 20 strongest') . '</label>';
	}
	if (isset($params['travelingDistance']))
	{
		echo ' &nbsp; <input type="number" style="width: 65px;" step="1" min="0" id="form-distance" value="' . round($field->distance) . '" onChange="onChangeParams()"> <label for="form-distance">' . get_label('miles travelled on average') . '</label>';
	}
	if (isset($params['guestCoef']))
	{
		echo ' &nbsp; <input type="number" style="width: 65px;" step="0.01" min="0" id="form-guest" value="' . round($field->guest, 2) . '" onChange="onChangeParams()"> <label for="form-guest">' . get_label('guest coefficient on average') . '</label>';
	}
	echo '</td>';
	if (isset($gaining->seriesPoints))
	{
		echo '<td align="right"><label><input type="checkbox" id="form-series" onClick="onChangeParams()"' . ($series ? ' checked' : '') . '> ' . get_label('for tours') . '</label></td>';
	}
	echo '</tr></table>';

	if ($depends_on_rating && $depends_on_distance)
	{
		$note = get_label('The points depend on the ratings of the players and on how far they travelled, so they are different in every competition.');
	}
	else if ($depends_on_rating)
	{
		$note = get_label('The points depend on the ratings of the players, so they are different in every competition.');
	}
	else if ($depends_on_distance)
	{
		$note = get_label('The points depend on how far the players travelled, so they are different in every competition.');
	}
	else
	{
		$note = '';
	}
	if ($note != '' && count($competitions) > 0)
	{
		$note .= ' ' . get_label('Choose a competition of the series to see the points given in it.');
	}
	if ($note != '')
	{
		echo '<p><i>' . $note . '</i></p>';
	}

	echo '<p><div id="form-gaining"></div></p>';

?>
	<script>
	// The numbers of the competitions of the series, exactly as the recount has them.
	var gainingCompetitions = <?php
		$data = array();
		foreach ($competitions as $c)
		{
			$data[$c->code] = $c;
		}
		echo json_encode((object)$data);
	?>;
	var gainingPlace = <?php echo $place; ?>;

	// A rating is shown the way the site shows it, with the 1000 everybody starts with; the formulas read
	// it without - see USER_INITIAL_RATING.
	var ratingBase = <?php echo USER_INITIAL_RATING; ?>;

	function numberOf(id, def)
	{
		var v = parseFloat($(id).val());
		return isNaN(v) ? def : v;
	}

	function chosenCompetition()
	{
		var code = $('#form-competition').val();
		return code ? gainingCompetitions[code] : null;
	}

	// A competition chosen: its numbers in the inputs, and its own table.
	function onCompetition()
	{
		var c = chosenCompetition();
		if (c)
		{
			$('#form-stars').val(c.stars);
			$('#form-players').val(c.players);
			$('#form-rating').val(Math.round(ratingBase + c.rating_sum / c.players));
			$('#form-rating20').val(Math.round(ratingBase + c.rating_sum20 / Math.min(c.players, 20)));
			$('#form-distance').val(Math.round(c.trav_dist / c.players));
			$('#form-guest').val(Math.round(c.guest_coef / c.players * 100) / 100);
			$('#form-series').prop('checked', c.series);
			gainingPlace = c.place;
		}
		showTable();
	}

	// A number changed by hand is no longer any competition of the series.
	function onChangeParams()
	{
		if ($('#form-competition').length)
		{
			$('#form-competition').val('');
		}
		showTable();
	}

	function showTable()
	{
		var players = Math.max(2, Math.round(numberOf('#form-players', 30)));
		var params =
		{
			gaining_id: <?php echo $gaining_id; ?>
			, gaining_version: <?php echo $gaining_version; ?>
			, stars: numberOf('#form-stars', 0)
			, players: players
			, place: gainingPlace
		};
		// A competition's own sums rather than the rounded averages in the inputs, so that its
		// table is exactly what was given in it.
		var c = chosenCompetition();
		if (c)
		{
			params.rating_sum = c.rating_sum;
			params.rating_sum20 = c.rating_sum20;
			params.trav_dist = c.trav_dist;
			params.guest_coef = c.guest_coef;
			if (c.scores)
			{
				params.scores = JSON.stringify(c.scores);
			}
		}
		else
		{
			params.rating_sum = (numberOf('#form-rating', ratingBase + <?php echo json_encode((float)$field->rating); ?>) - ratingBase) * players;
			params.rating_sum20 = (numberOf('#form-rating20', ratingBase + <?php echo json_encode((float)$field->rating20); ?>) - ratingBase) * Math.min(players, 20);
			params.trav_dist = numberOf('#form-distance', <?php echo json_encode((float)$field->distance); ?>) * players;
			params.guest_coef = numberOf('#form-guest', <?php echo json_encode((float)$field->guest); ?>) * players;
		}
<?php
	if ($series_type >= 0)
	{
		echo "\t\tparams.series_type = " . $series_type . ";\n";
	}
	if (count($competitions) > 0)
	{
		echo "\t\tparams.in_series = true;\n";
	}
?>
		if ($('#form-series').prop('checked'))
		{
			params['series'] = true;
		}
		http.post("form/gaining_table.php", params, function(html)
		{
			$("#form-gaining").html(html);
		});
	}

	showTable();
	</script>
<?php
	echo '<ok>';
}
catch (Exception $e)
{
	Exc::log($e);
	echo '<error=' . $e->getMessage() . '>';
}

?>