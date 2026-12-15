<?php

require_once '../../include/api.php';

define('CURRENT_VERSION', 0);

// The notifications of the user who is logged in - see include/notification.php. Nobody touches
// those of another user: every query is limited by the user id.
class ApiPage extends OpsApiPageBase
{
	//-------------------------------------------------------------------------------------------------------
	// delete
	//-------------------------------------------------------------------------------------------------------
	function delete_op()
	{
		global $_profile;

		check_permissions(PERMISSION_USER);
		$notification_id = (int)get_required_param('notification_id');
		Db::exec(get_label('notification'), 'DELETE FROM notifications WHERE id = ? AND user_id = ?', $notification_id, $_profile->user_id);
	}

	function delete_op_help()
	{
		$help = new ApiHelp(PERMISSION_USER, 'Delete a notification of the current user.');
		$help->request_param('notification_id', 'Notification id.');
		return $help;
	}

	//-------------------------------------------------------------------------------------------------------
	// read
	//-------------------------------------------------------------------------------------------------------
	// The pages mark notifications read so, by POST from their scripts: a link of the daily email
	// (email_request.php), and notifications.php the ones it shows. A GET of them - a mail gateway
	// opening the links it lets through, and following the redirects - does not.
	function read_op()
	{
		global $_profile;

		check_permissions(PERMISSION_USER);
		$ids = array();
		foreach (explode(',', (string)get_required_param('notification_id')) as $id)
		{
			if ((int)$id > 0)
			{
				$ids[] = (int)$id;
			}
		}
		if (count($ids) > 0)
		{
			Db::exec(get_label('notification'), 'UPDATE notifications SET is_read = 1 WHERE user_id = ? AND id IN (' . implode(',', $ids) . ')', $_profile->user_id);
		}
	}

	function read_op_help()
	{
		$help = new ApiHelp(PERMISSION_USER, 'Mark notifications of the current user as read.');
		$help->request_param('notification_id', 'Notification id, or several of them separated by commas.');
		return $help;
	}

	//-------------------------------------------------------------------------------------------------------
	// read_all
	//-------------------------------------------------------------------------------------------------------
	function read_all_op()
	{
		global $_profile;

		check_permissions(PERMISSION_USER);
		Db::exec(get_label('notification'), 'UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0', $_profile->user_id);
	}

	function read_all_op_help()
	{
		$help = new ApiHelp(PERMISSION_USER, 'Mark all notifications of the current user as read.');
		return $help;
	}

	//-------------------------------------------------------------------------------------------------------
	// delete_all
	//-------------------------------------------------------------------------------------------------------
	function delete_all_op()
	{
		global $_profile;

		check_permissions(PERMISSION_USER);
		Db::exec(get_label('notification'), 'DELETE FROM notifications WHERE user_id = ?', $_profile->user_id);
	}

	function delete_all_op_help()
	{
		$help = new ApiHelp(PERMISSION_USER, 'Delete all notifications of the current user.');
		return $help;
	}
}

$page = new ApiPage();
$page->run('Notification Operations', CURRENT_VERSION);

?>
