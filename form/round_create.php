<?php

require_once '../include/session.php';
require_once '../include/city.php';
require_once '../include/country.php';
require_once '../include/event.php';
require_once '../include/timespan.php';
require_once '../include/scoring.php';
require_once '../include/datetime.php';
require_once '../include/names.php';

initiate_session();

try
{
	if (!isset($_REQUEST['tournament_id']))
	{
		throw new Exc(get_label('Unknown [0]', get_label('tournament')));
	}
	
	$now = isset($_REQUEST['now']) && $_REQUEST['now'];
	
	dialog_title(get_label('Create [0]', get_label('tournament round')));
	$tournament_id = (int)$_REQUEST['tournament_id'];
	list($club_id, $addr_id, $rules_code, $langs, $scoring_id, $scoring_version, $scoring_options, $country, $city, $tournament_flags) = 
		Db::record(get_label('tournament'), 'SELECT t.club_id, t.address_id, t.rules, t.langs, t.scoring_id, t.scoring_version, t.scoring_options, c.id, c.country_id, t.flags' .
		' FROM tournaments t' .
		' JOIN addresses a ON a.id = t.address_id' .
		' JOIN cities c ON c.id = a.city_id' .
		' WHERE t.id = ?', $tournament_id);
	$addr_id = (int)$addr_id;
	
	check_permissions(PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER, $club_id, $tournament_id);
	
	$start = new DateTime();
	$duration = 6 * 3600;

	echo '<table class="dialog_form" width="100%">';
	
	echo '<tr><td width="160"><label for="form-round">'.get_label('Round type').':</label></td><td><select id="form-round" onchange="roundChange()">';
	show_option(0, 0, get_label('main round'));
	show_option(1, 0, get_label('final'));
	show_option(2, 0, get_label('semi-final'));
	show_option(3, 0, get_label('quoter-final'));
	echo '</select></td></tr>';
	
	if (!$now)
	{
		echo '<tr><td><label for="form-date">'.get_label('Date').':</label></td><td>';
		echo '<input type="date" id="form-date" value="' . datetime_to_string($start, false) . '">';
		echo '</td></tr>';
			
		echo '<tr><td><label for="form-time">'.get_label('Time').':</label></td><td>';
		echo '<input type="time" id="form-time" value="18:00">';
		echo '</td></tr>';
	}
		
	echo '<tr><td><label for="form-duration">'.get_label('Duration').':</label></td><td><input value="' . timespan_to_string($duration) . '" placeholder="' . get_label('eg. 3w 4d 12h') . '" id="form-duration" onkeyup="checkDuration()"></td></tr>';
	
	echo '<tr><td valign="top"><label for="form-name">'.get_label('Round name').':</label></td><td>';
	Names::show_control(new Names(-1, get_label('event name'), NULL, 0, NULL, get_label('main round'), false));
	echo '</td></tr>';
	
	// A round is played by the rules of its tournament and scored by its scoring - see the create
	// op in api/ops/event.php, which takes both off the tournament. The scoring options are the
	// round's own and are set on the Rules tab of its preparation, as the awards are.

	$query = new DbQuery('SELECT a.id, n.name FROM addresses a JOIN names n ON n.id = a.name_id AND (n.langs & '.$_lang.') <> 0 WHERE a.club_id = ? AND (a.flags & ' . ADDRESS_FLAG_NOT_USED . ') = 0 ORDER BY n.name', $club_id);
	echo '<tr><td><label for="form-addr_id">'.get_label('Address').':</label></td><td>';
	echo '<select id="form-addr_id" onChange="addressClick()">';
	echo '<option value="-1">' . get_label('New address') . '</option>';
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
	show_country_input('form-country', $country, 'form-city');
	echo ' ';
	show_city_input('form-city', $city, 'form-country');
	echo '</span></td></tr>';
	
	if (is_valid_lang($langs))
	{
		echo '<input type="hidden" id="form-langs" value="' . $langs . '">';
	}
	else
	{
		echo '<tr><td>'.get_label('Languages').':</td><td>';
		langs_checkboxes($langs, $langs, NULL, '<br>', 'form-');
		echo '</td></tr>';
	}
		
	echo '<tr><td><label for="form-notes">'.get_label('Notes').':</label></td><td><textarea id="form-notes" cols="80" rows="4"></textarea></td></tr>';
		
	echo '<tr><td colspan="2">';
		
	echo '<label><input type="checkbox" id="form-all_mod" checked> '.get_label('everyone can referee games.') . '</label>';
	// Whether the games are streamed is set on the streams page of the round - see streams.php.
	// It still starts out the way its tournament stands, which commit() below sees to.
	//
	// The roles start out the way the tournament stands too, and can be set apart afterwards.
	echo '<br><label><input type="checkbox" id="form-show-roles"';
	if (($tournament_flags & TOURNAMENT_FLAG_HIDE_ROLES) == 0)
	{
		echo ' checked';
	}
	echo '> '.get_label('show the roles in the stream.') . '</label>';
	echo '</td></tr>';
	
	echo '</table>';
?>	
	<script>
	var old_address_value = "<?php echo $selected_address; ?>";
	function newAddressChange()
	{
		var text = $("#form-new_addr").val();
		if ($("#form-name").val() == old_address_value)
		{
			$("#form-name").val(text);
		}
		old_address_value = text;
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
		
		if ($("#form-name").val() == old_address_value)
		{
			$("#form-name").val(text);
		}
		old_address_value = text;
	}
	addressClick();
	
	function timeStr(val)
	{
		if (val.length < 2)
		{
			return '0' + val;
		}
		return val;
	}
	
	var roundVal = 0;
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
	
	function commit(onSuccess)
	{
		var _langs = mr.getLangs('form-');
		var _addr = $("#form-addr_id").val();

		// A round is one sitting, the same as an event of its own. A tournament played over more
		// days than that has a round for each of them - that is what rounds are for.
		var _duration = strToTimespan($("#form-duration").val());
		if (_duration > <?php echo EVENT_MAX_DURATION; ?>)
		{
			dlg.error(<?php echo json_encode(event_too_long_message(true)); ?>);
			return;
		}

		var _flags = 0;
		if ($("#form-all_mod").attr('checked')) _flags |= <?php echo EVENT_FLAG_ALL_CAN_REFEREE; ?>;
		if (!$("#form-show-roles").attr('checked')) _flags |= <?php echo EVENT_FLAG_HIDE_ROLES; ?>;
		
		var params =
		{
			op: "create"
			, club_id: <?php echo $club_id; ?>
			, tournament_id: <?php echo $tournament_id; ?>
			, round_num: $("#form-round").val()
			, duration: _duration
			, address_id: _addr
			, notes: $("#form-notes").val()
			, flags: _flags
			, langs: _langs
		};
		
		if (_addr <= 0)
		{
			params['address'] = $("#form-new_addr").val();
			params['country'] = $("#form-country").val();
			params['city'] = $("#form-city").val();
		}
		
		nameControl.fillRequest(params);
		if ($('#form-date').length)
			params['start'] = $('#form-date').val() + 'T' + timeStr($('#form-time').val());
		json.post("api/ops/event.php", params, onSuccess);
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