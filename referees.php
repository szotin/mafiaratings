<?php

require_once 'include/general_page_base.php';
require_once 'include/ccc_filter.php';
require_once 'include/referees_view.php';

class Page extends GeneralPageBase
{
	protected $login_required = true; // see PageBase

	use RefereesPage;
	
	protected function prepare()
	{
		parent::prepare();
		$this->prepare_referees(0x0020); // no canceled games
	}
	
	protected function show_body()
	{
		$condition = new SQL();
		$condition->add($this->referees_filter_condition(array('tournament', 'rating', 'canceled')));
		$ccc_filter = new CCCFilter('ccc', CCCF_CLUB . CCCF_ALL);
		$condition->add($this->referees_ccc_condition($ccc_filter));
		
		$this->show_referees($condition, $ccc_filter, array('tournament', 'rating', 'canceled'), true);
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