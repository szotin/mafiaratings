<?php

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
	dialog_title(get_label('Settings'));
	
	if ($_profile == NULL)
	{
		throw new Exc(get_label('No permissions'));
	}
	$owner_id = $_profile->user_id;
	
	if (isset($_REQUEST['user_id']))
	{
		$user_id = (int)$_REQUEST['user_id'];
	}
	else
	{
		$user_id = $owner_id;
	}
	
	list($user_club_id, $user_name_id, $user_name, $user_flags, $user_icon, $user_city_id, $user_email, $user_langs, $user_phone, $mwt_id) = Db::record(get_label('user'), 
		'SELECT u.club_id, u.name_id, nu.name, u.flags, u.icon, u.city_id, u.email, u.languages, u.phone, u.mwt_id'.
		' FROM users u'.
		' JOIN names nu ON nu.id = u.name_id AND (nu.langs & '.$_lang.') <> 0'.
		' WHERE u.id = ?', $user_id);
	check_permissions(PERMISSION_OWNER | PERMISSION_CLUB_MANAGER, $user_id, $user_club_id);

	
	echo '<table class="dialog_form" width="100%">';
	echo '<tr><td class="dark"><label for="form-name">' . get_label('User name') . ':</label></td><td class="light">';
	Names::show_control(new Names($user_name_id, get_label('user name')));
	echo '</td>';
	
	
	echo '</td><td width="140" align="center" valign="top" rowspan="10">';
	start_change_icon_button(USER_PIC_CODE, $user_id);
	echo get_label('Change picture') . '<br>';
	$user_pic = new Picture(USER_PICTURE);
	$user_pic->set($user_id, $user_name, $user_flags, $user_icon);
	echo card_picture($user_pic, $user_name, ICONS_DIR, true);
	end_change_icon_button();
	echo '</td></tr>';
	
	$club_id = $user_club_id;
	if ($club_id == NULL)
	{
		$club_id = 0;
	}
	
	list ($city_name, $country_name) = Db::record(get_label('city'), 
		'SELECT nct.name, ncr.name FROM cities ct' .
		' JOIN countries cr ON cr.id = ct.country_id' .
		' JOIN names nct ON nct.id = ct.name_id AND (nct.langs & '.$_lang.') <> 0' .
		' JOIN names ncr ON ncr.id = cr.name_id AND (ncr.langs & '.$_lang.') <> 0' .
		' WHERE ct.id = ?', $user_city_id);
	
	// The notifications by email and in Telegram are turned on and off next to the address and the chat.
	echo '<tr><td class="dark" width="140"><label for="form-email">' . get_label('Email') . ':</label></td><td class="light"><div class="tg-ctl"><input id="form-email" value="' . $user_email . '">';
	echo notification_switch('form-notify', ($user_flags & USER_FLAG_NOTIFY) != 0, get_label('A daily email with the notifications you have not read.'));
	echo '</div></td></tr>';
	if (is_telegram_on())
	{
		echo '<tr><td class="dark">Telegram:</td><td class="light">';
		show_telegram_control($user_id);
		echo '</td></tr>';
	}
	// The user tries the notifications on themselves (api/ops/notification.php, test): both ways at once, as they
	// are saved - not as the switches above stand in the form.
	if ($user_id == $owner_id)
	{
		echo '<tr><td class="dark">' . get_label('Test notification') . ':</td><td class="light"><div class="ntf-test">';
		echo '<button onclick="testNotification(true)" title="' . get_label('As an urgent notification: it comes at once, by email and in Telegram.') . '">' . get_label('now~test') . '</button>';
		echo '<button onclick="testNotification(false)" title="' . get_label('As any other notification: it comes with the others - in Telegram within the hour, by email with the daily email.') . '">' . get_label('with the others') . '</button>';
		echo '</div></td></tr>';
	}

	echo '<tr><td><label for="form-country">' . get_label('Country') . ':</label></td><td>';
	show_country_input('form-country', $country_name, 'form-city');
	echo '</td></tr>';

	echo '<tr><td><label for="form-city">' . get_label('City') . ':</label></td><td>';
	show_city_input('form-city', $city_name, 'form-country');
	echo '</td></tr>';
	
	// Only the main club: the clubs the user is a member of are joined and left on the tab Clubs of the player
	// (user_clubs.php). A main club chosen here makes them its member (api/ops/user.php, edit).
	echo '<tr><td class="dark"><label for="form-main-club">' . get_label('Main club') . ':</label></td><td class="light"><div id="form-main-club-div"></div></td></tr>';
	
	echo '<tr><td class="dark" valign="top">'.get_label('Languages').':</td><td class="light">';
	langs_checkboxes($user_langs);
	echo '</td></tr>';
	
	echo '<tr><td class="dark"><label for="form-phone">' . get_label('Phone') . ':</label></td><td class="light"><input id="form-phone" value="' . $user_phone . '"></td></tr>';
	echo '<tr><td class="dark"><label for="form-mwt">' . get_label('MWT account id') . ':</label></td><td class="light"><input id="form-mwt" value="' . $mwt_id . '"></td></tr>';
	echo '</table>';

?>
	<script>
	
	var formDlgId = dlg.curId();

	function refreshClubMembership()
	{
		http.get("form/user_main_club.php?user_id=<?php echo $user_id; ?>", function(html) { $("#form-main-club-div").html(html); });
	}

	refreshClubMembership();

	// Called when the editor has just taken away their own right to edit this account: nothing else can be saved from this dialog.
	function leaveForm()
	{
		dlg.close(formDlgId);
		refr();
	}

	// What has come of it is the message of the response, shown by json.post itself - not a second time here.
	function testNotification(urgent)
	{
		json.post("api/ops/notification.php", { op: "test", urgent: urgent ? 1 : 0 });
	}

	function setMainClub()
	{
		var select = $("#form-main-club");
		var clubId = select.val();
		if (select.find("option:selected").data("lose"))
		{
			// The editor manages only the current main club, so after this change they cannot edit the account any more.
			// The whole form is saved in the same request, while the right is still there.
			dlg.yesNo(<?php echo json_encode(get_label('After this change you will no longer be able to edit the account of [0]. Are you sure you want to do this?', $user_name)); ?>, null, null, function()
			{
				var request = buildRequest();
				request.club_id = clubId;
				json.post("api/ops/user.php", request, leaveForm, refreshClubMembership);
			}, refreshClubMembership);
		}
		else
		{
			json.post("api/ops/user.php", { op: 'edit', user_id: <?php echo $user_id; ?>, club_id: clubId }, refreshClubMembership, refreshClubMembership);
		}
	}

	function buildRequest()
	{
		var languages = mr.getLangs();
		var request =
		{
			op: 'edit'
			, user_id: <?php echo $user_id; ?>
			, email: $("#form-email").val()
			, country: $("#form-country").val()
			, city: $("#form-city").val()
			, phone: $("#form-phone").val()
			, mwt_id: $("#form-mwt").val()
			, langs: languages
			, notify: ($("#form-notify").prop("checked") ? 1 : 0)
		};
		if (typeof tgFillRequest == "function")
		{
			tgFillRequest(request);
		}
		nameControl.fillRequest(request);
		return request;
	}

	function commit(onSuccess)
	{
		json.post("api/ops/user.php", buildRequest(), onSuccess);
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