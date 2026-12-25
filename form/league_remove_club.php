<?php

require_once '../include/page_base.php';
require_once '../include/user.php';

initiate_session();

try
{
	if (!isset($_REQUEST['league_id']))
	{
		throw new FatalExc(get_label('Unknown [0]', get_label('league')));
	}
	$league_id = (int)$_REQUEST['league_id'];
	
	if (!isset($_REQUEST['club_id']))
	{
		throw new FatalExc(get_label('Unknown [0]', get_label('club')));
	}
	$club_id = (int)$_REQUEST['club_id'];
	
	list($league_name) = Db::record(get_label('league'), 'SELECT n.name FROM leagues l JOIN names n ON n.id = l.name_id AND (n.langs & '.$_lang.') <> 0 WHERE l.id = ?', $league_id);
	list($club_name) = Db::record(get_label('club'), 'SELECT n.name FROM clubs c JOIN names n ON n.id = c.name_id AND (n.langs & '.$_lang.') <> 0 WHERE c.id = ?', $club_id);
	
	dialog_title(get_label('Resign [0] from [1]', $club_name, $league_name));

	// The explanation goes to the managers of the other side (op remove_club in api/ops/league.php):
	// to those of the league when a manager of the club takes it out, to those of the club when a
	// manager of the league does. Whoever manages both tells nobody.
	echo '<table class="dialog_form" width="100%"><tr><td>';
	if (!is_permitted(PERMISSION_LEAGUE_MANAGER, $league_id))
	{
		echo '<p><label for="form-message">' . get_label('You can send an explanation to [0] managers', $league_name) . ':</label></p><textarea id="form-message" cols="64" rows="8"></textarea>';
	}
	else if (!is_permitted(PERMISSION_CLUB_MANAGER, $club_id))
	{
		echo '<p><label for="form-message">' . get_label('You can send an explanation to [0] managers', $club_name) . ':</label></p><textarea id="form-message" cols="64" rows="8"></textarea>';
	}
	else
	{
		echo '<p>' . get_label('[0] will be taken out of [1].', $club_name, $league_name) . '</p>';
	}
	echo '</td></tr></table>';

?>	
	<script>
	function commit(onSuccess)
	{
		json.post("api/ops/league.php",
		{
			op: "remove_club"
			, league_id: <?php echo $league_id; ?>
			, club_id: <?php echo $club_id; ?>
			, message: $("#form-message").val()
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