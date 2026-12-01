<?php

// The last step of logging in with Google or Facebook. The provider has told us the person's email,
// and the accounts with that email decide what comes next:
// - one account: the person is logged in to it;
// - several: they choose which one to log in to, every time - nothing is remembered;
// - none: a new account is made for them, once they have said their name and city.

require_once 'include/page_base.php';
require_once 'include/oauth.php';
require_once 'include/names.php';
require_once 'include/city.php';
require_once 'include/country.php';

class Page extends PageBase
{
	private $identity;
	private $count;

	protected function prepare()
	{
		$this->identity = oauth_get_identity();
		if (is_null($this->identity))
		{
			throw new RedirectExc('index.php');
		}

		$this->count = oauth_account_count($this->identity->email);
		if ($this->count == 1)
		{
			list ($user_id) = Db::record(get_label('user'), 'SELECT id FROM users WHERE email = ?', $this->identity->email);
			$ret = $this->identity->ret;
			login($user_id, 1); // login() empties the session, the identity with it
			db_log(LOG_OBJECT_LOGIN, 'logged in with ' . $this->identity->provider, NULL, $user_id);
			throw new RedirectExc($ret);
		}
	}

	protected function show_body()
	{
		global $_lang;

		if ($this->count > 1)
		{
			echo '<p>' . get_label('There are several accounts with the email [0]. Which one do you want to log in to?', $this->identity->email) . '</p>';
			echo '<table class="bordered light" width="100%">';
			echo '<tr class="th darker"><td width="48"></td><td>' . get_label('Player') . '</td><td width="200">' . get_label('City') . '</td><td width="100">' . get_label('Games played') . '</td><td width="140"></td></tr>';
			$query = new DbQuery(
				'SELECT u.id, nu.name, u.flags, u.games, nc.name'.
				' FROM users u'.
				' JOIN names nu ON nu.id = u.name_id AND (nu.langs & '.$_lang.') <> 0'.
				' JOIN cities c ON c.id = u.city_id'.
				' JOIN names nc ON nc.id = c.name_id AND (nc.langs & '.$_lang.') <> 0'.
				' WHERE u.email = ?'.
				' ORDER BY u.games DESC, u.id', $this->identity->email);
			while ($row = $query->next())
			{
				list ($id, $name, $flags, $games, $city_name) = $row;
				echo '<tr><td>';
				$this->user_pic->set($id, $name, $flags);
				$this->user_pic->show(ICONS_DIR, false, 36);
				echo '</td><td>' . $name . '</td><td>' . $city_name . '</td><td>' . $games . '</td>';
				echo '<td align="center"><button class="btn" onclick="oauthLogin(' . $id . ')">' . get_label('Log in') . '</button></td></tr>';
			}
			echo '</table>';
			return;
		}

		echo '<p>' . get_label('There is no account with the email [0] yet. Please tell us a few things about yourself, and we will make one.', $this->identity->email) . '</p>';
		echo '<table class="dialog_form" width="100%">';
		echo '<tr><td width="140">' . get_label('User name') . ':</td><td>';
		$names = NULL;
		if ($this->identity->name != '')
		{
			$names = new Names(-1, get_label('user name'), NULL, 0, NULL, $this->identity->name, false);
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

		echo '<p><button class="btn" onclick="oauthCreate()">' . get_label('Create user account') . '</button></p>';
	}

	protected function js()
	{
		parent::js();
?>
		function oauthDone(obj)
		{
			window.location.replace(obj.ret);
		}

		function oauthLogin(userId)
		{
			json.post("api/ops/account.php", { op: 'oauth_login', user_id: userId }, oauthDone);
		}

		function oauthCreate()
		{
			var request =
			{
				op: 'oauth_create'
				, country: $("#form-country").val()
				, city: $("#form-city").val()
				, male: ($("#form-male").attr("checked") ? 1 : 0)
			};
			nameControl.fillRequest(request);
			json.post("api/ops/account.php", request, oauthDone);
		}
<?php
	}
}

$page = new Page();
$page->run(get_label('Login'));

?>
