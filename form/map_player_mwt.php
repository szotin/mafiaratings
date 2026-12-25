<?php

require_once '../include/session.php';
require_once '../include/user.php';
require_once '../include/security.php';

initiate_session();

try
{
	if (!isset($_REQUEST['tournament_id']))
	{
		throw new Exc(get_label('Unknown [0]', get_label('tournament')));
	}
	$tournament_id = (int)$_REQUEST['tournament_id'];
	
	if (!isset($_REQUEST['player_id']))
	{
		throw new Exc(get_label('Unknown [0]', get_label('player')));
	}
	$player_id = (int)$_REQUEST['player_id'];
	
	list($club_id, $name, $flags, $tournament_misc) = Db::record(get_label('tournament'), 'SELECT t.club_id, n.name, t.flags, t.misc FROM tournaments t JOIN names n ON n.id = t.name_id AND (n.langs & '.$_lang.') <> 0 WHERE t.id = ?', $tournament_id);
	check_permissions(PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER, $club_id, $tournament_id);
	if (is_null($tournament_misc))
	{
		throw new Exc(get_label('Players mapping is not set for the tournament.'));
	}
	$tournament_misc = json_decode($tournament_misc);
	if (!isset($tournament_misc->mwt_players))
	{
		throw new Exc(get_label('Players mapping is not set for the tournament.'));
	}
	
	$player = NULL;
	foreach ($tournament_misc->mwt_players as $p)
	{
		if ($p->id == $player_id)
		{
			$player = $p;
			break;
		}
	}
	if (is_null($player))
	{
		throw new Exc(get_label('Unknown [0]', get_label('player')));
	}
	
	dialog_title(get_label('Map mafiaratings player to [1] player [0]', $player->name, 'MWT'));
	
	echo '<table class="dialog_form" width="100%">';
	echo '<tr><td width="120"><label for="form-user">' . $player->name . ':</label></td><td>';
	show_user_input('form-user', $player->name, '', get_label('Select player.'), 'onSelect');
	echo '</td></tr>';
	echo '</table>';

?>
	<script>
	var user = null;
	function onSelect(_user)
	{
		user = _user;
	}
	
	function commit(onSuccess)
	{
		if (user != null)
		{
			json.post("api/ops/mwt.php",
			{
				op: "map_player"
				, user_id: user.id
				, player_id: <?php echo $player_id; ?>
				, tournament_id: <?php echo $tournament_id; ?>
				, mwt_name: "<?php echo $player->name; ?>"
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