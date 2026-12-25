<?php

require_once '../include/session.php';
require_once '../include/user.php';
require_once '../include/security.php';
require_once '../include/city.php';
require_once '../include/image.php';
require_once '../include/picture.php';
require_once '../include/cards.php';
require_once '../include/tournament.php';

initiate_session();

try
{
	$user_id = 0;
	if (!is_null($_profile) && isset($_REQUEST['self']) && $_REQUEST['self'])
	{
		$user_id = $_profile->user_id;
		$user_name = $_profile->user_name;
	}
	else if (isset($_REQUEST['user_id']))
	{
		$user_id = (int)$_REQUEST['user_id'];
		list ($user_name) = Db::record(get_label('user'), 'SELECT n.name FROM users u JOIN names n ON n.id = u.name_id AND (n.langs & '.$_lang.') <> 0 WHERE u.id = ?', $user_id);
	}
	
	if (!isset($_REQUEST['tournament_id']))
	{
		throw new Exc(get_label('Unknown [0]', get_label('tournament')));
	}
	$tournament_id = (int)$_REQUEST['tournament_id'];
	list($club_id, $name, $team_size) = Db::record(get_label('tournament'), 'SELECT t.club_id, n.name, t.team_size FROM tournaments t JOIN names n ON n.id = t.name_id AND (n.langs & '.$_lang.') <> 0 WHERE t.id = ?', $tournament_id);
	check_permissions(PERMISSION_OWNER | PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER, $user_id, $club_id, $tournament_id);
	
	
	list ($city_id, $city_name, $team_id, $team_name, $flags, $reg_icon) = Db::record(get_label('registration'), 
		'SELECT r.city_id, n.name, r.team_id, t.name, r.flags, r.icon'.
		' FROM tournament_regs r'.
		' JOIN cities c ON c.id = r.city_id' .
		' JOIN names n ON n.id = c.name_id AND (n.langs & '.$_lang.') <> 0'.
		' LEFT OUTER JOIN tournament_teams t ON t.id = r.team_id'.
		' WHERE r.user_id = ? AND r.tournament_id = ?', $user_id, $tournament_id);

	dialog_title(get_label('Edit [0] registration for [1]', $name, $user_name));
	
	echo '<table class="dialog_form" width="100%">';
	// The photo the player wears in this tournament is a row like the rest: the picture is the button
	// that opens the set of them - form/icon.php, the dialog that was a separate entry of the menu of
	// a registration. It shows what the player actually wears here, the way the tables of the
	// preparation draw them: the tournament's own photo, or else the club's, or else the account's.
	// Unlike the logo rows, where the button shows only a picture of the object's own, a player
	// without a photo for the tournament would otherwise be initials here and a face in the table
	// behind the dialog. Whether it is a photo for the tournament or the one the player falls back to
	// is seen in the dialog of pictures, where it is or is not among them. The photo is the
	// organisers' to choose - include/icon.php lets only them -, so a player editing their own
	// registration does not get the row.
	if (is_permitted(PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER, $club_id, $tournament_id))
	{
		list($user_icon, $club_reg_icon) = Db::record(get_label('user'),
			'SELECT u.icon, cr.icon FROM users u LEFT OUTER JOIN club_regs cr ON cr.user_id = u.id AND cr.club_id = ? WHERE u.id = ?', $club_id, $user_id);
		$reg_pic = new Picture(USER_TOURNAMENT_PICTURE,
			new Picture(USER_CLUB_PICTURE,
			new Picture(USER_PICTURE)));
		$reg_pic->set($user_id, $user_name, 0, $reg_icon, 't' . $tournament_id)->
			set($user_id, $user_name, 0, $club_reg_icon, 'c' . $club_id)->
			set($user_id, $user_name, 0, $user_icon);
		echo '<tr><td>' . get_label('Photo') . ':</td><td>';
		start_change_icon_button(USER_TOURNAMENT_PIC_CODE, $user_id, $tournament_id);
		echo card_picture($reg_pic, $user_name, ICONS_DIR);
		end_change_icon_button();
		echo '</td></tr>';
	}

	echo '<tr><td><label for="form-city">' . get_label('City') . ':</label></td><td>';
	show_city_input('form-city', $city_name, -1, 'onCitySelect');
	echo '</td></tr>';
	
	if ($team_size > 1)
	{
		echo '<tr><td><label for="form-team">' . get_label('Team') . ':</label></td><td>';
		
		echo '<input type="text" id="form-team" value="' . $team_name . '" placeholder="' . get_label('Select team') . '" title="Select player\'s team in the tournament."/>';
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
	else
	{
		echo '<input id="form-team" type="hidden" value="">';
	}
	
	// A player editing their own registration sees only the roles they have, to give them up - the
	// API does not let them take one (see edit_registration in api/ops/tournament.php). A role not
	// shown is sent as not had, which it is not.
	$manager = is_permitted(PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER, $club_id, $tournament_id);
	$roles = array();
	if ($manager)
	{
		$roles[] = '<label><input type="checkbox" id="form-manager"' . (($flags & USER_PERM_MANAGER) ? ' checked' : '') . '> '.get_label('Manager') . '</label>';
	}
	if ($manager || ($flags & USER_PERM_REFEREE))
	{
		$roles[] = '<label><input type="checkbox" id="form-referee"' . (($flags & USER_PERM_REFEREE) ? ' checked' : '') . '> '.get_label('Referee') . '</label>';
	}
	if ($manager || ($flags & USER_PERM_PLAYER))
	{
		$roles[] = '<label><input type="checkbox" id="form-player"' . (($flags & USER_PERM_PLAYER) ? ' checked' : '') . '> '.get_label('Player') . '</label>';
	}
	echo '<tr><td colspan="2">';
	foreach ($roles as $i => $role)
	{
		echo ($i > 0 ? '<br>' : '') . $role;
		if ($manager && $i == 1)
		{
			// The chief referee and the video referee, under the referee.
			show_tournament_referee_roles_input($flags);
		}
	}
	if ($manager)
	{
		echo '<br><label><input type="checkbox" id="form-exhibition"' . (($flags & USER_FLAG_EXHIBITION_PLAYER) ? ' checked' : '') . '> '.get_label('Exhibition player') . '</label>';
		// Shown in the tournament standings, but this tournament does not count for them in any series.
		echo '<br><label><input type="checkbox" id="form-substitute"' . (($flags & USER_FLAG_SUBSTITUTE) ? ' checked' : '') . '> '.get_label('Substitute') . '</label>';
	}
	echo '</td></tr>';

	echo '</table>';

?>
	<script>
	var cityId = <?php echo $city_id; ?>;
	function onCitySelect(_city)
	{
		cityId = _city.id;
	}

	function commit(onSuccess)
	{
		var flags = 0;
		if ($("#form-manager").attr("checked")) flags |= <?php echo USER_PERM_MANAGER; ?>;
		if ($("#form-referee").attr("checked")) flags |= <?php echo USER_PERM_REFEREE; ?>;
		if ($("#form-player").attr("checked")) flags |= <?php echo USER_PERM_PLAYER; ?>;

		json.post("api/ops/tournament.php",
		{
			op: "edit_registration"
			, user_id: <?php echo $user_id; ?>
			, tournament_id: <?php echo $tournament_id; ?>
			, city_id: cityId
			, team: $('#form-team').val()
			, access_flags: flags
			, exhibition: ($("#form-exhibition").attr("checked") ? 1 : 0)
			, substitute: ($("#form-substitute").attr("checked") ? 1 : 0)
			<?php echo tournament_referee_roles_params($manager); ?>

		}, onSuccess);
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