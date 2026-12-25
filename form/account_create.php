<?php

// Signing up. Somebody who has played already most likely has an account a referee made for them, and a second one
// would split their games in two - so they are asked first, and may find that one instead (see
// include/account_claim.php).

require_once '../include/session.php';
require_once '../include/user.php';
require_once '../include/city.php';
require_once '../include/country.php';
require_once '../include/timezone.php';
require_once '../include/image.php';
require_once '../include/languages.php';
require_once '../include/telegram_control.php';

initiate_session();

try
{
	dialog_title(get_label('Create user account'));

	echo '<p>' . get_label('Have you played in a club or a tournament that records its games on [0]?', PRODUCT_NAME) . '</p>';
	echo '<p><label><input type="radio" name="form-played" value="0" checked onclick="showPlayed()"> ' . get_label('No, this is my first time') . '</label><br>';
	echo '<label><input type="radio" name="form-played" value="1" onclick="showPlayed()"> ' . get_label('Yes, find my account') . '</label></p>';

	echo '<table class="dialog_form" width="100%" id="form-new">';
	echo '<tr><td class="dark"><label for="form-name">' . get_label('User name') . ':</label></td><td class="light">';
	Names::show_control(new Names(0, get_label('user name')));
	echo '</td></tr>';

	echo '<tr><td><label for="form-country">' . get_label('Country') . ':</label></td><td>';
	show_country_input('form-country', '', 'form-city');
	echo '</td></tr>';

	echo '<tr><td><label for="form-city">' . get_label('City') . ':</label></td><td>';
	show_city_input('form-city', '', 'form-country');
	echo '</td></tr>';

	echo '<tr><td class="dark" width="140"><label for="form-email">' . get_label('Email') . ':</label></td><td class="light"><input id="form-email"></td></tr>';
	show_signup_notification_switches();
	echo '</table>';

	echo '<table class="dialog_form" width="100%" id="form-old" style="display:none">';
	echo '<tr><td colspan="2"><p>' . get_label('Find yourself by the name you played under. If your account has an email, enter it, and we will send a new password there. If it has none, enter yours, and we will send a link to take the account.') . '</p></td></tr>';
	echo '<tr><td class="dark" width="140"><label for="form-account">' . get_label('Your account') . ':</label></td><td class="light"><input id="form-account" placeholder="' . get_label('Select player') . '"></td></tr>';
	echo '<tr><td class="dark"><label for="form-claim-email">' . get_label('Email') . ':</label></td><td class="light"><input id="form-claim-email"></td></tr>';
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
			json.post("api/ops/account.php", { op: 'claim', user_id: accountId, email: $("#form-claim-email").val() }, onSuccess);
			return;
		}

		var request =
		{
			op: 'create'
			, email: $("#form-email").val()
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
	echo '<ok>';
}
catch (Exception $e)
{
	Exc::log($e);
	echo '<error=' . $e->getMessage() . '>';
}

?>