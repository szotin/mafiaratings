<?php

// The Telegram of an account in a form - the settings (form/account_edit.php), the questions of a new account
// (form/profile_init.php), the dialog after signing up with Google (form/telegram_link.php): which Telegram is
// linked, with a switch for the notifications there, a button that unlinks it and the buttons that send the user
// a test notification; or the button that links one.
// See include/telegram.php.
//
// Only the user themselves can link their Telegram: the link opens the bot with the code of the account, and
// whoever presses Start gets its notifications. A manager editing the account sees whether there is one, and
// may unlink it or turn it off.

require_once __DIR__ . '/telegram.php';
require_once __DIR__ . '/page_base.php';

// The switch of the notifications by email or in Telegram, next to the address or the chat. $text - its words,
// "notifications" when not given.
function notification_switch($id, $on, $title, $text = NULL)
{
	return '<label class="ntf-switch" title="' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '"><input type="checkbox" class="toggle" id="' . $id . '"' . ($on ? ' checked' : '') . '> ' .
		(is_null($text) ? get_label('notifications') : $text) . '</label>';
}

// The row of the notifications of a form that makes an account (form/account_create.php, form/oauth_account.php):
// by email - on, as it always was -, and in Telegram when there is the bot. Telegram is linked once they are
// signed in - the questions of a new account (form/profile_init.php) have the button, and so does the dialog
// after signing up with Google (form/telegram_link.php) -, but whether they want it is asked here. Their request
// takes notify and telegram from #form-notify and #form-telegram.
function show_signup_notification_switches()
{
	echo '<tr><td>' . get_label('Notifications') . ':</td><td><div class="tg-ctl">';
	echo notification_switch('form-notify', true, get_label('A daily email with the notifications you have not read.'), get_label('by email'));
	if (is_telegram_on())
	{
		echo notification_switch('form-telegram', true, get_label('You will link your Telegram once you are signed in. The urgent notifications come there at once, the others once an hour.'), get_label('in Telegram'));
	}
	echo '</div></td></tr>';
}

// What is inside the control: refreshed by the script of show_telegram_control() while it waits for Start.
function telegram_control_html($user_id)
{
	global $_profile;

	list($chat_id, $chat_name, $flags) = Db::record(get_label('user'), 'SELECT telegram_id, telegram_name, flags FROM users WHERE id = ?', $user_id);
	if (!is_null($chat_id))
	{
		$name = ($chat_name == '') ? get_label('linked') : $chat_name;
		$html =
			'<span class="tg-name" data-linked="1">' . PageBase::icon('send') . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . '</span>' .
			'<button class="icon" onclick="tgUnlink(' . $user_id . ')" title="' . get_label('Unlink Telegram') . '">' . PageBase::icon('close') . '</button>' .
			notification_switch('form-telegram-notify', ($flags & USER_FLAG_TELEGRAM) != 0, get_label('The notifications in Telegram: the urgent ones at once, the others once an hour.'));
		// The user tries it on themselves (api/ops/telegram.php, test): an urgent notification, and one that waits
		// for the hourly message.
		if (!is_null($_profile) && $_profile->user_id == $user_id)
		{
			$html .=
				'<div class="tg-test"><span>' . get_label('Send a test notification') . ':</span>' .
				'<button onclick="tgTest(true)" title="' . get_label('As an urgent notification: it comes at once.') . '">' . get_label('now~test') . '</button>' .
				'<button onclick="tgTest(false)" title="' . get_label('As any other notification: it comes with the others, once an hour.') . '">' . get_label('within an hour') . '</button></div>';
		}
		return $html;
	}
	if (is_null($_profile) || $_profile->user_id != $user_id)
	{
		return '<span class="tg-none">' . get_label('not linked') . '</span>';
	}
	return
		'<button onclick="tgLink(' . $user_id . ', ' . htmlspecialchars(json_encode(telegram_link_url($user_id)), ENT_QUOTES, 'UTF-8') . ')">' . PageBase::icon('send') . get_label('Link Telegram') . '</button>' .
		'<span class="tg-wait" id="form-telegram-wait" style="display:none">' . get_label('Press Start in the chat with the bot that has opened, and come back here.') . '</span>';
}

// The control, with its script. Nothing without the bot (is_telegram_on()).
function show_telegram_control($user_id)
{
	if (!is_telegram_on())
	{
		return;
	}
	echo '<div class="tg-ctl" id="form-telegram">' . telegram_control_html($user_id) . '</div>';
?>
	<script>
	var tgTimer = null;

	function tgRefresh(userId)
	{
		http.get("form/telegram_link.php?part&user_id=" + userId, function(html) { $("#form-telegram").html(html); });
	}

	// The link opens the bot - in the app, or in another tab. Meanwhile the control asks the site every few
	// seconds whether the chat is linked, for as long as the link works.
	function tgLink(userId, url)
	{
		window.open(url, "_blank");
		$("#form-telegram-wait").show();
		if (tgTimer)
		{
			clearInterval(tgTimer);
		}
		var tries = 0;
		tgTimer = setInterval(function()
		{
			if (++tries > 400 || $("#form-telegram").length == 0)
			{
				clearInterval(tgTimer);
				tgTimer = null;
				return;
			}
			http.get("form/telegram_link.php?part&user_id=" + userId, function(html)
			{
				if (html.indexOf("data-linked") >= 0 && tgTimer)
				{
					clearInterval(tgTimer);
					tgTimer = null;
					$("#form-telegram").html(html);
				}
			});
		}, 3000);
	}

	function tgUnlink(userId)
	{
		dlg.yesNo("<?php echo get_label('Unlink Telegram? The notifications will not come there any more.'); ?>", null, null, function()
		{
			json.post("api/ops/telegram.php", { op: "unlink", user_id: userId }, function() { tgRefresh(userId); });
		});
	}

	// A notification to themselves, to see that Telegram works. It goes as the switch is saved, not as it is in
	// the form: turned off, the notifications do not go there - and the site says so.
	function tgTest(urgent)
	{
		json.post("api/ops/telegram.php", { op: "test", urgent: urgent ? 1 : 0 }, function(obj)
		{
			var text;
			if (!urgent)
			{
				text = <?php echo json_encode(get_label('The notification will come to Telegram with the others, within the hour.')); ?>;
			}
			else if (obj.sent)
			{
				text = <?php echo json_encode(get_label('The notification has been sent to Telegram.')); ?>;
			}
			else
			{
				text = <?php echo json_encode(get_label('Telegram has not taken the notification now. It will try again with the others, within the hour.')); ?>;
			}
			dlg.info(text);
		});
	}

	// What the switch of the control says, for the request that saves the form: nothing when there is no switch -
	// no chat linked - and the flag is left as it is.
	function tgFillRequest(request)
	{
		var s = $("#form-telegram-notify");
		if (s.length > 0)
		{
			request.telegram = s.prop("checked") ? 1 : 0;
		}
	}
	</script>
<?php
}

?>