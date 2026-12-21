<?php

require_once 'include/club.php';
require_once 'include/pages.php';
require_once 'include/club.php';

define('PAGE_SIZE', LOG_PAGE_SIZE);

class Page extends ClubPageBase
{
	private $objects;
	private $filter_obj;
	private $filter_obj_id;
	private $filter_user_id;
	private $filter_user_name;
	
	protected function prepare()
	{
		global $_lang;
		
		parent::prepare();
		check_permissions(PERMISSION_CLUB_MANAGER, $this->id);
		
		$this->objects = prepare_log_objects();
		
		$this->filter_obj = '';
		$this->filter_obj_id = 0;
		$this->filter_user_id = 0;
		$this->filter_user_name = '';
		if (isset($_REQUEST['obj']))
		{
			$this->filter_obj = $_REQUEST['obj'];
			if (isset($_REQUEST['obj_id']))
			{
				$this->filter_obj_id = $_REQUEST['obj_id'];
			}
		}
		
		if (isset($_REQUEST['user_id']))
		{
			$this->filter_user_id = (int)$_REQUEST['user_id'];
			if ($this->filter_user_id > 0)
			{
				list($this->filter_user_name) = Db::record(get_label('user'), 'SELECT nu.name FROM users u JOIN names nu ON nu.id = u.name_id AND (nu.langs & '.$_lang.') <> 0 WHERE u.id = ?', $this->filter_user_id);
			}
		}
	}

	protected function show_body()
	{
		global $_profile, $_page, $_lang;
		
		$filtered = false;
		$condition = new SQL(' WHERE l.club_id = ?', $this->id);
		if ($this->filter_obj != '')
		{
			$condition->add(' AND l.obj = ?', $this->filter_obj);
			$filtered = true;
		}
		if ($this->filter_obj_id > 0)
		{
			$condition->add(' AND l.obj_id = ?', $this->filter_obj_id);
			$filtered = true;
		}
		if ($this->filter_user_id > 0)
		{
			$condition->add(' AND l.user_id = ?', $this->filter_user_id);
			$filtered = true;
		}
		
		echo '<table class="transp" width="100%"><tr>';
		if ($filtered)
		{
			echo '<td width="36"><button class="icon" onclick="unfilter()" title="' . get_label('Remove all filters') . '">' . PageBase::icon('filter-off') . '</button></td>';
		}
		echo '<td><select id="obj" onChange="filterObj()">';
		show_option('', $this->filter_obj, 'All objects');
		foreach ($this->objects as $key => $value)
		{
			show_option($key, $this->filter_obj, $key);
		}
		echo '</select> ';
		show_user_input('use', $this->filter_user_name, '', get_label('Show actions of a specific user.'), 'filterUser');
		echo '</td></tr></table>';
		
		list ($count) = Db::record('log', 'SELECT count(*) FROM log l', $condition);
		show_pages_navigation(PAGE_SIZE, $count);
		
		$query = new DbQuery(
			'SELECT l.id, u.id, nu.name, l.time, l.obj, l.obj_id, l.message, l.page, (l.details IS NOT NULL) FROM log l' .
				' LEFT OUTER JOIN users u ON u.id = l.user_id' .
				' LEFT OUTER JOIN names nu ON nu.id = u.name_id AND (nu.langs & '.$_lang.') <> 0'.
				' LEFT OUTER JOIN clubs c ON c.id = l.club_id',
			$condition);
		$query->add(' ORDER BY l.time DESC, l.id DESC LIMIT ' . ($_page * PAGE_SIZE) . ',' . PAGE_SIZE);
		
		echo '<table class="bordered light" width="100%">';
		echo '<tr class="th darker">';
		echo '<td width="52"></td>';
		echo '<td width="150">' . get_label('Time') . '</td>';
		echo '<td>' . get_label('Page') . '</td>';
		echo '<td width="100">' . get_label('User') . '</td>';
		echo '<td width="120">' . get_label('Object') . '</td>';
		echo '<td width="120">' . get_label('Action') . '</td>';
		echo '</tr>';

		while ($row = $query->next())
		{
			list($log_id, $user_id, $user_name, $time, $obj, $obj_id, $message, $link, $has_details) = $row;
			echo '<tr>';
			
			echo '<td>';
			if ($has_details)
			{
				echo '<button class="icon" onclick="showDetails(' . $log_id . ')" title="' . get_label('Show details') . '">' . PageBase::icon('info') . '</button>';
			}
			else
			{
				echo '<img src="images/transp.png" width="24">';
			}
			if ($obj_id != NULL)
			{
				echo '<a class="ic-link" href="club_log.php?bck=1&id=' . $this->id . '&obj=' . $obj . '&obj_id=' . $obj_id . '" title="' . get_label('Show all log records of [0] [1]', get_log_object_name($obj), $obj_id) . '">' . PageBase::icon('filter') . '</a>';
			}
			echo '</td>';
			
			echo '<td class="dark" align="center">' . format_date($time, get_timezone(), true) . '</td>';
			
			echo '<td>' . $link . '</td>';
			
			echo '<td>';
			if ($user_id != NULL)
			{
				echo '<a href="user_info.php?bck=1&id=' . $user_id . '">' . $user_name . '</a>';
			}
			else
			{
				echo '&nbsp;';
			}
			echo '</td>';
			
			echo '<td>';
			if ($obj_id != NULL)
			{
				if (isset($this->objects[$obj]) && $this->objects[$obj] != NULL)
				{
					echo '<a href="' . $this->objects[$obj] . $obj_id . '">' . $obj . '&nbsp;' . $obj_id . '</a>';
				}
				else
				{
					echo $obj . '&nbsp;' . $obj_id;
				}
			}
			else
			{
				echo $obj;
			}
			echo '</td>';
			
			echo '<td>' . short_log_message($message) . '</td>';
		}
		echo '</table>';
		show_pages_navigation(PAGE_SIZE, $count);
	}
	
	protected function js()
	{
		parent::js();
		
		$no_filter = '?id=' . $this->id;
		
?>
		function showDetails(id)
		{
			function loaded(text, title)
			{
				dlg.info(text, title, 1000);
			}
			html.get("log_details.php?id=" + id, loaded);
		}

		function filterUser(data)
		{
			goTo({user_id:data.id});
		}

		function filterObj()
		{
			goTo({obj:$("#obj").val()});
		}

		function unfilter()
		{
			window.location.replace("<?php echo $no_filter; ?>");
		}
	<?php
	}
}

$page = new Page();
$page->run(get_label('Log'));

?>