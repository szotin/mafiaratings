<?php

require_once 'include/series.php';
require_once 'include/general_stats_view.php';

class Page extends SeriesPageBase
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
		$kinds = array('rating');
		$ccc_filter = new CCCFilter('ccc', CCCF_CLUB . CCCF_ALL);
		show_stats_toolbar($ccc_filter, $kinds, $filter);
		
		$condition = new SQL(' AND g.tournament_id IN (SELECT tournament_id FROM series_tournaments WHERE series_id IN (' . get_subseries_csv($this->id) . '))');
		$condition->add(stats_filter_condition($kinds, $filter));
		$condition->add(stats_ccc_condition($ccc_filter));
		show_general_stats($condition, 'series_games.php?bck=1&id=' . $this->id);
	}
}

$page = new Page();
$page->run(get_label('General stats'));

?>