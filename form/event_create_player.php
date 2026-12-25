<?php

require_once '../include/session.php';
require_once '../include/security.php';

define('COLUMN_COUNT', 6);
define('MAX_ROW_COUNT', 5);
define('COLUMN_WIDTH', (100 / COLUMN_COUNT));

initiate_session();

try
{
	if (!isset($_REQUEST['event_id']))
	{
		throw new Exc(get_label('Unknown [0]', get_label('event')));
	}
	$event_id = (int)$_REQUEST['event_id'];
	
	$num = 0;
	if (isset($_REQUEST['num']))
	{
		$num = (int)$_REQUEST['num'];
	}
	
	if ($event_id > 0)
	{
		list($club_id, $tournament_id) = Db::record(get_label('event'), 'SELECT club_id, tournament_id FROM events WHERE id = ?', $event_id);
		check_permissions(PERMISSION_CLUB_REFEREE | PERMISSION_EVENT_REFEREE | PERMISSION_TOURNAMENT_REFEREE, $club_id, $event_id, $tournament_id);
	}
	
	dialog_title(get_label('New player'));
	echo '<table class="dialog_form" width="100%">';
	echo '<tr><td width="140"><label for="form-name">' . get_label('User name') . ':</label></td><td><input id="form-name"></td></tr>';
	echo '<tr><td><label for="form-email">' . get_label('Email') . ':</label></td><td><input type="email" id="form-email"></td></tr>';
	echo '</table>';
?>
	<script>
	
	function commit(onSuccess)
	{
		json.post("api/ops/event.php", 
		{
			op: 'new_player_attend'
			, event_id: <?php echo $event_id; ?>
			, name: $("#form-name").val()
			, email: $("#form-email").val()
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