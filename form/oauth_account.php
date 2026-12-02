<?php

// The last step of logging in with Google or Facebook, in a dialog over the page the person logged in from
// (PageBase opens it there - see _js() in include/page_base.php). The provider has told us the person's email:
// - several accounts have it: they choose which one to log in to, every time - nothing is remembered;
// - none: a new account is made for them, once they have said their name and city.
// With one account oauth_callback.php has logged them in already, and there is no dialog.

require_once '../include/session.php';
require_once '../include/user.php';
require_once '../include/names.php';
require_once '../include/city.php';
require_once '../include/country.php';
require_once '../include/picture.php';
require_once '../include/oauth.php';

initiate_session();

try
{
	$identity = oauth_get_identity();
	if (is_null($identity))
	{
		throw new Exc(get_label('Too much time has passed since you logged in with Google or Facebook. Please log in again.'));
	}

	if (oauth_account_count($identity->email) > 0)
	{
		dialog_title(get_label('Log in'));
		echo '<p>' . get_label('There are several accounts with the email [0]. Which one do you want to log in to?', $identity->email) . '</p>';
		echo '<table class="bordered light" width="100%">';
		echo '<tr class="th darker"><td width="24"></td><td width="48"></td><td>' . get_label('Player') . '</td><td width="160">' . get_label('City') . '</td><td width="80">' . get_label('Games played') . '</td></tr>';
		$user_pic = new Picture(USER_PICTURE);
		$query = new DbQuery(
			'SELECT u.id, nu.name, u.flags, u.games, nc.name'.
			' FROM users u'.
			' JOIN names nu ON nu.id = u.name_id AND (nu.langs & '.$_lang.') <> 0'.
			' JOIN cities c ON c.id = u.city_id'.
			' JOIN names nc ON nc.id = c.name_id AND (nc.langs & '.$_lang.') <> 0'.
			' WHERE u.email = ?'.
			' ORDER BY u.games DESC, u.id', $identity->email);
		$checked = ' checked';
		while ($row = $query->next())
		{
			list ($id, $name, $flags, $games, $city_name) = $row;
			$id = (int)$id;
			echo '<tr><td align="center"><input type="radio" name="form-account" id="form-account-' . $id . '" value="' . $id . '"' . $checked . '></td><td>';
			$checked = '';
			$user_pic->set($id, $name, $flags);
			$user_pic->show(ICONS_DIR, false, 36);
			echo '</td><td><label for="form-account-' . $id . '">' . $name . '</label></td><td>' . $city_name . '</td><td>' . $games . '</td></tr>';
		}
		echo '</table>';
?>
		<script>
		function commit(onSuccess)
		{
			json.post("api/ops/account.php", { op: 'oauth_login', user_id: $('input[name="form-account"]:checked').val() }, onSuccess);
		}
		</script>
<?php
	}
	else
	{
		dialog_title(get_label('Create user account'));
		echo '<p>' . get_label('There is no account with the email [0] yet. Please tell us a few things about yourself, and we will make one.', $identity->email) . '</p>';
		echo '<table class="dialog_form" width="100%">';
		echo '<tr><td width="140">' . get_label('User name') . ':</td><td>';
		$names = NULL;
		if ($identity->name != '')
		{
			$names = new Names(-1, get_label('user name'), NULL, 0, NULL, $identity->name, false);
		}
		Names::show_control($names);
		echo '</td></tr>';

		echo '<tr><td>' . get_label('Country') . ':</td><td>';
		show_country_input('form-country', '', 'form-city');
		echo '</td></tr>';

		echo '<tr><td>' . get_label('City') . ':</td><td>';
		show_city_input('form-city', '', 'form-country');
		echo '</td></tr>';

		echo '<tr><td valign="top">' . get_label('Gender') . ':</td><td>';
		echo '<input type="radio" name="form-is_male" id="form-male" value="1" checked>' . get_label('male') . '<br>';
		echo '<input type="radio" name="form-is_male" value="0">' . get_label('female');
		echo '</td></tr>';
		echo '</table>';
?>
		<script>
		function commit(onSuccess)
		{
			var request =
			{
				op: 'oauth_create'
				, country: $("#form-country").val()
				, city: $("#form-city").val()
				, male: ($("#form-male").attr("checked") ? 1 : 0)
			};
			nameControl.fillRequest(request);
			json.post("api/ops/account.php", request, onSuccess);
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
