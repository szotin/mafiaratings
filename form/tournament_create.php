<?php

require_once '../include/session.php';
require_once '../include/cards.php';
require_once '../include/currency.php';
require_once '../include/city.php';
require_once '../include/country.php';
require_once '../include/tournament.php';
require_once '../include/address.php';
require_once '../include/timespan.php';
require_once '../include/scoring.php';
require_once '../include/datetime.php';
require_once '../include/series.php';

initiate_session();

try
{
	dialog_title(get_label('Create [0]', get_label('tournament')));
	
	if (!isset($_REQUEST['club_id']))
	{
		throw new Exc(get_label('Unknown [0]', get_label('club')));
	}
	
	$club_id = (int)$_REQUEST['club_id'];
	check_permissions(PERMISSION_CLUB_MANAGER, $club_id);
	$club = $_profile->clubs[$club_id];
	
	echo '<table class="dialog_form" width="100%">';
	echo '<tr><td width="160" valign="top"><label for="form-name">' . get_label('Tournament name') . ':</label></td><td>';
	Names::show_control(new Names(0, get_label('tournament name'), NULL, 0, NULL, 'name', false));
	echo '</td></tr>';

	// The logo: there is no tournament to give it to yet, so it is only chosen here - and shown - and
	// is uploaded by commit() once the tournament is made. The picture is the button that chooses it.
	echo '<tr><td>' . get_label('Logo') . ':</td><td>';
	echo '<input type="file" id="form-logo" accept="image/*" style="display:none" onchange="logoChosen()">';
	echo '<button type="button" class="upload" onclick="$(\'#form-logo\').trigger(\'click\');">';
	echo card_new_picture('form-logo') . '</button>';
	echo '</td></tr>';
	

	$scoring_id = $club->scoring_id;
	$normalizer_id = $club->normalizer_id;
	if (is_null($normalizer_id))
	{
		$normalizer_id = 0;
	}
	
	echo '<tr><td>' . get_label('Series') . ':</td><td><div id="form-series"></div></td></tr>';
	
	$normalizer_id = 0; // set it to null because long term is not checked
	$normalizer_version = 0;
	list($scoring_version) = Db::record(get_label('scoring system'), 'SELECT version FROM scorings WHERE id = ?', $scoring_id);
	
	// Made from the list of the tournaments of a series it goes into that series. The series offered
	// are those running on the dates of the tournament, so a series that has not begun yet moves the
	// dates to its first day.
	$series_id = isset($_REQUEST['series_id']) ? (int)$_REQUEST['series_id'] : 0;
	$start = time();
	if ($series_id > 0)
	{
		$query = new DbQuery('SELECT start_time FROM series WHERE id = ?', $series_id);
		if (($row = $query->next()) && (int)$row[0] > $start)
		{
			$start = (int)$row[0];
		}
	}
	$datetime = get_datetime($start, $club->timezone);
	$date = datetime_to_string($datetime, false);
	
	echo '<tr><td>'.get_label('Dates').':</td><td>';
	echo '<input type="date" id="form-start" value="' . $date . '" onchange="onMinDateChange()">';
	echo '  <label for="form-end">' . get_label('to') . '</label>  ';
	echo '<input type="date" id="form-end" value="' . $date . '" onchange="datesChanged()">';
	echo '</td></tr>';
	
	$addr_id = -1;
	$scoring_options = '{}';
	$query = new DbQuery('SELECT address_id, scoring_options FROM tournaments WHERE club_id = ? ORDER BY start_time DESC LIMIT 1', $club_id);
	if ($row = $query->next())
	{
		list($addr_id, $scoring_options) = $row;
		$addr_id = (int)$addr_id;
	}
	else
	{
		$query = new DbQuery('SELECT address_id, scoring_options FROM events WHERE club_id = ? ORDER BY start_time DESC LIMIT 1', $club_id);
		if ($row = $query->next())
		{
			list($addr_id, $scoring_options) = $row;
			$addr_id = (int)$addr_id;
		}
	}
	
	// Made from the list of the tournaments of an address it is played there. Otherwise at the default
	// address of the club, and without one where the last tournament was.
	$default_addr_id = club_default_address_id($club_id);
	if (isset($_REQUEST['address_id']) && (int)$_REQUEST['address_id'] > 0)
	{
		$addr_id = (int)$_REQUEST['address_id'];
	}
	else if ($default_addr_id > 0)
	{
		$addr_id = $default_addr_id;
	}
	$query = new DbQuery('SELECT a.id, n.name FROM addresses a JOIN names n ON n.id = a.name_id AND (n.langs & '.$_lang.') <> 0 WHERE a.club_id = ? AND (a.flags & ' . ADDRESS_FLAG_NOT_USED . ') = 0 ORDER BY n.name', $club_id);
	echo '<tr><td><label for="form-addr_id">'.get_label('Address').':</label></td><td>';
	echo '<select id="form-addr_id" onChange="addressClick()">';
	show_option(-1, $addr_id, get_label('New address'));
	$selected_address = '';
	while ($row = $query->next())
	{
		if (show_option((int)$row[0], $addr_id, $row[1]))
		{
			$selected_address = $row[1];
		}
	}
	echo '</select><div id="form-new_addr_div">';
//	echo '<button class="icon" onclick="mr.createAddr(' . $club_id . ')" title="' . get_label('Create [0]', get_label('address')) . '"><img src="images/create.png" border="0"></button>';
	echo '<input id="form-new_addr" onkeyup="newAddressChange()"> ';
	show_country_input('form-country', $club->country, 'form-city');
	echo ' ';
	show_city_input('form-city', $club->city, 'form-country');
	echo '</div>';
	show_default_address_checkbox($club_id);
	echo '</td></tr>';


	show_fee_row(get_label('Admission rate'), NULL, $club->currency_id);
	
	// The rules, the scoring and the awards are set on the Rules tab of the preparation page,
	// and the number of players on its Scheme. A new tournament starts with the club's rules
	// and scoring - no normalizer, it is not a long-term one yet - and the scoring options of the
	// club's last tournament.
	$rules_code = upgrade_rules_code($club->rules_code);

	if (is_valid_lang($club->langs))
	{
		echo '<input type="hidden" id="form-langs" value="' . $club->langs . '">';
	}
	else
	{
		echo '<tr><td>'.get_label('Languages').':</td><td>';
		langs_checkboxes(LANG_ALL, $club->langs, NULL, '<br>', 'form-');
		echo '</td></tr>';
	}
	
	echo '<tr><td><label for="form-notes">'.get_label('Notes').':</label></td><td><textarea id="form-notes" cols="80" rows="4"></textarea></td></tr>';
	
	echo '<tr><td colspan="2">';
	// A tournament that runs for longer than one sitting is a season: it is played on the ordinary
	// days of the club, not in rounds. Which is why this is ticked by itself for a tournament of
	// more than EVENT_MAX_DURATION - see defaultLongTerm() below - and why it is the first thing
	// here: everything else about the tournament follows from it.
	echo '<label><input type="checkbox" id="form-long_term" onclick="longTermClick()"> ' . get_label('long term tournament. Like a seasonal club championship.') . '</label><br>';
	if (is_permitted(PERMISSION_ADMIN))
	{
		echo '<label><input type="checkbox" id="form-pin"> ' . get_label('pin to the main page.') . '</label><br>';
	}
	echo '<label><input type="checkbox" id="form-hide"> ' . get_label('hide from the main page.') . '</label><br>';
	echo '</td></tr>';
	
	echo '</table>';
	
?>	

	<script type="text/javascript" src="js/rater.min.js"></script>
	<script>
	
	var seriesList = new Object();
	function setSeries()
	{
		var _end = strToDate($('#form-end').val());
		_end.setDate(_end.getDate() + 1); // inclusive
		json.get("api/get/series.php?" + $.param(
		{
			ended_after: '+' + strToDate($('#form-start').val())
			, started_before: _end
			, club_id: <?php echo $club_id; ?>
			// Only the series this tournament can be part of: one where tournaments are played,
			// and not one that is private to somebody else.
			, can_enter: <?php echo SERIES_FLAG_PLAYS_TOURNAMENTS; ?>
			, page_size: 0
		}),
		function(series)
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
						selected: (s.id == <?php echo $series_id; ?>),
						stars: 0,
						stage: <?php echo SERIES_STAGE_BASE; ?>
					};
				}
				
				// Not every series rates its tournaments, and not every series is a ladder. A
				// series that does neither asks nothing beyond whether the tournament is in it.
				//
				// The ladder is the shape of the competition, so only a manager of the series is
				// shown it. For anybody else the tournament lands on the base stage, and the op
				// ignores a stage sent by them anyway.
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
		});
	}
	// Long-term is offered by the dates: a tournament longer than one sitting is a season. Once
	// somebody has said so themselves, the dates stop having an opinion about it.
	var longTermSet = false;
	function longTermClick()
	{
		longTermSet = true;
	}

	function defaultLongTerm()
	{
		if (longTermSet)
		{
			return;
		}
		var _start = strToDate($('#form-start').val());
		var _end = strToDate($('#form-end').val());
		_end.setDate(_end.getDate() + 1); // inclusive
		$('#form-long_term').prop('checked', _end.getTime() - _start.getTime() > <?php echo EVENT_MAX_DURATION; ?> * 1000);
	}

	function datesChanged()
	{
		defaultLongTerm();
		setSeries();
	}
	datesChanged();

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
		datesChanged();
	}
	
	// The default address of the club, 0 for none: while it is chosen there is nothing to make default.
	var DEFAULT_ADDR_ID = <?php echo $default_addr_id; ?>;
	var oldAddressValue = "<?php echo $selected_address; ?>";
	function newAddressChange()
	{
		var text = $("#form-new_addr").val();
		if ($("#form-name").val() == oldAddressValue)
		{
			$("#form-name").val(text);
		}
		oldAddressValue = text;
	}
	
	function addressClick()
	{
		var text = '';
		if ($("#form-addr_id").val() <= 0)
		{
			$("#form-new_addr_div").show();
		}
		else
		{
			$("#form-new_addr_div").hide();
			text = $("#form-addr_id option:selected").text();
		}
		$("#form-default_addr_div").toggle($("#form-addr_id").val() != DEFAULT_ADDR_ID);
		
		if ($("#form-name").val() == oldAddressValue)
		{
			$("#form-name").val(text);
		}
		oldAddressValue = text;
	}
	addressClick();
	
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
	
	function logoChosen()
	{
		var file = document.getElementById('form-logo').files[0];
		if (file && window.URL)
		{
			// The picture chosen takes the place of the initials, in the row of the form and
			// in the summary beside it - see wizardLogo() in include/details_tab.php.
			wizardLogo(URL.createObjectURL(file));
		}
	}

	function commit(onSuccess)
	{
		var _langs = mr.getLangs('form-');
		var _addr = $("#form-addr_id").val();
		
		// What a new tournament starts with of what is set elsewhere now: MVP, best red and best
		// black, the roles shown in the stream, and anybody may register.
		var _flags = <?php echo TOURNAMENT_FLAG_AWARD_MVP | TOURNAMENT_FLAG_AWARD_RED | TOURNAMENT_FLAG_AWARD_BLACK; ?>;
		if ($("#form-long_term").attr('checked')) _flags |= <?php echo TOURNAMENT_FLAG_LONG_TERM; ?>;
		if ($("#form-pin").length > 0 && $("#form-pin").attr('checked')) _flags |= <?php echo TOURNAMENT_FLAG_PINNED; ?>;
		if ($("#form-hide").attr('checked')) _flags |= <?php echo TOURNAMENT_FLAG_HIDE_FROM_MAIN_PAGE; ?>;
		
		var _end = strToDate($('#form-end').val());
		_end.setDate(_end.getDate() + 1); // inclusive
		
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
		
		var params =
		{
			op: "create",
			club_id: <?php echo $club_id; ?>,
			parent_series: series,
			fee: ($("#form-fee-unknown").attr('checked')?-1:$("#form-fee").val()),
			currency_id: $('#form-currency').val(),
			address_id: _addr,
			scoring_id: <?php echo (int)$scoring_id; ?>,
			scoring_version: <?php echo (int)$scoring_version; ?>,
			scoring_options: <?php echo json_encode($scoring_options); ?>,
			normalizer_id: 0,
			notes: $("#form-notes").val(),
			start: $('#form-start').val(),
			end: dateToStr(_end),
			langs: _langs,
			flags: _flags,
			rules_code: <?php echo json_encode($rules_code); ?>,
		};
		
		if (_addr > 0)
		{
			params['address_id'] = _addr;
		}
		else
		{
			params['address'] = $("#form-new_addr").val();
			params['country'] = $("#form-country").val();
			params['city'] = $("#form-city").val();
		}
		if ($("#form-default_addr_div").is(":visible") && $("#form-default_addr").attr('checked'))
		{
			params['default_address'] = 1;
		}

		nameControl.fillRequest(params);
		json.post("api/ops/tournament.php", params, function(obj)
		{
			// The tournament is made whatever happens to its logo: a logo that fails to upload is
			// said, and can be changed on the first tab of its preparation.
			var logo = document.getElementById('form-logo').files[0];
			if (!logo)
			{
				onSuccess(obj);
				return;
			}
			json.upload('api/ops/icon.php',
			{
				op: "upload"
				, type: "<?php echo TOURNAMENT_PIC_CODE; ?>"
				, id: obj.tournament_id
				, picture: logo
			},
			<?php echo UPLOAD_LOGO_MAX_SIZE; ?>,
			function() { onSuccess(obj); },
			function(message) { dlg.error(message, null, null, function() { onSuccess(obj); }); return true; });
		});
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