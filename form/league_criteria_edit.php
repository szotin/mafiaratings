<?php

require_once '../include/page_base.php';
require_once '../include/league_criteria.php';

initiate_session();

// The admission of a league: who adds clubs to it, and what a club has to meet to join it by itself
// (include/league_criteria.php). Saved by op change in api/ops/league.php. Shown on the step
// "Admission" of league_management.php.
try
{
	if (!isset($_REQUEST['league_id']))
	{
		throw new FatalExc(get_label('Unknown [0]', get_label('league')));
	}
	$league_id = (int)$_REQUEST['league_id'];
	check_permissions(PERMISSION_LEAGUE_MANAGER, $league_id);

	list($league_name) = Db::record(get_label('league'), 'SELECT n.name FROM leagues l JOIN names n ON n.id = l.name_id AND (n.langs & '.$_lang.') <> 0 WHERE l.id = ?', $league_id);
	$criteria = LeagueCriteria::load($league_id);
	dialog_title(get_label('Admission to [0]', $league_name));

	// The countries and the cities as tags with a cross; a new one is picked from the field after them.
	$tags = array('countries' => array(), 'cities' => array());
	if (count($criteria->countries) > 0)
	{
		$query = new DbQuery('SELECT o.id, n.name FROM countries o JOIN names n ON n.id = o.name_id AND (n.langs & '.$_lang.') <> 0 WHERE o.id IN (' . implode(',', $criteria->countries) . ') ORDER BY n.name');
		while ($row = $query->next())
		{
			$tags['countries'][] = $row;
		}
	}
	if (count($criteria->cities) > 0)
	{
		$query = new DbQuery('SELECT i.id, n.name FROM cities i JOIN names n ON n.id = i.name_id AND (n.langs & '.$_lang.') <> 0 WHERE i.id IN (' . implode(',', $criteria->cities) . ') ORDER BY n.name');
		while ($row = $query->next())
		{
			$tags['cities'][] = $row;
		}
	}

	// With no tags the list says that any will do (.crit-tags:empty in site.css).
	function show_criteria_tags($field, $items, $placeholder, $any)
	{
		echo '<span id="form-' . $field . '" class="crit-tags" data-any="' . $any . '">';
		foreach ($items as $item)
		{
			list($id, $name) = $item;
			echo '<span class="crit-tag" data-id="' . (int)$id . '">' . $name . '<a href="#" onclick="$(this).parent().remove(); return false;" title="' . get_label('Remove') . '">&times;</a></span>';
		}
		echo '</span><input type="text" id="form-' . $field . '-input" placeholder="' . $placeholder . '">';
	}

	function show_criteria_number($field, $value)
	{
		echo '<input type="number" min="0" id="form-' . $field . '" value="' . ($value > 0 ? (int)$value : '') . '" style="width: 70px;">';
	}

	echo '<table class="dialog_form" width="100%">';

	echo '<tr><td width="200">' . get_label('Who adds clubs') . ':</td><td>';
	echo '<label><input type="radio" name="form-self-join" value="0" onclick="conditionsChanged()"' . ($criteria->self_join ? '' : ' checked') . '> ' . get_label('Only the managers of the league') . '</label><br>';
	echo '<label><input type="radio" name="form-self-join" value="1" onclick="conditionsChanged()"' . ($criteria->self_join ? ' checked' : '') . '> ' . get_label('Clubs join by themselves, if they meet the conditions') . '</label>';
	echo '</td></tr>';

	echo '<tr class="crit-cond"><td><label for="form-countries-input">' . get_label('Countries') . ':</label></td><td>';
	show_criteria_tags('countries', $tags['countries'], get_label('Add country'), get_label('any~country'));
	echo '</td></tr>';

	echo '<tr class="crit-cond"><td><label for="form-cities-input">' . get_label('Cities') . ':</label></td><td>';
	show_criteria_tags('cities', $tags['cities'], get_label('Add city'), get_label('any~city'));
	echo '<br><small>' . get_label('A city takes in the towns around it.') . '</small></td></tr>';

	// The activity is asked for only when the box is ticked; the games, the game days, the
	// tournaments and the players below it are counted over the months given in it.
	$activity = $criteria->games > 0 || $criteria->events > 0 || $criteria->tournaments > 0 || $criteria->players > 0;
	echo '<tr class="crit-cond"><td><label for="form-activity">' . get_label('Activity') . ':</label></td><td>';
	echo '<input type="checkbox" id="form-activity" onclick="conditionsChanged()"' . ($activity ? ' checked' : '') . '> ';
	echo get_label('require it over the last [0] months', '<input type="number" min="1" id="form-period" value="' . (int)$criteria->period . '" style="width: 70px;">');
	echo '</td></tr>';

	echo '<tr class="crit-cond crit-act"><td><label for="form-games">' . get_label('Games, at least') . ':</label></td><td>';
	show_criteria_number('games', $criteria->games);
	echo '</td></tr>';

	echo '<tr class="crit-cond crit-act"><td><label for="form-events">' . get_label('Game days, at least') . ':</label></td><td>';
	show_criteria_number('events', $criteria->events);
	echo '</td></tr>';

	echo '<tr class="crit-cond crit-act"><td><label for="form-tournaments">' . get_label('Tournaments, at least') . ':</label></td><td>';
	show_criteria_number('tournaments', $criteria->tournaments);
	echo '</td></tr>';

	echo '<tr class="crit-cond crit-act"><td><label for="form-players">' . get_label('Players, at least') . ':</label></td><td>';
	show_criteria_number('players', $criteria->players);
	echo ' ' . get_label('with at least [0] games each', '<input type="number" min="1" id="form-player-games" value="' . (int)$criteria->player_games . '" style="width: 70px;">');
	echo '</td></tr>';

	echo '<tr class="crit-cond"><td><label for="form-age">' . get_label('First game on the site') . ':</label></td><td>';
	echo get_label('at least [0] months ago', '<input type="number" min="0" id="form-age" value="' . ($criteria->age > 0 ? (int)$criteria->age : '') . '" style="width: 70px;">');
	echo '</td></tr>';

	echo '<tr class="crit-cond"><td><label for="form-langs">' . get_label('Language') . ':</label></td><td>';
	echo '<label><input type="checkbox" id="form-langs"' . ($criteria->langs ? ' checked' : '') . '> ' . get_label('The club uses at least one of the languages of the league') . '</label>';
	echo '</td></tr>';

	echo '</table>';

?>
	<script>
	// Picked from the list under the field, a country or a city becomes a tag; one that is there
	// already is not added again.
	function criteriaTagInput(field, url, label)
	{
		$("#form-" + field + "-input").autocomplete(
		{
			source: function(request, response)
			{
				$.getJSON(url, { term: $("#form-" + field + "-input").val() }, response);
			}
			, select: function(event, ui)
			{
				var tags = $("#form-" + field);
				if (tags.children('[data-id="' + ui.item.id + '"]').length == 0)
				{
					var tag = $('<span class="crit-tag"></span>').attr('data-id', ui.item.id).text(label(ui.item));
					tag.append($('<a href="#" title="<?php echo get_label('Remove'); ?>">&times;</a>').click(function() { $(this).parent().remove(); return false; }));
					tags.append(tag);
				}
				$(this).val('');
				return false;
			}
			, minLength: 0
		});
	}
	criteriaTagInput('countries', 'api/control/country.php', function(item) { return item.label; });
	criteriaTagInput('cities', 'api/control/city.php', function(item) { return item.label; });

	// The conditions are for the clubs that join by themselves: when only the managers add clubs,
	// they are put away - and kept, for when the league opens again. The rows of the activity are
	// shown only while its box is ticked.
	function conditionsChanged()
	{
		var open = $('input[name="form-self-join"]:checked').val() == "1";
		$(".crit-cond").toggle(open);
		$(".crit-act").toggle(open && $("#form-activity").prop("checked"));
	}
	conditionsChanged();

	function criteriaIds(field)
	{
		var ids = [];
		$("#form-" + field).children(".crit-tag").each(function() { ids.push(parseInt($(this).attr('data-id'))); });
		return ids;
	}

	function criteriaNumber(field)
	{
		var n = parseInt($("#form-" + field).val());
		return isNaN(n) || n < 0 ? 0 : n;
	}

	function commit(onSuccess)
	{
		var activity = $("#form-activity").prop("checked");
		var criteria =
		{
			self_join: $('input[name="form-self-join"]:checked').val() == "1"
			, countries: criteriaIds('countries')
			, cities: criteriaIds('cities')
			, period: criteriaNumber('period')
			, games: activity ? criteriaNumber('games') : 0
			, events: activity ? criteriaNumber('events') : 0
			, tournaments: activity ? criteriaNumber('tournaments') : 0
			, players: activity ? criteriaNumber('players') : 0
			, player_games: criteriaNumber('player-games')
			, age: criteriaNumber('age')
			, langs: $("#form-langs").prop("checked")
		};
		json.post("api/ops/league.php",
		{
			op: "change"
			, league_id: <?php echo $league_id; ?>
			, club_criteria: JSON.stringify(criteria)
		},
		onSuccess);
	}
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
