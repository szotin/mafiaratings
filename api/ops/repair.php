<?php

// The admin's operations on the site itself: locking it, and clearing the stats and the logs of the
// maintenance scripts (maintenance_tasks.php). The repairs page that rebuilt icons, game stats,
// ratings and snapshots by hand is gone - the recurring scripts do all of that now.

require_once '../../include/api.php';

class ApiPage extends OpsApiPageBase
{
	//-------------------------------------------------------------------------------------------------------
	// lock
	//-------------------------------------------------------------------------------------------------------
	function lock_op()
	{
		check_permissions(PERMISSION_ADMIN);
		lock_site(true);
	}

	// No help. We want to keep this API internal.
	// function lock_op_help()
	// {
	// }

	function lock_op_permissions()
	{
		return PERMISSION_ADMIN;
	}

	//-------------------------------------------------------------------------------------------------------
	// unlock
	//-------------------------------------------------------------------------------------------------------
	function unlock_op()
	{
		check_permissions(PERMISSION_ADMIN);
		lock_site(false);
	}

	// No help. We want to keep this API internal.
	// function unlock_op_help()
	// {
	// }

	function unlock_op_permissions()
	{
		return PERMISSION_ADMIN;
	}

	//-------------------------------------------------------------------------------------------------------
	// delete_task_stats
	//-------------------------------------------------------------------------------------------------------
	function delete_task_stats_op()
	{
		check_permissions(PERMISSION_ADMIN);
		$script = get_required_param('script');
		$task = get_optional_param('task', null);
		if (is_null($task))
		{
			Db::exec('task stats', 'DELETE FROM maintenance_tasks WHERE script_name = ?', $script);
		}
		else
		{
			Db::exec('task stats', 'DELETE FROM maintenance_tasks WHERE script_name = ? AND name = ?', $script, $task);
		}
	}

	// No help. We want to keep this API internal.
	// function delete_task_stats_op_help()
	// {
		// $help = new ApiHelp(PERMISSION_ADMIN, '.');
		// return $help;
	// }

	function delete_task_stats_op_permissions()
	{
		return PERMISSION_ADMIN;
	}

	//-------------------------------------------------------------------------------------------------------
	// delete_log
	//-------------------------------------------------------------------------------------------------------
	function delete_log_op()
	{
		check_permissions(PERMISSION_ADMIN);
		$script = get_required_param('script');
		$task = get_optional_param('task', null);
		if (is_null($task))
		{
			$files = glob('../../logs/'.$script.'.*.log');
			foreach ($files as $file)
			{
				unlink($file);
			}
		}
		else if (!unlink('../../logs/'.$script.'.'.$task.'.log'))
		{
			throw new Exc('Unable to delete '.$script.'.'.$task.'.log');
		}
	}

	// No help. We want to keep this API internal.
	// function delete_log_op_help()
	// {
		// $help = new ApiHelp(PERMISSION_ADMIN, '.');
		// return $help;
	// }

	function delete_log_op_permissions()
	{
		return PERMISSION_ADMIN;
	}

	//-------------------------------------------------------------------------------------------------------
	// delete_script
	//-------------------------------------------------------------------------------------------------------
	// Forgets a maintenance script whose file is deleted: its row, the statistics of its tasks and their
	// logs. A script that is still there is refused - it would only register itself again on its next run.
	function delete_script_op()
	{
		check_permissions(PERMISSION_ADMIN);
		$script = get_required_param('script');
		list ($filename) = Db::record('script', 'SELECT filename FROM maintenance_scripts WHERE name = ?', $script);
		if (file_exists('../../' . $filename . '.php'))
		{
			throw new Exc($filename . '.php is not deleted.');
		}

		$tasks = array();
		$query = new DbQuery('SELECT name FROM maintenance_tasks WHERE script_name = ?', $script);
		while ($row = $query->next())
		{
			$tasks[] = $row[0];
		}

		Db::begin();
		Db::exec('task stats', 'DELETE FROM maintenance_tasks WHERE script_name = ?', $script);
		Db::exec('script', 'DELETE FROM maintenance_scripts WHERE name = ?', $script);
		Db::commit();

		// The names come from the database, not from the request.
		foreach ($tasks as $task)
		{
			$log = '../../logs/' . $script . '.' . $task . '.log';
			if (file_exists($log))
			{
				unlink($log);
			}
		}
	}

	// No help. We want to keep this API internal.
	// function delete_script_op_help()
	// {
	// }

	function delete_script_op_permissions()
	{
		return PERMISSION_ADMIN;
	}
}

// No version support. We want to keep this API internal.
$page = new ApiPage();
$page->run('Repair Operations', -1, PERMISSION_ADMIN);

?>
