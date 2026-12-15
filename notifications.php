<?php

require_once 'include/general_page_base.php';
require_once 'include/notification.php';
require_once 'include/pages.php';

define('PAGE_SIZE', 30);

// What the site has told the user - see include/notification.php - newest first. Those not read
// before are marked, and are read once they are shown - by the script of the page: the bell in the
// header counts them no more.
// The user deletes them one by one (the cross of a notification) or all at once.
class Page extends GeneralPageBase
{
	// Set to nothing from the start: a guest - a session that has expired, a bookmark - is stopped in
	// prepare() by check_permissions(), before they are read, and the page still writes its script
	// (js_on_load()) to ask them to sign in. count(NULL) there is a fatal error on PHP 8, in the middle of
	// that script, and the sign-in dialog would never come.
	private $notifications = array();
	private $count = 0;
	private $unread_left = 0;
	private $shown_unread = array(); // the ids of the notifications shown that were not read: the script reads them

	protected function prepare()
	{
		global $_profile, $_page;

		parent::prepare();
		check_permissions(PERMISSION_USER);

		list($this->count) = Db::record(get_label('notification'), 'SELECT COUNT(*) FROM notifications WHERE user_id = ?', $_profile->user_id);
		// A page that is not there any more - its last notification was deleted: the last one that is.
		if ($_page > 0 && $_page * PAGE_SIZE >= $this->count)
		{
			$last_page = get_last_page(PAGE_SIZE, $this->count);
			throw new RedirectExc('notifications.php' . ($last_page > 0 ? '?page=' . $last_page : ''));
		}
		$this->notifications = array();
		$unread = array();
		$query = new DbQuery(
			'SELECT id, time, text, url, is_read FROM notifications WHERE user_id = ? ORDER BY id DESC LIMIT ' . ($_page * PAGE_SIZE) . ',' . PAGE_SIZE,
			$_profile->user_id);
		while ($row = $query->next())
		{
			$this->notifications[] = $row;
			if (!$row[4])
			{
				$unread[] = (int)$row[0];
			}
		}
		// Read once shown - but marked by the script of the page, by POST (js_on_load()), not by this GET:
		// the link "All notifications" of the daily email comes here, and a mail gateway that opens the
		// links of the emails, follows the redirects and keeps the cookies would read them all for the
		// user. The bell in the header does not count them already (bell_unread()); nor does Mark all.
		$this->shown_unread = $unread;
		$this->unread_left = unread_notifications_count($_profile->user_id) - count($unread);
	}

	// The bell counts what is left once the shown ones are read.
	protected function bell_unread()
	{
		return $this->unread_left;
	}

	protected function js_on_load()
	{
		parent::js_on_load();
		if (count($this->shown_unread) > 0)
		{
			echo 'json.post("api/ops/notification.php", { op: "read", notification_id: "' . implode(',', $this->shown_unread) . '" }, function() {}, function() { return true; });';
		}
	}

	// The unread ones on the other pages can be read all at once, and all of them deleted.
	protected function title_actions()
	{
		$actions = '';
		if ($this->unread_left > 0)
		{
			$actions .= '<button type="button" class="btn" onclick="readAllNotifications()">' . get_label('Mark all as read') . '</button>';
		}
		if ($this->count > 0)
		{
			$actions .= '<button type="button" class="btn" onclick="deleteAllNotifications(' . htmlspecialchars(json_encode(get_label('Are you sure you want to delete all notifications?')), ENT_QUOTES, 'UTF-8') . ')">' . PageBase::icon('trash') . '<span>' . get_label('Delete all') . '</span></button>';
		}
		return $actions;
	}

	protected function show_body()
	{
		$timezone = get_timezone();
		// For the attributes title and aria-label: a quote in a translation would end them.
		$delete_title = htmlspecialchars(get_label('Delete notification'), ENT_QUOTES, 'UTF-8');
		show_pages_navigation(PAGE_SIZE, $this->count);
		echo '<div class="sheet"><ul class="ntf-list">';
		if (count($this->notifications) == 0)
		{
			echo '<li class="ntf-empty">' . get_label('No notifications yet.') . '</li>';
		}
		foreach ($this->notifications as $row)
		{
			list($id, $time, $text, $url, $is_read) = $row;
			echo '<li class="ntf' . ($is_read ? '' : ' unread') . '" id="ntf' . $id . '"><div class="ntf-body">';
			echo '<div class="ntf-text">' . notification_back_links($text) . '</div>';
			echo '<div class="ntf-meta"><time>' . format_date($time, $timezone, true) . '</time>';
			if ($url != '')
			{
				echo '<a href="' . htmlspecialchars(notification_back_url($url), ENT_QUOTES, 'UTF-8') . '">' . get_label('Open') . '</a>';
			}
			echo '</div></div>';
			echo '<button type="button" class="ntf-del" onclick="deleteNotification(' . $id . ')" title="' . $delete_title . '" aria-label="' . $delete_title . '">' . PageBase::icon('close') . '</button>';
			echo '</li>';
		}
		echo '</ul></div>';
		show_pages_navigation(PAGE_SIZE, $this->count);
	}

	protected function js()
	{
		parent::js();
?>
		// The notification goes from the list at once. When there are several pages, the page is shown
		// again: the first notification of the next one comes up to this one, and the pages are counted
		// anew. So it is when the page is left empty - with the words that there are none.
		var ntfSeveralPages = <?php echo ($this->count > PAGE_SIZE) ? 'true' : 'false'; ?>;
		function deleteNotification(id)
		{
			json.post("api/ops/notification.php", { op: 'delete', notification_id: id }, function()
			{
				$('#ntf' + id).remove();
				if (ntfSeveralPages || $('.ntf-list .ntf').length == 0)
				{
					refr();
				}
			});
		}

		function readAllNotifications()
		{
			json.post("api/ops/notification.php", { op: 'read_all' }, refr);
		}

		function deleteAllNotifications(confirmMessage)
		{
			dlg.yesNo(confirmMessage, null, null, function()
			{
				json.post("api/ops/notification.php", { op: 'delete_all' }, function()
				{
					goTo('notifications.php');
				});
			});
		}
<?php
	}
}

$page = new Page();
$page->run(get_label('Notifications'));

?>
