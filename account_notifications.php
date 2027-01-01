<?php

require_once 'include/account_page.php';
require_once 'include/telegram_control.php';

// The tab Notifications of the settings of the account (include/account_page.php): how the notifications of the site
// (include/notification.php) reach the user besides the bell - the daily email, Telegram - and the test that shows
// they do. The switches are saved as they are turned: there is nothing else on the tab to save with them.
class Page extends AccountPageBase
{
	protected function show_body()
	{
		global $_profile;

		$email = trim($_profile->user_email);
		AccountPageBase::start_section(get_label('By email'));
		if ($email == '')
		{
			AccountPageBase::row('', '<span class="acc-note">' . get_label('Your account has no email. Enter it on the tab [0].', '<a href="account_login.php">' . get_label('Sign-in') . '</a>') . '</span>');
		}
		else
		{
			AccountPageBase::row(get_label('Email'), '<div class="tg-ctl"><span>' . htmlspecialchars($email, ENT_QUOTES, 'UTF-8') . '</span>' .
				notification_switch('form-notify', ($_profile->user_flags & USER_FLAG_NOTIFY) != 0, get_label('A daily email with the notifications you have not read.')) . '</div>');
			AccountPageBase::row('', '<span class="acc-note">' . get_label('A daily email with the notifications you have not read.') . '</span>');
		}
		AccountPageBase::end_section();

		if (is_telegram_on())
		{
			AccountPageBase::start_section('Telegram');
			$user_id = $this->user_id;
			AccountPageBase::row('Telegram', PageBase::capture(function() use ($user_id)
			{
				show_telegram_control($user_id);
			}));
			AccountPageBase::row('', '<span class="acc-note">' . get_label('The notifications in Telegram: the urgent ones at once, the others once an hour.') . '</span>');
			AccountPageBase::end_section();
		}

		// Both ways at once, as they are saved (api/ops/notification.php, test).
		AccountPageBase::start_section(get_label('Test notification'));
		AccountPageBase::row('', '<div class="ntf-test">' .
			'<button onclick="testNotification(true)" title="' . get_label('As an urgent notification: it comes at once, by email and in Telegram.') . '">' . get_label('now~test') . '</button>' .
			'<button onclick="testNotification(false)" title="' . get_label('As any other notification: it comes with the others - in Telegram within the hour, by email with the daily email.') . '">' . get_label('with the others') . '</button>' .
			'</div>');
		AccountPageBase::row('', '<span class="acc-note">' . get_label('A notification you have read on the site is not sent any more. After the test, do not open the bell until it comes.') . '</span>');
		AccountPageBase::end_section();

		echo '<p class="acc-more"><a href="notifications.php">' . get_label('All notifications') . '</a></p>';
	}

	protected function js()
	{
		parent::js();
?>
		$("#form-notify").on("change", function()
		{
			json.post("api/ops/user.php", { op: 'edit', notify: this.checked ? 1 : 0 });
		});

		// The switch of Telegram is drawn again when Telegram is linked (include/telegram_control.php): caught on the document.
		$(document).on("change", "#form-telegram-notify", function()
		{
			json.post("api/ops/user.php", { op: 'edit', telegram: this.checked ? 1 : 0 });
		});

		// What has come of it is the message of the response, shown by json.post itself.
		function testNotification(urgent)
		{
			json.post("api/ops/notification.php", { op: "test", urgent: urgent ? 1 : 0 });
		}
<?php
	}
}

$page = new Page();
$page->run(get_label('Notifications'));

?>
