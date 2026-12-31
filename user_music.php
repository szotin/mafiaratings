<?php

require_once 'include/user.php';
require_once 'include/music.php';

// The collections of music of a user, which the game plays at night - see include/music.php. Seen by the user only.
class Page extends UserPageBase
{
	protected function show_body()
	{
		check_permissions(PERMISSION_OWNER, $this->id);
		show_music_collections($this->id);
	}

	protected function add_headers()
	{
		parent::add_headers();
		echo '<script src="' . versioned_asset('js/music.js') . '"></script>';
	}

	protected function js()
	{
		parent::js();
		echo music_js_settings();
	}
}

$page = new Page();
$page->run(get_label('Music'));

?>
