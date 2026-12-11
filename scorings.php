<?php

require_once 'include/general_page_base.php';
require_once 'include/pages.php';
require_once 'include/rules_management.php';

// The rules and the scoring systems of the site - see include/rules_management.php.
class Page extends GeneralPageBase
{
	// Made before the band, which has the button making a new one of what the tab lists.
	protected function prepare()
	{
		parent::prepare();
		$this->management = new RulesManagement(NULL, NULL);
	}

	// See RulesManagement::create_button().
	protected function title_actions()
	{
		if (!is_permitted(PERMISSION_ADMIN))
		{
			return '';
		}
		return $this->management->create_button();
	}

	protected function show_body()
	{
		check_permissions(PERMISSION_ADMIN);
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
