<?php

require_once '../include/session.php';
require_once '../include/cards.php';
require_once '../include/city.php';
require_once '../include/country.php';
require_once '../include/timespan.php';
require_once '../include/datetime.php';
require_once '../include/security.php';
require_once '../include/picture.php';
require_once '../include/currency.php';
require_once '../include/series.php';
require_once '../include/scoring.php';

initiate_session();

try
{
	dialog_title(get_label('Create [0]', get_label('series~singular')));
	
	// A series belongs either to a league or to a club. Everything below is the same for both -
	// only the owner the defaults come from differs.
	$league_id = isset($_REQUEST['league_id']) ? (int)$_REQUEST['league_id'] : 0;
	$club_id = isset($_REQUEST['club_id']) ? (int)$_REQUEST['club_id'] : 0;
	$is_club_series = ($club_id > 0);

	if ($club_id > 0)
	{
		check_permissions(PERMISSION_CLUB_MANAGER, $club_id);
		list($owner_name, $owner_flags, $owner_langs, $default_gaining_id) = Db::record(get_label('club'), 'SELECT n.name, c.flags, c.langs, c.gaining_id FROM clubs c JOIN names n ON n.id = c.name_id AND (n.langs & '.$_lang.') <> 0 WHERE c.id = ?', $club_id);
		$owner_id = $club_id;
		$owner_is_elite = false;
	}
	else if ($league_id > 0)
	{
		check_permissions(PERMISSION_LEAGUE_MANAGER, $league_id);
		list($owner_name, $owner_flags, $owner_langs, $default_gaining_id) = Db::record(get_label('league'), 'SELECT n.name, l.flags, l.langs, l.gaining_id FROM leagues l JOIN names n ON n.id = l.name_id AND (n.langs & '.$_lang.') <> 0 WHERE l.id = ?', $league_id);
		$owner_id = $league_id;
		$owner_is_elite = ($owner_flags & LEAGUE_FLAG_GLOBAL) != 0;
	}
	else
	{
		throw new Exc(get_label('Unknown [0]', get_label('league')));
	}

	// Whose the series is to be is not said here: the page that holds this form says it, above the
	// form and in a list to choose from - see create.php.
	echo '<table class="dialog_form" width="100%">';

	echo '<tr><td width="240" valign="top"><label for="form-name">' . get_label('Series name') . ':</label></td><td>';
	Names::show_control(new Names(0, get_label('Series name'), NULL, 0, NULL, 'name', false));
	echo '</td></tr>';

	// The logo, as in form/tournament_create.php: there is no series to give it to yet, so it is
	// only chosen here - and shown - and is uploaded by commit() once the series is made. The
	// picture is the button that chooses it.
	echo '<tr><td>' . get_label('Logo') . ':</td><td>';
	echo '<input type="file" id="form-logo" accept="image/*" style="display:none" onchange="logoChosen()">';
	echo '<button type="button" class="upload" onclick="$(\'#form-logo\').trigger(\'click\');">';
	echo card_new_picture('form-logo') . '</button>';
	echo '</td></tr>';

	// The type is not a property of a series: it follows from the three rows below. Picking one
	// here fills them in with the shape such a series usually has, and changing any of them shows
	// in this list which type the series has become. A season is what a new series starts as.
	$defaults = get_series_type_defaults(SERIES_TYPE_SEASON);

	echo '<tr><td><label for="form-type">' . get_label('Type') . ':</label></td><td>';
	show_series_type_options(SERIES_TYPE_SEASON, 'onTypeChange()');
	echo '</td></tr>';

	echo '<tr><td><label for="form-max-stars">' . get_label('Maximum stars') . ':</label></td><td>';
	echo '<input type="number" style="width: 45px;" step="1" min="0" max="' . SERIES_MAX_STARS_LIMIT . '" id="form-max-stars" value="' . $defaults['max_stars'] . '" onchange="onParamChange()">';
	echo ' ' . get_label('zero if the series does not use stars.');
	echo '</td></tr>';

	echo '<tr><td><label for="form-stages">' . get_label('Stages') . ':</label></td><td>';
	echo '<select id="form-stages" onchange="onParamChange()">';
	foreach (get_series_stages_options() as $option => $option_name)
	{
		show_option($option, $defaults['stages'], $option_name);
	}
	echo '</select>';
	echo '</td></tr>';

	echo '<tr><td><label for="form-plays">' . get_label('Played in the series') . ':</label></td><td>';
	echo '<select id="form-plays" onchange="onParamChange()">';
	foreach (get_series_plays_options() as $option => $option_name)
	{
		show_option($option, $defaults['plays'], $option_name);
	}
	echo '</select>';
	echo '</td></tr>';

	$timezone = get_timezone();
	$datetime = get_datetime(time(), $timezone);
	$date = datetime_to_string($datetime, false);

	echo '<tr><td>'.get_label('Dates').':</td><td>';
	echo '<input type="date" id="form-start" value="' . $date . '" onchange="onMinDateChange()">';
	echo '  <label for="form-end">' . get_label('to') . '</label>  ';
	echo '<input type="date" id="form-end" value="' . $date . '" onchange="setSeries()">';
	echo '  ';
	echo '<label><input type="checkbox" id="form-infinite"' . ($defaults['infinite'] ? ' checked' : '') . ' onclick="onParamChange()"> ' . get_label('no dates at all - the series is eternal.') . '</label>';
	echo '</td></tr>';

	// The parent series on offer are the ones this series would run inside of, which is a question
	// about dates: a series with no dates is not asked it, and this row goes away. It sits below
	// the dates rather than above them so that what stays put does not move when it does.
	echo '<tr id="form-series-row"><td>' . get_label('Belongs to series') . ':</td><td><div id="form-series"></div></td></tr>';
	
	show_fee_row(get_label('Admission rate per player-tournament'), NULL, DEFAULT_CURRENCY);
	
	if (is_valid_lang($owner_langs))
	{
		echo '<input type="hidden" id="form-langs" value="' . $owner_langs . '">';
	}
	else
	{
		echo '<tr><td>'.get_label('Languages').':</td><td>';
		langs_checkboxes(LANG_ALL, $owner_langs, NULL, '<br>', 'form-');
		echo '</td></tr>';
	}

	// What the owner can use for a series of this type - see show_gaining_select(). Its default
	// comes first and is preselected, if it is for a season.
	echo '<tr><td><label for="form-gaining">' . get_label('Gaining system') . ':</label></td><td>';
	show_gaining_select($club_id, $league_id, (int)$default_gaining_id, SERIES_TYPE_SEASON, false);
	echo '</td></tr>';
	
	echo '<tr><td><label for="form-notes">' . get_label('Notes') . ':</label></td><td><textarea id="form-notes" cols="80" rows="4"></textarea></td></tr>';
	
	echo '<tr><td colspan="2">';
	
	// Whoever runs a series may close it to outsiders. The two below are not for everybody.
	echo '<label><input type="checkbox" id="form-private"> ' . get_label('private series. Only the people who run it may enter a tournament or a subseries into it.') . '</label>';
	if (is_permitted(PERMISSION_ADMIN))
	{
		echo '<br><label><input type="checkbox" id="form-pin"> ' . get_label('pin to the main page.') . '</label>';
	}
	if ($owner_is_elite)
	{
		echo '<br><label><input type="checkbox" id="form-elite"> ' . get_label('elite series. The tournaments with more than one star become elite tournaments and bring more rating points.') . '</label>';
	}
	echo '</td></tr>';
	
	echo '</table>';
		
?>	

	<script type="text/javascript" src="js/rater.min.js"></script>
	<script>
	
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

	function isInfinite()
	{
		return $('#form-infinite').prop('checked');
	}

	// The type of a series follows from its three properties, and this is the same derivation
	// series_type_from_params() does on the server, which is the one that counts.
	function deriveType()
	{
		if (isInfinite())
		{
			return <?php echo SERIES_TYPE_RECURRING; ?>;
		}
		if ($('#form-max-stars').val() < 1)
		{
			return <?php echo SERIES_TYPE_SERIES; ?>;
		}
		return <?php echo SERIES_TYPE_SEASON; ?>;
	}

	// Picking a type fills the three properties in with the shape such a series usually has. Any
	// of them can then be changed, which may well derive a different type - and that is the point.
	var typeDefaults = <?php echo json_encode(array(
		SERIES_TYPE_SEASON => get_series_type_defaults(SERIES_TYPE_SEASON),
		SERIES_TYPE_SERIES => get_series_type_defaults(SERIES_TYPE_SERIES),
		SERIES_TYPE_RECURRING => get_series_type_defaults(SERIES_TYPE_RECURRING))); ?>;

	function onTypeChange()
	{
		var d = typeDefaults[$('#form-type').val()];
		$('#form-infinite').prop('checked', d.infinite != 0);
		$('#form-max-stars').val(d.max_stars);
		$('#form-stages').val(d.stages);
		$('#form-plays').val(d.plays);
		onParamChange();
	}

	function onParamChange()
	{
		var infinite = isInfinite();
		// Disabled, not hidden: a control that disappears takes with it the only hint of how to
		// get it back, and the checkbox that hid it sits right there in the same row.
		$('#form-start, #form-end').prop('disabled', infinite);
		$('#form-series-row').css('display', infinite ? 'none' : '');
		$('#form-type').val(deriveType());
		// Another type may be counted by other gaining systems.
		fillGainings(deriveType());
		// setSeries() refuses to run while the series has no dates, so the list of parent series
		// has to be asked for again once it is given some.
		if (!infinite)
		{
			setSeries();
		}
	}

	var seriesList = new Object();
	function setSeries()
	{
		if (isInfinite())
		{
			return;
		}
		var _end = strToDate($('#form-end').val());
		_end.setDate(_end.getDate() + 1); // inclusive
		json.get("api/get/series.php?" + $.param(
		{
			ended_after: _end
			, started_before: '+' + strToDate($('#form-start').val())
			// Which series this one can be part of, and nothing to do with who is logged in. A club
			// series: the series of that club, the ones it has been invited to, and the series of the
			// leagues it belongs to - all three are what club_id means here. A league series: the
			// series of that league only.
			, <?php echo $is_club_series ? 'club_id' : 'league_id'; ?>: <?php echo $owner_id; ?>
			// Only the series a subseries can be part of: one where subseries are played, and not
			// one that is private to somebody else.
			, can_enter: <?php echo SERIES_FLAG_PLAYS_SERIES; ?>
			// A recurring tournament grades nothing and holds tournaments rather than subseries, so
			// there is nothing for a subseries to be worth inside one. Having no dates it overlapped
			// every window, which is why every one of them used to be on this list.
			, types: <?php echo SERIES_TYPE_FILTER_SEASON | SERIES_TYPE_FILTER_SERIES; ?>
		}),
		function(series)
		{
			var html = '<table class="dialog_form" width="100%"><tr>';
			// Seeded with the parents it already has. This object is what the save posts, so an entry
			// dropped here would quietly unlink a series nobody touched - and the filters above can
			// leave out something that was linked before they existed.
			var sl = $.extend({}, seriesList);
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
						stars: 0
					};
				}
				
				html += '<tr><td width="80" align="center"><img src="' + s.icon + '" width="48"><br><b>' + s.name + '</td>';
				
				html += '<td><label><input type="checkbox" id="form-p-' + s.id + '" onclick="seriesParticipantClick(' + s.id + ')"'
				if (sl[s.id].selected)
				{
					html += ' checked';
				}
				html += '> <?php echo get_label('participate'); ?></label></td>';
				html += '<td align="center"><div id="form-stars-' + s.id + '" class="stars"></div></td></tr>';
			}
			html += '</table>';
			$('#form-series').html(html);
			
			seriesList = sl;
			for (i = 0; i < series.series.length; ++i)
			{
				var s = series.series[i];
				if (seriesList[s.id])
				{
					$("#form-stars-" + s.id).rate(
					{
						max_value: s.max_stars,
						step_size: 1,
						initial_value: seriesList[s.id].stars,
					}).on("change", function(ev, data) { starsChanged(this, data.to); });
				}
			}
		});
	}
	onParamChange();
	
	function starsChanged(control, stars)
	{
		var seriesId = control.id.substr(control.id.lastIndexOf('-')+1);
		$("#form-p-" + seriesId).prop('checked', true);
		$("#form-f-" + seriesId).prop('disabled', false);
		seriesList[seriesId].stars = stars;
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
			$("#form-f-" + seriesId).prop('checked', false);
		}
		$("#form-f-" + seriesId).prop('disabled', d);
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
	
	function commit(onSuccess)
	{
		var _langs = mr.getLangs('form-');
		
		var _flags = 0;
		_flags |= parseInt($('#form-plays').val());
		if ($("#form-private").attr('checked')) _flags |= <?php echo SERIES_FLAG_PRIVATE; ?>;
		if ($("#form-pin").attr('checked')) _flags |= <?php echo SERIES_FLAG_PINNED; ?>;
		if ($("#form-elite").attr('checked')) _flags |= <?php echo SERIES_FLAG_ELITE; ?>;
		
		var params =
		{
			op: "create",
			league_id: <?php echo $league_id; ?>,
			club_id: <?php echo $club_id; ?>,
			// The three properties a series is made of. The type is not sent: the op derives it
			// from them, which is what keeps the two sides from ever disagreeing about it.
			max_stars: $('#form-max-stars').val(),
			stages: $('#form-stages').val(),
			infinite: isInfinite() ? 1 : 0,
			fee: ($("#form-fee-unknown").attr('checked')?-1:$("#form-fee").val()),
			currency_id: $('#form-currency').val(),
			notes: $("#form-notes").val(),
			gaining_id: $('#form-gaining').val(),
			langs: _langs,
			flags: _flags
		};

		// A series with no dates has none to send, and was offered no parent series - the ones on
		// offer are those it would run inside of, which is a question about dates.
		if (!isInfinite())
		{
			var _end = strToDate($('#form-end').val());
			_end.setDate(_end.getDate() + 1); // inclusive
			params['start'] = $('#form-start').val();
			params['end'] = dateToStr(_end);

			var series = [];
			for (const i in seriesList)
			{
				var s = seriesList[i];
				if (s.selected)
				{
					series.push({ id: s.id, stars: s.stars });
				}
			}
			params['parent_series'] = JSON.stringify(series);
		}

		nameControl.fillRequest(params);
		json.post("api/ops/series.php", params, function(obj)
		{
			// The series is made whatever happens to its logo: a logo that fails to upload is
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
				, type: "<?php echo SERIES_PIC_CODE; ?>"
				, id: obj.series_id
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