<?php

// The last step of logging in with Google, in a dialog over the page the person logged in from
// (PageBase opens it there - see _js() in include/page_base.php). The provider has told us the person's email:
// - several accounts have it: they choose which one to log in to, every time - nothing is remembered;
// - none: a new account is made for them, once they have said their name and city - or, when they have played
//   already, they take the account without an email that a referee made for them.
// With one account oauth_callback.php has logged them in already, and there is no dialog.

require_once '../include/session.php';
require_once '../include/user.php';
require_once '../include/names.php';
require_once '../include/city.php';
require_once '../include/country.php';
require_once '../include/picture.php';
require_once '../include/cards.php';
require_once '../include/oauth.php';
require_once '../include/telegram_control.php';

initiate_session();

try
{
	$identity = oauth_get_identity();
	if (is_null($identity))
	{
		throw new Exc(get_label('Too much time has passed since you logged in with Google. Please log in again.'));
	}

	if (oauth_account_count($identity->email) > 0)
	{
		dialog_title(get_label('Log in'));
		echo '<p>' . get_label('There are several accounts with the email [0]. Which one do you want to log in to?', $identity->email) . '</p>';
		// One card for each account, the way the lists of players look: the picture, the name, and the city
		// and the games under it - the person tells their accounts apart by those. The whole card is the choice.
		echo '<div class="oauth-accounts">';
		$user_pic = new Picture(USER_PICTURE);
		$query = new DbQuery(
			'SELECT u.id, nu.name, u.icon, u.games, nc.name'.
			' FROM users u'.
			' JOIN names nu ON nu.id = u.name_id AND (nu.langs & '.$_lang.') <> 0'.
			' JOIN cities c ON c.id = u.city_id'.
			' JOIN names nc ON nc.id = c.name_id AND (nc.langs & '.$_lang.') <> 0'.
			' WHERE u.email = ?'.
			' ORDER BY u.games DESC, u.id', $identity->email);
		$checked = ' checked';
		while ($row = $query->next())
		{
			list ($id, $name, $icon, $games, $city_name) = $row;
			$id = (int)$id;
			echo '<label class="oauth-acc"><input type="radio" name="form-account" value="' . $id . '"' . $checked . '>';
			$checked = '';
			echo card_avatar($user_pic, $id, $name, $icon, '');
			echo '<span class="who-txt"><span class="who-name">' . $name . '</span>';
			echo '<span class="who-sub">' . $city_name . ' &middot; ' . get_label('Games played') . ': ' . (int)$games . '</span></span></label>';
		}
		echo '</div>';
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

		// Somebody who has played already most likely has an account a referee made for them, without an
		// email: they take that one, with the email Google has confirmed (oauth_claim in api/ops/account.php).
		echo '<p>' . get_label('Have you played in a club or a tournament that records its games on [0]?', PRODUCT_NAME) . '</p>';
		echo '<p><label><input type="radio" name="form-played" value="0" checked onclick="showPlayed()"> ' . get_label('No, this is my first time') . '</label><br>';
		echo '<label><input type="radio" name="form-played" value="1" onclick="showPlayed()"> ' . get_label('Yes, find my account') . '</label></p>';

		echo '<table class="dialog_form" width="100%" id="form-old" style="display:none">';
		echo '<tr><td colspan="2"><p>' . get_label('Find yourself by the name you played under. The account will get the email [0].', $identity->email) . '</p></td></tr>';
		echo '<tr><td width="140"><label for="form-account">' . get_label('Your account') . ':</label></td><td><input id="form-account" placeholder="' . get_label('Select player') . '"></td></tr>';
		echo '</table>';

		echo '<table class="dialog_form" width="100%" id="form-new">';
		echo '<tr><td width="140"><label for="form-name">' . get_label('User name') . ':</label></td><td>';
		$names = NULL;
		if ($identity->name != '')
		{
			$names = new Names(-1, get_label('user name'), NULL, 0, NULL, $identity->name, false);
		}
		Names::show_control($names);
		echo '</td></tr>';

		echo '<tr><td><label for="form-country">' . get_label('Country') . ':</label></td><td>';
		show_country_input('form-country', '', 'form-city');
		echo '</td></tr>';

		echo '<tr><td><label for="form-city">' . get_label('City') . ':</label></td><td>';
		show_city_input('form-city', '', 'form-country');
		echo '</td></tr>';
		show_signup_notification_switches();
		echo '</table>';
?>
		<script>
		var accountId = 0;

		function showPlayed()
		{
			var played = $('input[name="form-played"]:checked').val() == 1;
			$("#form-new").toggle(!played);
			$("#form-old").toggle(played);
		}

		$("#form-account").autocomplete(
		{
			source: function(request, response)
			{
				$.getJSON("api/control/user.php?must&num=12&term=" + encodeURIComponent(request.term), null, response);
			}
			, select: function(event, ui) { accountId = ui.item.id; }
			, minLength: 2
		}).on("input", function() { accountId = 0; });

		function commit(onSuccess)
		{
			if ($('input[name="form-played"]:checked').val() == 1)
			{
				json.post("api/ops/account.php", { op: 'oauth_claim', user_id: accountId }, onSuccess);
				return;
			}

			var request =
			{
				op: 'oauth_create'
				, country: $("#form-country").val()
				, city: $("#form-city").val()
				, notify: ($("#form-notify").prop("checked") ? 1 : 0)
				, telegram: ($("#form-telegram").prop("checked") ? 1 : 0)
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
