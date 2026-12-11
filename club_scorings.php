<?php

require_once 'include/club.php';
require_once 'include/rules_management.php';

// The rules and the scoring systems of a club - see include/rules_management.php.
class Page extends ClubPageBase
{
	// Made before the band, which has the button making a new one of what the tab lists.
	protected function prepare()
	{
		parent::prepare();
		$this->management = new RulesManagement($this->id, NULL);
	}

	// See RulesManagement::create_button().
	protected function create_action()
	{
		if (!is_permitted(PERMISSION_CLUB_MANAGER, $this->id))
		{
			return '';
		}
		return $this->management->create_button();
	}

	protected function show_body()
	{
		check_permissions(PERMISSION_CLUB_MANAGER, $this->id);
		$this->management->show();
	}

	protected function js()
	{
		parent::js();
		if (isset($this->management))
		{
			$this->management->js();
		}
	}
}

$page = new Page();
$page->run(get_label('Rules'));

?>
