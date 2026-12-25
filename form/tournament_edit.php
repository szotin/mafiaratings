<?php

require_once '../include/session.php';
require_once '../include/currency.php';
require_once '../include/city.php';
require_once '../include/country.php';
require_once '../include/tournament.php';
require_once '../include/timespan.php';
require_once '../include/scoring.php';
require_once '../include/datetime.php';
require_once '../include/series.php';

initiate_session();

try
{
	dialog_title(get_label('Edit [0]', get_label('tournament')));
	
	if (!isset($_REQUEST['id']))
	{
		throw new Exc(get_label('Unknown [0]', get_label('tournament')));
	}
	$tournament_id = (int)$_REQUEST['id'];
	
	list ($club_id, $name_id, $name, $start_time, $duration, $timezone, $address_id, $scoring_id, $scoring_version, $normalizer_id, $normalizer_version, $scoring_options, $fee, $currency_id, $num_players, $langs, $notes, $flags, $icon, $mwt_id, $imafia_id, $emo_id, $rules_code) = 
		Db::record(get_label('tournament'), 'SELECT t.club_id, t.name_id, nt.name, t.start_time, t.duration, ct.timezone, t.address_id, t.scoring_id, t.scoring_version, t.normalizer_id, t.normalizer_version, t.scoring_options, t.fee, t.currency_id, t.num_players, t.langs, t.notes, t.flags, t.icon, t.mwt_id, t.imafia_id, t.emo_id, t.rules FROM tournaments t' . 
		' JOIN names nt ON nt.id = t.name_id AND (nt.langs & '.$_lang.') <> 0' .
		' JOIN addresses a ON a.id = t.address_id' .
		' JOIN cities ct ON ct.id = a.city_id' .
		' WHERE t.id = ?', $tournament_id);
	$address_id = (int)$address_id;
	$currency_id = (int)$currency_id;
	$flags = (int)$flags;
	check_permissions(PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER, $club_id, $tournament_id);
	if (isset($_profile->clubs[$club_id]))
	{
		$club = $_profile->clubs[$club_id];
	}
	else
	{
		$club = new stdClass();
		list($club->langs) = Db::record(get_label('club'), 'SELECT langs FROM clubs WHERE id = ?', $club_id);
	}
	if (is_null($normalizer_id))
	{
		$normalizer_id = 0;
	}
	
	$series_list = '{';
	$delimiter = '';
	$query = new DbQuery('SELECT s.id, st.stars, st.stage, s.stages FROM series_tournaments st JOIN series s ON s.id = st.series_id WHERE st.tournament_id = ?', $tournament_id);
	while ($row = $query->next())
	{
		list ($series_id, $series_stars, $series_stage, $series_stages) = $row;
		$series_list .=
			$delimiter . '"' . $series_id . '":{' .
				'id:' . $series_id . ',' .
				'selected:true,' .
				'stage:' . series_stage($series_stages, $series_stage) . ',' .
				'stars:' . $series_stars .
			'}';
		$delimiter = ',';
	}
	$series_list .= '}';
	
	echo '<table class="dialog_form" width="100%">';
	echo '<tr><td width="240" valign="top"><label for="form-name">' . get_label('Tournament name') . ':</label></td><td>';
	Names::show_control(new Names($name_id, get_label('tournament name')));
	echo '</td></tr>';

	// The logo is a row like the rest: the picture is the button that changes it.
	echo '<tr><td>' . get_label('Logo') . ':</td><td>';
	start_change_icon_button(TOURNAMENT_PIC_CODE, $tournament_id);
	$tournament_pic = new Picture(TOURNAMENT_PICTURE);
	$tournament_pic->set($tournament_id, $name, $flags, $icon);
	echo card_picture($tournament_pic, $name, ICONS_DIR, true);
	end_change_icon_button();
	echo '</td></tr>';

	
	echo '<tr><td>' . get_label('Series') . ':</td><td><div id="form-series"></div></td></tr>';
	
	$end_time = $start_time + $duration - 24*60*60;
	if ($end_time < $start_time)
	{
		$end_time = $start_time;
	}
	
	echo '<tr><td>'.get_label('Dates').':</td><td>';
	echo '<input type="date" id="form-start" value="' . timestamp_to_string($start_time, $timezone, false) . '" onchange="onMinDateChange()">';
	echo '  <label for="form-end">' . get_label('to') . '</label>  ';
	echo '<input type="date" id="form-end" value="' . timestamp_to_string($end_time, $timezone, false) . '" onchange="setSeries()">';
	echo '</td></tr>';
	echo '</td></tr>';
	
	$query = new DbQuery('SELECT a.id, na.name FROM addresses a JOIN names na ON na.id = a.name_id AND (na.langs & '.$_lang.') <> 0 WHERE a.club_id = ? AND (a.flags & ' . ADDRESS_FLAG_NOT_USED . ') = 0 ORDER BY na.name', $club_id);
	echo '<tr><td><label for="form-addr_id">'.get_label('Address').':</label></td><td>';
	echo '<select id="form-addr_id">';
	while ($row = $query->next())
	{
		show_option((int)$row[0], $address_id, $row[1]);
	}
	echo '</select></td></tr>';


	show_fee_row(get_label('Admission rate'), $fee, $currency_id);
	

	if (is_valid_lang($club->langs))
	{
		echo '<input type="hidden" id="form-langs" value="' . $club->langs . '">';
	}
	else
	{
		echo '<tr><td>'.get_label('Languages').':</td><td>';
		langs_checkboxes($langs, $club->langs, NULL, '<br>', 'form-');
		echo '</td></tr>';
	}
	

	echo '<tr><td><label for="form-notes">'.get_label('Notes').':</label></td><td><textarea id="form-notes" cols="60" rows="4">' . $notes . '</textarea></td></tr>';
		
	// The rules, the scoring, the awards, the number of players, whether the tournament is a
	// long-term one, the hiding of the table and who may register are set on the preparation
	// page now, each on its own tab; the stream on the stream settings page; whether the scoring is
	// entered by hand, by the first tab of the preparation, which asks how the tournament is entered
	// (see include/tournament_source.php). The ids on the other sites are set by the imports.
	echo '<tr><td colspan="2">';
	if (is_permitted(PERMISSION_ADMIN))
	{
		echo '<label><input type="checkbox" id="form-pin"';
		if ($flags & SERIES_FLAG_PINNED)
		{
			echo ' checked';
		}
		echo  '> ' . get_label('pin to the main page.') . '</label><br>';
	}

	echo '<label><input type="checkbox" id="form-hide"';
	if ($flags & TOURNAMENT_FLAG_HIDE_FROM_MAIN_PAGE)
	{
		echo ' checked';
	}
	echo  '> ' . get_label('hide from the main page.') . '</label><br>';
	echo '</td></tr>';
	echo '</table>';
	
?>

	<script type="text/javascript" src="js/rater.min.js"></script>
	<script>
	
	var seriesList = <?php echo $series_list; ?>;
	function setSeries()
	{
		var _end = strToDate($('#form-end').val());
		_end.setDate(_end.getDate() + 1); // inclusive
		json.get("api/get/series.php?" + $.param(
		{
			ended_after: '+' + strToDate($('#form-start').val())
			, started_before: '+' + _end
			, club_id: <?php echo $club_id; ?>
			// Only the series this tournament can be part of: one where tournaments are played,
			// and not one that is private to somebody else.
			, can_enter: <?php echo SERIES_FLAG_PLAYS_TOURNAMENTS; ?>
			, page_size: 0
		}),
		function(offered)
		{
			// Plus the series the tournament is in already, whatever the filters above say of them.
			// The list below is what the save posts, so a series missing from it would be quietly
			// taken off - and a tournament can be in a series its club is not in the league of, or
			// whose dates were changed after it was entered.
			json.get("api/get/series.php?" + $.param({ tournament_id: <?php echo $tournament_id; ?>, canceled: 1, page_size: 0 }), function(own)
			{
				var ids = {};
				for (var i = 0; i < offered.series.length; ++i)
				{
					ids[offered.series[i].id] = true;
				}
				for (var i = 0; i < own.series.length; ++i)
				{
					if (!ids[own.series[i].id])
					{
						offered.series.push(own.series[i]);
					}
				}
				showSeries(offered);
			});
		});
	}

	function showSeries(series)
	{
		var html = '<table class="dialog_form" width="100%">';
		var sl = new Object();
		for (i = 0; i < series.series.length; ++i)
		{
			var s = series.series[i];
			if (seriesList[s.id])
			{
				sl[s.id] = seriesList[s.id];
			}
			else
			{
				sl[s.id] =
				{
					id: s.id,
					selected: false,
					stars: 0,
					stage: <?php echo SERIES_STAGE_BASE; ?>
				};
			}
			
			// Not every series rates its tournaments, and not every series is a ladder. A
			// series that does neither asks nothing beyond whether the tournament is in it.
			//
			// The ladder is the shape of the competition, so only a manager of the series is
			// shown it. For anybody else the stage simply stays what it is - the op ignores a
			// stage sent by them, so saving the tournament cannot undo it.
			var hasStars = (s.max_stars > 0);
			var hasStages = (s.stages > 1);
			var mayEditStage = (hasStages && s.is_manager);

			html += '<tr><td width="80" align="center"><img src="' + s.icon + '" width="48"><br><b>' + s.name + '</td>';

			html += '<td><label><input type="checkbox" id="form-p-' + s.id + '" onclick="seriesParticipantClick(' + s.id + ')"'
			if (sl[s.id].selected)
			{
				html += ' checked';
			}
			html += '> <?php echo get_label('participate'); ?></label>';

			html += '</td>';

			html += '<td align="center" nowrap>';
			if (mayEditStage)
			{
				html += '<select id="form-stage-' + s.id + '" onchange="stageChanged(' + s.id + ')">';
				for (var j = 0; j < s.stage_names.length; ++j)
				{
					html += '<option value="' + s.stage_names[j].stage + '"';
					if (s.stage_names[j].stage == sl[s.id].stage)
					{
						html += ' selected';
					}
					html += '>' + s.stage_names[j].name + '</option>';
				}
				html += '</select>';
				if (hasStars)
				{
					html += '<br>';
				}
			}
			if (hasStars)
			{
				html += '<div id="form-stars-' + s.id + '" class="stars"></div>';
			}
			html += '</td></tr>';
		}
		html += '</table>';
		$('#form-series').html(html);

		seriesList = sl;
		for (i = 0; i < series.series.length; ++i)
		{
			var s = series.series[i];
			if (s.max_stars < 1)
			{
				continue; // no star control was drawn for it
			}
			$("#form-stars-" + s.id).rate(
			{
				max_value: s.max_stars,
				step_size: 1,
				initial_value: seriesList[s.id].stars,
			}).on("change", function(ev, data) { starsChanged(this, data.to); });
		}
	}
	setSeries();
	
	function starsChanged(control, stars)
	{
		
		var seriesId = control.id.substr(control.id.lastIndexOf('-')+1);
		$("#form-p-" + seriesId).prop('checked', true);
		seriesList[seriesId].stars = stars;
		seriesList[seriesId].selected = true;
	}
	
	function stageChanged(seriesId)
	{
		seriesList[seriesId].stage = $("#form-stage-" + seriesId).val();
		$("#form-p-" + seriesId).prop('checked', true);
		seriesList[seriesId].selected = true;
	}

	function seriesParticipantClick(seriesId)
	{
		var d = false;
		if (!$("#form-p-" + seriesId).attr('checked'))
		{
			d = true;
			$("#form-stars-" + seriesId).rate("setValue", 0);
			$("#form-p-" + seriesId).prop('checked', false);
		}
		seriesList[seriesId].selected = !d;
	}
	
	function onMinDateChange()
	{
		$('#form-end').attr("min", $('#form-start').val());
		var f = new Date($('#form-start').val());
		var t = new Date($('#form-end').val());
		if (f > t)
		{
			$('#form-end').val($('#form-start').val());
		}
		setSeries();
	}
	
	function feeChanged()
	{
		$("#form-fee-unknown").prop('checked', 0);
	}
	
	function feeUnknownClicked()
	{
		if ($("#form-fee-unknown").attr('checked'))
		{
			$("#form-fee").val('');
		}
	}
	
	function commit(onSuccess)
	{
		var _langs = mr.getLangs('form-');
		var _flags = 0;
		if ($("#form-pin").length > 0 && $("#form-pin").attr('checked')) _flags |= <?php echo TOURNAMENT_FLAG_PINNED; ?>;
		if ($("#form-hide").attr('checked')) _flags |= <?php echo TOURNAMENT_FLAG_HIDE_FROM_MAIN_PAGE; ?>;
		// Only the flags this form shows. The rest are set elsewhere - see the note above the
		// checkboxes - and are left as they are.
		var _flagsMask = <?php echo TOURNAMENT_FLAG_PINNED | TOURNAMENT_FLAG_HIDE_FROM_MAIN_PAGE; ?>;
		
		var series = [];
		for (const i in seriesList) 
		{
			var s = seriesList[i];
			if (s.selected)
			{
				var _s = { id: s.id, stars: s.stars, stage: s.stage };
				series.push(_s);
			}
		}
		series = JSON.stringify(series);
		
		var _end = strToDate($('#form-end').val());
		_end.setDate(_end.getDate() + 1); // inclusive
		var params =
		{
			op: "change",
			tournament_id: <?php echo $tournament_id; ?>,
			parent_series: series,
			address_id: $("#form-addr_id").val(),
			fee: ($("#form-fee-unknown").attr('checked')?-1:$("#form-fee").val()),
			currency_id: $('#form-currency').val(),
			notes: $("#form-notes").val(),
			start: $('#form-start').val(),
			end: dateToStr(_end),
			langs: _langs,
			flags: _flags,
			flags_mask: _flagsMask,
		};
		
		nameControl.fillRequest(params);
		json.post("api/ops/tournament.php", params, onSuccess);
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