<?php

require_once 'include/league.php';
require_once 'include/ccc_filter.php';
require_once 'include/referees_view.php';

class Page extends LeaguePageBase
{
	protected $login_required = true; // see PageBase

	use RefereesPage;
	
	protected function prepare()
	{
		parent::prepare();
		$this->prepare_referees(0x0008); // no canceled games
	}
	
	protected function show_body()
	{
		$condition = new SQL(' AND g.tournament_id IN (SELECT st.tournament_id FROM series_tournaments st JOIN series s ON s.id = st.series_id WHERE s.league_id = ?)', $this->id);
		$condition->add($this->referees_filter_condition(array('rating', 'canceled')));
		$ccc_filter = new CCCFilter('ccc', CCCF_CLUB . CCCF_ALL);
		$condition->add($this->referees_ccc_condition($ccc_filter));
		
		$this->show_referees($condition, $ccc_filter, array('rating', 'canceled'), true);
	}
	
	protected function js()
	{
		parent::js();
?>
		function filterChanged()
		{
			goTo({filter: checkboxFilterFlags(), page: 0});
		}
<?php
	}
}

$page = new Page();
$page->run(get_label('Referees'));

?>