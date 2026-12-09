<?php

require_once '../include/session.php';
require_once '../include/user.php';
require_once '../include/city.php';
require_once '../include/country.php';
require_once '../include/timezone.php';
require_once '../include/image.php';
require_once '../include/languages.php';

initiate_session();

try
{
	if (!isset($_REQUEST['user_id']))
	{
		throw new Exc(get_label('Unknown [0]', get_label('user')));
	}
	$user_id = (int)$_REQUEST['user_id'];
	list($user_name, $club_id) = Db::record(get_label('user'), 
		'SELECT nu.name, u.club_id'.
		' FROM users u'.
		' JOIN names nu ON nu.id = u.name_id AND (nu.langs & '.$_lang.') <> 0'.
		' WHERE u.id = ?', $user_id);

	// Someone editing another user's account can do it only as a manager of that user's main club.
	// Quitting the main club leaves the user without one, so such an editor loses the right to edit the account.
	$keeps_rights = !is_null($_profile) && ($_profile->user_id == $user_id || $_profile->is_admin());

	$club_pic = new Picture(CLUB_PICTURE);
	echo '<p>' . get_label('Join club') . ': <select id="form-join-club" onChange="joinClub()">';
	$query = new DbQuery('SELECT c.id, n.name FROM clubs c JOIN names n ON n.id = c.name_id AND (n.langs & '.$_lang.') <> 0 WHERE (c.flags & ' . CLUB_FLAG_CLOSED . ') = 0 AND c.id NOT IN(SELECT club_id FROM club_regs WHERE user_id = ?) ORDER BY n.name', $user_id);
	show_option(0, 0, '');
	while ($row = $query->next())
	{
		list ($c_id, $c_name) = $row;
		show_option((int)$c_id, 0, $c_name);
	}
	echo '</select></p>';
	echo '<table class="bordered dark" width="100%">';
	$query = new DbQuery('SELECT c.id, nc.name, c.flags, c.icon, u.flags FROM club_regs u JOIN clubs c ON c.id = u.club_id JOIN names nc ON nc.id = c.name_id AND (nc.langs & '.$_lang.') <> 0 WHERE u.user_id = ? ORDER BY nc.name', $user_id);
	while ($row = $query->next())
	{
		list ($c_id, $c_name, $c_flags, $c_icon, $uc_flags) = $row;
		$loses_rights = (!$keeps_rights && $c_id == $club_id) ? 1 : 0;
		echo '<tr><td class="darker" width="60">';
		echo '<button class="icon" onclick="quitClub(' . $c_id . ', ' . $loses_rights . ')" title="' . get_label('Quit club [0]', $c_name) . '"><img src="images/delete.png" border="0"></button>';
		if ($uc_flags & USER_CLUB_FLAG_SUBSCRIBED)
		{
			echo '<button class="icon" onclick="subscribe(' . $c_id . ', 0)" title="' . get_label('Unsubscribe from [0] event notifications', $c_name) . '" checked';
		}
		else
		{
			echo '<button class="icon" onclick="subscribe(' . $c_id . ', 1)" title="' . get_label('Subscribe to [0] event notifications', $c_name) . '"';
		}
		echo '><img src="images/email.png"></button>';
		echo '</td><td><table class="transp" width="100%"><tr><td width="48">';
		$club_pic->set($c_id, $c_name, $c_flags, $c_icon);
		$club_pic->show(ICONS_DIR, false, 36);
		echo '</td><td>' . $c_name . '</td><td align="right">';
		if ($uc_flags & USER_PERM_MANAGER)
		{
			echo '<img src="images/manager.png" width="24" title="' . get_label('Manager') . '">';
		}
		else
		{
			echo '<img src="images/transp.png" width="24">';
		}
		if ($uc_flags & USER_PERM_REFEREE)
		{
			echo '<img src="images/referee.png" width="24" title="' . get_label('Referee') . '">';
		}
		else
		{
			echo '<img src="images/transp.png" width="24">';
		}
		if ($uc_flags & USER_PERM_PLAYER)
		{
			echo '<img src="images/player.png" width="24" title="' . get_label('Player') . '">';
		}
		else
		{
			echo '<img src="images/transp.png" width="24">';
		}
		echo '</tr></table></td></tr>';
	}
	echo '</table>';
}
catch (Exception $e)
{
	Exc::log($e);
	echo $e->getMessage();
}

?>