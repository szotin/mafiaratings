<?php

require_once 'include/event.php';
require_once 'include/pages.php';
require_once 'include/event_mailing.php';
require_once 'include/cards.php';

define('PAGE_SIZE', USERS_PAGE_SIZE);

class Page extends EventPageBase
{
	// What the players get: the notification the mailing makes, in the language most of them will see it in.
	private function sample_text()
	{
		global $_lang;
		$lang = get_event_email_lang($_lang, $this->mailing_langs);
		// The names in that language too, as send_emails.php writes them.
		list($event_name_id, $club_name_id) = Db::record(get_label('event'), 'SELECT e.name_id, c.name_id FROM events e JOIN clubs c ON c.id = e.club_id WHERE e.id = ?', $this->id);
		$text = in_lang($lang, function() use ($event_name_id, $club_name_id)
		{
			global $_lang;
			return event_mailing_text($this->mailing_type, $this->id,
				notification_name_of($event_name_id, $_lang), notification_name_of($club_name_id, $_lang),
				$this->start_time, $this->timezone, $this->address);
		});
		return array($text, $lang);
	}
	
	protected function prepare()
	{
		global $_profile;
		
		parent::prepare();
		
		if (!isset($_REQUEST['mailing_id']))
		{
			throw new FatalExc(get_label('Unknown [0]', get_label('mailing')));
		}
		$this->mailing_id = (int)$_REQUEST['mailing_id'];

		// A mailing of this event only: the permission is checked for the club of the event (id), and a
		// mailing of another club's event would show its recipients to a manager of this one.
		list($this->send_time, $this->mailing_type, $this->mailing_langs, $this->mailing_status) =
			Db::record(get_label('mailing'), 'SELECT send_time, type, langs, status FROM event_mailings WHERE id = ? AND event_id = ?', $this->mailing_id, $this->id);

		$this->_title = get_label('Mailing for [0]', $this->get_full_name());
		check_permissions(PERMISSION_CLUB_MANAGER, $this->club_id);
	}
	
	protected function show_body()
	{
		global $_profile, $_page, $_lang;
		
		list($text, $this->lang) = $this->sample_text();
		
		$timezone = get_timezone();
		echo '<table class="bordered light" width="100%">';
		echo '<tr class="th darker"><td>' . get_label('Notification') . '</td>';
		echo '<td width="100">' . get_lang_str($this->lang) . '</td>';
		echo '<td width="160">' . format_date($this->send_time, $timezone, true) . '</td></tr>';
		// Without its links: "I am coming" and "Not this time" would change the participation of the
		// manager who looks at it, in the event itself. Their words stay, to show what the players get.
		echo '<tr><td colspan="3">' . strip_tags($text, '<b>') . '</td></tr>';
		echo '</table>';

		if ($this->mailing_status == MAILING_SENDING || $this->mailing_status == MAILING_COMPLETE)
		{
			list ($count) = Db::record(get_label('email'), 'SELECT count(*) FROM event_mailing_recipients WHERE mailing_id = ?', $this->mailing_id);
			show_pages_navigation(PAGE_SIZE, $count);
		
			// The people it was sent to: a list of players of the v3 design, after ratings.php.
			echo '<div class="sheet"><table class="tbl">';
			echo '<thead><tr><th scope="col">' . get_label('Sent to') . '</th><th class="num" scope="col">' . get_label('Send time') . '</th></tr></thead><tbody>';
			
			$query = new DbQuery(
				'SELECT u.id, nu.name, u.icon, r.time'.
				' FROM event_mailing_recipients r'.
				' JOIN users u ON r.user_id = u.id'.
				' JOIN names nu ON nu.id = u.name_id AND (nu.langs & '.$_lang.') <> 0'.
				' WHERE r.mailing_id = ?'.
				' ORDER BY nu.name'.
				' LIMIT ' . ($_page * PAGE_SIZE) . ',' . PAGE_SIZE, 
				$this->mailing_id);
			while ($row = $query->next())
			{
				list($user_id, $user_name, $user_icon, $send_time) = $row;
				echo '<tr><td><a class="who" href="user_info.php?id=' . $user_id . '&bck=1">' . card_avatar($this->user_pic, $user_id, $user_name, $user_icon, '') .
					'<span class="who-txt"><span class="who-name">' . $user_name . '</span></span></a></td>';
				echo '<td class="num dim">' . format_date($send_time, $timezone, true) . '</td></tr>';
			}
			
			echo '</tbody></table></div>';
			show_pages_navigation(PAGE_SIZE, $count);
		}
	}
}

$page = new Page();
$page->run(get_label('view event mailing'));

?>
