<?php

require_once '../include/session.php';
require_once '../include/user.php';
require_once '../include/datetime.php';
require_once '../include/series.php';

initiate_session();

try
{
	dialog_title(get_label('Add extra points'));

	echo '<table class="dialog_form" width="100%">';
	echo '<tr><td width="80"><label for="form-user">' . get_label('Player') . ':</label></td><td>';
	
	if (!isset($_REQUEST['series_id']))
	{
		throw new Exc(get_label('Unknown [0]', get_label('series~singular')));
	}
	
	$series_id = (int)$_REQUEST['series_id'];
	list($series_start, $series_max_stars, $series_stages) = Db::record(get_label('series~singular'), 'SELECT start_time, max_stars, stages FROM series WHERE id = ?', $series_id);
	$series_stages = series_stage_count($series_stages);
	$series_type = series_type($series_start, $series_max_stars);
	show_user_input('form-user', '', 'series=' . $series_id, get_label('Select player.'), 'onSelect');
	echo '</td></tr>';
	
	$datetime = get_datetime(time(), get_timezone());
	$time = datetime_to_string($datetime, false);
	
	echo '<tr><td><label for="form-time">' . get_label('Date').':</label></td><td><input type="date" id="form-time" value="' . $time . '"></td></tr>';
	echo '<tr><td><label for="form-reason">' . get_label('Reason').':</label></td><td><input id="form-reason"></td></tr>';
	echo '<tr><td valign="top"><label for="form-details">' . get_label('Details').':</label></td><td><textarea id="form-details" cols="93" rows="8"></textarea></td></tr>';
	echo '<tr><td><label for="form-points">' . get_label('Points') . ':</label></td><td><input type="number" style="width: 45px;" step="1" id="form-points"></td></tr>';
	
	// Extra points are not a competition of the series, so which stage they count in has to be
	// said. A series with no ladder has only one stage to say.
	if ($series_stages > 1)
	{
		echo '<tr><td><label for="form-stage">' . get_label('Stage') . ':</label></td><td>';
		echo '<select id="form-stage">';
		foreach (get_series_stages($series_type, $series_stages) as $stage => $stage_name)
		{
			show_option($stage, SERIES_STAGE_BASE, $stage_name);
		}
		echo '</select></td></tr>';
	}
	echo '</table>';

?>
	<script>
	var savedPoints = 0;
	var userId = 0;
	function onSelect(_user)
	{
		if (typeof _user.id == "number")
		{
			userId = _user.id;
			$("#form-nick").val(_user.name);
		}
		else
		{
			userId = 0;
		}
	}
	
	$("#form-reason").autocomplete(
	{ 
		source: function( request, response )
		{
			$.getJSON("api/control/series_extra_points_reason.php?term=" + $("#form-reason").val(), null, response);
		}
		, minLength: 0
	})
	.on("focus", function () { $(this).autocomplete("search", ''); }).width(400);
	
	function commit(onSuccess)
	{
		if (userId <= 0)
		{
			dlg.error("<?php echo get_label('Please enter player.'); ?>");
		}
		else if ($("#form-points").val() == 0)
		{
			dlg.error("<?php echo get_label('Please enter points.'); ?>");
		}
		else
		{
			json.post("api/ops/series.php",
			{
				op: "add_extra_points"
				, series_id: <?php echo $series_id; ?>
				, user_id: userId
				, time: $('#form-time').val()
				, reason: $("#form-reason").val()
				, details: $("#form-details").val()
				, points: $("#form-points").val()
				, stage: $('#form-stage').length ? $('#form-stage').val() : <?php echo SERIES_STAGE_BASE; ?>
			},
			onSuccess);
		}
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