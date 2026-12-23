<?php

// The bot of the site in Telegram, for the administrators: whether it is there, and where Telegram sends what is
// written to it - with a button that tells Telegram the webhook of this site (api/ops/telegram.php, setup). See
// include/telegram.php.

require_once 'include/general_page_base.php';
require_once 'include/telegram.php';

class Page extends GeneralPageBase
{
	protected function show_body()
	{
		check_permissions(PERMISSION_ADMIN);

		if (!is_telegram_on())
		{
			echo '<p>' . get_label('There is no Telegram bot: TELEGRAM_BOT_TOKEN and TELEGRAM_BOT_NAME are not set.') . '</p>';
			return;
		}

		$webhook = get_server_url() . '/telegram_bot.php';
		echo '<table class="bordered light" width="100%">';
		echo '<tr class="darker"><td width="200"></td><td></td></tr>';
		try
		{
			$me = telegram_api('getMe');
			echo '<tr><td>' . get_label('Bot') . '</td><td><a href="https://t.me/' . htmlspecialchars($me->username, ENT_QUOTES, 'UTF-8') . '" target="_blank">@' . htmlspecialchars($me->username, ENT_QUOTES, 'UTF-8') . '</a> - ' . htmlspecialchars($me->first_name, ENT_QUOTES, 'UTF-8') . '</td></tr>';
			if (strcasecmp($me->username, TELEGRAM_BOT_NAME) != 0)
			{
				echo '<tr><td></td><td><b>' . get_label('TELEGRAM_BOT_NAME is [0], but the token is of [1].', htmlspecialchars(TELEGRAM_BOT_NAME, ENT_QUOTES, 'UTF-8'), '@' . htmlspecialchars($me->username, ENT_QUOTES, 'UTF-8')) . '</b></td></tr>';
			}

			$info = telegram_api('getWebhookInfo');
			$url = isset($info->url) ? $info->url : '';
			echo '<tr><td>' . get_label('Webhook') . '</td><td>' . ($url == '' ? get_label('not set') : htmlspecialchars($url, ENT_QUOTES, 'UTF-8'));
			if ($url != $webhook)
			{
				echo ' - <b>' . get_label('it must be [0]', htmlspecialchars($webhook, ENT_QUOTES, 'UTF-8')) . '</b>';
			}
			echo '</td></tr>';
			if (isset($info->pending_update_count) && $info->pending_update_count > 0)
			{
				echo '<tr><td>' . get_label('Waiting') . '</td><td>' . (int)$info->pending_update_count . '</td></tr>';
			}
			if (isset($info->last_error_message))
			{
				echo '<tr><td>' . get_label('Last error') . '</td><td>' . htmlspecialchars($info->last_error_message, ENT_QUOTES, 'UTF-8');
				if (isset($info->last_error_date))
				{
					echo ' (' . date('Y-m-d H:i', (int)$info->last_error_date) . ' UTC)';
				}
				echo '</td></tr>';
			}
		}
		catch (Exception $e)
		{
			echo '<tr><td>' . get_label('Error') . '</td><td>' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . '</td></tr>';
		}
		list($linked) = Db::record(get_label('user'), 'SELECT COUNT(*) FROM users WHERE telegram_id IS NOT NULL');
		echo '<tr><td>' . get_label('Accounts linked') . '</td><td>' . (int)$linked . '</td></tr>';
		echo '</table>';

		echo '<p><button onclick="setupBot()">' . PageBase::icon('send') . get_label('Set the bot up') . '</button></p>';

		// A notification to this administrator alone, to see what the users get (api/ops/telegram.php, test).
		echo '<p>' . get_label('A test notification goes to your own Telegram, linked in the settings of your account, and nowhere else. It stays among your notifications on the site.') . '</p>';
		echo '<p><button onclick="testBot(true)">' . get_label('Send a test notification now') . '</button> ';
		echo '<button onclick="testBot(false)">' . get_label('Send a test notification in the digest') . '</button></p>';
	}

	protected function js()
	{
?>
		function setupBot()
		{
			json.post("api/ops/telegram.php", { op: "setup" }, refr);
		}

		function testBot(urgent)
		{
			json.post("api/ops/telegram.php", { op: "test", urgent: urgent ? 1 : 0 }, function(obj)
			{
				var text;
				if (!urgent)
				{
					text = <?php echo json_encode(get_label('The notification will come to Telegram with the next run of send_emails.php, within the hour.')); ?>;
				}
				else if (obj.sent)
				{
					text = <?php echo json_encode(get_label('The notification has been sent to Telegram.')); ?>;
				}
				else
				{
					text = <?php echo json_encode(get_label('Telegram has not taken the notification: the error is in the log of the site. It will go with the next run of send_emails.php.')); ?>;
				}
				dlg.info(text);
			});
		}
<?php
	}
}

$page = new Page();
$page->run('Telegram');

?>