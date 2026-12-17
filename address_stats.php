<?php

require_once 'include/address.php';
require_once 'include/general_stats_view.php';

class Page extends AddressPageBase
{
	protected $login_required = true; // see PageBase

	protected function prepare()
	{
		parent::prepare();
		
		// the dates of the filter are where the games were
		list($timezone) = Db::record(get_label('address'), 'SELECT c.timezone FROM addresses a JOIN cities c ON a.city_id = c.id WHERE a.id = ?', $this->id);
		date_default_timezone_set($timezone);
	}
	
	protected function show_body()
	{
		$filter = isset($_REQUEST['filter']) ? (int)$_REQUEST['filter'] : 0;
		$kinds = array('tournament', 'rating');
		$ccc_filter = NULL;
		show_stats_toolbar($ccc_filter, $kinds, $filter);
		
		$condition = new SQL(' AND g.event_id IN (SELECT id FROM events WHERE address_id = ?)', $this->id);
		$condition->add(stats_filter_condition($kinds, $filter));
		show_general_stats($condition, 'address_games.php?bck=1&id=' . $this->id);
	}
}

$page = new Page();
$page->run(get_label('General stats'));

?>