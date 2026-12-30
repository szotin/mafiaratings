<?php

require_once '../include/session.php';
require_once '../include/user.php';
require_once '../include/security.php';

initiate_session();

// Merges an account into another one: the account goes away, and its games, ratings, registrations and
// access rights go to the one chosen here. An administrator merges any account (users.php); a manager
// of a club - one of its members nobody has ever signed in to, into another member (club_regs.php).
// The rules are those of merge in api/ops/user.php; here they only keep the dialog from offering what
// would be refused.
try
{
	if (!isset($_REQUEST['user_id']))
	{
		throw new Exc(get_label('Unknown [0]', get_label('user')));
	}
	$user_id = (int)$_REQUEST['user_id'];
	$club_id = isset($_REQUEST['club_id']) ? (int)$_REQUEST['club_id'] : 0;

	list($user_name, $user_flags, $user_games, $user_games_moderated) = Db::record(get_label('user'),
		'SELECT nu.name, u.flags, u.games, u.games_moderated'.
		' FROM users u'.
		' JOIN names nu ON nu.id = u.name_id AND (nu.langs & '.$_lang.') <> 0'.
		' WHERE u.id = ?', $user_id);

	if ($club_id > 0)
	{
		check_permissions(PERMISSION_CLUB_MANAGER, $club_id);
		if (!is_permitted(PERMISSION_ADMIN))
		{
			if (($user_flags & USER_FLAG_NO_PASSWORD) == 0)
			{
				throw new Exc(get_label('[0] has already signed in to the site. Only an administrator can merge this account into another one.', $user_name));
			}
			list($is_member) = Db::record(get_label('club'), 'SELECT count(*) FROM club_regs WHERE club_id = ? AND user_id = ?', $club_id, $user_id);
			if ($is_member <= 0)
			{
				throw new Exc(get_label('Both accounts must be members of the club.'));
			}
		}
	}
	else
	{
		check_permissions(PERMISSION_ADMIN);
	}

	dialog_title(get_label('Merge [0] into another account', $user_name));

	echo '<p>' . get_label('This account will be deleted. Its games, ratings, registrations and access rights will go to the account you choose. The name, the email and the password of that account stay as they are. This cannot be undone.') . '</p>';
	echo '<p>' . get_label('Games played') . ': ' . $user_games;
	if ($user_games_moderated > 0)
	{
		echo '; ' . get_label('Games refereed') . ': ' . $user_games_moderated;
	}
	echo '</p>';

	$condition = 'must&exclude=' . $user_id;
	if ($club_id > 0)
	{
		$condition .= '&member=' . $club_id;
	}
	echo '<table class="dialog_form" width="100%">';
	echo '<tr><td width="140"><label for="form-dst">' . get_label('Merge into') . ':</label></td><td>';
	show_user_input('form-dst', '', $condition, get_label('The account that stays.'), 'onSelect');
	echo '</td></tr>';
	echo '</table>';

?>
	<script>
	var dstId = 0;
	function onSelect(_user)
	{
		dstId = _user.id;
	}

	function commit(onSuccess)
	{
		if (dstId <= 0)
		{
			dlg.error("<?php echo get_label('Unknown [0]', get_label('player')); ?>");
			return;
		}
		json.post("api/ops/user.php",
		{
			op: "merge"
			, src_id: <?php echo $user_id; ?>
			, dst_id: dstId
			<?php if ($club_id > 0) { echo ', club_id: ' . $club_id; } ?>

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
