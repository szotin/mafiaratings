<?php

require_once 'include/event.php';
require_once 'include/referees_view.php';

class Page extends EventPageBase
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
		$condition = new SQL(' AND g.event_id = ?', $this->id);
		$condition->add($this->referees_filter_condition(array('rating', 'canceled')));
		
		$this->show_referees($condition, NULL, array('rating', 'canceled'), false);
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