<?php

require_once 'include/general_page_base.php';
require_once 'include/music.php';

// The common collections of music, which the game of anybody can play at night - see include/music.php. Kept by the
// administrators, with music that is free to play.
class Page extends GeneralPageBase
{
	protected function show_body()
	{
		check_permissions(PERMISSION_ADMIN);
		show_music_collections(NULL);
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
