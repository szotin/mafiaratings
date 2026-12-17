<?php

require_once 'include/club.php';
require_once 'include/general_stats_view.php';

class Page extends ClubPageBase
{
	protected $login_required = true; // see PageBase

	protected function prepare()
	{
		parent::prepare();
		
		// the dates of the filter are where the games were
		list($timezone) = Db::record(get_label('club'), 'SELECT i.timezone FROM clubs c JOIN cities i ON c.city_id = i.id WHERE c.id = ?', $this->id);
		date_default_timezone_set($timezone);
	}
	
	protected function show_body()
	{
		$filter = isset($_REQUEST['filter']) ? (int)$_REQUEST['filter'] : 0;
		$kinds = array('tournament', 'rating');
		$ccc_filter = NULL;
		show_stats_toolbar($ccc_filter, $kinds, $filter);
		
		$condition = new SQL(' AND g.club_id = ?', $this->id);
		$condition->add(stats_filter_condition($kinds, $filter));
		show_general_stats($condition, 'club_games.php?bck=1&id=' . $this->id);
	}
}

$page = new Page();
$page->run(get_label('General stats'));

?>