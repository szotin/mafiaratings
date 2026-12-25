<?php

require_once '../include/session.php';
require_once '../include/user.php';
require_once '../include/security.php';
require_once '../include/city.php';
require_once '../include/tournament.php';

initiate_session();

try
{
	$user_id = 0;
	if (!is_null($_profile) && isset($_REQUEST['self']) && $_REQUEST['self'])
	{
		$user_id = $_profile->user_id;
	}
	else if (isset($_REQUEST['user_id']))
	{
		$user_id = (int)$_REQUEST['user_id'];
	}
	
	// Note that PERMISSION_OWNER is allowed for tournaments only
	// If we need to implement is for events and clubs in the future - we need to implement manager acceptance, as it is done for the tournaments. 
	$club_id = 0;
	if (isset($_REQUEST['event_id']))
	{
		$event_id = (int)$_REQUEST['event_id'];
		list($club_id, $tour_id, $name) = Db::record(get_label('event'), 'SELECT e.club_id, e.tournament_id, n.name FROM events e JOIN names n ON n.id = e.name_id AND (n.langs & '.$_lang.') <> 0 WHERE e.id = ?', $event_id);
		check_permissions(PERMISSION_CLUB_MANAGER | PERMISSION_EVENT_MANAGER | PERMISSION_TOURNAMENT_MANAGER, $club_id, $event_id, $tour_id);
	}
	else if (isset($_REQUEST['tournament_id']))
	{
		$tournament_id = (int)$_REQUEST['tournament_id'];
		list($club_id, $name, $team_size) = Db::record(get_label('tournament'), 'SELECT t.club_id, n.name, t.team_size FROM tournaments t JOIN names n ON n.id = t.name_id AND (n.langs & '.$_lang.') <> 0 WHERE t.id = ?', $tournament_id);
		check_permissions(PERMISSION_OWNER | PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER, $user_id, $club_id, $tournament_id);
	}
	else if (isset($_REQUEST['club_id']))
	{
		$club_id = (int)$_REQUEST['club_id'];
		check_permissions(PERMISSION_CLUB_MANAGER, $club_id);
	}
	
	if (isset($_profile->clubs[$club_id]))
	{
		$club_name = $_profile->clubs[$club_id]->name;
	}
	else
	{
		list($club_name) = Db::record(get_label('club'), 'SELECT n.name FROM clubs c JOIN names n ON n.id = c.name_id AND (n.langs & '.$_lang.') <> 0 WHERE c.id = ?', $club_id);
	}

	if (isset($event_id) || isset($tournament_id))
	{
		dialog_title(get_label('Add new participant to [0]', $name));
	}
	else 
	{
		dialog_title(get_label('Add new member to [0]', $club_name));
	}
	
	echo '<table class="dialog_form" width="100%">';
	if ($user_id <= 0)
	{
		echo '<tr><td width="120"><label for="form-user">' . get_label('Player') . ':</label></td><td>';
		show_user_input('form-user', '', '', get_label('Select player.'), 'onSelect');
		echo '</td></tr>';
	}
	if (isset($tournament_id))
	{
		$city_name = '';
		if ($user_id > 0)
		{
			list ($city_name) = Db::record(get_label('user'), 
				'SELECT nc.name FROM users u'.
				' JOIN cities c ON c.id = u.city_id' .
				' JOIN names nc ON nc.id = c.name_id AND (nc.langs & '.$_lang.') <> 0'.
				' WHERE u.id = ?', $user_id);
		}
		
		echo '<tr><td><label for="form-city">' . get_label('City') . ':</label></td><td>';
		show_city_input('form-city', $city_name, -1, 'onCitySelect');
		echo '</tr>';
		
		if ($team_size > 1)
		{
			echo '<tr><td><label for="form-team">' . get_label('Team') . ':</label></td><td>';
			
			echo '<input type="text" id="form-team" placeholder="' . get_label('Select team') . '" title="Select player\'s team in the tournament."/>';
			$url = 'api/control/team.php?tournament_id=' . $tournament_id . '&term=';
?>
			<script>
			$("#form-team").autocomplete(
			{ 
				source: function(request, response)
				{
					$.getJSON("<?php echo $url; ?>" + $("#form-team").val(), null, response);
				},
				minLength: 0
			})
			.on("focus", function () { $(this).autocomplete("search", ''); });
			</script>
<?php
			
			echo '</td></tr>';
		}
	}
	
	$default_flags = isset($_REQUEST['flags']) ? (int)$_REQUEST['flags'] : USER_PERM_PLAYER;
	// The row of the table of players or of referees the person goes on, when the dialog is opened
	// from an empty row of the preparation of a tournament - see tournament_reg_places().
	$player_slot = isset($_REQUEST['player_slot']) ? (int)$_REQUEST['player_slot'] : 0;
	$referee_slot = isset($_REQUEST['referee_slot']) ? (int)$_REQUEST['referee_slot'] : 0;
	$referee_roles = isset($tournament_id) && is_permitted(PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER, $club_id, $tournament_id);
	// A player applying for a tournament by themselves asks to play or to referee; the rest is the
	// organizers' to give - see add_registration in api/ops/tournament.php.
	$applying = isset($tournament_id) && !$referee_roles;
	echo '<tr><td colspan="2">';
	if (!$applying)
	{
		echo '<label><input type="checkbox" id="form-manager"' . (($default_flags & USER_PERM_MANAGER) ? ' checked' : '') . '> '.get_label('Manager') . '</label><br>';
	}
	echo '<label><input type="checkbox" id="form-referee"' . (($default_flags & USER_PERM_REFEREE) ? ' checked' : '') . '> '.get_label('Referee') . '</label>';
	if ($referee_roles)
	{
		show_tournament_referee_roles_input(0);
	}
	echo '<br><label><input type="checkbox" id="form-player"' . (($default_flags & USER_PERM_PLAYER) ? ' checked' : '') . '> '.get_label('Player') . '</label>';
	if ((isset($event_id) || isset($tournament_id)) && !$applying)
	{
		echo '<br><label><input type="checkbox" id="form-exhibition"> '.get_label('Exhibition player') . '</label>';
	}
	if (isset($tournament_id) && !$applying)
	{
		// Shown in the tournament standings, but this tournament does not count for them in any
		// series. The same box the registration is edited with - see registration_edit.php.
		echo '<br><label><input type="checkbox" id="form-substitute"> '.get_label('Substitute') . '</label>';
	}
	echo '</td></tr>';
	
	echo '</table>';

?>
	<script>
	var userId = <?php echo $user_id; ?>;
	var cityId = 0;
	function onSelect(_user)
	{
		userId = _user.id;
		$("#form-city").val('');
		if (userId > 0)
		{
			json.get("api/get/players.php?" + $.param({ user_id: userId }), 
				function (data)
				{
					if (isArray(data.players) && data.players.length > 0 && isSet(data.players[0].city_id))
					{
						$("#form-city").val(data.players[0].city);
					}
					else
					{
						$("#form-city").val('');
					}
					onCitySelect({id:0})
				});				
		}
	}
	
	function onCitySelect(_city)
	{
		console.log(_city);
		cityId = _city.id;
	}
	
	function commit(onSuccess)
	{
		var flags = 0;
		if ($("#form-manager").attr("checked")) flags |= <?php echo USER_PERM_MANAGER; ?>;
		if ($("#form-referee").attr("checked")) flags |= <?php echo USER_PERM_REFEREE; ?>;
		if ($("#form-player").attr("checked")) flags |= <?php echo USER_PERM_PLAYER; ?>;
		
		if (userId <= 0)
		{
			dlg.error("<?php echo get_label('Unknown [0]', get_label('player')); ?>");
			return;
		}
<?php
		
	if (isset($event_id))
	{
?>
		json.post("api/ops/event.php",
		{
			op: "add_registration"
			, user_id: userId
			, event_id: <?php echo $event_id; ?>
			, access_flags: flags
			, exhibition: ($("#form-exhibition").attr("checked") ? 1 : 0)
		}, onSuccess);
<?php
	}
	else if (isset($tournament_id))
	{
		if ($team_size > 1)
		{
?>
			json.post("api/ops/tournament.php",
			{
				op: "add_registration"
				, user_id: userId
				, city_id: cityId
				, tournament_id: <?php echo $tournament_id; ?>
				, team: $('#form-team').val()
				, access_flags: flags
				, exhibition: ($("#form-exhibition").attr("checked") ? 1 : 0)
				, substitute: ($("#form-substitute").attr("checked") ? 1 : 0)
				, player_slot: <?php echo $player_slot; ?>
				, referee_slot: <?php echo $referee_slot; ?>
				<?php echo tournament_referee_roles_params($referee_roles); ?>

			}, onSuccess);
<?php
		}
		else
		{
?>
			json.post("api/ops/tournament.php",
			{
				op: "add_registration"
				, user_id: userId
				, city_id: cityId
				, tournament_id: <?php echo $tournament_id; ?>
				, access_flags: flags
				, exhibition: ($("#form-exhibition").attr("checked") ? 1 : 0)
				, substitute: ($("#form-substitute").attr("checked") ? 1 : 0)
				, player_slot: <?php echo $player_slot; ?>
				, referee_slot: <?php echo $referee_slot; ?>
				<?php echo tournament_referee_roles_params($referee_roles); ?>

			}, onSuccess);
<?php
		}
	}
	else
	{
?>
		json.post("api/ops/club.php",
		{
			op: "add_member"
			, user_id: userId
			, club_id: <?php echo $club_id; ?>
			, access_flags: flags
		}, onSuccess);
<?php
	}
?>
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