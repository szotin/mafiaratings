<?php

require_once '../include/session.php';
require_once '../include/cards.php';
require_once '../include/currency.php';
require_once '../include/city.php';
require_once '../include/country.php';
require_once '../include/event.php';
require_once '../include/address.php';
require_once '../include/timespan.php';
require_once '../include/scoring.php';
require_once '../include/datetime.php';
require_once '../include/names.php';

initiate_session();

try
{
	if (isset($_REQUEST['club_id']))
	{
		dialog_title(get_label('Create [0]', get_label('event')));
		$club_id = (int)$_REQUEST['club_id'];
	}
	else
	{
		throw new Exc(get_label('Unknown [0]', get_label('club')));
	}
	
	$now = isset($_REQUEST['now']) && $_REQUEST['now'];
	
	check_permissions(PERMISSION_CLUB_MEMBER, $club_id);
	$club = $_profile->clubs[$club_id];
	
	$start = new DateTime();
	$end = new DateTime();
	$end->add(new DateInterval('P2M'));

	echo '<table class="dialog_form" width="100%">';
	// Left empty, the event is named "Games on [date]" by api/ops/event.php - each of several after its own
	// day. The field shows that name, for the date chosen, while it is empty - see defaultName() below.
	echo '<tr><td width="160" valign="top"><label for="form-name">'.get_label('Event name').':</label></td><td>';
	Names::show_control(new Names(0, get_label('event name'), NULL, 0, NULL, 'name', false));
	echo '</td></tr>';
	$month_names = array();
	for ($m = 1; $m <= 12; ++$m)
	{
		$month_names[] = get_month_name($m, $_lang, false);
	}

	// The logo, as in form/tournament_create.php: only chosen here, and uploaded by commit() once
	// the event is made - to each of them, when it is weekly.
	echo '<tr><td><label for="form-logo">' . get_label('Logo') . ':</label></td><td>';
	echo '<input type="file" id="form-logo" accept="image/*" style="display:none" onchange="logoChosen()">';
	echo '<button type="button" class="upload" onclick="$(\'#form-logo\').trigger(\'click\');">';
	echo card_new_picture('form-logo') . '</button>';
	echo '</td></tr>';
	
	$tournaments = array();
	$query = new DbQuery('SELECT t.id, n.name FROM tournaments t JOIN names n ON n.id = t.name_id AND (n.langs & '.$_lang.') <> 0 WHERE t.club_id = ? AND t.start_time <= UNIX_TIMESTAMP() AND t.start_time + t.duration > UNIX_TIMESTAMP() AND (t.flags & ' . TOURNAMENT_FLAG_LONG_TERM . ') <> 0 ORDER BY n.name', $club_id);
	while ($row = $query->next())
	{
		$tournaments[] = $row;
	}
	
	if (count($tournaments) > 0)
	{
		echo '<tr><td><label for="form-tournament">' . get_label('Tournament') . ':</label></td><td><select id="form-tournament" onchange="tournamentChange()">';
		show_option(0, 0, '');
		foreach ($tournaments as $row)
		{
			list($tid, $tname) = $row;
			show_option((int)$tid, 0, $tname);
		}
		echo '</select> <span id="form-round-span"></span></td></tr>';
	}
	else
	{
		echo '<input type="hidden" id="form-tournament" value="0"><input type="hidden" id="form-round" value="">';
	}
	
	if (!$now)
	{
		echo '<tr><td>'.get_label('Date').':</td><td>';
		echo '<label><input type="checkbox" id="form-multiple" onclick="multipleChange()"> ' . get_label('multiple events') . '</label>';
		echo '<div id="form-single_date">';
		echo '<input type="date" id="form-date" value="' . datetime_to_string($start, false) . '">';
		echo '</div><div id="form-multiple_date" style="display:none;">';
		echo '<p>' . get_label('Every') . ': ';
		$weekday_names = array(get_label('sun'), get_label('mon'), get_label('tue'), get_label('wed'), get_label('thu'), get_label('fri'), get_label('sat'));
		for ($i = 0; $i < 7; ++$i)
		{
			echo '<label><input type="checkbox" id="form-wd' . $i . '"> ' . $weekday_names[$i] . '</label> ';
		}
		echo '</p>';
		echo '<p><label for="form-date-from">' . get_label('From') . '</label> ';
		echo '<input type="date" id="form-date-from" value="' . datetime_to_string($start, false) . '" onchange="onMinDateChange()">';
		echo ' <label for="form-date-to">' . get_label('to') . '</label> ';
		echo '<input type="date" id="form-date-to" value="' . datetime_to_string($end, false) . '">';
		echo '</td></tr>';
		echo '</div></td></tr>';
		
		echo '<tr><td><label for="form-time">'.get_label('Time').':</label></td><td>';
		echo '<input type="time" id="form-time" value="18:00">';
		echo '</td></tr>';
	}
		
	echo '<tr><td><label for="form-duration">'.get_label('Duration').':</label></td><td><input value="6h" placeholder="' . get_label('eg. 3w 4d 12h') . '" id="form-duration" onkeyup="checkDuration()"></td></tr>';
		
	// Made from the list of the game days of an address it is played there, otherwise at the default address
	// of the club.
	$default_addr_id = club_default_address_id($club_id);
	$addr_id = isset($_REQUEST['address_id']) ? (int)$_REQUEST['address_id'] : 0;
	if ($addr_id <= 0)
	{
		$addr_id = $default_addr_id;
	}
	$query = new DbQuery('SELECT a.id, n.name FROM addresses a JOIN names n ON n.id = a.name_id AND (n.langs & '.$_lang.') <> 0 WHERE a.club_id = ? AND (a.flags & ' . ADDRESS_FLAG_NOT_USED . ') = 0 ORDER BY n.name', $club_id);
	echo '<tr><td><label for="form-addr_id">'.get_label('Address').':</label></td><td>';
	echo '<select id="form-addr_id" onChange="addressClick()">';
	echo '<option value="-1">' . get_label('New address') . '</option>';
	while ($row = $query->next())
	{
		show_option((int)$row[0], $addr_id, $row[1]);
	}
	echo '</select><div id="form-new_addr_div">';
//	echo '<button class="icon" onclick="mr.createAddr(' . $club_id . ')" title="' . get_label('Create [0]', get_label('address')) . '"><img src="images/create.png" border="0"></button>';
	echo '<input id="form-new_addr"> ';
	show_country_input('form-country', $club->country, 'form-city');
	echo ' ';
	show_city_input('form-city', $club->city, 'form-country');
	echo '</div>';
	show_default_address_checkbox($club_id);
	echo '</td></tr>';
	
	show_fee_row(get_label('Admission rate'), $club->fee, $club->currency_id);
	
	// The rules, the scoring and the special awards are set on the Rules tab of the preparation
	// page. A new event starts with the club's rules and scoring, and with MVP, best red and best
	// black - what this form used to offer with those three ticked. See api/ops/event.php, which
	// falls back to the club for the two it is not told, and commit() below for the awards.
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
		
	echo '<label><input type="checkbox" id="form-all_mod" checked> '.get_label('everyone can referee games.').'</label>';
	if (is_permitted(PERMISSION_ADMIN))
	{
		echo '<br><label><input type="checkbox" id="form-pin"> '.get_label('pin to the main page.').'</label>';
	}
	// Whether the games are streamed is set on the streams page of the event - see streams.php.
	// A new event starts not streamed, which is what this form used to offer unticked.
	//
	// An event of its own is played where the players have their phones on them, so this starts off.
	echo '<br><label><input type="checkbox" id="form-show-roles"> '.get_label('show the roles in the stream.').'</label>';

	echo '</table>';
	
	echo '<table class="transp" width="100%"><tr>';
	echo '<td align="right">';
	// A copied event keeps the names of the one it is copied from: the names of every event offered
	// here go to the page with the id of their set, and the new event takes that id unless its names
	// are changed - see commit().
	$query = new DbQuery(
		'SELECT e.id, n.name, e.start_time, c.timezone, e.name_id FROM events e' .
			' JOIN names n ON n.id = e.name_id AND (n.langs & '.$_lang.') <> 0' .
			' JOIN addresses a ON e.address_id = a.id' .
			' JOIN cities c ON a.city_id = c.id' .
			' WHERE e.club_id = ?' .
			' AND (e.flags & ' . (EVENT_FLAG_CANCELED | EVENT_FLAG_HIDDEN_AFTER) . ') = 0 ORDER BY e.start_time DESC LIMIT 30',
		$club_id);
	// An event named by default after its day is copied without its name, so the copy is named after its own.
	$copy_names = '';
	$delim = '';
	echo '<label for="form-copy">' . get_label('Copy event data from') . ':</label> <select id="form-copy" onChange="copyEvent()"><option value="0"></option>';
	while ($row = $query->next())
	{
		list ($copy_id, $copy_name, $copy_start, $copy_timezone, $copy_name_id) = $row;
		echo '<option value="' . $copy_id . '">';
		echo htmlspecialchars($copy_name, ENT_QUOTES) . ' (' . format_date($copy_start, $copy_timezone, true) . ')';
		echo '</option>';
		$copy_names_set = new Names($copy_name_id, get_label('event name'));
		$copy_names .= $delim . (int)$copy_id . ': { id: ' . (int)$copy_name_id . ', values: ' . $copy_names_set->to_js() .
			(is_default_event_name($copy_name_id, $copy_start, $copy_timezone) ? ', byDefault: true' : '') . ' }';
		$delim = ', ';
	}
	echo '</select>';
	echo '</td></tr></table>';
?>	
	<script>
		function setLangs(langs, prefix)
		{
			if (!isSet(prefix))
			{
				prefix = "";
			}
			
			var elem = $('#' + prefix + 'en');
			if (elem.length > 0)
			{
				elem.prop('checked', (langs & 1) != 0);
			}
			
			elem = $('#' + prefix + 'ru');
			if (elem.length > 0)
			{
				elem.prop('checked', (langs & 2) != 0);
			}
			
			elem = $('#' + prefix + 'ua');
			if (elem.length > 0)
			{
				elem.prop('checked', (langs & 4) != 0);
			}
		}

	function onMinDateChange()
	{
		$('#form-date-to').attr("min", $('#form-date-from').val());
		var f = new Date($('#form-date-from').val());
		var t = new Date($('#form-date-to').val());
		if (f > t)
		{
			$('#form-date-to').val($('#form-date-from').val());
		}
	}
	
	
	function multipleChange()
	{
		if ($('#form-multiple').attr('checked'))
		{
			$('#form-multiple_date').show();
			$('#form-single_date').hide();
		}
		else
		{
			$('#form-multiple_date').hide();
			$('#form-single_date').show();
		}
	}
	
	var roundVal = 0;
	function tournamentChange()
	{
		var tid = $("#form-tournament").val();
		var roundHtml = "";
		if (tid > 0)
		{
			roundHtml = '<select id="form-round" onchange="roundChange()">';
			roundHtml += '<option value="0"' + (roundVal == 0 ? ' selected' : '') + '><?php echo get_label('main round'); ?></option>';
			roundHtml += '<option value="1"' + (roundVal == 1 ? ' selected' : '') + '><?php echo get_label('final'); ?></option>';
			roundHtml += '<option value="2"' + (roundVal == 2 ? ' selected' : '') + '><?php echo get_label('semi-final'); ?></option>';
			roundHtml += '<option value="3"' + (roundVal == 3 ? ' selected' : '') + '><?php echo get_label('quoter-final'); ?></option>';
			roundHtml += '</select>';
		}
		else
		{
			roundHtml = '<input type="hidden" id="form-round">';
			roundVal = 0;
		}
		$("#form-round-span").html(roundHtml);
	}
	tournamentChange();
	
	function roundName()
	{
		if (roundVal == 0)
			return "<?php echo get_label('main round'); ?>";
		else if (roundVal == 1)
			return "<?php echo get_label('final'); ?>";
		else if (roundVal == 2)
			return "<?php echo get_label('semi-final'); ?>";
		else if (roundVal == 3)
			return "<?php echo get_label('quoter-final'); ?>";
		return "";
	}
	
	function roundChange()
	{
		var n = roundName();
		var n1 = $("#form-name").val();
		roundVal = $("#form-round").val();
		if (n == n1 || n1 == "")
			$("#form-name").val(roundName());
	}
	
	// The default address of the club, 0 for none: while it is chosen there is nothing to make default.
	var DEFAULT_ADDR_ID = <?php echo $default_addr_id; ?>;
	function addressClick()
	{
		if ($("#form-addr_id").val() <= 0)
		{
			$("#form-new_addr_div").show();
		}
		else
		{
			$("#form-new_addr_div").hide();
		}
		$("#form-default_addr_div").toggle($("#form-addr_id").val() != DEFAULT_ADDR_ID);
	}
	addressClick();

	// The name the event gets when the field is left empty, as api/ops/event.php makes it - "Games on [date]",
	// the date as format_date() writes it - for the date chosen, or the first of several.
	var DEFAULT_NAME = <?php echo json_encode(get_label('Games on [0]', '{date}'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG); ?>;
	var MONTH_NAMES = <?php echo json_encode($month_names, JSON_UNESCAPED_UNICODE); ?>;
	function defaultName()
	{
		var str = $('#form-multiple').prop('checked') ? $('#form-date-from').val() : $('#form-date').val();
		var d = str ? str.split('-') : null;
		if (d == null || d.length != 3)
		{
			var now = new Date();
			d = [now.getFullYear(), now.getMonth() + 1, now.getDate()];
		}
		var year = parseInt(d[0]), month = MONTH_NAMES[parseInt(d[1]) - 1], day = parseInt(d[2]);
		return DEFAULT_NAME.replace('{date}', <?php echo $_lang == LANG_ENGLISH ? "month + ' ' + day + ', ' + year" : "day + ' ' + month + ' ' + year"; ?>);
	}
	function showDefaultName()
	{
		nameControl.setPlaceholder(defaultName());
	}
	$('#form-date, #form-date-from, #form-multiple').on('change', showDefaultName);
	showDefaultName();
	
	function timeStr(val)
	{
		if (val.length < 2)
		{
			return '0' + val;
		}
		return val;
	}
	
	// The names of the events that can be copied, by event id: the id of their set and the names.
	var copyNames = { <?php echo $copy_names; ?> };
	// The names of the event copied last, while the control still holds them.
	var copiedNames = null;

	function copyEvent()
	{
		var copyId = $("#form-copy").val();
		json.get("api/get/events.php?lod=1&event_id=" + copyId, function(data)
		{
			if (isSet(data.events) && data.events.length > 0)
			{
				let e = data.events[0];

				if (isSet(copyNames[copyId]) && copyNames[copyId].byDefault)
				{
					copiedNames = null;
					nameControl.reset({ name: '' });
				}
				else if (isSet(copyNames[copyId]))
				{
					copiedNames = copyNames[copyId];
					nameControl.reset(copiedNames.values);
				}
				else
				{
					copiedNames = null;
					$("#form-name").val(e.name);
				}
				$("#form-time").val(e.start.split('T')[1]);
				if (isSet(e.tournament_id))
				{
					$("#form-tournament").val(e.tournament_id);
				}
				$("#form-duration").val(timespanToStr(e.duration));
				$("#form-addr_id").val(e.address_id);
				$("#form-fee").val(e.fee);
				$("#form-currency").val(e.currency_id);
				// The rules and the scoring are not on this form any more, so there is nothing
				// here to copy them into - the new event starts with the club's and is set up on
				// the Rules tab of its preparation.
				$("#form-notes").val(e.notes);
				setLangs(e.langs, "form-");
				addressClick();
				tournamentChange();
			}
		});
		$("#form-copy").val(0);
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
		var _addr = $("#form-addr_id").val();

		// An event is one sitting. Anything longer is a season, and a season is a long-term
		// tournament, which takes the events of the club's ordinary days instead of rounds.
		var _duration = strToTimespan($("#form-duration").val());
		if (_duration > <?php echo EVENT_MAX_DURATION; ?>)
		{
			dlg.error(<?php echo json_encode(event_too_long_message(false)); ?>);
			return;
		}

		// The awards a new event starts with - the three this form used to offer ticked. They
		// are changed on the Rules tab of its preparation from here on.
		var _flags = <?php echo EVENT_FLAG_AWARD_MVP | EVENT_FLAG_AWARD_RED | EVENT_FLAG_AWARD_BLACK; ?>;
		if ($("#form-all_mod").attr('checked')) _flags |= <?php echo EVENT_FLAG_ALL_CAN_REFEREE; ?>;
		if ($("#form-pin").attr('checked')) _flags |= <?php echo EVENT_FLAG_PINNED; ?>;
		if (!$("#form-show-roles").attr('checked')) _flags |= <?php echo EVENT_FLAG_HIDE_ROLES; ?>;

		var params =
		{
			op: "create",
			club_id: <?php echo $club_id; ?>,
			tournament_id: $("#form-tournament").val(),
			round_num: $("#form-round").val(),
			duration: _duration,
			fee: ($("#form-fee-unknown").attr('checked')?-1:$("#form-fee").val()),
			currency_id: $('#form-currency').val(),
			address_id: _addr,
			notes: $("#form-notes").val(),
			flags: _flags,
			langs: _langs,
		};

		// A copied event shares the names of the one it is copied from, unless they were changed. The
		// names themselves go too: the set may be gone by now - the event copied was renamed, and the
		// garbage collector deleted the set nothing used - and then the event is made with these.
		nameControl.fillRequest(params);
		if (copiedNames != null && nameControl.hasValues(copiedNames.values))
		{
			params['name_id'] = copiedNames.id;
		}

		if (_addr <= 0)
		{
			params['address'] = $("#form-new_addr").val();
			params['country'] = $("#form-country").val();
			params['city'] = $("#form-city").val();
		}
		if ($("#form-default_addr_div").is(":visible") && $("#form-default_addr").attr('checked'))
		{
			params['default_address'] = 1;
		}

		if ($('#form-multiple').attr('checked'))
		{
			var weekdays = 0;
			if ($("#form-wd0").attr('checked')) weekdays |= <?php echo WEEK_FLAG_SUN; ?>;
			if ($("#form-wd1").attr('checked')) weekdays |= <?php echo WEEK_FLAG_MON; ?>;
			if ($("#form-wd2").attr('checked')) weekdays |= <?php echo WEEK_FLAG_TUE; ?>;
			if ($("#form-wd3").attr('checked')) weekdays |= <?php echo WEEK_FLAG_WED; ?>;
			if ($("#form-wd4").attr('checked')) weekdays |= <?php echo WEEK_FLAG_THU; ?>;
			if ($("#form-wd5").attr('checked')) weekdays |= <?php echo WEEK_FLAG_FRI; ?>;
			if ($("#form-wd6").attr('checked')) weekdays |= <?php echo WEEK_FLAG_SAT; ?>;
			
			params['weekdays'] = weekdays;
			params['start'] = $('#form-date-from').val() + 'T' + $('#form-time').val();
			params['end'] = $('#form-date-to').val() + 'T' + $('#form-time').val();
		}
		else if ($('#form-date').length)
		{
			params['start'] = $('#form-date').val() + 'T' + $('#form-time').val();;
		}
		json.post("api/ops/event.php", params, function(obj)
		{
			// The event is made whatever happens to its logo: a logo that fails to upload is said,
			// and can be changed on the first tab of its preparation.
			var logo = document.getElementById('form-logo').files[0];
			var events = logo ? obj.events.slice() : [];
			var uploadNext = function()
			{
				if (events.length == 0)
				{
					onSuccess(obj);
					return;
				}
				json.upload('api/ops/icon.php',
				{
					op: "upload"
					, type: "<?php echo EVENT_PIC_CODE; ?>"
					, id: events.shift()
					, picture: logo
				},
				<?php echo UPLOAD_LOGO_MAX_SIZE; ?>,
				uploadNext,
				function(message) { dlg.error(message, null, null, function() { onSuccess(obj); }); return true; });
			};
			uploadNext();
		});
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
	
	function checkDuration()
	{
		$("#dlg-ok").button("option", "disabled", strToTimespan($("#form-duration").val()) <= 0);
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