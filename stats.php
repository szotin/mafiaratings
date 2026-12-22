<?php

require_once 'include/place.php';
require_once 'include/general_stats_view.php';

class Page extends PlacePageBase
{
	protected $login_required = true; // see PageBase

	protected function prepare()
	{
		parent::prepare();
		
		// the dates of the filter are the viewer's
		date_default_timezone_set(get_timezone());
	}
	
	protected function show_body()
	{
		$filter = isset($_REQUEST['filter']) ? (int)$_REQUEST['filter'] : 0;
		$kinds = array('tournament', 'rating');
		$ccc_filter = new CCCFilter('ccc', CCCF_CLUB . CCCF_ALL);
		show_stats_toolbar($ccc_filter, $kinds, $filter);
		
		$condition = new SQL();
		$condition->add(stats_filter_condition($kinds, $filter));
		$condition->add(stats_ccc_condition($ccc_filter));
		show_general_stats($condition, $this->place_url('games.php?bck=1'));
	}
}

$page = new Page();
$page->run(get_label('General stats'));

?>