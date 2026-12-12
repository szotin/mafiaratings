<?php 

require_once 'include/general_page_base.php';
require_once 'include/pages.php';
require_once 'include/game.php';
require_once 'include/updater.php';
require_once 'include/cards.php';

define('COL_WIDTH', 80);

class Page extends GeneralPageBase
{
	protected function show_body()
	{
		global $_page;
	
		check_permissions(PERMISSION_ADMIN);
		
		echo '<table class="bordered light" width="100%">';
		// The names of the columns once, at the top: the first row of a table is drawn as its head (site.css),
		// and a script there would look unlike all the others.
		echo '<tr class="darker"><td class="tb-btns"></td><td></td>';
		foreach (array('Runs', 'Batches', 'Items', 'Batches per run', 'Items per batch', '1000 items execution time', 'Batch overhead time', 'Items per minute') as $column)
		{
			echo '<td width="' . COL_WIDTH . '">' . $column . '</td>';
		}
		echo '</tr>';
		$query = new DbQuery('SELECT name, filename FROM maintenance_scripts ORDER BY name');
		while ($row = $query->next())
		{
			list ($script_name, $scrtipt_filename) = $row;
			
			// A script registers itself the first time it runs, and its row stays when the script is
			// deleted - every one-off repair leaves one behind. Such a row is shown faded, runs nothing
			// and can be deleted.
			$script_exists = file_exists($scrtipt_filename . '.php');
			
			$script_batches = 0;
			$script_logs = false;
			$tasks = array();
			$query1 = new DbQuery('SELECT name, batches, runs, items, times, items_times, items_items FROM maintenance_tasks WHERE script_name = ? ORDER BY num', $script_name);
			while ($row1 = $query1->next())
			{
				$task = new stdClass();
				list ($task->name, $task->batches, $task->runs, $task->items, $task->times, $task->items_times, $task->items_items) = $row1;
				$task->average_item_time = Updater::averageItemTime($task->batches, $task->items, $task->times, $task->items_items, $task->items_times);
				$task->has_average_item_time = (abs($task->average_item_time) > 0.00001);
				$task->average_const_time = Updater::averageConstTime($task->batches, $task->items, $task->times, $task->items_items, $task->items_times);
				$task->has_average_const_time = (abs($task->average_const_time) > 0.00001);
				$task->log_filename = 'logs/'.$script_name.'.'.$task->name.'.log';
				$task->log_exists = file_exists($task->log_filename);
				$tasks[] = $task;
				$script_batches += $task->batches;
				$script_logs = $script_logs || $task->log_exists;
			}
			
			// The faded cells are the ones with the words: a faded menu would open faded too.
			$td = $script_exists ? '<td' : '<td style="opacity: .5;"';
			
			// What can be done with the script and with each task of it, under "≡" (card_row_menu()).
			$items = array();
			if ($script_exists)
			{
				$items[] = array('runScript(\'' . $scrtipt_filename . '\')', 'resume.png', 'Run ' . $script_name);
				if ($script_batches > 0)
				{
					$items[] = array('deleteStats(\'' . $script_name . '\')', 'delete.png', 'Delete all statistics for ' . $script_name);
				}
				if ($script_logs)
				{
					$items[] = array('deleteLog(\'' . $script_name . '\')', 'delete.png', 'Delete all logs for ' . $script_name);
				}
			}
			else
			{
				$items[] = array('deleteScript(\'' . $script_name . '\')', 'delete.png', 'Delete ' . $script_name . ' from this list, with its statistics and logs');
			}
			echo '<tr class="darker">';
			echo '<td class="tb-btns">' . card_row_menu($items, $script_name) . '</td>';
			echo $td . '><b>'.$script_name.'</b>'.($script_exists ? '' : ' - '.$scrtipt_filename.'.php is deleted').'</td>';
			echo '<td colspan="8"></td></tr>';
			foreach ($tasks as $task)
			{
				$items = array();
				if ($script_exists)
				{
					$items[] = array('runScript(\'' . $scrtipt_filename . '\', \'' . $task->name . '\')', 'resume.png', 'Run ' . $task->name);
				}
				if ($task->log_exists)
				{
					$items[] = array('viewLog(\'' . $script_name . '\', \'' . $task->name . '\')', 'log.png', 'View log');
				}
				if ($task->batches > 0)
				{
					$items[] = array('deleteStats(\'' . $script_name . '\', \'' . $task->name . '\')', 'delete.png', 'Delete statistics');
				}
				if ($task->log_exists)
				{
					$items[] = array('deleteLog(\'' . $script_name . '\', \'' . $task->name . '\')', 'delete.png', 'Delete log');
				}
				echo '<tr>';
				echo '<td class="tb-btns">' . card_row_menu($items, $script_name . '.' . $task->name) . '</td>';
				
				echo $td . '>'.$task->name.'</td>';
				echo $td . '>'.$task->runs.'</td>';
				echo $td . '>'.$task->batches.'</td>';
				echo $td . '>'.$task->items.'</td>';
				echo $td . '>'.($task->runs > 0 ? format_float($task->batches/$task->runs, 1) : '').'</td>';
				echo $td . '>'.($task->batches > 0 ? format_float($task->items/$task->batches, 1) : '').'</td>';
				echo $td . '>'.($task->has_average_item_time ? format_float($task->average_item_time * 1000, 1).'s' : '').'</td>';
				echo $td . '>'.($task->has_average_const_time ? format_float($task->average_const_time, 2).'s' : '').'</td>';
				echo $td . '>'.($task->has_average_item_time ? format_float(60/$task->average_item_time, 1) : '').'</td>';
				echo '</tr>';
			}
		}
		echo '</table>';
	}
	
	protected function js()
	{
?>
		function runScript(script, task)
		{
			let url = "form/run_script.php?script=" + script;
			if (task)
			{
				url += "&task=" + task;
			}
			dlg.form(url, refr, 400);
		}
		
		function deleteStats(script, task)
		{
			if (task)
				dlg.yesNo("Are you sure you want to delete " + script + "." + task + " statistics?", null, null, function() 
				{
					json.post("api/ops/repair.php",
					{
						op: "delete_task_stats"
						, script: script
						, task: task
					}, refr);
				});
			else
				dlg.yesNo("Are you sure you want to delete all " + script + " statistics?", null, null, function() 
				{
					json.post("api/ops/repair.php",
					{
						op: "delete_task_stats"
						, script: script
					}, refr);
				});
		}
		
		function deleteScript(script)
		{
			dlg.yesNo("Are you sure you want to delete " + script + " with all its statistics and logs?", null, null, function()
			{
				json.post("api/ops/repair.php",
				{
					op: "delete_script"
					, script: script
				}, refr);
			});
		}
		
		// The logs folder is closed to the web; view_log.php shows a log to an administrator.
		function viewLog(script, task)
		{
			window.location.assign("view_log.php?script=" + encodeURIComponent(script) + "&task=" + encodeURIComponent(task));
		}
		
		function deleteLog(script, task)
		{
			if (task)
				dlg.yesNo("Are you sure you want to delete " + script + "." + task + " log file?", null, null, function() 
				{
					json.post("api/ops/repair.php",
					{
						op: "delete_log"
						, script: script
						, task: task
					}, refr);
				});
			else
				dlg.yesNo("Are you sure you want to delete all log files for " + script + "?", null, null, function() 
				{
					json.post("api/ops/repair.php",
					{
						op: "delete_log"
						, script: script
						, task: task
					}, refr);
				});
		}
<?php
	}
}

$page = new Page();
$page->run('Maintenance tasks');

?>
