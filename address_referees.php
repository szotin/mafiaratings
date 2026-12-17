<?php

require_once 'include/address.php';
require_once 'include/referees_view.php';

class Page extends AddressPageBase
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
		$condition = new SQL(' AND g.event_id IN (SELECT id FROM events WHERE address_id = ?)', $this->id);
		$condition->add($this->referees_filter_condition(array('tournament', 'rating', 'canceled')));
		
		$this->show_referees($condition, NULL, array('tournament', 'rating', 'canceled'), true);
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