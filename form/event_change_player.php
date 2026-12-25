<?php

require_once '../include/session.php';
require_once '../include/event.php';
require_once '../include/user.php';

initiate_session();

try
{
	dialog_title(get_label('Replace player'));

	if (!isset($_REQUEST['event_id']))
	{
		throw new Exc(get_label('Unknown [0]', get_label('event')));
	}
	$event_id = (int)$_REQUEST['event_id'];
	
	if (!isset($_REQUEST['user_id']))
	{
		throw new Exc(get_label('Unknown [0]', get_label('user')));
	}
	$user_id = (int)$_REQUEST['user_id'];
	
	list ($event_name, $event_flags, $event_icon, $tour_id, $tour_name, $tour_flags, $tour_icon, $club_id, $club_name, $club_flags, $club_icon) = 
		Db::record(get_label('event'), 'SELECT ne.name, e.flags, e.icon, t.id, nt.name, t.flags, t.icon, c.id, nc.name, c.flags, c.icon FROM events e JOIN names ne ON ne.id = e.name_id AND (ne.langs & '.$_lang.') <> 0 JOIN clubs c ON c.id = e.club_id JOIN names nc ON nc.id = c.name_id AND (nc.langs & '.$_lang.') <> 0 LEFT OUTER JOIN tournaments t ON t.id = e.tournament_id LEFT OUTER JOIN names nt ON nt.id = t.name_id AND (nt.langs & '.$_lang.') <> 0 WHERE e.id = ?', $event_id);
	if ($user_id > 0)
	{
		list ($user_name, $user_icon) = Db::record(get_label('user'), 
			'SELECT nu.name, u.icon'.
			' FROM users u'.
			' JOIN names nu ON nu.id = u.name_id AND (nu.langs & '.$_lang.') <> 0'.
			' WHERE u.id = ?', $user_id);
	}
	else
	{
		$user_name = '';
	}
	check_permissions(PERMISSION_CLUB_MANAGER | PERMISSION_EVENT_MANAGER | PERMISSION_TOURNAMENT_MANAGER, $club_id, $event_id, $tour_id);
	
	if (isset($_REQUEST['nick']))
	{
		$nickname = $_REQUEST['nick'];
	}
	else
	{
		$nickname = $user_name;
	}
	
	echo '<table class="dialog_form" width="100%">';
	echo '<tr><td width="240">' . get_label('Event') . ':</td><td><table class="transp" width="100%"><tr><td width="60">';
	$event_pic = new Picture(EVENT_PICTURE, new Picture(TOURNAMENT_PICTURE, new Picture(CLUB_PICTURE)));
	$event_pic->
		set($event_id, $event_name, $event_flags, $event_icon)->
		set($tour_id, $tour_name, $tour_flags, $tour_icon)->
		set($club_id, $club_name, $club_flags, $club_icon);
	$event_pic->show(ICONS_DIR, false, 50);
	echo '</td><td>' . $event_name . '</td></tr></table></td></tr>';
	
	echo '<tr><td><label for="form-nick">' . get_label('Change nickname in this event to') . ':</label></td><td><input id="form-nick" value="' . $nickname . '">';
	echo '</td></tr>';

	echo '<tr><td><label for="form-user">' . get_label('Replace [0] in this event with', $user_name) . ':</label></td><td><table class="transp" width="100%"><tr><td>';
	show_user_input('form-user', $user_name, '', get_label('Select user.'), 'onSelect');
	echo '</td><td align="right"><div id="form-del"></div></td></tr></table></td></tr>';
	
	echo '</table>';
	
	
?>	
	<script>
	var newUserId = <?php echo $user_id; ?>;
	
	function onSelect(_user)
	{
		if (typeof _user.id == "number")
		{
			newUserId = _user.id;
			$("#form-nick").val(_user.name);
		}
		else
		{
			newUserId = <?php echo $user_id; ?>;
		}
	}
	
	function commit(onSuccess)
	{
		json.post("api/ops/event.php",
		{
			op: "change_player"
			, event_id: <?php echo $event_id; ?>
			, user_id: <?php echo $user_id; ?>
			, new_user_id: newUserId
			, nick: $("#form-nick").val()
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