<?php

require_once '../include/session.php';
require_once '../include/security.php';

initiate_session();

try
{
	if (!isset($_REQUEST['event_id']))
	{
		throw new Exc(get_label('Unknown [0]', get_label('event')));
	}
	$event_id = (int)$_REQUEST['event_id'];
	
	$num = -1;
	if (isset($_REQUEST['num']))
	{
		$num = (int)$_REQUEST['num'];
	}

	// For the test game of a table (GAME_NUM_TEST), which leaves nothing behind: the player found
	// is put at the table without being registered, and nobody new is made.
	$test = isset($_REQUEST['test']) && $event_id > 0;
	
	if ($event_id > 0)
	{
		list($club_id, $tournament_id, $city_id, $area_id) = Db::record(get_label('event'), 
			'SELECT c.id, t.id, ct.id, ct.area_id'.
			' FROM events e'.
			' JOIN clubs c ON c.id = e.club_id'.
			' LEFT OUTER JOIN tournaments t ON t.id = e.tournament_id'.
			' JOIN cities ct ON ct.id = c.city_id'.
			' WHERE e.id = ?', $event_id);
		check_permissions(PERMISSION_CLUB_REFEREE | PERMISSION_EVENT_REFEREE | PERMISSION_TOURNAMENT_REFEREE, $club_id, $event_id, $tournament_id);
	}
	else 
	{
		if (is_null($_profile->user_club_id))
		{
			$club_id = (int)$_profile->user_club_id;
		}
		else if (count($_profile->clubs) > 0)
		{
			reset($_profile->clubs);
			$club_id = current($_profile->clubs)->id;
		}
		else
		{
			list($club_id) = Db::record(get_label('club'), 'SELECT MIN(id) FROM clubs');
		}
		list($city_id, $area_id) = Db::record(get_label('user'), 
			'SELECT ct.id, ct.area_id'.
			' FROM users u'.
			' JOIN cities ct ON ct.id = u.city_id'.
			' WHERE u.id = ?', $_profile->user_id);
	}
	if (is_null($area_id))
	{
		$area_id = $city_id;
	}
	
	dialog_title(get_label('Register player'));
	// The name typed first, the players as small tiles under it - as many as there are, all in the
	// dialog at once: a referee at a table types rather than scrolls. The box keeps its height while
	// the list is being looked up, so that the dialog does not jump.
	// A player who is not among them is made from here, beside the box the name is typed in:
	// it is the one other thing to do in this dialog, and a referee who has just looked for a
	// name and not found it is standing right at it.
	echo '<div class="reg-top">';
	echo '<div class="field reg-search"><svg class="ic" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="6.5"/><path d="M20 20l-4.2-4.2"/></svg>';
	echo '<input id="form-name" onkeyup="nameChange()" autocomplete="off" placeholder="' . get_label('Name, nickname or email') . '"></div>';
	if (!$test)
	{
		echo '<button onclick="createPlayer()">' . get_label('New player') . '</button>';
	}
	echo '</div>';
	echo '<div id="form-users" class="reg-users"></div>';
?>
	<script>
	function userSelected(userId)
	{
<?php if ($test): ?>
		// The name is on the tile that was picked; the list of the screen gets the player, and the
		// event does not.
		var name = $('#form-users .reg-p[onclick^="userSelected(' + userId + ');"]').attr('title');
		var known = false;
		for (var i in regs)
		{
			if (regs[i].id == userId)
			{
				known = true;
			}
		}
		if (!known)
		{
			regs.push({ id: userId, name: name });
		}
		uiRegisterPlayer(<?php echo $num; ?>, { regs: regs, user_id: userId });
		dlg.close();
		return;
<?php endif; ?>
		json.post("api/ops/event.php",
		{
			op: 'attend'
			, event_id: <?php echo $event_id; ?>
			, user_id: userId
		},
		function(data)
		{
			uiRegisterPlayer(<?php echo $num; ?>, data);
			dlg.close();
		});
	}
	
	// The dialog of the new player takes the place of this one, and hands whoever it makes to
	// the same seat this one was opened for - see uiCreatePlayer() in js/src/game-ui.js.
	function createPlayer()
	{
		dlg.close();
		uiCreatePlayer(<?php echo $num; ?>);
	}
	
	function getContent()
	{
		var aaa = $("#form-name").val();
		html.post("form/event_register_player_content.php", {"club_id": <?php echo $club_id; ?>, "city_id": <?php echo $city_id; ?>, "area_id": <?php echo $area_id; ?>, "name": $("#form-name").val()}, function(html, title)
		{
			$('#form-users').html(html);
		});
	}
	
	var timeoutSet = false;
	function nameChange()
	{
		if (!timeoutSet)
		{
			timeoutSet = true;
			setTimeout(function() 
			{
				timeoutSet = false;
				getContent();
			}, 1000);
		}
	}
	
	getContent();
	setTimeout(function() { $('#form-name').focus(); }, 100);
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