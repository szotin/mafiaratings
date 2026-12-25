<?php

require_once '../include/session.php';
require_once '../include/languages.php';
require_once '../include/url.php';
require_once '../include/email.php';
require_once '../include/security.php';
require_once '../include/series.php';
require_once '../include/image.php';
require_once '../include/picture.php';
require_once '../include/cards.php';
require_once '../include/tournament.php';

initiate_session();

try
{
	if (!isset($_REQUEST['user_id']))
	{
		throw new Exc(get_label('Unknown [0]', get_label('user')));
	}
	$user_id = (int)$_REQUEST['user_id'];
	list($user_name, $user_flags) = Db::record(get_label('user'), 
		'SELECT nu.name, u.flags'.
		' FROM users u'.
		' JOIN names nu ON nu.id = u.name_id AND (nu.langs & '.$_lang.') <> 0'.
		' WHERE u.id = ?', $user_id);
	
	$club_id = 0;
	$exhibition_flag = 0;
	if (isset($_REQUEST['event_id']))
	{
		$event_id = (int)$_REQUEST['event_id'];
		list($club_id, $tour_id, $name, $user_flags) = Db::record(get_label('event'), 'SELECT e.club_id, e.tournament_id, ne.name, eu.flags FROM event_regs eu JOIN events e ON e.id = eu.event_id JOIN names ne ON ne.id = e.name_id AND (ne.langs & '.$_lang.') <> 0 WHERE eu.event_id = ? AND eu.user_id = ?', $event_id, $user_id);
		check_permissions(PERMISSION_CLUB_MANAGER | PERMISSION_EVENT_MANAGER | PERMISSION_TOURNAMENT_MANAGER, $club_id, $event_id, $tour_id);
		$exhibition_flag = USER_FLAG_EXHIBITION_PLAYER;
		dialog_title(get_label('[0] permissions in [1]', $user_name, $name));

		// The photo the player wears in this event comes first: the picture is the button that opens
		// the set of them - form/icon.php, the dialog that was a separate entry of the menu of a
		// registration -, and it shows what the player actually wears here, the way the preparation
		// draws them: the event's own photo, or else the tournament's, the club's, the account's.
		// Which of them it is is seen in the dialog of pictures. The same as the registration of a
		// tournament - see form/registration_edit.php.
		list($user_icon, $event_reg_icon, $tournament_reg_icon, $club_reg_icon) = Db::record(get_label('user'),
			'SELECT u.icon, eu.icon, tr.icon, cr.icon FROM users u' .
			' JOIN event_regs eu ON eu.user_id = u.id AND eu.event_id = ?' .
			' LEFT OUTER JOIN tournament_regs tr ON tr.user_id = u.id AND tr.tournament_id = ?' .
			' LEFT OUTER JOIN club_regs cr ON cr.user_id = u.id AND cr.club_id = ?' .
			' WHERE u.id = ?', $event_id, $tour_id, $club_id, $user_id);
		$reg_pic = new Picture(USER_EVENT_PICTURE,
			new Picture(USER_TOURNAMENT_PICTURE,
			new Picture(USER_CLUB_PICTURE,
			new Picture(USER_PICTURE))));
		$reg_pic->set($user_id, $user_name, 0, $event_reg_icon, 'e' . $event_id)->
			set($user_id, $user_name, 0, $tournament_reg_icon, 't' . $tour_id)->
			set($user_id, $user_name, 0, $club_reg_icon, 'c' . $club_id)->
			set($user_id, $user_name, 0, $user_icon);
		echo '<table class="dialog_form" width="100%"><tr><td>' . get_label('Photo') . ':</td><td>';
		start_change_icon_button(USER_EVENT_PIC_CODE, $user_id, $event_id);
		echo card_picture($reg_pic, $user_name, ICONS_DIR);
		end_change_icon_button();
		echo '</td></tr></table>';
	}
	else if (isset($_REQUEST['tournament_id']))
	{
		$tournament_id = (int)$_REQUEST['tournament_id'];
		list($club_id, $name, $user_flags) = Db::record(get_label('tournament'), 'SELECT t.club_id, nt.name, tu.flags FROM tournament_regs tu JOIN tournaments t ON t.id = tu.tournament_id JOIN names nt ON nt.id = t.name_id AND (nt.langs & '.$_lang.') <> 0 WHERE tu.tournament_id = ? AND tu.user_id = ?', $tournament_id, $user_id);
		check_permissions(PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER, $club_id, $tournament_id);
		$substitute_flag = USER_FLAG_SUBSTITUTE;
		$exhibition_flag = USER_FLAG_EXHIBITION_PLAYER;
		dialog_title(get_label('[0] permissions in [1]', $user_name, $name));
	}
	else if (isset($_REQUEST['series_id']))
	{
		$series_id = (int)$_REQUEST['series_id'];
		list($league_id, $club_id, $name, $user_flags) = Db::record(get_label('series~singular'), 'SELECT s.league_id, s.club_id, ns.name, sr.flags FROM series_regs sr JOIN series s ON s.id = sr.series_id JOIN names ns ON ns.id = s.name_id AND (ns.langs & '.$_lang.') <> 0 WHERE sr.series_id = ? AND sr.user_id = ?', $series_id, $user_id);
		check_series_permissions(new SeriesOwner($league_id, $club_id), $series_id);
		$exhibition_flag = USER_FLAG_EXHIBITION_PLAYER;
		dialog_title(get_label('[0] permissions in [1]', $user_name, $name));
	}
	else if (isset($_REQUEST['league_id']))
	{
		$league_id = (int)$_REQUEST['league_id'];
		check_permissions(PERMISSION_LEAGUE_MANAGER, $league_id);
		list($name, $user_flags) = Db::record(get_label('league'), 'SELECT nl.name, lm.flags FROM league_managers lm JOIN leagues l ON l.id = lm.league_id JOIN names nl ON nl.id = l.name_id AND (nl.langs & '.$_lang.') <> 0 WHERE lm.league_id = ? AND lm.user_id = ?', $league_id, $user_id);
		dialog_title(get_label('[0] permissions in [1]', $user_name, $name));
	}
	else if (isset($_REQUEST['club_id']))
	{
		$club_id = (int)$_REQUEST['club_id'];
		list($name, $user_flags) = Db::record(get_label('club'), 'SELECT nc.name, cu.flags FROM club_regs cu JOIN clubs c ON c.id = cu.club_id JOIN names nc ON nc.id = c.name_id AND (nc.langs & '.$_lang.') <> 0 WHERE cu.club_id = ? AND cu.user_id = ?', $club_id, $user_id);
		check_permissions(PERMISSION_CLUB_MANAGER, $club_id);
		dialog_title(get_label('[0] permissions in [1]', $user_name, $name));

		// The photo of the member in this club comes first, the way the photo of a player in an event
		// does above: the picture is the button that opens the set of them, and it shows what the
		// member wears in the club - its own photo of them, or else the account's.
		list($user_icon, $club_reg_icon) = Db::record(get_label('user'),
			'SELECT u.icon, cr.icon FROM users u JOIN club_regs cr ON cr.user_id = u.id AND cr.club_id = ? WHERE u.id = ?', $club_id, $user_id);
		$reg_pic = new Picture(USER_CLUB_PICTURE, new Picture(USER_PICTURE));
		$reg_pic->set($user_id, $user_name, 0, $club_reg_icon, 'c' . $club_id)->
			set($user_id, $user_name, 0, $user_icon);
		echo '<table class="dialog_form" width="100%"><tr><td>' . get_label('Photo') . ':</td><td>';
		start_change_icon_button(USER_CLUB_PIC_CODE, $user_id, $club_id);
		echo card_picture($reg_pic, $user_name, ICONS_DIR);
		end_change_icon_button();
		echo '</td></tr></table>';
	}
	else
	{
		check_permissions(PERMISSION_ADMIN);
		dialog_title(get_label('[0] permissions', $user_name));
	}
	
	$substitute_flag = isset($substitute_flag) ? $substitute_flag : 0;

	if ($club_id > 0 || isset($series_id) || isset($league_id))
	{
		echo '<label><input type="checkbox" id="form-manager" value="1"' . ((($user_flags & USER_PERM_MANAGER) != 0) ? ' checked' : '') . '> '.get_label('Manager') . '</label>';
		echo '<br><label><input type="checkbox" id="form-referee" value="1"' . ((($user_flags & USER_PERM_REFEREE) != 0) ? ' checked' : '') . '> '.get_label('Referee') . '</label>';
		if (isset($tournament_id))
		{
			show_tournament_referee_roles_input($user_flags);
		}
		// A league has no players and no competitions of its own - only the people running it.
		if (!isset($league_id))
		{
			echo '<br><label><input type="checkbox" id="form-player" value="1"' . ((($user_flags & USER_PERM_PLAYER) != 0) ? ' checked' : '') . '> '.get_label('Player') . '</label>';
		}
		if ($exhibition_flag != 0)
		{
			echo '<br><label><input type="checkbox" id="form-exhibition" value="1"' . ((($user_flags & $exhibition_flag) != 0) ? ' checked' : '') . '> '.get_label('Exhibition player') . '</label>';
		}
		if ($substitute_flag != 0)
		{
			// Shown in the tournament, but this tournament does not count for them in any series.
			echo '<br><label><input type="checkbox" id="form-substitute" value="1"' . ((($user_flags & $substitute_flag) != 0) ? ' checked' : '') . '> '.get_label('Substitute') . '</label>';
		}
		if (isset($event_id))
		{
?>
			<script>
			function commit(onSuccess)
			{
				json.post("api/ops/user.php",
				{
					op: 'access',
					user_id: <?php echo $user_id; ?>,
					event_id: <?php echo $event_id; ?>,
					manager: ($("#form-manager").attr("checked") ? 1 : 0),
					moder: ($("#form-referee").attr("checked") ? 1 : 0),
					player: ($("#form-player").attr("checked") ? 1 : 0),
					exhibition: ($("#form-exhibition").attr("checked") ? 1 : 0)
				},
				onSuccess);
			}
			</script>
<?php
		}
		else if (isset($tournament_id))
		{
?>
			<script>
			function commit(onSuccess)
			{
				json.post("api/ops/user.php",
				{
					op: 'access',
					user_id: <?php echo $user_id; ?>,
					tournament_id: <?php echo $tournament_id; ?>,
					manager: ($("#form-manager").attr("checked") ? 1 : 0),
					moder: ($("#form-referee").attr("checked") ? 1 : 0),
					player: ($("#form-player").attr("checked") ? 1 : 0),
					exhibition: ($("#form-exhibition").attr("checked") ? 1 : 0),
					substitute: ($("#form-substitute").attr("checked") ? 1 : 0)
					<?php echo tournament_referee_roles_params(true); ?>

				},
				onSuccess);
			}
			</script>
<?php
		}
		else if (isset($league_id))
		{
?>
			<script>
			function commit(onSuccess)
			{
				json.post("api/ops/user.php",
				{
					op: 'access',
					user_id: <?php echo $user_id; ?>,
					league_id: <?php echo $league_id; ?>,
					manager: ($("#form-manager").attr("checked") ? 1 : 0),
					moder: ($("#form-referee").attr("checked") ? 1 : 0)
				},
				onSuccess);
			}
			</script>
<?php
		}
		else if (isset($series_id))
		{
?>
			<script>
			function commit(onSuccess)
			{
				json.post("api/ops/user.php",
				{
					op: 'access',
					user_id: <?php echo $user_id; ?>,
					series_id: <?php echo $series_id; ?>,
					manager: ($("#form-manager").attr("checked") ? 1 : 0),
					moder: ($("#form-referee").attr("checked") ? 1 : 0),
					player: ($("#form-player").attr("checked") ? 1 : 0),
					exhibition: ($("#form-exhibition").attr("checked") ? 1 : 0)
				},
				onSuccess);
			}
			</script>
<?php
		}
		else
		{
?>
			<script>
			function commit(onSuccess)
			{
				json.post("api/ops/user.php",
				{
					op: 'access',
					user_id: <?php echo $user_id; ?>,
					club_id: <?php echo $club_id; ?>,
					manager: ($("#form-manager").attr("checked") ? 1 : 0),
					moder: ($("#form-referee").attr("checked") ? 1 : 0),
					player: ($("#form-player").attr("checked") ? 1 : 0)
				},
				onSuccess);
			}
			</script>
<?php
		}
	}
	else
	{
		echo '<label><input type="checkbox" id="form-admin" value="1"' . ((($user_flags & USER_PERM_ADMIN) != 0) ? ' checked' : '') . '> '.get_label('Admin') . '</label>';
?>
		<script>
		function commit(onSuccess)
		{
			json.post("api/ops/user.php",
			{
				op: 'access',
				user_id: <?php echo $user_id; ?>,
				admin: ($("#form-admin").attr("checked") ? 1 : 0)
			},
			onSuccess);
		}
		</script>
<?php
	}
	echo '<ok>';
}
catch (Exception $e)
{
	Exc::log($e);
	echo '<error=' . $e->getMessage() . '>';
}

?>